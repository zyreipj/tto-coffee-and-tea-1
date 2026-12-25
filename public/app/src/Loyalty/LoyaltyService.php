<?php
declare(strict_types=1);

namespace Tto\Loyalty;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Db;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that changes points and uses or returns rewards (docs/modules/LOYALTY.md). It works out what an order should have
 * given by now and saves only the difference, so running it twice changes nothing. Rows are only added,
 * and a balance changes in the same save as its row.
 * Locks: the order, its items, its payment, then the points account, before the first plain read.
 */
final class LoyaltyService
{
    public const MAX_CORRECTION = 500;

    /** Customers see these on their Rewards page. */
    public const REASONS = ['missing' => 'Points missing from an order', 'apology' => 'Sorry for a problem', 'mistake' => 'Points given by mistake', 'undo' => 'Undoing an earlier correction'];

    /** What an order itself gave and lost. */
    private const FROM_ORDER = "('collected', 'taken_back')";

    /**
     * Locks what an order's points depend on. Call it right after locking the order. Orders that can
     * never collect need no more locks.
     */
    public static function lockFor(\PDO $pdo, int $orderId): void
    {
        $s = $pdo->prepare('SELECT customer_id FROM orders WHERE id = ? AND loyalty_rules_id IS NOT NULL FOR UPDATE');
        $s->execute([$orderId]);
        $customerId = (int) $s->fetchColumn();
        if ($customerId === 0) {
            return;
        }
        foreach (['SELECT id FROM order_items WHERE order_id = ? ORDER BY id FOR UPDATE', 'SELECT id FROM payments WHERE live_order_id = ? FOR UPDATE'] as $sql) {
            $s = $pdo->prepare($sql);
            $s->execute([$orderId]);
            $s->fetchAll();
        }
        self::lockAccount($pdo, $customerId);
    }

