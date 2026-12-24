<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Cafe\Ordering;
use Tto\Clock;
use Tto\Db;
use Tto\Payment\PaymentService;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that creates orders or changes their status. The website, the orders screen and the
 * POS use it; the kitchen screen will too.
 */
final class OrderService
{
    /** Dine-in and delivery aren't approved, so they are refused here, not only left out of the page. */
    public const ORDER_TYPES = ['pickup'];
    public const COUNTER_CHANGED = 'Nothing was saved, because the order changed. Tell the customer the new total, then take the payment again.';
    public const CANCELLED_ONLINE = 'Cancelled online by the customer';

    /**
     * Checks the cart and saves the order in one step: the items, groups and extras are locked first,
     * so a price change or sold-out mark lands either before the order (which is then refused) or after it.
     * A repeated key returns the order it already created, never a second one.
     *
     * @param array<string,array<string,mixed>> $lines Cart::lines(): choices only, never prices
     * @param array<string,string> $checkout from Orders::validateCheckout()
     * A counter order ($counter) is saved together with its payment, or not at all. Online ordering
     * hours and the pause switch don't apply to it.
     *
     * @param mixed $shown what the page showed (Cart::changes()), or null when nobody was shown a price
     * @param array{user_id:int, device_id:?int, payment:array<string,mixed>, hand_over:bool}|null $counter payment from PaymentService::fromForm()
     * @return array{order: ?array<string,mixed>, created: bool, error: ?string, changes: list<string>, priced: ?array<string,mixed>}
     */
    public static function place(array $lines, array $checkout, string $key, ?int $customerId = null, mixed $shown = null, string $type = 'pickup', ?array $counter = null): array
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
        $save = static function (\PDO $pdo) use ($lines, $checkout, $key, $customerId, $shown, $type, $counter, $done): array {
            self::lockMenu($pdo, $lines); // before any plain read: see lockMenu()
            $state = Ordering::state(Clock::now());
            if ($counter === null && !$state['accepting']) {
                return $done(null, false, $state['message']);
            }
            $priced = Cart::price($lines);
            if ($priced['problems']) {
                return $done(null, false, $priced['problems'][0], [], $priced);
            }
            $changes = $shown === null ? [] : Cart::changes($priced, $shown);
            if ($changes) {
                return $done(null, false, $counter === null ? Cart::CHANGED_MESSAGE : self::COUNTER_CHANGED, $changes, $priced);
            }
            if ($counter !== null && ($problem = PaymentService::problem($counter['payment'], $priced['total'] * 100)) !== null) {
                return $done(null, false, $problem, [], $priced);
            }
            self::insert($pdo, $priced, $checkout, $key, $customerId, $type, $counter);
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
            // An order is handed over only when it's paid, and a paid one can't be cancelled until the
            // money is given back: PaymentService::refund() and void(). Checked on the locked row.
            $held = "payment_status IN ('" . implode("', '", PaymentService::HOLDS_MONEY) . "')";
            $paid = ['cancelled' => " AND (payment_status IS NULL OR NOT $held)", 'picked_up' => " AND $held"][$to] ?? '';
            $u = $pdo->prepare('UPDATE orders SET status = ?, cancelled_reason = ? WHERE id = ? AND status = ?' . $paid);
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
            if ($now === $from) {
                return ['ok' => false, 'message' => $to === 'picked_up' ? "$number isn't paid yet. Take the payment on the POS first." : "$number is paid, so it can't be cancelled.", 'status' => $now];
            }
            return ['ok' => false, 'message' => $number . ' was already changed to "' . Status::LABELS[$now] . '" on another screen.', 'status' => $now];
        }
        $done = ['preparing' => ' is being prepared.', 'ready' => ' is ready for pickup.', 'picked_up' => ' is picked up.', 'cancelled' => ' is cancelled.'];
        return ['ok' => true, 'message' => $number . $done[$to], 'status' => $to];
    }

    /**
     * A sale entered by mistake and marked handed over: only when its payment was just voided. This is
     * the one way out of "picked up"; everything else follows Status::TRANSITIONS.
     * @return array{ok: bool, message: string}
     */
    public static function cancelVoided(int $orderId, string $reason, int $userId): array
    {
        return Db::tx(static function (\PDO $pdo) use ($orderId, $reason, $userId): array {
            $u = $pdo->prepare("UPDATE orders SET status = 'cancelled', cancelled_reason = ? WHERE id = ? AND status = 'picked_up' AND payment_status = 'voided'");
            $u->execute([$reason, $orderId]);
            if ($u->rowCount() !== 1) {
                return ['ok' => false, 'message' => 'Only a voided order can be cancelled after pickup.'];
            }
            self::addHistory($pdo, $orderId, 'picked_up', 'cancelled', 'team', $userId, 'owner_area', $reason);
            $s = $pdo->prepare('SELECT order_number FROM orders WHERE id = ?');
            $s->execute([$orderId]);
            Audit::recordAs('team', $userId, 'order.status_changed', 'order', $orderId, ['number' => $s->fetchColumn(), 'from' => 'picked_up', 'to' => 'cancelled', 'source' => 'owner_area']);
            return ['ok' => true, 'message' => ''];
        });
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
        if (($order['channel'] ?? 'website') !== 'website') {
            return ['ok' => false, 'message' => "Orders made at the counter can't be cancelled here. Please ask the café.", 'status' => (string) $order['status']];
        }
        $r = self::changeStatus((int) $order['id'], 'new', 'cancelled', 'customer', $actor, 'website', self::CANCELLED_ONLINE);
        if (!$r['ok'] && $r['status'] === 'new') {
            $r['message'] = "This order is paid, so it can't be cancelled here. Please call the café.";
        } elseif (!$r['ok'] && $r['status'] !== 'cancelled') {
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

    /** @param array<string,mixed> $priced @param array<string,string> $c @param array<string,mixed>|null $counter */
    private static function insert(\PDO $pdo, array $priced, array $c, string $key, ?int $customerId, string $type, ?array $counter): void
    {
        $pdo->prepare('INSERT INTO orders (branch_id, customer_id, public_token, order_type, channel, device_id, customer_name, customer_phone, note, pickup_at, total, payment_status, idempotency_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'unpaid\', ?)')
            ->execute([Branch::currentId(), $customerId, bin2hex(random_bytes(32)), $type, $counter === null ? 'website' : 'pos', $counter['device_id'] ?? null, $c['name'], $c['phone'], $c['note'], $c['pickup'] . ':00', $priced['total'], $key]);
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
        if ($counter === null) {
            self::addHistory($pdo, $id, null, 'new', 'customer', null, 'website', null);
            return;
        }
        $user = $counter['user_id'];
        self::addHistory($pdo, $id, null, 'new', 'team', $user, 'pos', null);
        Audit::recordAs('team', $user, 'order.placed', 'order', $id, ['number' => $number, 'source' => 'pos', 'customer_id' => $customerId]);
        PaymentService::save($pdo, $id, $number, $priced['total'] * 100, $counter['payment'], $key, $user, $counter['device_id'], 'pos');
        if ($counter['hand_over']) {
            // Nothing to prepare: the only way an order skips the kitchen, and only while it's being made.
            $pdo->prepare("UPDATE orders SET status = 'picked_up' WHERE id = ?")->execute([$id]);
            self::addHistory($pdo, $id, 'new', 'picked_up', 'team', $user, 'pos', null);
            Audit::recordAs('team', $user, 'order.status_changed', 'order', $id, ['number' => $number, 'from' => 'new', 'to' => 'picked_up', 'source' => 'pos']);
        }
    }

    /** changed_by holds team members only; a customer's id must never be read as a team member's. */
    private static function addHistory(\PDO $pdo, int $orderId, ?string $from, string $to, string $actorType, ?int $actorId, string $source, ?string $reason): void
    {
        $pdo->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, actor_type, source, reason) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, $from, $to, $actorType === 'team' ? $actorId : null, $actorType, $source, $reason]);
    }

    /** @param callable():array<string,mixed> $fn @return array<string,mixed> */
    public static function retryOnce(callable $fn): array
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
