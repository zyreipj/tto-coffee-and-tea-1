<?php
declare(strict_types=1);

namespace Tto\Referral;

use Tto\Auth\Users;
use Tto\Branch;
use Tto\Config;
use Tto\Db;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rules as PointRules;
use Tto\Message\Messages;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * Invitations: who was invited, and which order counts for it (docs/modules/LOYALTY.md, "Invitations"). It decides; the
 * points themselves change only in LoyaltyService. An invitation names two points accounts, never a person, and
 * nothing here tells one customer anything about the other.
 * Locks: the order, its items, its payment, the friend's points account, the invitation, the points account and the
 * customer who invited, then the friend's message. The one who invited is always the older account, so no two orders
 * can wait for each other in a circle. A friend's invitation changes only while the friend's points account is locked.
 */
final class Referrals
{
    /** Without letters and numbers that look alike. */
    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 8;

    /** Wrong codes from one address, in this many minutes. Guests on the café's Wi-Fi share one. */
    public const MAX_WRONG = 20;
    public const WRONG_MINUTES = 15;

    /** How long the scrambled email of a rewarded friend is kept after they delete their account (decision 4). */
    public const KEEP_MONTHS = 12;
    public const KEY_LENGTH = 32;

    /** Whether friends can register with a code now. */
    public static function isOpen(): bool
    {
        return Rules::current()['is_on'] === 1 && PointRules::current()['is_on'] === 1 && self::hasKey();
    }

    public static function hasKey(): bool
    {
        return strlen((string) Config::get('REFERRAL_KEY', '')) >= self::KEY_LENGTH;
    }

    // ---- The code ----

    /** A code as typed or pasted, also inside its whole link, or null when it can't be one. */
    public static function clean(string $typed): ?string
    {
        if (preg_match('#/invite/([^/?\#\s]+)#', $typed, $m)) {
            $typed = $m[1];
        }
        $code = strtoupper(preg_replace('/[\s\-]+/', '', $typed) ?? '');
        return preg_match('/^[' . self::LETTERS . ']{' . self::CODE_LENGTH . '}$/D', $code) ? $code : null;
    }

