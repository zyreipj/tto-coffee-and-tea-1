<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Db;
use Tto\Loyalty\LoyaltyService;

defined('TTO_PUBLIC') || exit;

/** Checkout fields, reading orders and removing old customer details. OrderService creates and changes orders. */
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
        $o['reward'] = self::reward($o);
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

    /** The same 30 days for reasons the team typed, on every order. Chosen reasons stay. */
    public static function removeOldTypedReasons(): void
    {
        $chosen = Status::chosenReasons();
        $in = implode(',', array_fill(0, count($chosen), '?'));
        $old = 'NOW() - INTERVAL ' . self::KEEP_CUSTOMER_DETAILS_DAYS . ' DAY';
        Db::tx(static function (\PDO $pdo) use ($chosen, $in, $old): void {
            $pdo->prepare("UPDATE orders SET cancelled_reason = ? WHERE status = 'cancelled' AND cancelled_reason NOT IN ($in)
                AND id IN (SELECT order_id FROM order_status_history WHERE to_status = 'cancelled' AND changed_at < $old)")->execute([Status::REASON_REMOVED, ...$chosen]);
            $pdo->prepare("UPDATE order_status_history SET reason = ? WHERE reason IS NOT NULL AND reason NOT IN ($in) AND changed_at < $old")->execute([Status::REASON_REMOVED, ...$chosen]);
        });
    }

    /** Who cancelled it: "team", "customer", or null when it isn't cancelled or isn't known. */
    public static function cancelledBy(int $orderId): ?string
    {
        $s = Db::pdo()->prepare("SELECT actor_type FROM order_status_history WHERE order_id = ? AND to_status = 'cancelled' ORDER BY id DESC LIMIT 1");
        $s->execute([$orderId]);
        return $s->fetchColumn() ?: null;
    }

    /** When the order's status last changed or an item was taken off, for the order page's polling. */
    public static function statusUpdatedAt(int $orderId): string
    {
        $s = Db::pdo()->prepare('SELECT MAX(t) FROM (SELECT MAX(changed_at) AS t FROM order_status_history WHERE order_id = ? UNION ALL SELECT MAX(created_at) FROM order_item_events WHERE order_id = ? AND reason IS NOT NULL) x');
        $s->execute([$orderId, $orderId]);
        return (string) $s->fetchColumn();
    }

    /** The reward that took "discount" off an order, or null. @param array<string,mixed> $o with id and discount @return array<string,mixed>|null */
    public static function reward(array $o): ?array
    {
        return (int) $o['discount'] > 0 ? LoyaltyService::rewardOn((int) $o['id']) : null;
    }

    /**
     * SQL: whether an item (i) taken off its order was sold first. Its money went back, or a reward had paid
     * for it and that payment still stands. Any other item taken off was never charged.
     */
    public const WAS_CHARGED = "(EXISTS (SELECT 1 FROM refunds cr WHERE cr.order_item_id = i.id) OR EXISTS (SELECT 1 FROM reward_redemptions cd JOIN payments cp ON cp.id = cd.returned_payment_id AND cp.status = 'paid' WHERE cd.order_item_id = i.id))";

    /** Item i of an order counts as sold: one taken off before paying never was; one taken off later was, like any refund. */
    public const SOLD = 'NOT (i.prep_status <=> \'cancelled\' AND EXISTS (SELECT 1 FROM order_item_events e WHERE e.order_item_id = i.id AND e.reason IS NOT NULL) AND NOT ' . self::WAS_CHARGED . ')';

    /** @return list<array<string,mixed>> each with 'extras', and why it was taken off the order, if it was */
    public static function items(int $orderId): array
    {
        $s = Db::pdo()->prepare('SELECT i.*, (SELECT e.reason FROM order_item_events e WHERE e.order_item_id = i.id AND e.reason IS NOT NULL LIMIT 1) AS removed_reason,
            EXISTS (SELECT 1 FROM refunds r WHERE r.order_item_id = i.id) AS was_refunded, ' . self::WAS_CHARGED . ' AS was_charged FROM order_items i WHERE i.order_id = ? ORDER BY i.id');
        $s->execute([$orderId]);
        $items = $s->fetchAll();
        $e = Db::pdo()->prepare('SELECT * FROM order_item_extras WHERE order_item_id = ?');
        foreach ($items as &$it) {
            $e->execute([$it['id']]);
            $it['extras'] = $e->fetchAll();
        }
        return $items;
    }
}
