<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Placing and reading orders. */
final class Orders
{
    public const MAX_ORDERS_PER_WINDOW = 5; // per visitor address in 10 minutes (P7)
    public const WINDOW_MINUTES = 10;

    /** Philippine mobile number, returned as "0917 123 4567", or null when it isn't one. */
    public static function normalisePhone(string $raw): ?string
    {
        $d = preg_replace('/[\s\-().]/', '', $raw) ?? '';
        if (preg_match('/^\+?63(9\d{9})$/', $d, $m)) {
            $d = '0' . $m[1];
        }
        if (!preg_match('/^09\d{9}$/', $d)) {
            return null;
        }
        return substr($d, 0, 4) . ' ' . substr($d, 4, 3) . ' ' . substr($d, 7);
    }

    /**
     * Checks the checkout fields. @return array{data: array<string,string>, errors: array<string,string>}
     */
    public static function validateCheckout(array $in, \DateTimeImmutable $now): array
    {
        $errors = [];
        $name = trim(preg_replace('/\s+/', ' ', (string) ($in['name'] ?? '')) ?? '');
        $phoneRaw = trim((string) ($in['phone'] ?? ''));
        $pickup = (string) ($in['pickup'] ?? '');
        $note = trim(preg_replace('/\s+/', ' ', (string) ($in['note'] ?? '')) ?? '');
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = 'Enter your name, so we know whose order it is.';
        }
        $phone = self::normalisePhone($phoneRaw);
        if ($phone === null) {
            $errors['phone'] = 'Enter a full mobile number, like 0917 123 4567.';
        }
        if (!Pickup::isOffered($pickup, $now)) {
            $errors['pickup'] = 'Choose a pickup time from the list.';
        }
        if (mb_strlen($note) > 200) {
            $errors['note'] = 'Keep the note to 200 characters.';
        }
        return ['errors' => $errors, 'data' => ['name' => $name, 'phone' => (string) $phone, 'phone_raw' => $phoneRaw, 'pickup' => $pickup, 'note' => $note]];
    }

    public static function recentAttempts(string $ip): int
    {
        $pdo = Db::pdo();
        $pdo->exec('DELETE FROM order_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $s = $pdo->prepare('SELECT COUNT(*) FROM order_attempts WHERE ip = ? AND attempted_at >= NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE');
        $s->execute([$ip]);
        return (int) $s->fetchColumn();
    }

    public static function recordAttempt(string $ip): void
    {
        Db::pdo()->prepare('INSERT INTO order_attempts (ip) VALUES (?)')->execute([$ip]);
    }

    /** @return array<string,mixed>|null */
    public static function findByKey(string $key): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM orders WHERE idempotency_key = ?');
        $s->execute([$key]);
        return $s->fetch() ?: null;
    }

    /** @return array<string,mixed>|null with 'items' */
    public static function findByToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $s = Db::pdo()->prepare('SELECT * FROM orders WHERE public_token = ?');
        $s->execute([$token]);
        $o = $s->fetch();
        if (!$o || !hash_equals((string) $o['public_token'], $token)) {
            return null;
        }
        $o['items'] = self::items((int) $o['id']);
        return $o;
    }

    public const KEEP_CUSTOMER_DETAILS_DAYS = 30; // P4

    /**
     * P4: a guest's name, phone and notes are removed 30 days after an order is picked up or
     * cancelled. Members' orders keep them while the account is open (D7, Customers::delete()). Order numbers, items and totals stay for the daily summary. Runs when a team
     * member signs in (no cron on shared hosting). @return int orders cleaned
     */
    public static function removeOldCustomerDetails(): int
    {
        $pdo = Db::pdo();
        $ids = $pdo->query(
            "SELECT o.id FROM orders o
             WHERE o.status IN ('picked_up', 'cancelled') AND o.personal_data_removed_at IS NULL AND o.customer_id IS NULL
               AND (SELECT MAX(h.changed_at) FROM order_status_history h WHERE h.order_id = o.id) < NOW() - INTERVAL " . self::KEEP_CUSTOMER_DETAILS_DAYS . ' DAY'
        )->fetchAll(\PDO::FETCH_COLUMN);
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', array_map('intval', $ids));
        $pdo->beginTransaction();
        try {
            $pdo->exec("UPDATE orders SET customer_name = 'Removed', customer_phone = 'Removed', note = '', personal_data_removed_at = NOW() WHERE id IN ($in)");
            $pdo->exec("UPDATE order_items SET note = '' WHERE order_id IN ($in)");
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return count($ids);
    }

    /** When the order's status last changed (the latest history row), for the order page's polling. */
    public static function statusUpdatedAt(int $orderId): string
    {
        $s = Db::pdo()->prepare('SELECT MAX(changed_at) FROM order_status_history WHERE order_id = ?');
        $s->execute([$orderId]);
        return (string) $s->fetchColumn();
    }

    /** @return list<array<string,mixed>> each with 'extras' */
    public static function items(int $orderId): array
    {
        $s = Db::pdo()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
        $s->execute([$orderId]);
        $items = $s->fetchAll();
        $e = Db::pdo()->prepare('SELECT * FROM order_item_extras WHERE order_item_id = ?');
        foreach ($items as &$it) {
            $e->execute([$it['id']]);
            $it['extras'] = $e->fetchAll();
        }
        return $items;
    }

    /**
     * Creates the order from the priced cart in one transaction. A repeated idempotency key returns
     * the order that key already created (double click, back-and-resend), never a second order.
     * @param array{lines: list<array<string,mixed>>, total:int} $priced
     * @param array<string,string> $c checkout data
     * @return array{order: array<string,mixed>, created: bool}
     */
    public static function place(array $priced, array $c, string $key, ?int $customerId = null): array
    {
        $pdo = Db::pdo();
        if ($existing = self::findByKey($key)) {
            return ['order' => $existing, 'created' => false];
        }
        $token = bin2hex(random_bytes(32));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO orders (branch_id, customer_id, public_token, customer_name, customer_phone, note, pickup_at, total, idempotency_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([\Tto\Branch::currentId(), $customerId, $token, $c['name'], $c['phone'], $c['note'], $c['pickup'] . ':00', $priced['total'], $key]);
            $id = (int) $pdo->lastInsertId();
            $number = 'TTO-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute([$number, $id]);
            $insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, unit_price, temperature, quantity, note, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $insExtra = $pdo->prepare('INSERT INTO order_item_extras (order_item_id, extra_id, extra_name, extra_price) VALUES (?, ?, ?, ?)');
            foreach ($priced['lines'] as $l) {
                $insItem->execute([$id, $l['product_id'], $l['name'], $l['unit_price'], $l['temperature'], $l['quantity'], $l['note'], $l['line_total']]);
                $itemId = (int) $pdo->lastInsertId();
                foreach ($l['extras'] as $x) {
                    $insExtra->execute([$itemId, $x['id'], $x['name'], $x['price']]);
                }
            }
            $pdo->prepare("INSERT INTO order_status_history (order_id, from_status, to_status) VALUES (?, NULL, 'new')")->execute([$id]);
            $pdo->commit();
        } catch (\PDOException $e) {
            $pdo->rollBack();
            // Two submits racing with the same key: the other one won; show its order.
            if ($e->getCode() === '23000' && ($existing = self::findByKey($key))) {
                return ['order' => $existing, 'created' => false];
            }
            throw $e;
        }
        return ['order' => self::findByKey($key), 'created' => true];
    }
}
