<?php
declare(strict_types=1);

namespace Tto\Loyalty;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Db;
use Tto\Message\Messages;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Referral\Referrals;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that changes points, stickers and the rewards of full cards, and that uses or returns rewards
 * (docs/modules/LOYALTY.md). It works out what an order should have given by now and saves only the
 * difference, so running it twice changes nothing. Rows are only added, and a balance changes in the same
 * save as its row. Every change of a card holds the lock on its points account.
 * Locks: the order, its items, its payment, the points account, then the invitation (Referrals::lock()), before the first plain read.
 */
final class LoyaltyService
{
    public const MAX_CORRECTION = 500;

    /** Customers see these on their Rewards page. */
    public const REASONS = ['missing' => 'Points missing from an order', 'apology' => 'Sorry for a problem', 'mistake' => 'Points given by mistake', 'undo' => 'Undoing an earlier correction'];

    public const STICKER_REASONS = ['missing' => 'Stickers missing from an order', 'apology' => 'Sorry for a problem', 'mistake' => 'Stickers given by mistake', 'undo' => 'Undoing an earlier correction'];

    /** What an order itself gave and lost. */
    private const FROM_ORDER = "('collected', 'taken_back')";

    /** What inviting a friend gave and lost. */
    public const FROM_INVITATION = "('invitation', 'invitation_taken_back')";

    /**
     * Locks what an order's points depend on. Call it right after locking the order. Orders that can
     * never collect need no more locks.
     */
    public static function lockFor(\PDO $pdo, int $orderId): void
    {
        $s = $pdo->prepare('SELECT customer_id, created_at FROM orders WHERE id = ? AND loyalty_rules_id IS NOT NULL FOR UPDATE');
        $s->execute([$orderId]);
        $o = $s->fetch();
        $customerId = (int) ($o['customer_id'] ?? 0);
        if ($customerId === 0) {
            return;
        }
        foreach (['SELECT id FROM order_items WHERE order_id = ? ORDER BY id FOR UPDATE', 'SELECT id FROM payments WHERE live_order_id = ? FOR UPDATE'] as $sql) {
            $s = $pdo->prepare($sql);
            $s->execute([$orderId]);
            $s->fetchAll();
        }
        Referrals::lock($pdo, self::lockAccount($pdo, $customerId), $orderId, substr((string) $o['created_at'], 0, 10));
    }

    /**
     * Makes the points account of a customer who has none yet, before the transaction of their order. Inside it, looking for
     * the missing row locks the place where every new account comes, so new customers ordering at the same moment got stuck.
     */
    public static function makeAccount(int $customerId): void
    {
        $s = Db::pdo()->prepare('SELECT 1 FROM loyalty_accounts WHERE customer_id = ?');
        $s->execute([$customerId]);
        if ($s->fetchColumn() === false) { // IGNORE: made meanwhile, or the customer is gone, which lockAccount() reports
            Db::pdo()->prepare('INSERT IGNORE INTO loyalty_accounts (customer_id) VALUES (?)')->execute([$customerId]);
        }
    }

    /**
     * The customer's points account, locked, and made when it's the first time. Not with INSERT ... SELECT: that holds the
     * table's next number, and two new accounts at the same moment then ended in error 1467, which isn't tried again. Like
     * this it is an ordinary deadlock (1213), which is.
     * @return array<string,mixed>|null null when the customer account is gone
     */
    public static function lockAccount(\PDO $pdo, int $customerId): ?array
    {
        $s = $pdo->prepare('SELECT * FROM loyalty_accounts WHERE customer_id = ? FOR UPDATE');
        $s->execute([$customerId]);
        $a = $s->fetch();
        if (!$a) {
            $there = $pdo->prepare('SELECT id FROM customers WHERE id = ? LOCK IN SHARE MODE');
            $there->execute([$customerId]);
            if ($there->fetchColumn() === false) {
                return null;
            }
            $pdo->prepare('INSERT INTO loyalty_accounts (customer_id) VALUES (?)')->execute([$customerId]);
            $s->execute([$customerId]);
            $a = $s->fetch();
        }
        return $a ?: null;
    }

    /**
     * Gives or takes back what is missing for this order. Call it in the transaction that changed the
     * order or its payment, after lockFor() or right after making the order.
     * @param ?string $cause what takes points back: "refund:ID" or "void:ID". Points are given for the payment.
     */
    public static function settle(\PDO $pdo, int $orderId, Actor $by, ?string $cause = null): void
    {
        $orders = self::read([$orderId]);
        $o = self::points($orders)[$orderId] ?? null;
        if ($o === null) {
            return;
        }
        // Less than it gave, without a cause, is reported by Reconciliation and never corrected here.
        $differs = static fn (array $x): bool => $x['should'] > $x['given'] || $x['should'] < $x['given'] && $cause !== null;
        $stickers = array_filter(self::stickers($orders)[$orderId] ?? [], $differs);
        $a = self::lockAccount($pdo, $o['customer_id']);
        if ($a === null) {
            return;
        }
        $row = static fn (int $n): array => $n > 0 ? ['collected', $n, 'payment:' . $o['payment_id']] : ['taken_back', $n, (string) $cause];
        if ($differs($o)) {
            self::write($pdo, $a, ...[...$row($o['should'] - $o['given']), $by, $orderId]);
        }
        foreach ($stickers as $s) {
            self::writeStickers($pdo, $s['enrollment_id'], ...[...$row($s['should'] - $s['given']), $by, $orderId]);
        }
        if ((int) $a['invited'] === 1) {
            Referrals::settle($pdo, $orders[$orderId], $by, $cause);
        }
    }