    /** The customer's points account, locked, and made when it's the first time. @return array<string,mixed>|null null when the customer account is gone */
    public static function lockAccount(\PDO $pdo, int $customerId): ?array
    {
        $s = $pdo->prepare('SELECT * FROM loyalty_accounts WHERE customer_id = ? FOR UPDATE');
        $s->execute([$customerId]);
        $a = $s->fetch();
        if (!$a) {
            $pdo->prepare('INSERT INTO loyalty_accounts (customer_id) SELECT id FROM customers WHERE id = ? ON DUPLICATE KEY UPDATE loyalty_accounts.customer_id = loyalty_accounts.customer_id')->execute([$customerId]);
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
        $o = self::order($orderId);
        if ($o === null) {
            return;
        }
        $points = $o['should'] - $o['given'];
        if ($points === 0 || $points < 0 && $cause === null) {
            return; // a difference nobody caused is reported by Reconciliation, never corrected here
        }
        $a = self::lockAccount($pdo, $o['customer_id']);
        if ($a !== null) {
            self::write($pdo, $a, $points > 0 ? 'collected' : 'taken_back', $points, $points > 0 ? 'payment:' . $o['payment_id'] : (string) $cause, $by, $orderId);
        }
    }

    /**
     * What an order gave, should have given by now, and gives once it's paid and picked up.
     * @return array{customer_id:int, payment_id:?int, given:int, should:int, coming:int}|null null when it can't collect: a guest, a deleted account, or placed before this phase
     */
    public static function order(int $orderId): ?array
    {
        $s = Db::pdo()->prepare(
            'SELECT o.customer_id, o.status, o.payment_status, o.total, o.discount, o.loyalty_rules_id, p.id AS payment_id, p.amount_centavos,
                (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id) AS refunded,
                (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id AND r.order_item_id IS NULL) AS refunded_freely,
                (SELECT COALESCE(SUM(t.points), 0) FROM loyalty_transactions t WHERE t.order_id = o.id AND t.kind IN ' . self::FROM_ORDER . ') AS given
             FROM orders o LEFT JOIN payments p ON p.live_order_id = o.id
             WHERE o.id = ? AND o.customer_id IS NOT NULL AND o.loyalty_rules_id IS NOT NULL'
        );
        $s->execute([$orderId]);
        $o = $s->fetch();
        if (!$o || ($rules = Rules::find((int) $o['loyalty_rules_id'])) === null) {
            return null;
        }
        $items = Db::pdo()->prepare("SELECT id AS `key`, category_id, line_total FROM order_items WHERE order_id = ? AND NOT prep_status <=> 'cancelled'");
        $items->execute([$orderId]);
        $items = $items->fetchAll();
        $used = (int) $o['discount'] > 0 ? self::rewardOn($orderId) : null;
        $off = $used !== null && $used['status'] === 'used' ? min((int) $o['discount'], (int) array_sum(array_column($items, 'line_total'))) : 0;
        $paid = in_array($o['payment_status'], PaymentService::HOLDS_MONEY, true) && $o['payment_id'] !== null;
        $money = $paid ? (int) $o['amount_centavos'] - (int) $o['refunded'] : (int) $o['total'] * 100;
        $points = Rules::points($rules, self::collecting($rules, $items), $paid ? (int) $o['refunded_freely'] : 0, $money, self::offCollecting($rules, $items, $off, $used['order_item_id'] ?? null));
        return [
            'customer_id' => (int) $o['customer_id'],
            'payment_id' => $o['payment_id'] === null ? null : (int) $o['payment_id'],
            'given' => (int) $o['given'],
            'should' => $paid && $o['status'] === 'picked_up' ? $points : 0,
            'coming' => $o['status'] === 'cancelled' || $o['payment_status'] === 'refunded' ? 0 : $points,
        ];
    }

    /** What a cart would give under today's rules. @param array{lines: list<array<string,mixed>>, total:int} $cart from Cart::price() */
    public static function forCart(array $cart): int
    {
        $rules = Rules::current();
        $lines = array_filter($cart['lines'], static fn (array $l): bool => $l['problem'] === null);
        return Rules::points($rules, self::collecting($rules, $lines), 0, $cart['total'] * 100, self::offCollecting($rules, $lines, $cart['discount'], $cart['reward']['key'] ?? null));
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
     * Uses a reward on an order that was just made, in the same transaction, and takes its points. The
     * customer's code ends with it.
     * @param array<string,mixed> $a from lockAccount(), with enough points @param array<string,mixed> $r 'reward' from Rewards::apply(), without a problem
     * @param ?int $itemId the order item a free item reward pays for
     */
    public static function useReward(\PDO $pdo, array $a, int $orderId, array $r, ?int $itemId, Actor $by): void
    {
        if (!$pdo->inTransaction() || $r['problem'] !== null || self::usable($a) < $r['points']) {
            throw new \LogicException('A reward is checked first and used with its order.');
        }
        $pdo->prepare('INSERT INTO reward_redemptions (branch_id, order_id, account_id, reward_id, order_item_id, name, kind, points, amount, discount, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([Branch::currentId(), $orderId, $a['id'], $r['id'], $itemId, $r['name'], $r['kind'], $r['points'], $r['amount'], $r['discount'], PaymentService::now()]);
        $id = (int) $pdo->lastInsertId();
        self::write($pdo, $a, 'used', -$r['points'], "used:$id", $by, $orderId);
        $pdo->prepare('DELETE FROM reward_codes WHERE account_id = ?')->execute([$a['id']]);
        Audit::recordAs($by->type, $by->id, 'reward.used', 'order', $orderId, ['reward' => $r['name'], 'points' => $r['points'], 'pesos' => $r['discount'], 'source' => $by->source]);
    }

    /**
     * Ends the reward on an order that is cancelled, refunded in full, or lost its free item, and gives the
     * points back. When the customer account was deleted, nothing is left to give them to. Asking again changes
     * nothing. Call it while the order is locked, after lockFor().
     * @param ?int $paymentId the payment that stands, when the free item is taken off a paid order
     * @return bool whether the points went back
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
        if ($open) {
            self::write($pdo, $a, 'returned', (int) $used['points'], 'returned:' . $used['id'], $by, $orderId);
        }
        Audit::recordAs($by->type, $by->id, 'reward.returned', 'order', $orderId, ['reward' => $used['name'], 'points' => $open ? (int) $used['points'] : 0, 'source' => $by->source]);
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
            Audit::recordAs('team', $userId, 'loyalty.corrected', 'loyalty_account', (int) $a['id'], ['points' => $points, 'reason' => $reason, 'balance' => $a['balance']]);
            return ['ok' => true, 'message' => self::text(abs($points)) . ($points > 0 ? ' added.' : ' removed.') . ' The balance is now ' . self::text((int) $a['balance']) . '.'];
        }));
    }

    /**
     * Ends the points account of a customer who is being deleted, in the same transaction, with their reward
     * code. The rows stay, without a name, and can't be reached from a new account. Rewards on open orders
     * stay on them.
     */
    public static function close(\PDO $pdo, int $customerId, Actor $by): void
    {
        $a = self::lockAccount($pdo, $customerId);
        if ($a === null) {
            return;
        }
        $pdo->prepare('DELETE FROM reward_codes WHERE account_id = ?')->execute([$a['id']]);
        self::expire($pdo, $a);
        if ($a['balance'] !== 0) {
            self::write($pdo, $a, 'closed', -$a['balance'], 'closed:' . $a['id'], $by);
        }
        $pdo->prepare('UPDATE loyalty_accounts SET customer_id = NULL, closed_at = ? WHERE id = ?')->execute([PaymentService::now(), $a['id']]);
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

    /** A row in plain words. @param array<string,mixed> $t from rows() */
    public static function label(array $t): string
    {
        return match ($t['kind']) {
            'collected' => 'Collected',
            'used' => 'Used for ' . ($t['reward_name'] ?? 'a reward'),
            'returned' => 'Returned: ' . ($t['reward_name'] ?? 'a reward'),
            'taken_back' => 'Taken back, because money was returned',
            'corrected' => ((int) $t['points'] > 0 ? 'Added' : 'Removed') . ' by the café: ' . mb_strtolower(self::REASONS[$t['reason']] ?? 'correction'),
            'expired' => 'Expired',
            'closed' => 'Account closed',
        };
    }

    /** "1 point", "12 points" */
    public static function text(int $points): string
    {
        return number_format($points) . (abs($points) === 1 ? ' point' : ' points');
    }

    /** Writes off balances past their last day. Runs when a team member signs in (no cron on the hosting plan). @return int accounts */
    public static function expireDue(int $max = 200): int
    {
        $n = 0;
        $s = Db::pdo()->prepare('SELECT * FROM loyalty_accounts WHERE balance > 0 AND customer_id IS NOT NULL AND last_activity_at < ? - INTERVAL ' . Rules::MIN_EXPIRY_MONTHS . ' MONTH');
        $s->execute([PaymentService::now()]);
        $versions = Rules::versions();
        foreach ($s->fetchAll() as $a) {
            if ($n < $max && self::isExpired($a, $versions)) {
                self::expireNow((int) $a['customer_id']);
                $n++;
            }
        }
        return $n;
    }

    /** Balances that differ from their rows. It only reports. @return list<array{id:int, balance:int, rows:int}> */
    public static function mismatches(): array
    {
        return array_map(static fn (array $r): array => array_map('intval', $r), Db::pdo()->query(
            'SELECT a.id, a.balance, COALESCE(SUM(t.points), 0) AS `rows` FROM loyalty_accounts a LEFT JOIN loyalty_transactions t ON t.account_id = a.id GROUP BY a.id, a.balance HAVING a.balance <> `rows` ORDER BY a.id'
        )->fetchAll());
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
     * Adds one row and changes the balance with it. Collecting and using points restart the expiry time;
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
        if (in_array($kind, ['collected', 'used'], true) || $was <= 0 && $a['balance'] > 0) {
            $a['last_activity_at'] = $now;
        }
        $pdo->prepare('UPDATE loyalty_accounts SET balance = ?, last_activity_at = ? WHERE id = ?')->execute([$a['balance'], $a['last_activity_at'], $a['id']]);
    }
}
