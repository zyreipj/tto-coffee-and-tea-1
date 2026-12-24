<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Cafe\Ordering;
use Tto\Clock;
use Tto\Db;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that creates orders or changes their status. The website and the orders screen use
 * it; the POS and kitchen screen will too.
 */
final class OrderService
{
    /** Dine-in and delivery aren't approved, so they are refused here, not only left out of the page. */
    public const ORDER_TYPES = ['pickup'];
    public const CANCELLED_ONLINE = 'Cancelled online by the customer';

    /**
     * Checks the cart and saves the order in one step: the items, groups and extras are locked first,
     * so a price change or sold-out mark lands either before the order (which is then refused) or after it.
     * A repeated key returns the order it already created, never a second one.
     *
     * @param array<string,array<string,mixed>> $lines Cart::lines(): choices only, never prices
     * @param array<string,string> $checkout from Orders::validateCheckout()
     * @param mixed $shown what the page showed (Cart::changes()), or null when nobody was shown a price
     * @return array{order: ?array<string,mixed>, created: bool, error: ?string, changes: list<string>, priced: ?array<string,mixed>}
     */
    public static function place(array $lines, array $checkout, string $key, ?int $customerId = null, mixed $shown = null, string $type = 'pickup'): array
    {
        $done = static fn (?array $order, bool $created, ?string $error = null, array $changes = [], ?array $priced = null): array => ['order' => $order, 'created' => $created, 'error' => $error, 'changes' => $changes, 'priced' => $priced];
        if ($existing = Orders::findByKey($key)) {
            return $done($existing, false);
        }
        if (!in_array($type, self::ORDER_TYPES, true)) {
            return $done(null, false, 'We only take orders for pickup.');
        }
        if ($lines === []) {
            return $done(null, false, 'Your order is empty. Add something from the menu first.');
        }
        $save = static function (\PDO $pdo) use ($lines, $checkout, $key, $customerId, $shown, $type, $done): array {
            self::lockMenu($pdo, $lines); // before any plain read: see lockMenu()
            $state = Ordering::state(Clock::now());
            if (!$state['accepting']) {
                return $done(null, false, $state['message']);
            }
            $priced = Cart::price($lines);
            if ($priced['problems']) {
                return $done(null, false, $priced['problems'][0], [], $priced);
            }
            $changes = $shown === null ? [] : Cart::changes($priced, $shown);
            if ($changes) {
                return $done(null, false, Cart::CHANGED_MESSAGE, $changes, $priced);
            }
            self::insert($pdo, $priced, $checkout, $key, $customerId, $type);
            return $done(Orders::findByKey($key), true, null, [], $priced);
        };
        try {
            return self::retryOnce(static fn (): array => Db::tx($save));
        } catch (\PDOException $e) {
            // Two submits racing with the same key: the other one won; show its order.
            if ($e->getCode() === '23000' && ($existing = Orders::findByKey($key))) {
                return $done($existing, false);
            }
            throw $e;
        }
    }

    /**
     * Moves an order on. Only allowed changes, and only if the order is still in the status the person
     * saw ($from), so two screens can't move it twice. Saved with its history row and activity record.
     *
     * @param 'team'|'customer'|'system' $actorType
     * @return array{ok: bool, message: string, status: ?string} status is the one the order has now
     */
    public static function changeStatus(int $orderId, string $from, string $to, string $actorType, ?int $actorId, string $source, string $reason = ''): array
    {
        $s = Db::pdo()->prepare('SELECT order_number, status FROM orders WHERE id = ?');
        $s->execute([$orderId]);
        $o = $s->fetch();
        if (!$o) {
            return ['ok' => false, 'message' => 'That order no longer exists.', 'status' => null];
        }
        $number = (string) $o['order_number'];
        if (!Status::canChange($from, $to)) {
            return ['ok' => false, 'message' => 'That change isn\'t allowed. Orders go new, being prepared, ready, picked up, or are cancelled.', 'status' => (string) $o['status']];
        }
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        if ($to === 'cancelled' && (mb_strlen($reason) < 3 || mb_strlen($reason) > 200)) {
            return ['ok' => false, 'message' => "Give a reason for cancelling $number.", 'status' => (string) $o['status']];
        }
        $reason = $to === 'cancelled' ? $reason : null;
        $changed = Db::tx(static function (\PDO $pdo) use ($orderId, $from, $to, $actorType, $actorId, $source, $reason, $number): bool {
            $u = $pdo->prepare('UPDATE orders SET status = ?, cancelled_reason = ? WHERE id = ? AND status = ?');
            $u->execute([$to, $reason, $orderId, $from]);
            if ($u->rowCount() !== 1) {
                return false;
            }
            self::addHistory($pdo, $orderId, $from, $to, $actorType, $actorId, $source, $reason);
            $details = ['number' => $number, 'from' => $from, 'to' => $to, 'source' => $source];
            if ($reason !== null) {
                // A typed reason can contain a name, and activity records are never deleted.
                $details['reason'] = $actorType === 'customer' ? 'customer' : (array_search($reason, Status::CANCEL_REASONS, true) ?: 'other');
            }
            Audit::recordAs($actorType, $actorId, 'order.status_changed', 'order', $orderId, $details);
            return true;
        });
        if (!$changed) {
            $s->execute([$orderId]);
            $now = (string) $s->fetch()['status'];
            return ['ok' => false, 'message' => $number . ' was already changed to "' . Status::LABELS[$now] . '" on another screen.', 'status' => $now];
        }
        $done = ['preparing' => ' is being prepared.', 'ready' => ' is ready for pickup.', 'picked_up' => ' is picked up.', 'cancelled' => ' is cancelled.'];
        return ['ok' => true, 'message' => $number . $done[$to], 'status' => $to];
    }

