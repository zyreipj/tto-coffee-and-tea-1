<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Cafe\Ordering;
use Tto\Clock;
use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Loyalty\Rules;
use Tto\Message\Messages;
use Tto\Payment\PaymentService;
use Tto\Referral\Referrals;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that creates orders or changes the status of an order or its items. The website, the
 * orders screen, the POS and the kitchen screen use it.
 */
final class OrderService
{
    /** Dine-in and delivery aren't approved, so they are refused here, not only left out of the page. */
    public const ORDER_TYPES = ['pickup'];
    public const COUNTER_CHANGED = 'Nothing was saved, because the order changed. Tell the customer the new total, then take the payment again.';
    public const ACCOUNT_GONE = 'The customer account on this order was deleted, so nothing was saved. You can send it again without an account.';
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
     * @param array{id:int, code:?int, card?:?int}|null $reward the reward to use, at the counter the code the cashier typed (Codes::claim()), and the full sticker card that pays for it instead of points
     * @return array{order: ?array<string,mixed>, created: bool, error: ?string, changes: list<string>, priced: ?array<string,mixed>}
     */
    public static function place(array $lines, array $checkout, string $key, ?int $customerId = null, mixed $shown = null, string $type = 'pickup', ?array $counter = null, ?array $reward = null): array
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
        $save = static function (\PDO $pdo) use ($lines, $checkout, $key, $customerId, $shown, $type, $counter, $reward, $done): array {
            self::lockMenu($pdo, $lines); // before any plain read: see lockMenu()
            if ($reward !== null) {
                Rewards::lock($pdo, $reward['id']);
            }
            $account = $customerId === null ? null : LoyaltyService::lockAccount($pdo, $customerId);
            if ($customerId !== null && $account === null) {
                return $done(null, false, self::ACCOUNT_GONE);
            }
            if ($counter !== null) {
                Referrals::lock($pdo, $account, null, substr(PaymentService::now(), 0, 10)); // it can be handed over at once
            }
            if ($reward !== null && ($existing = Orders::findByKey($key))) {
                return $done($existing, false); // the same form sent twice: the first one took the points or the card
            }
            $state = Ordering::state(Clock::now());
            if ($counter === null && !$state['accepting']) {
                return $done(null, false, $state['message']);
            }
            $priced = Cart::price($lines);
            if ($reward !== null) {
                // Online the customer is signed in. At the counter only their code proves they want this.
                $held = $counter === null || $account !== null && $reward['code'] !== null && Codes::isHeld($reward['code'], $customerId, $reward['id'], $reward['card'] ?? null, $counter['user_id']);
                $priced = Rewards::apply($priced, Rewards::pick($reward['id'], $reward['card'] ?? null, (int) $customerId), $account === null ? 0 : LoyaltyService::usable($account), $held ? null : Codes::REPLACED);
            }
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
            self::insert($pdo, $priced, $checkout, $key, $customerId, $type, $counter, $account);
            return $done(Orders::findByKey($key), true, null, [], $priced);
        };
        try {
            return self::retryOnce(static function () use ($customerId, $save): array {
                $customerId === null || LoyaltyService::makeAccount($customerId);
                return Db::tx($save);
            });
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
     * "Preparing" and "ready" move all items of the order together, and the order follows.
     *
     * @param 'team'|'customer'|'system' $actorType
     * @param ?int $version the orders.prep_version the person saw, when the screen sends it
     * @return array{ok: bool, message: string, status: ?string} status is the one the order has now
     */
    public static function changeStatus(int $orderId, string $from, string $to, string $actorType, ?int $actorId, string $source, string $reason = '', ?int $version = null): array
    {
        $s = Db::pdo()->prepare('SELECT order_number, status FROM orders WHERE id = ? AND branch_id = ?');
        $s->execute([$orderId, Branch::currentId()]);
        $o = $s->fetch();
        if (!$o) {
            return ['ok' => false, 'message' => 'That order no longer exists.', 'status' => null];
        }
        $number = (string) $o['order_number'];
        if (!Status::canChange($from, $to)) {
            return ['ok' => false, 'message' => 'That change isn\'t allowed. Orders go new, being prepared, ready, picked up, or are cancelled.', 'status' => (string) $o['status']];
        }
        if (in_array($to, ['preparing', 'ready'], true)) {
            return self::changeAllItems($orderId, $from, $to, $version, new Actor($actorType, $actorId, $source));
        }
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        if ($to === 'cancelled' && (mb_strlen($reason) < 3 || mb_strlen($reason) > 200)) {
            return ['ok' => false, 'message' => "Give a reason for cancelling $number.", 'status' => (string) $o['status']];
        }
        $reason = $to === 'cancelled' ? $reason : null;
        $by = new Actor($actorType, $actorId, $source);
        $changed = self::retryOnce(static fn (): bool => Db::tx(static function (\PDO $pdo) use ($orderId, $from, $to, $by, $reason, $number): bool {
            // An order is handed over only when it's paid, and a paid one can't be cancelled until the
            // money is given back: PaymentService::refund() and void(). Checked on the locked row.
            $held = "payment_status IN ('" . implode("', '", PaymentService::HOLDS_MONEY) . "')";
            // The team can cancel an order that a reward paid for completely, because there is no money to return.
            $free = $by->type === 'team' ? ' OR total = 0' : '';
            $paid = ['cancelled' => " AND (payment_status IS NULL OR NOT $held$free)", 'picked_up' => " AND $held"][$to] ?? '';
            $u = $pdo->prepare('UPDATE orders SET status = ?, cancelled_reason = ?, prep_version = prep_version + 1 WHERE id = ? AND status = ?' . $paid);
            $u->execute([$to, $reason, $orderId, $from]);
            if ($u->rowCount() !== 1) {
                return false;
            }
            LoyaltyService::lockFor($pdo, $orderId);
            $items = $to === 'cancelled' ? self::lockItems($pdo, $orderId) : [];
            Messages::lock($pdo, $orderId);
            if ($to === 'cancelled') {
                foreach ($items as $it) {
                    if (in_array($it['prep_status'], ['queued', 'preparing', 'ready'], true)) {
                        self::setItem($pdo, $it, 'cancelled', $by);
                    }
                }
                if ($by->type === 'team') {
                    PaymentService::dropNothingPaid($pdo, $orderId, $number, $by);
                }
                LoyaltyService::returnReward($pdo, $orderId, $by);
            }
            self::recordStatus($pdo, $orderId, $number, $from, $to, $by, $reason);
            LoyaltyService::settle($pdo, $orderId, $by); // points and stickers are given at pickup
            Messages::order($pdo, $orderId, $to === 'cancelled' && $by->type === 'team' ? ['cancelled'] : []);
            return true;
        }));
        if (!$changed) {
            $s->execute([$orderId, Branch::currentId()]);
            $now = (string) $s->fetch()['status'];
            if ($now === $from) {
                return ['ok' => false, 'message' => $to === 'picked_up' ? "$number isn't paid yet. Take the payment on the POS first." : "$number is paid, so it can't be cancelled.", 'status' => $now];
            }
            return ['ok' => false, 'message' => self::alreadyChanged($number, $now), 'status' => $now];
        }
        return ['ok' => true, 'message' => $number . self::DONE[$to], 'status' => $to];
    }

    private const DONE = ['new' => ' is new again.', 'preparing' => ' is being prepared.', 'ready' => ' is ready for pickup.', 'picked_up' => ' is picked up.', 'cancelled' => ' is cancelled.'];

    private static function alreadyChanged(string $number, string $now): string
    {
        return $number . ' was already changed to "' . Status::LABELS[$now] . '" on another screen.';
    }

    /**
     * One item is started, ready, or (undo) back to preparing, and the order's status follows. Refused
     * when the item changed since the person saw it ($version), unless it already is what they asked for.
     * @return array{ok: bool, message: string, status: ?string} status is the order's
     */
    public static function changeItem(int $itemId, int $version, string $to, Actor $by): array
    {
        $s = Db::pdo()->prepare('SELECT i.order_id FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.id = ? AND o.branch_id = ?'); // never changes
        $s->execute([$itemId, Branch::currentId()]);
        $orderId = (int) $s->fetchColumn();
        if ($orderId === 0) {
            return ['ok' => false, 'message' => 'That item no longer exists.', 'status' => null];
        }
        return self::prepare($orderId, static function (\PDO $pdo, array $o, array &$items) use ($itemId, $version, $to, $by): ?string {
            $it = $items[$itemId];
            $name = $it['product_name'] . ' in ' . $o['order_number'];
            if ($it['prep_status'] === $to) {
                return ''; // tapped twice, or on two screens
            }
            if ($it['prep_status'] === 'cancelled') {
                return "$name was taken off. Don't make it.";
            }
            if ((int) $it['prep_version'] !== $version) {
                return $name . ' was already changed to "' . Preparation::LABELS[$it['prep_status']] . '" on another screen.';
            }
            if (!in_array($to, Preparation::TRANSITIONS[$it['prep_status']] ?? [], true)) {
                return "That change isn't allowed. Items go to do, preparing, ready.";
            }
            self::setItem($pdo, $it, $to, $by);
            if ($it['prep_status'] === 'ready') {
                Audit::recordAs($by->type, $by->id, 'order.item_ready_undone', 'order', (int) $o['id'], ['number' => $o['order_number'], 'item' => $it['product_name'], 'source' => $by->source]);
            }
            $items[$itemId]['prep_status'] = $to;
            return null;
        }, $by);
    }

    /**
     * Starts or finishes every item of an order at once.
     * @param ?string $from the order status the person saw; null for the kitchen, where asking again is harmless
     * @param ?int $version the orders.prep_version they saw
     * @return array{ok: bool, message: string, status: ?string}
     */
    public static function changeAllItems(int $orderId, ?string $from, string $to, ?int $version, Actor $by): array
    {
        return self::prepare($orderId, static function (\PDO $pdo, array $o, array &$items) use ($from, $to, $version, $by): ?string {
            if ($from === null && $o['status'] === $to) {
                return '';
            }
            if ($from !== null && $o['status'] !== $from) {
                return self::alreadyChanged($o['order_number'], $o['status']);
            }
            if (!in_array($to, ['preparing', 'ready'], true) || !Status::canChange($o['status'], $to)) {
                return "That change isn't allowed. Start the order first, then mark it ready.";
            }
            if ($version !== null && (int) $o['prep_version'] !== $version) {
                return $o['order_number'] . ' changed on another screen. Check its items, then try again.';
            }
            foreach ($items as $id => $it) {
                if (in_array($it['prep_status'], $to === 'ready' ? ['queued', 'preparing'] : ['queued'], true)) {
                    self::setItem($pdo, $it, $to, $by);
                    $items[$id]['prep_status'] = $to;
                }
            }
            return null;
        }, $by);
    }

    /**
     * Takes one item off an open order and keeps the rest. The item stays on record, with the reason and
     * the person. On an unpaid order the total to pay goes down. A paid order keeps its total, because
     * PaymentService::refundItem() gives the money back in the same transaction. A reward stays on the order,
     * unless this was the free item: then it goes back to the customer.
     * @param ?int $paymentId the payment being refunded, for a paid order
     * @param int $version the orders.prep_version the person saw
     * @return array{ok: bool, message: string, status: ?string, item: ?array<string,mixed>}
     */
    public static function removeItem(int $orderId, int $itemId, int $version, string $reason, int $userId, ?int $paymentId = null): array
    {
        $refunding = $paymentId !== null;
        $by = new Actor('team', $userId, $refunding ? 'owner_area' : 'orders_screen');
        $removed = null;
        $total = 0;
        $returned = false;
        $r = self::prepare($orderId, static function (\PDO $pdo, array $o, array &$items) use ($itemId, $version, $reason, $refunding, $paymentId, $by, &$removed, &$total, &$returned): ?string {
            $it = $items[$itemId] ?? null;
            if ($it === null) {
                return 'Choose the item to take off.';
            }
            if (!isset(Preparation::REMOVAL_REASONS[$reason])) {
                return 'Choose a reason.';
            }
            if ($it['prep_status'] === 'cancelled') {
                return $it['product_name'] . ' was already taken off ' . $o['order_number'] . '.';
            }
            if ((int) $o['prep_version'] !== $version) {
                return $o['order_number'] . ' changed on another screen. Check its items, then try again. Nothing was saved.';
            }
            if (in_array($o['payment_status'], PaymentService::HOLDS_MONEY, true) !== $refunding) {
                return $refunding ? $o['order_number'] . " isn't paid." : $o['order_number'] . ' is paid. A manager can take the item off with a refund.';
            }
            if (!Preparation::canRemove((string) $o['status'], array_values($items))) {
                return 'This is the only item left. Cancel the order instead.';
            }
            $used = null;
            if ((int) $o['discount'] > 0) {
                $used = LoyaltyService::rewardOn((int) $o['id']);
            }
            $cut = Rewards::without($items, $itemId, (int) $o['discount'], $used);
            self::setItem($pdo, $it, 'cancelled', $by, $reason);
            $items[$itemId]['prep_status'] = 'cancelled';
            $total = (int) $o['total'] - ($refunding ? 0 : $cut['before'] - $cut['after']);
            if (!$refunding) {
                $pdo->prepare('UPDATE orders SET total = ?, discount = ? WHERE id = ?')->execute([$total, $cut['discount'], $o['id']]);
            }
            $returned = $cut['ends'] && LoyaltyService::returnReward($pdo, (int) $o['id'], $by, $paymentId);
            Audit::recordAs('team', $by->id, 'order.item_removed', 'order', (int) $o['id'], ['number' => $o['order_number'], 'item' => $it['quantity'] . ' × ' . $it['product_name'], 'reason' => $reason, 'total_from' => (int) $o['total'], 'total_to' => $total, 'source' => $by->source]);
            $removed = $it;
            return null;
        }, $by, true);
        if ($r['ok']) {
            $r['message'] = $removed['product_name'] . ' is taken off.' . ($refunding ? '' : ' The new total is ' . peso($total) . '.') . ($returned ? ' The reward went back to the customer.' : '');
        }
        return $r + ['item' => $removed];
    }

    /**
     * Locks an open order, then its items, runs $fn, and lets the order's status follow from the items.
     * This is the only way an order becomes "preparing" or "ready".
     * @param callable(\PDO, array<string,mixed>, array<int,array<string,mixed>>&): ?string $fn null when it
     *        changed something, '' when there was nothing to do, or why it is refused
     * @param bool $removing an item is taken off, which can return a reward
     * @return array{ok: bool, message: string, status: ?string}
     */
    private static function prepare(int $orderId, callable $fn, Actor $by, bool $removing = false): array
    {
        $branch = Branch::currentId(); // read before the locks
        return self::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($orderId, $fn, $by, $removing, $branch): array {
            $s = $pdo->prepare('SELECT id, order_number, status, prep_version, payment_status, total, discount FROM orders WHERE id = ? AND branch_id = ? FOR UPDATE');
            $s->execute([$orderId, $branch]);
            $o = $s->fetch();
            if (!$o) {
                return ['ok' => false, 'message' => 'That order no longer exists.', 'status' => null];
            }
            $number = (string) $o['order_number'];
            $no = static fn (string $m): array => ['ok' => false, 'message' => $m, 'status' => (string) $o['status']];
            if ($by->source === 'kitchen' && $o['status'] === 'cancelled') {
                return $no("$number was cancelled. Stop making it.");
            }
            if (!in_array($o['status'], Status::ACTIVE, true)) {
                return $no(self::alreadyChanged($number, (string) $o['status']));
            }
            $items = self::lockItems($pdo, $orderId);
            if ($removing && (int) $o['discount'] > 0) {
                LoyaltyService::lockFor($pdo, $orderId);
            }
            Messages::lock($pdo, $orderId);
            $problem = $fn($pdo, $o, $items);
            if ($problem === '') {
                return ['ok' => true, 'message' => "$number is up to date.", 'status' => (string) $o['status']];
            }
            if ($problem !== null) {
                return $no($problem);
            }
            $now = Preparation::orderStatus(array_column($items, 'prep_status')) ?? (string) $o['status'];
            $pdo->prepare('UPDATE orders SET status = ?, prep_version = prep_version + 1 WHERE id = ?')->execute([$now, $orderId]);
            if ($removing || $now !== $o['status']) {
                Messages::order($pdo, $orderId, [...($removing ? ['item'] : []), ...($now === 'ready' && $o['status'] !== 'ready' ? ['ready'] : [])]);
            }
            if ($now === $o['status']) {
                return ['ok' => true, 'message' => $number . ': ' . (Preparation::progressText($items) ?? 'updated') . '.', 'status' => $now];
            }
            self::recordStatus($pdo, $orderId, $number, (string) $o['status'], $now, $by, null);
            return ['ok' => true, 'message' => $number . self::DONE[$now], 'status' => $now];
        }));
    }

    /** Call it only when the order is locked. @return array<int,array<string,mixed>> by item id */
    public static function lockItems(\PDO $pdo, int $orderId): array
    {
        $s = $pdo->prepare('SELECT id, order_id, product_name, quantity, line_total, prep_status, prep_version FROM order_items WHERE order_id = ? ORDER BY id FOR UPDATE');
        $s->execute([$orderId]);
        return array_column($s->fetchAll(), null, 'id');
    }

    /** @param array<string,mixed> $it from lockItems() */
    private static function setItem(\PDO $pdo, array $it, string $to, Actor $by, ?string $reason = null): void
    {
        $pdo->prepare('UPDATE order_items SET prep_status = ?, prep_version = prep_version + 1 WHERE id = ?')->execute([$to, $it['id']]);
        $pdo->prepare('INSERT INTO order_item_events (order_id, order_item_id, from_status, to_status, reason, actor_type, actor_id, device_id, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$it['order_id'], $it['id'], $it['prep_status'], $to, $reason, $by->type, $by->type === 'team' ? $by->id : null, $by->deviceId, $by->source]);
    }

    private static function recordStatus(\PDO $pdo, int $orderId, string $number, string $from, string $to, Actor $by, ?string $reason): void
    {
        self::addHistory($pdo, $orderId, $from, $to, $by->type, $by->id, $by->source, $reason);
        $details = ['number' => $number, 'from' => $from, 'to' => $to, 'source' => $by->source];
        if ($reason !== null) {
            // A typed reason can contain a name, and activity records are never deleted.
            $details['reason'] = $by->type === 'customer' ? 'customer' : (array_search($reason, Status::CANCEL_REASONS, true) ?: 'other');
        }
        Audit::recordAs($by->type, $by->id, 'order.status_changed', 'order', $orderId, $details);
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
            LoyaltyService::returnReward($pdo, $orderId, new Actor('team', $userId, 'owner_area'));
            self::addHistory($pdo, $orderId, 'picked_up', 'cancelled', 'team', $userId, 'owner_area', $reason);
            $s = $pdo->prepare('SELECT order_number FROM orders WHERE id = ?');
            $s->execute([$orderId]);
            Audit::recordAs('team', $userId, 'order.status_changed', 'order', $orderId, ['number' => $s->fetchColumn(), 'from' => 'picked_up', 'to' => 'cancelled', 'source' => 'owner_area']);
            Messages::order($pdo, $orderId, ['cancelled']);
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

    /** @param array<string,mixed> $priced @param array<string,string> $c @param array<string,mixed>|null $counter @param array<string,mixed>|null $account the customer's points account, locked */
    private static function insert(\PDO $pdo, array $priced, array $c, string $key, ?int $customerId, string $type, ?array $counter, ?array $account): void
    {
        $pdo->prepare('INSERT INTO orders (branch_id, customer_id, public_token, order_type, channel, device_id, customer_name, customer_phone, note, pickup_at, total, discount, payment_status, idempotency_key, loyalty_rules_id, campaign_ids) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'unpaid\', ?, ?, ?)')
            ->execute([Branch::currentId(), $customerId, bin2hex(random_bytes(32)), $type, $counter === null ? 'website' : 'pos', $counter['device_id'] ?? null, $c['name'], $c['phone'], $c['note'], $c['pickup'] . ':00', $priced['total'], $priced['discount'], $key, $customerId === null ? null : Rules::current()['id'], $account === null ? '' : implode(',', array_column(Campaigns::collecting((int) $account['id']), 'id'))]);
        $id = (int) $pdo->lastInsertId();
        $number = 'TTO-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute([$number, $id]);
        $insItem = $pdo->prepare('INSERT INTO order_items (order_id, product_id, category_id, product_name, unit_price, temperature, quantity, note, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insExtra = $pdo->prepare('INSERT INTO order_item_extras (order_item_id, extra_id, extra_name, extra_price) VALUES (?, ?, ?, ?)');
        $itemIds = [];
        foreach ($priced['lines'] as $l) {
            $insItem->execute([$id, $l['product_id'], $l['category_id'], $l['name'], $l['unit_price'], $l['temperature'], $l['quantity'], $l['note'], $l['line_total']]);
            $itemId = $itemIds[$l['key']] = (int) $pdo->lastInsertId();
            foreach ($l['extras'] as $x) {
                $insExtra->execute([$itemId, $x['id'], $x['name'], $x['price']]);
            }
        }
        if ($priced['reward'] !== null) {
            LoyaltyService::useReward($pdo, $account, $id, $priced['reward'], $itemIds[$priced['reward']['key'] ?? ''] ?? null, $counter === null ? new Actor('customer', null, 'website') : new Actor('team', $counter['user_id'], 'pos', $counter['device_id']));
        }
        if ($counter === null) {
            self::addHistory($pdo, $id, null, 'new', 'customer', null, 'website', null);
            Messages::order($pdo, $id);
            return;
        }
        $user = $counter['user_id'];
        self::addHistory($pdo, $id, null, 'new', 'team', $user, 'pos', null);
        Audit::recordAs('team', $user, 'order.placed', 'order', $id, ['number' => $number, 'source' => 'pos', 'customer_id' => $customerId]);
        PaymentService::save($pdo, $id, $number, $priced['total'] * 100, $counter['payment'], $key, $user, $counter['device_id'], 'pos');
        if ($counter['hand_over']) {
            // Nothing to prepare: the only way an order skips the kitchen, and only while it's being made.
            $by = new Actor('team', $user, 'pos', $counter['device_id']);
            foreach (self::lockItems($pdo, $id) as $it) {
                self::setItem($pdo, $it, 'ready', $by);
            }
            $pdo->prepare("UPDATE orders SET status = 'picked_up' WHERE id = ?")->execute([$id]);
            self::addHistory($pdo, $id, 'new', 'picked_up', 'team', $user, 'pos', null);
            Audit::recordAs('team', $user, 'order.status_changed', 'order', $id, ['number' => $number, 'from' => 'new', 'to' => 'picked_up', 'source' => 'pos']);
            LoyaltyService::settle($pdo, $id, $by);
        }
        Messages::order($pdo, $id);
    }

    /** changed_by holds team members only; a customer's id must never be read as a team member's. */
    private static function addHistory(\PDO $pdo, int $orderId, ?string $from, string $to, string $actorType, ?int $actorId, string $source, ?string $reason): void
    {
        $pdo->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, actor_type, source, reason) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, $from, $to, $actorType === 'team' ? $actorId : null, $actorType, $source, $reason]);
    }

    /**
     * Inside another transaction it doesn't retry: a deadlock undoes all of it, so only the outermost call
     * may start again.
     * @template T @param callable():T $fn @return T
     */
    public static function retryOnce(callable $fn): mixed
    {
        if (Db::pdo()->inTransaction()) {
            return $fn();
        }
        try {
            return $fn();
        } catch (\PDOException $e) {
            // 1213: deadlock. 1020: a row changed since it was read. Both undo everything, so trying again is safe.
            if (!in_array($e->errorInfo[1] ?? 0, [1213, 1020], true)) {
                throw $e;
            }
            return $fn();
        }
    }
}