    /**
     * Looks up a code. Wrong ones are counted, and after too many no code from this address is looked up for a while,
     * so nobody can find codes by guessing.
     * @return array{account: ?int, locked: bool} account is the points account of the customer who invites
     */
    public static function find(string $typed, string $ip): array
    {
        $pdo = Db::pdo();
        $s = $pdo->prepare("SELECT COUNT(*) FROM customer_attempts WHERE kind = 'code' AND ip = ? AND attempted_at >= NOW() - INTERVAL " . self::WRONG_MINUTES . ' MINUTE');
        $s->execute([$ip]);
        if ((int) $s->fetchColumn() >= self::MAX_WRONG) {
            return ['account' => null, 'locked' => true];
        }
        $s = $pdo->prepare('SELECT account_id FROM referral_codes WHERE code = ?');
        $s->execute([self::clean($typed) ?? '']);
        $account = $s->fetchColumn();
        if ($account === false) {
            $pdo->exec('DELETE FROM customer_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
            $pdo->prepare("INSERT INTO customer_attempts (kind, email, ip) VALUES ('code', '', ?)")->execute([$ip]);
        }
        return ['account' => $account === false ? null : (int) $account, 'locked' => false];
    }

    /** This customer's code, or null. */
    public static function codeOf(int $customerId): ?string
    {
        $s = Db::pdo()->prepare('SELECT c.code FROM referral_codes c JOIN loyalty_accounts a ON a.id = c.account_id WHERE a.customer_id = ?');
        $s->execute([$customerId]);
        $code = $s->fetchColumn();
        return $code === false ? null : (string) $code;
    }

    /** Makes the customer's code. Asking again keeps the one there is. @return array{ok: bool, message: string} */
    public static function makeCode(int $customerId): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($customerId): array {
            $a = LoyaltyService::lockAccount($pdo, $customerId);
            if ($a === null) {
                return ['ok' => false, 'message' => 'That account was deleted.'];
            }
            if (self::codeOf($customerId) !== null) {
                return ['ok' => true, 'message' => 'Your link is ready.'];
            }
            if (!self::isOpen()) {
                return ['ok' => false, 'message' => 'Invitations are switched off right now.'];
            }
            if (!self::hasBought($customerId)) {
                return ['ok' => false, 'message' => 'You can invite friends once your first order is paid and picked up.'];
            }
            $taken = $pdo->prepare('SELECT 1 FROM referral_codes WHERE code = ?');
            do {
                $code = '';
                for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                    $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
                }
                $taken->execute([$code]);
            } while ($taken->fetchColumn());
            $pdo->prepare('INSERT INTO referral_codes (account_id, code, created_at) VALUES (?, ?, ?)')->execute([$a['id'], $code, PaymentService::now()]);
            return ['ok' => true, 'message' => 'Your link is ready.'];
        }));
    }

    /** Only someone who bought something can invite. An order from before payments were recorded counts too. */
    public static function hasBought(int $customerId): bool
    {
        $s = Db::pdo()->prepare("SELECT 1 FROM orders WHERE customer_id = ? AND status = 'picked_up' AND total > 0 AND (payment_status IS NULL OR payment_status IN ('" . implode("', '", PaymentService::HOLDS_MONEY) . "')) LIMIT 1");
        $s->execute([$customerId]);
        return (bool) $s->fetchColumn();
    }

    // ---- The friend ----

    /**
     * Saves that this new customer was invited. Call it in the transaction that made the customer, before its first
     * plain read. The code is checked again, because the other customer can delete their account meanwhile.
     * @param int $inviter from find() @return bool false when the invitation isn't open any more; the account is made anyway
     */
    public static function register(\PDO $pdo, int $customerId, int $inviter): bool
    {
        if (!$pdo->inTransaction()) {
            throw new \LogicException('An invitation is saved with its new customer.');
        }
        $s = $pdo->prepare('SELECT id FROM loyalty_accounts WHERE id = ? AND customer_id IS NOT NULL FOR UPDATE');
        $s->execute([$inviter]);
        $open = $s->fetchColumn();
        $s = $pdo->prepare('SELECT 1 FROM referral_codes WHERE account_id = ?');
        $s->execute([$inviter]);
        if ($open === false || !$s->fetchColumn() || !self::isOpen()) {
            return false;
        }
        $rules = Rules::current();
        $friend = LoyaltyService::lockAccount($pdo, $customerId);
        $now = PaymentService::now();
        $pdo->prepare('UPDATE loyalty_accounts SET invited = 1 WHERE id = ?')->execute([$friend['id']]);
        $pdo->prepare('INSERT INTO referrals (branch_id, inviter_account_id, friend_account_id, rules_id, registered_at, last_day) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([Branch::currentId(), $inviter, $friend['id'], $rules['id'], $now, (new \DateTimeImmutable(substr($now, 0, 10)))->modify("+{$rules['days']} days")->format('Y-m-d')]);
        return true;
    }

    /** What an invited customer can still get, for their account page, or null. @return array{points:int, minimum_order:int, last_day:string}|null */
    public static function waitingFor(int $customerId): ?array
    {
        $r = self::ofFriend($customerId);
        return $r === null || $r['state'] !== 'open' || $r['last_day'] < substr(PaymentService::now(), 0, 10) ? null
            : ['points' => (int) $r['promised_friend'], 'minimum_order' => (int) $r['minimum_order'], 'last_day' => (string) $r['last_day']];
    }

    // ---- The order that counts ----

    /**
     * Locks what a change of a friend's order may need. LoyaltyService calls it right after locking the friend's points
     * account. Customers who weren't invited, and invitations this order can't change, need no more locks.
     * @param array<string,mixed>|null $account from lockAccount() @param ?int $orderId null for an order that is being made @param string $placed its day
     */
    public static function lock(\PDO $pdo, ?array $account, ?int $orderId, string $placed): void
    {
        if ($account === null || (int) $account['invited'] !== 1) {
            return;
        }
        $s = $pdo->prepare('SELECT inviter_account_id, state, order_id, last_day FROM referrals WHERE friend_account_id = ? FOR UPDATE');
        $s->execute([$account['id']]);
        $r = $s->fetch();
        if ($r && ($r['state'] === 'open' && $placed <= $r['last_day'] || $r['state'] === 'counted' && (int) $r['order_id'] === $orderId)) {
            $s = $pdo->prepare('SELECT customer_id FROM loyalty_accounts WHERE id = ? FOR UPDATE');
            $s->execute([$r['inviter_account_id']]);
            $inviter = (int) $s->fetchColumn();
            if ($inviter !== 0) {
                Messages::lockCustomer($pdo, $inviter);
            }
        }
    }

    /**
     * Gives both customers their points when this order counts, or takes them back when it doesn't any more. Running it
     * again changes nothing. LoyaltyService::settle() calls it for every change of an order or its payment.
     * @param array<string,mixed> $o the order, from LoyaltyService @param ?string $cause "refund:ID" or "void:ID", which takes points back
     */
    public static function settle(\PDO $pdo, array $o, Actor $by, ?string $cause): void
    {
        $r = self::ofFriend((int) $o['customer_id']);
        if ($r === null) {
            return;
        }
        $counts = self::counts($r, $o);
        if ($r['state'] === 'open' && $counts && $cause === null) { // giving money back never earns anything
            self::give($pdo, $r, $o, $by);
        } elseif ($r['state'] === 'counted' && (int) $r['order_id'] === (int) $o['id'] && !$counts && $cause !== null) {
            self::takeBack($pdo, $r, $by, (int) $o['id'], $cause);
        }
    }

    /** Whether an order is enough for an invitation: placed in time, paid, picked up, and with enough money kept. @param array<string,mixed> $r @param array<string,mixed> $o */
    private static function counts(array $r, array $o): bool
    {
        return $o['paid'] && $o['status'] === 'picked_up' && $o['kept'] > 0 && $o['kept'] >= (int) $r['minimum_order'] * 100 && substr((string) $o['created_at'], 0, 10) <= $r['last_day'];
    }

    /** @param array<string,mixed> $r from ofFriend() @param array<string,mixed> $o */
    private static function give(\PDO $pdo, array $r, array $o, Actor $by): void
    {
        [$id, $friend] = [(int) $r['id'], (int) $o['customer_id']];
        $inviter = self::customerOf($pdo, (int) $r['inviter_account_id']); // null: their account was deleted
        $no = self::refusal($r, $friend, $inviter);
        if ($no !== null) {
            $pdo->prepare("UPDATE referrals SET state = 'refused', refused_for = ? WHERE id = ? AND state = 'open'")->execute([$no, $id]);
            Messages::invitation($pdo, $friend, 'invitation', $id, 'refused');
            if ($inviter !== null) {
                Messages::invitation($pdo, $inviter, 'invited', $id, 'refused');
            }
            return;
        }
        $forFriend = (int) $r['promised_friend'];
        $forInviter = $inviter !== null && self::thisMonth((int) $r['inviter_account_id']) < (int) $r['monthly_limit'] ? (int) $r['promised_inviter'] : 0;
        $u = $pdo->prepare("UPDATE referrals SET state = 'counted', order_id = ?, counted_at = ?, friend_points = ?, inviter_points = ? WHERE id = ? AND state = 'open'");
        $u->execute([$o['id'], PaymentService::now(), $forFriend, $forInviter, $id]);
        if ($u->rowCount() !== 1) {
            throw new \LogicException('An invitation counts once, while the points account of the friend is locked.');
        }
        LoyaltyService::forInvitation($pdo, (int) $r['friend_account_id'], $forFriend, "friend:$id:payment:{$o['payment_id']}", $by, (int) $o['id']);
        Messages::invitation($pdo, $friend, 'invitation', $id, 'given', $forFriend);
        if ($forInviter > 0) {
            LoyaltyService::forInvitation($pdo, (int) $r['inviter_account_id'], $forInviter, "inviter:$id:payment:{$o['payment_id']}", $by);
        }
        if ($inviter !== null) {
            Messages::invitation($pdo, $inviter, 'invited', $id, $forInviter > 0 ? 'given' : 'limit', $forInviter);
        }
    }

    /** The invitation is open again until its last day. @param array<string,mixed> $r from ofFriend() */
    private static function takeBack(\PDO $pdo, array $r, Actor $by, int $orderId, string $cause): void
    {
        $id = (int) $r['id'];
        $pdo->prepare("UPDATE referrals SET state = 'open', order_id = NULL, counted_at = NULL, friend_points = 0, inviter_points = 0 WHERE id = ?")->execute([$id]);
        LoyaltyService::forInvitation($pdo, (int) $r['friend_account_id'], -(int) $r['friend_points'], "friend:$id:$cause", $by, $orderId);
        Messages::invitation($pdo, (int) $r['customer_id'], 'invitation', $id, 'taken_back', (int) $r['friend_points']);
        $inviter = self::customerOf($pdo, (int) $r['inviter_account_id']);
        if ($inviter !== null && (int) $r['inviter_points'] > 0) {
            LoyaltyService::forInvitation($pdo, (int) $r['inviter_account_id'], -(int) $r['inviter_points'], "inviter:$id:$cause", $by);
            Messages::invitation($pdo, $inviter, 'invited', $id, 'taken_back', (int) $r['inviter_points']);
        }
    }

    /**
     * Why neither customer gets anything, or null. "phone": the friend's number, on the account or an online order, is also the
     * number of the customer who invited, or of another friend who was already rewarded. "repeat": the same email was rewarded
     * before, on an account that was deleted.
     * @param array<string,mixed> $r from ofFriend()
     */
    private static function refusal(array $r, int $friend, ?int $inviter): ?string
    {
        $pdo = Db::pdo();
        $s = $pdo->prepare('SELECT 1 FROM referral_repeats WHERE scrambled = ? AND created_at >= ? - INTERVAL ' . self::KEEP_MONTHS . ' MONTH');
        $s->execute([self::scramble((string) $r['email']) ?? '', PaymentService::now()]);
        if ($s->fetchColumn()) {
            return 'repeat';
        }
        $s = $pdo->prepare("SELECT phone FROM customers WHERE id = ? AND phone IS NOT NULL UNION SELECT customer_phone FROM orders WHERE customer_id = ? AND channel = 'website'");
        $s->execute([$friend, $friend]);
        $numbers = array_values(array_filter($s->fetchAll(\PDO::FETCH_COLUMN), static fn (string $n): bool => preg_match('/\d/', $n) === 1)); // not "Removed"
        if ($numbers === []) {
            return null;
        }
        $in = '(' . implode(', ', array_fill(0, count($numbers), '?')) . ')';
        $s = $pdo->prepare("SELECT 1 FROM customers WHERE id = ? AND phone IN $in
            UNION ALL SELECT 1 FROM orders WHERE customer_id = ? AND channel = 'website' AND customer_phone IN $in
            UNION ALL SELECT 1 FROM referrals r JOIN loyalty_accounts a ON a.id = r.friend_account_id LEFT JOIN customers c ON c.id = a.customer_id LEFT JOIN orders o ON o.id = r.order_id AND o.channel = 'website'
                WHERE r.state = 'counted' AND r.id <> ? AND (c.phone IN $in OR o.customer_phone IN $in) LIMIT 1");
        $s->execute([(int) $inviter, ...$numbers, (int) $inviter, ...$numbers, $r['id'], ...$numbers, ...$numbers]);
        return $s->fetchColumn() ? 'phone' : null;
    }

    /** Rewarded friends of this customer in the current month, Manila time. A reward that was taken back isn't one. */
    private static function thisMonth(int $accountId): int
    {
        $s = Db::pdo()->prepare("SELECT COUNT(*) FROM referrals WHERE inviter_account_id = ? AND state = 'counted' AND inviter_points > 0 AND counted_at >= ?");
        $s->execute([$accountId, substr(PaymentService::now(), 0, 7) . '-01 00:00:00']);
        return (int) $s->fetchColumn();
    }

    private static function customerOf(\PDO $pdo, int $accountId): ?int
    {
        $s = $pdo->prepare('SELECT customer_id FROM loyalty_accounts WHERE id = ? FOR UPDATE');
        $s->execute([$accountId]);
        return (int) $s->fetchColumn() ?: null;
    }

    /** The invitation of a customer who was invited, with its rules. @return array<string,mixed>|null */
    private static function ofFriend(int $customerId): ?array
    {
        $s = Db::pdo()->prepare('SELECT r.*, a.customer_id, c.email, q.friend_points AS promised_friend, q.inviter_points AS promised_inviter, q.minimum_order, q.monthly_limit
            FROM loyalty_accounts a JOIN referrals r ON r.friend_account_id = a.id JOIN referral_rules q ON q.id = r.rules_id JOIN customers c ON c.id = a.customer_id WHERE a.customer_id = ?');
        $s->execute([$customerId]);
        return $s->fetch() ?: null;
    }

    // ---- Numbers, never names ----

    /** How this customer's invitations went. @return array{registered:int, counted:int, refused:int, month:int, points:int} */
    public static function totals(int $customerId): array
    {
        $s = Db::pdo()->prepare("SELECT a.id, COUNT(r.id) AS registered, COALESCE(SUM(r.state = 'counted'), 0) AS counted, COALESCE(SUM(r.state = 'refused'), 0) AS refused,
                (SELECT COALESCE(SUM(t.points), 0) FROM loyalty_transactions t WHERE t.account_id = a.id AND t.kind IN " . LoyaltyService::FROM_INVITATION . " AND t.source_key LIKE 'inviter:%') AS points
            FROM loyalty_accounts a LEFT JOIN referrals r ON r.inviter_account_id = a.id WHERE a.customer_id = ? GROUP BY a.id");
        $s->execute([$customerId]);
        $t = array_map('intval', $s->fetch() ?: ['id' => 0, 'registered' => 0, 'counted' => 0, 'refused' => 0, 'points' => 0]);
        return ['month' => self::thisMonth($t['id'])] + array_diff_key($t, ['id' => 0]);
    }

    /**
     * Orders whose invitation points don't match their payment, for the matching check. It only reports. A deleted account
     * is left out, because nothing is given to it or taken back any more.
     * @param list<int> $orderIds @return array<int,list<string>> what is wrong, by order id
     */
    public static function problems(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $from = 'FROM loyalty_transactions t WHERE t.kind IN ' . LoyaltyService::FROM_INVITATION . ' AND t.account_id = ';
        $s = Db::pdo()->prepare("SELECT o.id AS on_order, o.status, o.payment_status, o.created_at, p.amount_centavos, r.id, r.state, r.order_id, r.last_day, r.friend_points, r.inviter_points, q.minimum_order, i.customer_id AS inviter,
                (SELECT COALESCE(SUM(x.amount_centavos), 0) FROM refunds x WHERE x.payment_id = p.id) AS refunded,
                (SELECT COALESCE(SUM(t.points), 0) $from r.friend_account_id AND t.order_id = o.id) AS friend_rows,
                IF(r.state = 'open', (SELECT COUNT(*) $from r.friend_account_id AND t.source_key LIKE 'friend:%'), 0) AS ever,
                IF(r.order_id = o.id, (SELECT COALESCE(SUM(t.points), 0) $from r.inviter_account_id AND t.source_key LIKE CONCAT('inviter:', r.id, ':%')), 0) AS inviter_rows
            FROM orders o JOIN loyalty_accounts a ON a.customer_id = o.customer_id JOIN referrals r ON r.friend_account_id = a.id JOIN referral_rules q ON q.id = r.rules_id JOIN loyalty_accounts i ON i.id = r.inviter_account_id
                LEFT JOIN payments p ON p.live_order_id = o.id
            WHERE a.invited = 1 AND o.loyalty_rules_id IS NOT NULL AND o.id IN (" . implode(', ', array_fill(0, count($orderIds), '?')) . ')');
        $s->execute($orderIds);
        $out = [];
        foreach ($s->fetchAll() as $r) {
            $paid = $r['amount_centavos'] !== null && in_array($r['payment_status'], PaymentService::HOLDS_MONEY, true);
            $kept = $paid ? (int) $r['amount_centavos'] - (int) $r['refunded'] : 0;
            $counts = self::counts($r, ['paid' => $paid, 'kept' => $kept] + $r);
            $here = $r['state'] === 'counted' && (int) $r['order_id'] === (int) $r['on_order'];
            $say = [];
            if ($here && !$counts) {
                $say[] = 'It counted for an invitation, but it shouldn\'t: ' . ($paid ? 'the money kept is ' . Money::format($kept) . '.' : 'it isn\'t paid.');
            }
            if ($r['state'] === 'open' && $counts && (int) $r['ever'] === 0) {
                $say[] = 'It should have given points for an invitation, but none are recorded.';
            }
            $should = $here ? (int) $r['friend_points'] : 0;
            if ((int) $r['friend_rows'] !== $should) {
                $say[] = 'Its invitation gave ' . LoyaltyService::text($should) . ' to the friend, but the records add up to ' . number_format((int) $r['friend_rows']) . '.';
            }
            if ($here && $r['inviter'] !== null && (int) $r['inviter_rows'] !== (int) $r['inviter_points']) {
                $say[] = 'Its invitation gave ' . LoyaltyService::text((int) $r['inviter_points']) . ' to the customer who invited, but the records add up to ' . number_format((int) $r['inviter_rows']) . '.';
            }
            if ($say !== []) {
                $out[(int) $r['on_order']] = $say;
            }
        }
        return $out;
    }

    // ---- Deleted accounts ----

    /** Whether this customer has points as an invited friend, so deleting the account leaves a scrambled code. */
    public static function wasRewarded(int $customerId): bool
    {
        $r = self::ofFriend($customerId);
        return $r !== null && $r['state'] === 'counted';
    }

    /**
     * Keeps the scrambled email of a rewarded friend who is being deleted, in the same transaction. Call it while the points
     * account is locked and the customer is still there. Deleting never waits for a missing key.
     */
    public static function rememberFriend(\PDO $pdo, int $accountId, string $email): void
    {
        $s = $pdo->prepare("SELECT 1 FROM referrals WHERE friend_account_id = ? AND state = 'counted'");
        $s->execute([$accountId]);
        if (!$s->fetchColumn()) {
            return;
        }
        $scrambled = self::scramble($email);
        if ($scrambled === null) {
            error_log('[tto] REFERRAL_KEY is missing: a rewarded friend was deleted without the scrambled code');
            return;
        }
        $pdo->prepare('INSERT INTO referral_repeats (scrambled, created_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE created_at = VALUES(created_at)')->execute([$scrambled, PaymentService::now()]);
    }

    /** Runs when a team member signs in (no cron on the hosting plan). @return int how many were removed */
    public static function removeOld(): int
    {
        $s = Db::pdo()->prepare('DELETE FROM referral_repeats WHERE created_at < ? - INTERVAL ' . self::KEEP_MONTHS . ' MONTH');
        $s->execute([PaymentService::now()]);
        return $s->rowCount();
    }

    /** The same email always gives the same code, but only with the key, which is never in the database. */
    private static function scramble(string $email): ?string
    {
        return self::hasKey() ? hash_hmac('sha256', Users::normaliseEmail($email), (string) Config::get('REFERRAL_KEY')) : null;
    }
}