    /**
     * Points for an invitation, given or taken back. Only Referrals calls it, in the transaction of the friend's order.
     * @param int $points below zero to take back @param ?int $orderId only for the friend: the other customer never sees the order
     */
    public static function forInvitation(\PDO $pdo, int $accountId, int $points, string $sourceKey, Actor $by, ?int $orderId = null): void
    {
        $s = $pdo->prepare('SELECT * FROM loyalty_accounts WHERE id = ? FOR UPDATE');
        $s->execute([$accountId]);
        $a = $s->fetch();
        if (!$pdo->inTransaction() || $a['customer_id'] === null) {
            throw new \LogicException('Points for an invitation are saved with its order, on an open account.');
        }
        self::write($pdo, $a, $points > 0 ? 'invitation' : 'invitation_taken_back', $points, $sourceKey, $by, $orderId);
    }

    /**
     * What an order gave, should have given by now, and gives once it's paid and picked up.
     * @return array{customer_id:int, payment_id:?int, given:int, should:int, coming:int}|null null when it can't collect: a guest, a deleted account, or placed before this phase
     */
    public static function order(int $orderId): ?array
    {
        return self::points(self::read([$orderId]))[$orderId] ?? null;
    }

    /**
     * The same for stickers: one for each campaign the order counts for.
     * @return list<array{enrollment_id:int, campaign:string, given:int, should:int, coming:int}>
     */
    public static function stickersFrom(int $orderId): array
    {
        return self::stickers(self::read([$orderId]))[$orderId] ?? [];
    }

    /**
     * What the customer got for an order and what refunds took back, for their messages.
     * @return array{points:int, stickers:int, points_taken:int, stickers_taken:int}
     */
    public static function gave(int $orderId): array
    {
        $out = [];
        foreach (['points' => 'loyalty_transactions', 'stickers' => 'sticker_transactions'] as $what => $table) {
            $s = Db::pdo()->prepare("SELECT COALESCE(SUM($what), 0) AS now, COALESCE(-SUM(IF(source_key LIKE 'refund:%', $what, 0)), 0) AS taken FROM $table WHERE order_id = ? AND kind IN " . self::FROM_ORDER);
            $s->execute([$orderId]);
            $n = $s->fetch();
            $out += [$what => max(0, (int) $n['now']), $what . '_taken' => (int) $n['taken']];
        }
        return $out;
    }

    /**
     * order() and stickersFrom() of many orders at once, for the matching check. Orders that can't collect are left out.
     * @param list<int> $orderIds @return array<int, array{points: ?array<string,mixed>, stickers: list<array<string,mixed>>}> by order id
     */
    public static function given(array $orderIds): array
    {
        $orders = self::read($orderIds);
        $points = self::points($orders);
        $stickers = self::stickers($orders);
        return array_map(static fn (array $o): array => ['points' => $points[(int) $o['id']] ?? null, 'stickers' => $stickers[(int) $o['id']] ?? []], $orders);
    }

    /** @param array<int,array<string,mixed>> $orders from read() @return array<int,array<string,mixed>> by order id */
    private static function points(array $orders): array
    {
        $out = $rules = [];
        foreach ($orders as $id => $o) {
            $version = (int) $o['loyalty_rules_id'];
            $rules[$version] ??= Rules::find($version) ?? false;
            if ($rules[$version] === false) {
                continue;
            }
            $r = $rules[$version];
            $off = $o['reward'] === null ? 0 : min((int) $o['discount'], (int) array_sum(array_column($o['items'], 'line_total')));
            $points = Rules::points($r, self::collecting($r, $o['items']), $o['paid'] ? (int) $o['refunded_freely'] : 0, $o['kept'], self::offCollecting($r, $o['items'], $off, $o['reward']['order_item_id'] ?? null));
            $out[$id] = ['customer_id' => (int) $o['customer_id'], 'payment_id' => $o['payment_id'] === null ? null : (int) $o['payment_id'], 'given' => (int) $o['given']] + self::byNow($o, $points);
        }
        return $out;
    }