    /** Whether the owner lets customers cancel online. Off until the cancellation policy is set. */
    public static function customersCanCancel(): bool
    {
        return Settings::get('customer_can_cancel', '0') === '1';
    }

    /**
     * A customer cancels their own order, only before the café starts on it.
     * @param array<string,mixed> $order from Orders::findByToken(): the private link is the key
     * @return array{ok: bool, message: string, status: ?string}
     */
    public static function cancelByCustomer(array $order): array
    {
        if (!self::customersCanCancel()) {
            return ['ok' => false, 'message' => "Orders can't be cancelled on the website. Please call the café.", 'status' => (string) $order['status']];
        }
        $actor = $order['customer_id'] === null ? null : (int) $order['customer_id'];
        $r = self::changeStatus((int) $order['id'], 'new', 'cancelled', 'customer', $actor, 'website', self::CANCELLED_ONLINE);
        if (!$r['ok'] && $r['status'] !== 'cancelled') {
            $r['message'] = "The café has already started on your order, so it can't be cancelled here. Please call the café.";
        }
        return $r;
    }

    /**
     * Shared locks, so several orders can be saved at once while menu changes wait. Always items, then
     * groups, then extras, each by id, the order the menu editor uses. This must come before the first
     * plain read in the transaction: that read fixes the data the transaction sees, and MariaDB
     * (innodb_snapshot_isolation) then refuses to lock a row that changed since.
     * An item's sold-out mark and list of extras are only changed while the item itself is locked.
     */
    private static function lockMenu(\PDO $pdo, array $lines): void
    {
        $lock = static function (string $select, array $ids) use ($pdo): array {
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if ($ids === []) {
                return [];
            }
            $s = $pdo->prepare($select . ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id LOCK IN SHARE MODE');
            $s->execute($ids);
            return $s->fetchAll(\PDO::FETCH_COLUMN);
        };
        $groups = $lock('SELECT category_id FROM products', array_column($lines, 'product_id'));
        $lock('SELECT id FROM categories', $groups);
        $lock('SELECT id FROM extras', array_merge([], ...array_values(array_column($lines, 'extra_ids'))));
    }

    /** @param array<string,mixed> $priced @param array<string,string> $c */
    private static function insert(\PDO $pdo, array $priced, array $c, string $key, ?int $customerId, string $type): void
    {
        $pdo->prepare('INSERT INTO orders (branch_id, customer_id, public_token, order_type, customer_name, customer_phone, note, pickup_at, total, idempotency_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([Branch::currentId(), $customerId, bin2hex(random_bytes(32)), $type, $c['name'], $c['phone'], $c['note'], $c['pickup'] . ':00', $priced['total'], $key]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute(['TTO-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), $id]);
        $insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, unit_price, temperature, quantity, note, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $insExtra = $pdo->prepare('INSERT INTO order_item_extras (order_item_id, extra_id, extra_name, extra_price) VALUES (?, ?, ?, ?)');
        foreach ($priced['lines'] as $l) {
            $insItem->execute([$id, $l['product_id'], $l['name'], $l['unit_price'], $l['temperature'], $l['quantity'], $l['note'], $l['line_total']]);
            $itemId = (int) $pdo->lastInsertId();
            foreach ($l['extras'] as $x) {
                $insExtra->execute([$itemId, $x['id'], $x['name'], $x['price']]);
            }
        }
        self::addHistory($pdo, $id, null, 'new', 'customer', null, 'website', null);
    }

    /** changed_by holds team members only; a customer's id must never be read as a team member's. */
    private static function addHistory(\PDO $pdo, int $orderId, ?string $from, string $to, string $actorType, ?int $actorId, string $source, ?string $reason): void
    {
        $pdo->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, actor_type, source, reason) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, $from, $to, $actorType === 'team' ? $actorId : null, $actorType, $source, $reason]);
    }

    /** @param callable():array<string,mixed> $fn @return array<string,mixed> */
    private static function retryOnce(callable $fn): array
    {
        try {
            return $fn();
        } catch (\PDOException $e) {
            // 1213: deadlock. 1020: a row changed since it was read. Both undo everything, so trying again is safe.
            if (Db::pdo()->inTransaction() || !in_array($e->errorInfo[1] ?? 0, [1213, 1020], true)) {
                throw $e;
            }
            return $fn();
        }
    }
}