    /** @param array<int,array<string,mixed>> $orders from read() @return array<int,list<array<string,mixed>>> by order id */
    private static function stickers(array $orders): array
    {
        $orders = array_filter($orders, static fn (array $o): bool => $o['campaign_ids'] !== '');
        if ($orders === []) {
            return [];
        }
        $s = Db::pdo()->prepare('SELECT o.id AS order_id, e.id, e.campaign_id, (SELECT COALESCE(SUM(t.stickers), 0) FROM sticker_transactions t WHERE t.enrollment_id = e.id AND t.order_id = o.id AND t.kind IN ' . self::FROM_ORDER . ') AS given
            FROM orders o JOIN loyalty_accounts a ON a.customer_id = o.customer_id JOIN campaign_enrollments e ON e.account_id = a.id
            WHERE o.id IN (' . self::marks($orders) . ') AND FIND_IN_SET(e.campaign_id, o.campaign_ids) ORDER BY o.id, e.id');
        $s->execute(array_keys($orders));
        $out = $campaigns = [];
        foreach ($s->fetchAll() as $e) {
            $o = $orders[(int) $e['order_id']];
            $c = $campaigns[(int) $e['campaign_id']] ??= Campaigns::find((int) $e['campaign_id']);
            $out[(int) $e['order_id']][] = ['enrollment_id' => (int) $e['id'], 'campaign' => (string) $c['name'], 'given' => (int) $e['given']] + self::byNow($o, Campaigns::stickers($c, $o['items'], $o['kept'], $o['reward']['order_item_id'] ?? null));
        }
        return $out;
    }

    /** @param array<string,mixed> $o from read() @param int $worth what the order is worth now @return array{should:int, coming:int} */
    private static function byNow(array $o, int $worth): array
    {
        return [
            'should' => $o['paid'] && $o['status'] === 'picked_up' ? $worth : 0,
            'coming' => $o['status'] === 'cancelled' || $o['payment_status'] === 'refunded' ? 0 : $worth,
        ];
    }

    /**
     * The orders that can collect, each with 'items' still on it, 'reward' while it's used, whether it is 'paid', and
     * 'kept', the centavos the café keeps, or would.
     * @param list<int> $orderIds @return array<int,array<string,mixed>> by order id
     */
    private static function read(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $s = Db::pdo()->prepare(
            'SELECT o.id, o.customer_id, o.status, o.payment_status, o.created_at, o.total, o.discount, o.loyalty_rules_id, o.campaign_ids, p.id AS payment_id, p.amount_centavos,
                (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id) AS refunded,
                (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id AND r.order_item_id IS NULL) AS refunded_freely,
                (SELECT COALESCE(SUM(t.points), 0) FROM loyalty_transactions t WHERE t.order_id = o.id AND t.kind IN ' . self::FROM_ORDER . ') AS given
             FROM orders o LEFT JOIN payments p ON p.live_order_id = o.id
             WHERE o.id IN (' . self::marks($orderIds) . ') AND o.customer_id IS NOT NULL AND o.loyalty_rules_id IS NOT NULL'
        );
        $s->execute($orderIds);
        $orders = array_column($s->fetchAll(), null, 'id');
        if ($orders === []) {
            return [];
        }
        $of = static function (string $sql, array $ids): array {
            $s = Db::pdo()->prepare($sql . ' WHERE order_id IN (' . self::marks($ids) . ')');
            $s->execute($ids);
            return $s->fetchAll();
        };
        $items = [];
        foreach ($of("SELECT order_id, id AS `key`, category_id, quantity, line_total, prep_status FROM order_items", array_keys($orders)) as $i) {
            if ($i['prep_status'] !== 'cancelled') {
                $items[(int) $i['order_id']][] = $i;
            }
        }
        $discounted = array_keys(array_filter($orders, static fn (array $o): bool => (int) $o['discount'] > 0));
        $used = $discounted === [] ? [] : array_column($of('SELECT * FROM reward_redemptions', $discounted), null, 'order_id'); // at most one for each order
        foreach ($orders as $id => &$o) {
            $paid = in_array($o['payment_status'], PaymentService::HOLDS_MONEY, true) && $o['payment_id'] !== null;
            $o += ['items' => $items[$id] ?? [], 'reward' => ($used[$id]['status'] ?? '') === 'used' ? $used[$id] : null, 'paid' => $paid,
                'kept' => $paid ? (int) $o['amount_centavos'] - (int) $o['refunded'] : (int) $o['total'] * 100];
        }
        unset($o);
        return $orders;
    }

    /** "?, ?, ?" for a query. @param array<mixed> $values */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /** What a cart would give under today's rules. @param array{lines: list<array<string,mixed>>, total:int} $cart from Cart::price() */
    public static function forCart(array $cart): int
    {
        $rules = Rules::current();
        $lines = array_filter($cart['lines'], static fn (array $l): bool => $l['problem'] === null);
        return Rules::points($rules, self::collecting($rules, $lines), 0, $cart['total'] * 100, self::offCollecting($rules, $lines, $cart['discount'], $cart['reward']['key'] ?? null));
    }

    /** The stickers a cart would give now. @param array<string,mixed> $cart from Cart::price() @return list<array{campaign:string, coming:int}> */
    public static function stickersForCart(array $cart, int $customerId): array
    {
        $s = Db::pdo()->prepare('SELECT id FROM loyalty_accounts WHERE customer_id = ?');
        $s->execute([$customerId]);
        $lines = array_filter($cart['lines'], static fn (array $l): bool => $l['problem'] === null);
        return array_map(static fn (array $c): array => ['campaign' => (string) $c['name'], 'coming' => Campaigns::stickers($c, $lines, $cart['total'] * 100, $cart['reward']['key'] ?? null)], Campaigns::collecting((int) $s->fetchColumn()));
    }

    /**
     * Centavos a reward took off the items that collect. A free item counts only when its own group collects;
     * money off belongs to no item, so all of it counts.
     * @param array<string,mixed> $rules @param array<array<string,mixed>> $lines @param int|string|null $free the "key" of the free item
     */
    private static function offCollecting(array $rules, array $lines, int $discount, int|string|null $free): int
    {
        foreach ($lines as $l) {
            if ($free !== null && (string) $l['key'] === (string) $free && !in_array((int) $l['category_id'], $rules['category_ids'], true)) {
                return 0;
            }
        }
        return $discount * 100;
    }

    /** The reward used on an order, or null. At most one. @return array<string,mixed>|null */
    public static function rewardOn(int $orderId): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM reward_redemptions WHERE order_id = ?');
        $s->execute([$orderId]);
        return $s->fetch() ?: null;
    }

    /** Points this account can use now. @param array<string,mixed> $a from lockAccount() */
    public static function usable(array $a): int
    {
        return self::isExpired($a) ? 0 : max(0, (int) $a['balance']);
    }

    /**
     * Uses a reward on an order that was just made, in the same transaction, and takes its points or its full
     * card. The customer's code ends with it.
     * @param array<string,mixed> $a from lockAccount(), with enough points @param array<string,mixed> $r 'reward' from Rewards::apply(), without a problem
     * @param ?int $itemId the order item a free item reward pays for
     */
    public static function useReward(\PDO $pdo, array $a, int $orderId, array $r, ?int $itemId, Actor $by): void
    {
        if (!$pdo->inTransaction() || $r['problem'] !== null || self::usable($a) < $r['points']) {
            throw new \LogicException('A reward is checked first and used with its order.');
        }
        $pdo->prepare('INSERT INTO reward_redemptions (branch_id, order_id, account_id, reward_id, sticker_reward_id, order_item_id, name, kind, points, amount, discount, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([Branch::currentId(), $orderId, $a['id'], $r['id'], $r['card'], $itemId, $r['name'], $r['kind'], $r['points'], $r['amount'], $r['discount'], PaymentService::now()]);
        $id = (int) $pdo->lastInsertId();
        if ($r['card'] === null) {
            self::write($pdo, $a, 'used', -$r['points'], "used:$id", $by, $orderId);
        } elseif (!self::setCard($pdo, $r['card'], 'ready', 'used')) {
            throw new \LogicException('Only a full card gives its reward.');
        }
        $pdo->prepare('DELETE FROM reward_codes WHERE account_id = ?')->execute([$a['id']]);
        Audit::recordAs($by->type, $by->id, 'reward.used', 'order', $orderId, ['reward' => $r['name'], 'points' => $r['points'], 'card' => $r['card'], 'pesos' => $r['discount'], 'source' => $by->source]);
    }

    /**
     * Ends the reward on an order that is cancelled, refunded in full, or lost its free item, and gives the
     * points or the full card back. When the customer account was deleted, nothing is left to give them to. Asking again changes
     * nothing. Call it while the order is locked, after lockFor().
     * @param ?int $paymentId the payment that stands, when the free item is taken off a paid order
     * @return bool whether the customer got something back
     */
    public static function returnReward(\PDO $pdo, int $orderId, Actor $by, ?int $paymentId = null): bool
    {
        $used = self::rewardOn($orderId);
        if ($used === null || $used['status'] !== 'used') {
            return false;
        }
        $s = $pdo->prepare('SELECT * FROM loyalty_accounts WHERE id = ? FOR UPDATE');
        $s->execute([$used['account_id']]);
        $a = $s->fetch();
        $open = $a['closed_at'] === null;
        $pdo->prepare('UPDATE reward_redemptions SET status = ?, returned_at = ?, returned_payment_id = ? WHERE id = ?')->execute([$open ? 'returned' : 'lost', PaymentService::now(), $paymentId, $used['id']]);
        if ($used['sticker_reward_id'] !== null) {
            $card = (int) $used['sticker_reward_id'];
            self::setCard($pdo, $card, 'used', $open ? 'ready' : 'closed');
            self::fillCards($pdo, (int) $pdo->query("SELECT enrollment_id FROM sticker_rewards WHERE id = $card")->fetchColumn()); // it may have lost a sticker since
        } elseif ($open) {
            self::write($pdo, $a, 'returned', (int) $used['points'], 'returned:' . $used['id'], $by, $orderId);
        }
        Audit::recordAs($by->type, $by->id, 'reward.returned', 'order', $orderId, ['reward' => $used['name'], 'points' => $open ? (int) $used['points'] : 0, 'card' => $used['sticker_reward_id'], 'source' => $by->source]);
        return $open;
    }

    /** Centavos of the lines in collecting groups. @param array<string,mixed> $rules @param array<array<string,mixed>> $lines */
    private static function collecting(array $rules, array $lines): int
    {
        return 100 * (int) array_sum(array_map(static fn (array $l): int => in_array((int) $l['category_id'], $rules['category_ids'], true) ? (int) $l['line_total'] : 0, $lines));
    }

    /**
     * A manager adds or removes points. It can't take the balance below zero.
     * @param int $points below zero to remove @param string $key one per form, so sending it twice counts once
     * @return array{ok: bool, message: string}
     */
    public static function correct(int $customerId, int $points, string $reason, string $key, int $userId): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        if ($points === 0 || abs($points) > self::MAX_CORRECTION) {
            return $no('Enter 1 to ' . self::MAX_CORRECTION . ' points.');
        }
        if (!isset(self::REASONS[$reason])) {
            return $no('Choose a reason.');
        }
        if (!preg_match('/^[0-9a-f]{32}$/', $key)) {
            return $no('Please try again. Nothing was saved.');
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($customerId, $points, $reason, $key, $userId, $no): array {
            $a = self::lockAccount($pdo, $customerId);
            if ($a === null) {
                return $no('That account was deleted. Nothing was saved.');
            }
            Messages::lockCustomer($pdo, $customerId);
            $same = $pdo->prepare('SELECT 1 FROM loyalty_transactions WHERE source_key = ?');
            $same->execute(["correction:$key"]);
            if ($same->fetchColumn()) {
                return ['ok' => true, 'message' => 'The correction is saved.']; // the same form sent twice
            }
            self::expire($pdo, $a);
            if ($points < 0 && $a['balance'] + $points < 0) {
                return $no($a['balance'] > 0 ? 'The balance is ' . self::text((int) $a['balance']) . ", so you can't remove more than that." : 'There are no points to remove.');
            }
            self::write($pdo, $a, 'corrected', $points, "correction:$key", new Actor('team', $userId, 'owner_area'), null, $reason);
            Messages::corrected($pdo, $customerId, 'points_corrected', $key, ['points' => $points, 'reason' => $reason]);
            Audit::recordAs('team', $userId, 'loyalty.corrected', 'loyalty_account', (int) $a['id'], ['points' => $points, 'reason' => $reason, 'balance' => $a['balance']]);
            return ['ok' => true, 'message' => self::text(abs($points)) . ($points > 0 ? ' added.' : ' removed.') . ' The balance is now ' . self::text((int) $a['balance']) . '.'];
        }));
    }

    /** The customer joins a campaign: orders placed from now on count. Joining again changes nothing. @return array{ok: bool, message: string} */
    public static function join(int $customerId, int $campaignId): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        $seen = Campaigns::find($campaignId);
        if ($seen === null) {
            return $no("This campaign isn't open any more.");
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($customerId, $campaignId, $seen, $no): array {
            Rewards::lock($pdo, $seen['reward_id']);
            Campaigns::lock($pdo, $campaignId);
            $a = self::lockAccount($pdo, $customerId);
            $c = Campaigns::find($campaignId);
            $s = $pdo->prepare('SELECT 1 FROM campaign_enrollments WHERE campaign_id = ? AND account_id = ?');
            $s->execute([$campaignId, $a['id'] ?? 0]);
            if ($s->fetchColumn()) {
                return ['ok' => true, 'message' => "You've joined {$c['name']}."];
            }
            if ($a === null || !in_array($c['state'], ['running', 'coming'], true)) {
                return $no("This campaign isn't open any more.");
            }
            if ($c['reward_id'] !== $seen['reward_id']) {
                return $no('This campaign was just changed. Check it, then join again.');
            }
            $pdo->prepare('INSERT INTO campaign_enrollments (campaign_id, account_id, joined_at) VALUES (?, ?, ?)')->execute([$campaignId, $a['id'], PaymentService::now()]);
            return ['ok' => true, 'message' => "You've joined {$c['name']}. " . ($c['state'] === 'coming' ? 'Orders placed from ' . Campaigns::day($c['first_day']) . ' count.' : 'Your next order counts.')];
        }));
    }

    /**
     * A manager adds or removes stickers, at most one card of them. It can't take the stickers below zero.
     * @param int $stickers below zero to remove @param string $key one per form, so sending it twice counts once
     * @return array{ok: bool, message: string}
     */
    public static function correctStickers(int $customerId, int $enrollmentId, int $stickers, string $reason, string $key, int $userId): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        if (!isset(self::STICKER_REASONS[$reason])) {
            return $no('Choose a reason.');
        }
        if (!preg_match('/^[0-9a-f]{32}$/', $key)) {
            return $no('Please try again. Nothing was saved.');
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($customerId, $enrollmentId, $stickers, $reason, $key, $userId, $no): array {
            if (self::lockAccount($pdo, $customerId) === null) {
                return $no('That account was deleted. Nothing was saved.');
            }
            Messages::lockCustomer($pdo, $customerId);
            $c = array_column(Campaigns::cards($customerId, true), null, 'enrollment_id')[$enrollmentId] ?? null;
            if ($c === null) {
                return $no('Choose the campaign.');
            }
            if ($stickers === 0 || abs($stickers) > $c['needed']) {
                return $no("Enter 1 to {$c['needed']} stickers.");
            }
            $same = $pdo->prepare('SELECT 1 FROM sticker_transactions WHERE enrollment_id = ? AND source_key = ?');
            $same->execute([$enrollmentId, "correction:$key"]);
            if ($same->fetchColumn()) {
                return ['ok' => true, 'message' => 'The correction is saved.']; // the same form sent twice
            }
            $now = $c['stickers'] + $stickers;
            if ($stickers < 0 && $now < 0) {
                return $no($c['stickers'] > 0 ? 'There are ' . self::stickerText($c['stickers']) . ", so you can't remove more than that." : 'There are no stickers to remove.');
            }
            self::writeStickers($pdo, $enrollmentId, 'corrected', $stickers, "correction:$key", new Actor('team', $userId, 'owner_area'), null, $reason);
            Messages::corrected($pdo, $customerId, 'stickers_corrected', $key, ['campaign' => $c['id'], 'stickers' => $stickers, 'reason' => $reason]);
            Audit::recordAs('team', $userId, 'stickers.corrected', 'campaign_enrollment', $enrollmentId, ['campaign' => $c['name'], 'stickers' => $stickers, 'reason' => $reason, 'total' => $now]);
            return ['ok' => true, 'message' => self::stickerText(abs($stickers)) . ($stickers > 0 ? ' added.' : ' removed.') . ' That makes ' . self::stickerText($now) . ' in all for ' . $c['name'] . '.'];
        }));
    }

    /**
     * Ends the points account of a customer who is being deleted, in the same transaction, with their reward
     * code, invitation link, sticker cards and unused card rewards. The rows stay, without a name, and can't be reached from a new account. Rewards on open orders
     * stay on them.
     * @return ?int the closed account, or null when the customer is already gone
     */
    public static function close(\PDO $pdo, int $customerId, Actor $by): ?int
    {
        $a = self::lockAccount($pdo, $customerId);
        if ($a === null) {
            return null;
        }
        $pdo->prepare('DELETE FROM reward_codes WHERE account_id = ?')->execute([$a['id']]);
        $pdo->prepare('DELETE FROM referral_codes WHERE account_id = ?')->execute([$a['id']]); // the customer's link stops
        $s = $pdo->prepare('SELECT id, stickers FROM campaign_enrollments WHERE account_id = ? ORDER BY id');
        $s->execute([$a['id']]);
        foreach ($s->fetchAll() as $e) {
            $pdo->prepare("UPDATE sticker_rewards SET status = 'closed', changed_at = ? WHERE enrollment_id = ? AND status IN ('ready', 'withdrawn')")->execute([PaymentService::now(), $e['id']]);
            if ((int) $e['stickers'] !== 0) {
                self::writeStickers($pdo, (int) $e['id'], 'closed', -(int) $e['stickers'], 'closed', $by);
            }
        }
        self::expire($pdo, $a);
        if ($a['balance'] !== 0) {
            self::write($pdo, $a, 'closed', -$a['balance'], 'closed:' . $a['id'], $by);
        }
        $pdo->prepare('UPDATE loyalty_accounts SET customer_id = NULL, closed_at = ? WHERE id = ?')->execute([PaymentService::now(), $a['id']]);
        return (int) $a['id'];
    }

    /**
     * The balance and the last day it can be used. An expired balance is written off first.
     * @return array{id:?int, balance:int, last_day:?string}
     */
    public static function balance(int $customerId): array
    {
        $s = Db::pdo()->prepare('SELECT * FROM loyalty_accounts WHERE customer_id = ?');
        $s->execute([$customerId]);
        $a = $s->fetch();
        if ($a && self::isExpired($a)) {
            self::expireNow($customerId);
            $s->execute([$customerId]);
            $a = $s->fetch();
        }
        return $a ? ['id' => (int) $a['id'], 'balance' => (int) $a['balance'], 'last_day' => self::lastDay($a)] : ['id' => null, 'balance' => 0, 'last_day' => null];
    }

    public const PAGE = 50;

    /** The account's rows, newest first. One more than a page when there are older ones. @return list<array<string,mixed>> */
    public static function rows(int $accountId, int $page = 1): array
    {
        $s = Db::pdo()->prepare('SELECT t.*, o.order_number, o.public_token, u.name AS actor_name, d.name AS reward_name FROM loyalty_transactions t LEFT JOIN orders o ON o.id = t.order_id LEFT JOIN reward_redemptions d ON d.order_id = t.order_id AND t.kind IN (\'used\', \'returned\') LEFT JOIN users u ON u.id = t.actor_id AND t.actor_type = \'team\'
            WHERE t.account_id = ? ORDER BY t.id DESC LIMIT ' . (self::PAGE + 1) . ' OFFSET ' . max(0, $page - 1) * self::PAGE);
        $s->execute([$accountId]);
        return $s->fetchAll();
    }

    /** The same for stickers, with the 'campaign'. @return list<array<string,mixed>> 'points' is the number of stickers */
    public static function stickerRows(int $accountId, int $page = 1): array
    {
        $s = Db::pdo()->prepare('SELECT t.kind, t.stickers AS points, t.reason, t.created_at, c.name AS campaign, o.order_number, o.public_token, u.name AS actor_name FROM sticker_transactions t JOIN campaign_enrollments e ON e.id = t.enrollment_id JOIN sticker_campaigns c ON c.id = e.campaign_id
            LEFT JOIN orders o ON o.id = t.order_id LEFT JOIN users u ON u.id = t.actor_id AND t.actor_type = \'team\' WHERE e.account_id = ? ORDER BY t.id DESC LIMIT ' . (self::PAGE + 1) . ' OFFSET ' . max(0, $page - 1) * self::PAGE);
        $s->execute([$accountId]);
        return $s->fetchAll();
    }

    /** A row in plain words. @param array<string,mixed> $t from rows() or stickerRows() */
    public static function label(array $t): string
    {
        return match ($t['kind']) {
            'collected' => 'Collected',
            'used' => 'Used for ' . ($t['reward_name'] ?? 'a reward'),
            'returned' => 'Returned: ' . ($t['reward_name'] ?? 'a reward'),
            'taken_back' => 'Taken back, because money was returned',
            'corrected' => ((int) $t['points'] > 0 ? 'Added' : 'Removed') . ' by the café: ' . mb_strtolower((isset($t['campaign']) ? self::STICKER_REASONS : self::REASONS)[$t['reason']] ?? 'correction'),
            'expired' => 'Expired',
            'closed' => 'Account closed',
            'invitation' => str_starts_with((string) $t['source_key'], 'inviter:') ? 'For inviting a friend' : 'For accepting an invitation',
            'invitation_taken_back' => 'Invitation points taken back, because the order doesn\'t count any more',
        };
    }

    /** "1 point", "12 points" */
    public static function text(int $points): string
    {
        return number_format($points) . (abs($points) === 1 ? ' point' : ' points');
    }

    /** "1 sticker", "8 stickers" */
    public static function stickerText(int $stickers): string
    {
        return $stickers . (abs($stickers) === 1 ? ' sticker' : ' stickers');
    }

    /** Writes off balances past their last day. Runs when a team member signs in (no cron on the hosting plan). @return int accounts */
    public static function expireDue(int $max = 200): int
    {
        $due = array_slice(self::due(), 0, $max);
        foreach ($due as $a) {
            self::expireNow((int) $a['customer_id']);
        }
        return count($due);
    }

    /**
     * Customers who chose reminder emails and whose points have their last day in this time. Each one is checked again before the email is sent.
     * @return list<array{customer_id:int, event_key:string, last_day:string}>
     */
    public static function endingSoon(string $from, string $until): array
    {
        $versions = Rules::versions();
        $out = [];
        foreach (Db::pdo()->query('SELECT a.* FROM loyalty_accounts a JOIN customers c ON c.id = a.customer_id WHERE c.reminder_emails = 1 AND a.balance > 0')->fetchAll() as $a) {
            $day = self::lastDay($a, $versions);
            if ($day !== null && $day >= $from && $day <= $until) {
                $out[] = ['customer_id' => (int) $a['customer_id'], 'event_key' => "points_ending:$day", 'last_day' => $day];
            }
        }
        return $out;
    }

    /** The open accounts whose balance is past its last day, but not written off yet. @return list<array<string,mixed>> */
    private static function due(): array
    {
        $s = Db::pdo()->prepare('SELECT * FROM loyalty_accounts WHERE balance > 0 AND customer_id IS NOT NULL AND last_activity_at < ? - INTERVAL ' . Rules::MIN_EXPIRY_MONTHS . ' MONTH');
        $s->execute([PaymentService::now()]);
        $versions = Rules::versions();
        return array_values(array_filter($s->fetchAll(), static fn (array $a): bool => self::isExpired($a, $versions)));
    }

    /**
     * The points customers can use now, for the reports. It only reads: points past their last day are left out,
     * also when they aren't written off yet.
     * @return array{points:int, accounts:int, owed:int, owing:int} owed: points below zero, on "owing" accounts
     */
    public static function held(): array
    {
        $t = array_map('intval', Db::pdo()->query('SELECT COALESCE(SUM(GREATEST(balance, 0)), 0) AS points, COUNT(IF(balance > 0, 1, NULL)) AS accounts, COALESCE(-SUM(LEAST(balance, 0)), 0) AS owed, COUNT(IF(balance < 0, 1, NULL)) AS owing
            FROM loyalty_accounts WHERE customer_id IS NOT NULL')->fetch());
        $due = self::due();
        return ['points' => $t['points'] - (int) array_sum(array_column($due, 'balance')), 'accounts' => $t['accounts'] - count($due)] + $t;
    }

    /** Balances that differ from their rows. It only reports. @return list<array{id:int, balance:int, rows:int}> */
    public static function mismatches(): array
    {
        return array_map(static fn (array $r): array => array_map('intval', $r), Db::pdo()->query(
            'SELECT a.id, a.balance, COALESCE(SUM(t.points), 0) AS `rows` FROM loyalty_accounts a LEFT JOIN loyalty_transactions t ON t.account_id = a.id GROUP BY a.id, a.balance HAVING a.balance <> `rows` ORDER BY a.id'
        )->fetchAll());
    }

    /** Sticker cards that don't match their rows, their number of stickers or the orders they were used on. It only reports. @return list<string> */
    public static function cardMismatches(): array
    {
        $out = [];
        $all = Db::pdo()->query("SELECT e.id, e.stickers, c.needed, c.most_cards, (SELECT COALESCE(SUM(t.stickers), 0) FROM sticker_transactions t WHERE t.enrollment_id = e.id) AS `rows`,
                (SELECT COUNT(*) FROM sticker_rewards w WHERE w.enrollment_id = e.id AND w.status = 'ready') AS ready, (SELECT COUNT(*) FROM sticker_rewards w WHERE w.enrollment_id = e.id AND w.status = 'used') AS used,
                (SELECT COUNT(*) FROM reward_redemptions d JOIN sticker_rewards w ON w.id = d.live_sticker_reward_id WHERE w.enrollment_id = e.id) AS on_orders
            FROM campaign_enrollments e JOIN sticker_campaigns c ON c.id = e.campaign_id ORDER BY e.id");
        foreach ($all as $e) {
            [$id, $stickers, $needed, $most, $rows, $ready, $used, $onOrders] = array_map('intval', array_values($e));
            $should = self::readyCards($stickers, $needed, $most, $used);
            $stickers === $rows || $out[] = "Sticker card $id: it has " . self::stickerText($stickers) . ", but its rows add up to $rows.";
            $ready === $should || $out[] = "Sticker card $id: rewards to use are $ready, but should be $should.";
            $used === $onOrders || $out[] = "Sticker card $id: rewards marked as used are $used, but on orders there are $onOrders.";
        }
        return $out;
    }

    /** How many full cards still have their reward to use. */
    private static function readyCards(int $stickers, int $needed, int $most, int $used): int
    {
        return max(0, min($most, intdiv(max(0, $stickers), $needed)) - $used);
    }

    /** Adds one row and changes the stickers and cards with it. Call it while the points account is locked. */
    private static function writeStickers(\PDO $pdo, int $enrollmentId, string $kind, int $stickers, string $sourceKey, Actor $by, ?int $orderId = null, ?string $reason = null): void
    {
        $pdo->prepare('INSERT INTO sticker_transactions (enrollment_id, branch_id, order_id, kind, stickers, reason, source_key, actor_type, actor_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$enrollmentId, Branch::currentId(), $orderId, $kind, $stickers, $reason, $sourceKey, $by->type, $by->type === 'team' ? $by->id : null, PaymentService::now()]);
        $pdo->prepare('UPDATE campaign_enrollments SET stickers = stickers + ? WHERE id = ?')->execute([$stickers, $enrollmentId]);
        self::fillCards($pdo, $enrollmentId);
    }

    /**
     * Gives each full card its reward once, and withdraws an unused one when stickers are missing. A used
     * reward stays used, so missing stickers come off the next card.
     */
    private static function fillCards(\PDO $pdo, int $enrollmentId): void
    {
        $e = $pdo->query("SELECT e.stickers, c.needed, c.most_cards FROM campaign_enrollments e JOIN sticker_campaigns c ON c.id = e.campaign_id WHERE e.id = $enrollmentId")->fetch();
        $cards = $pdo->query("SELECT id, status FROM sticker_rewards WHERE enrollment_id = $enrollmentId ORDER BY card_number")->fetchAll();
        $with = static fn (string $status): array => array_values(array_map(static fn (array $c): int => (int) $c['id'], array_filter($cards, static fn (array $c): bool => $c['status'] === $status)));
        [$ready, $withdrawn] = [$with('ready'), $with('withdrawn')];
        $more = self::readyCards((int) $e['stickers'], (int) $e['needed'], (int) $e['most_cards'], count($with('used'))) - count($ready);
        for (; $more < 0; $more++) {
            self::setCard($pdo, (int) array_pop($ready), 'ready', 'withdrawn');
        }
        for ($next = count($cards) + 1; $more > 0; $more--) {
            if ($withdrawn !== []) {
                self::setCard($pdo, array_shift($withdrawn), 'withdrawn', 'ready');
                continue;
            }
            $pdo->prepare("INSERT INTO sticker_rewards (enrollment_id, card_number, status, created_at, changed_at) VALUES (?, ?, 'ready', ?, ?)")->execute([$enrollmentId, $next++, PaymentService::now(), PaymentService::now()]);
            Messages::card($pdo, (int) $pdo->lastInsertId(), 'ready');
        }
    }

    /** @return bool false when the card wasn't $from any more */
    private static function setCard(\PDO $pdo, int $id, string $from, string $to): bool
    {
        $u = $pdo->prepare('UPDATE sticker_rewards SET status = ?, changed_at = ? WHERE id = ? AND status = ?');
        $u->execute([$to, PaymentService::now(), $id, $from]);
        if ($u->rowCount() !== 1) {
            return false;
        }
        Messages::card($pdo, $id, $to);
        return true;
    }

    private static function expireNow(int $customerId): void
    {
        OrderService::retryOnce(static fn () => Db::tx(static function (\PDO $pdo) use ($customerId): void {
            $a = self::lockAccount($pdo, $customerId);
            if ($a !== null) {
                self::expire($pdo, $a);
            }
        }));
    }

    /** @param array<string,mixed> $a from lockAccount() */
    private static function expire(\PDO $pdo, array &$a): void
    {
        $a['balance'] = (int) $a['balance'];
        if (self::isExpired($a)) {
            self::write($pdo, $a, 'expired', -$a['balance'], 'expired:' . $a['id'] . ':' . self::lastDay($a), new Actor('system', null, 'system'));
        }
    }

    /** Whether points were written off after this last day. */
    public static function endedOn(int $accountId, string $day): bool
    {
        $s = Db::pdo()->prepare('SELECT 1 FROM loyalty_transactions WHERE source_key = ?');
        $s->execute(["expired:$accountId:$day"]);
        return (bool) $s->fetchColumn();
    }

    /** @param array<string,mixed> $a @param ?list<array<string,mixed>> $versions */
    private static function isExpired(array $a, ?array $versions = null): bool
    {
        $day = self::lastDay($a, $versions);
        return $day !== null && substr(PaymentService::now(), 0, 10) > $day;
    }

    /** @param array<string,mixed> $a @param ?list<array<string,mixed>> $versions */
    private static function lastDay(array $a, ?array $versions = null): ?string
    {
        return (int) $a['balance'] <= 0 || $a['last_activity_at'] === null ? null : Rules::lastDay((string) $a['last_activity_at'], $versions ?? Rules::versions());
    }

    /**
     * Adds one row and changes the balance with it. Collecting (also with an invitation) and using points restart the expiry time;
     * so does a correction that brings the balance above zero, because those points need a start.
     * @param array<string,mixed> $a from lockAccount(), kept up to date
     */
    private static function write(\PDO $pdo, array &$a, string $kind, int $points, string $sourceKey, Actor $by, ?int $orderId = null, ?string $reason = null): void
    {
        if ($kind !== 'expired') {
            self::expire($pdo, $a); // points past their last day go first
        }
        $now = PaymentService::now();
        $pdo->prepare('INSERT INTO loyalty_transactions (account_id, branch_id, order_id, kind, points, reason, source_key, actor_type, actor_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$a['id'], Branch::currentId(), $orderId, $kind, $points, $reason, $sourceKey, $by->type, $by->type === 'team' ? $by->id : null, $now]);
        $was = (int) $a['balance'];
        $a['balance'] = $was + $points;
        if (in_array($kind, ['collected', 'invitation', 'used'], true) || $was <= 0 && $a['balance'] > 0) {
            $a['last_activity_at'] = $now;
        }
        $pdo->prepare('UPDATE loyalty_accounts SET balance = ?, last_activity_at = ? WHERE id = ?')->execute([$a['balance'], $a['last_activity_at'], $a['id']]);
    }
}
