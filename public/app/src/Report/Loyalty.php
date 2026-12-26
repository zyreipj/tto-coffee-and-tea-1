<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Db;
use Tto\Loyalty\LoyaltyService;

defined('TTO_PUBLIC') || exit;

/**
 * Discounts, points and stickers of a period (docs/phases/PHASE-9.md, "Part E"). Only saved rows are read and
 * nothing is changed. Discounts are read from the same orders as gross sales, so they add up to the discounts in
 * Report\Sales, on the day the order was paid. Points and stickers count on the day their row was saved. Amounts are in centavos.
 */
final class Loyalty
{
    /** What a discount was paid with. "none" is only for a discount that the matching check reports too. */
    public const SOURCES = ['points' => 'Rewards from points', 'card' => 'Rewards from full sticker cards', 'none' => 'No reward recorded'];

    /** The rows of the points list, in this order. Together they are all rows of loyalty_transactions. */
    public const POINTS = [
        'collected' => ['Earned', 'For orders that were paid and picked up.'],
        'used' => ['Used', 'For a reward, when the order was made.'],
        'returned' => ['Given back', 'The order of the reward was cancelled or refunded, or its free item was taken off.'],
        'taken_back' => ['Taken back', 'After a refund, a voided payment or a cancelled order.'],
        'invitation' => ['Given for invitations', 'To an invited friend and to the customer who invited, when the friend\'s order counted.'],
        'invitation_taken_back' => ['Taken back for invitations', 'The friend\'s order was refunded or voided, so it didn\'t count any more.'],
        'expired' => ['Expired', 'Not used in time.'],
        'added' => ['Added by hand', 'Corrections by a manager or the owner.'],
        'removed' => ['Removed by hand', 'Corrections by a manager or the owner.'],
        'closed' => ['Ended with deleted accounts', 'What was left when a customer account was deleted.'],
    ];

    public const INVITATIONS = [
        'registered' => ['Friends registered', 'New accounts made with an invitation code.'],
        'counted' => ['Invitations that counted', 'The friend\'s order was paid, picked up and large enough. One can count again after its points were taken back.'],
        'taken_back' => ['Rewards taken back', 'The friend\'s order was refunded or voided.'],
    ];

    /** The same for sticker_transactions. */
    public const STICKERS = [
        'collected' => ['Given', 'For orders that were paid and picked up.'],
        'taken_back' => self::POINTS['taken_back'],
        'added' => self::POINTS['added'],
        'removed' => self::POINTS['removed'],
        'closed' => self::POINTS['closed'],
    ];

    /**
     * @return array{
     *   discounts: array{n:int, amount:int, sources: array<string, array{n:int, amount:int}>, rewards: list<array{name:string, kind:?string, source:string, n:int, amount:int}>},
     *   points: array{rows: array<string, array{n:int, sum:int}>, sum:int},
     *   invitations: array{registered:int, counted:int, taken_back:int},
     *   held: array{points:int, accounts:int, owed:int, owing:int},
     *   stickers: array{rows: array<string, array{n:int, sum:int}>, sum:int},
     *   cards: array{completed:int, withdrawn:int, used:int, returned:int},
     *   campaigns: list<array{name:string, given:int, completed:int, used:int}>
     * } held is as of now, for every branch: a points account belongs to no branch
     */
    public static function forPeriod(Period $p): array
    {
        $points = self::added(self::POINTS, self::rows("SELECT " . self::what('points') . ', COUNT(*) AS n, SUM(t.points) AS total FROM loyalty_transactions t WHERE ' . Period::LOYALTY . ' GROUP BY what', $p->forPayments()));
        return ['discounts' => self::discounts($p), 'points' => $points, 'invitations' => self::invitations($p), 'held' => LoyaltyService::held()] + self::stickers($p);
    }

    /** Friends who registered with a code, and how often an order of theirs counted or stopped counting. Never who. @return array{registered:int, counted:int, taken_back:int} */
    private static function invitations(Period $p): array
    {
        $registered = self::rows('SELECT COUNT(*) AS n FROM referrals t WHERE t.branch_id = ? AND t.registered_at >= ? AND t.registered_at < ?', $p->forPayments())[0]['n'];
        $rows = array_column(self::rows('SELECT t.kind, COUNT(*) AS n FROM loyalty_transactions t WHERE t.kind IN ' . LoyaltyService::FROM_INVITATION . " AND t.source_key LIKE 'friend:%' AND " . Period::LOYALTY . ' GROUP BY t.kind', $p->forPayments()), 'n', 'kind');
        return ['registered' => (int) $registered, 'counted' => (int) ($rows['invitation'] ?? 0), 'taken_back' => (int) ($rows['invitation_taken_back'] ?? 0)];
    }

    /** Whether anything happened, so the overview has something to show. @param array<string,mixed> $l from forPeriod() */
    public static function any(array $l): bool
    {
        return $l['discounts']['n'] + $l['held']['points'] + array_sum(array_column($l['points']['rows'], 'n')) + array_sum(array_column($l['stickers']['rows'], 'n')) + array_sum($l['cards']) > 0;
    }

    /**
     * A reward is one row for each way of paying for it, under the last name it was used with. Its amount is what the
     * order still has: that can be less than the reward first took off, when an item was taken off before paying.
     * @return array<string,mixed>
     */
    private static function discounts(Period $p): array
    {
        [$sold, $args] = Sales::soldOrders($p);
        $none = ['n' => 0, 'amount' => 0];
        $t = $none + ['sources' => ['points' => $none, 'card' => $none], 'rewards' => []];
        foreach (self::rows('SELECT d.reward_id, d.kind, ' . self::SOURCE . " AS source, MAX(CONCAT(LPAD(d.id, 10, '0'), d.name)) AS last_used, COUNT(*) AS n, SUM(o.discount) * 100 AS amount
             FROM ($sold) sold JOIN orders o ON o.id = sold.id LEFT JOIN reward_redemptions d ON d.order_id = o.id WHERE o.discount > 0 GROUP BY d.reward_id, d.kind, source", $args) as $r) {
            $row = ['n' => (int) $r['n'], 'amount' => (int) $r['amount']];
            $t['rewards'][] = ['name' => $r['last_used'] === null ? self::SOURCES['none'] : substr((string) $r['last_used'], 10), 'kind' => $r['kind'], 'source' => (string) $r['source']] + $row;
            $t['sources'][$r['source']] ??= $none;
            foreach ($row as $k => $v) {
                $t[$k] += $v;
                $t['sources'][$r['source']][$k] += $v;
            }
        }
        usort($t['rewards'], static fn (array $a, array $b): int => [$b['amount'], $b['n'], $a['name'], $a['source']] <=> [$a['amount'], $a['n'], $b['name'], $b['source']]);
        return $t;
    }

    /**
     * The orders behind the discounts, newest first. Without anything about the customer.
     * @param ?int $limit null for all of them
     * @return list<array{payment_id:?int, order_number:string, at:string, channel:string, reward:string, kind:?string, source:string, amount:int}>
     */
    public static function orders(Period $p, ?int $limit = Sales::LIST_LIMIT): array
    {
        [$sold, $args] = Sales::soldOrders($p);
        return array_map(static fn (array $r): array => ['payment_id' => $r['payment_id'] === null ? null : (int) $r['payment_id'], 'amount' => (int) $r['amount'], 'reward' => $r['reward'] ?? self::SOURCES['none']] + $r,
            self::rows('SELECT p.id AS payment_id, o.order_number, COALESCE(p.paid_at, o.created_at) AS at, o.channel, d.name AS reward, d.kind, ' . self::SOURCE . " AS source, o.discount * 100 AS amount
             FROM ($sold) sold JOIN orders o ON o.id = sold.id LEFT JOIN payments p ON p.live_order_id = o.id LEFT JOIN reward_redemptions d ON d.order_id = o.id
             WHERE o.discount > 0 ORDER BY at DESC, o.id DESC" . ($limit === null ? '' : " LIMIT $limit"), $args));
    }

    /** @return array<string,mixed> stickers, cards and campaigns of forPeriod() */
    private static function stickers(Period $p): array
    {
        $args = $p->forPayments();
        $names = Db::pdo()->query('SELECT id, name FROM sticker_campaigns ORDER BY id DESC')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $by = array_fill_keys(array_keys($names), ['given' => 0, 'completed' => 0, 'used' => 0]);
        $cards = ['completed' => 0, 'withdrawn' => 0, 'used' => 0, 'returned' => 0];
        $rows = self::rows('SELECT e.campaign_id, ' . self::what('stickers') . ', COUNT(*) AS n, SUM(t.stickers) AS total
             FROM sticker_transactions t JOIN campaign_enrollments e ON e.id = t.enrollment_id WHERE ' . Period::LOYALTY . ' GROUP BY e.campaign_id, what', $args);
        foreach ($rows as $r) {
            $by[$r['campaign_id']]['given'] += $r['what'] === 'collected' ? (int) $r['total'] : 0;
        }
        // A card's row is made once, when it's full for the first time. It has no branch of its own: it's the branch of the
        // sticker that filled it, which was saved just before it, in the same save.
        [$branch, $from, $to] = $args;
        foreach (self::rows("SELECT e.campaign_id, COUNT(*) AS completed, SUM(w.status = 'withdrawn') AS withdrawn FROM sticker_rewards w JOIN campaign_enrollments e ON e.id = w.enrollment_id
             WHERE w.created_at >= ? AND w.created_at < ? AND ? = (SELECT t.branch_id FROM sticker_transactions t WHERE t.enrollment_id = w.enrollment_id AND t.stickers > 0 AND t.created_at <= w.created_at ORDER BY t.id DESC LIMIT 1)
             GROUP BY e.campaign_id", [$from, $to, $branch]) as $r) {
            $by[$r['campaign_id']]['completed'] = (int) $r['completed'];
            $cards['completed'] += (int) $r['completed'];
            $cards['withdrawn'] += (int) $r['withdrawn'];
        }
        $usedCards = 'FROM reward_redemptions t JOIN sticker_rewards w ON w.id = t.sticker_reward_id JOIN campaign_enrollments e ON e.id = w.enrollment_id WHERE ';
        foreach (self::rows("SELECT e.campaign_id, COUNT(*) AS n $usedCards" . Period::LOYALTY . ' GROUP BY e.campaign_id', $args) as $r) {
            $by[$r['campaign_id']]['used'] = (int) $r['n'];
            $cards['used'] += (int) $r['n'];
        }
        $cards['returned'] = (int) self::rows("SELECT COUNT(*) AS n $usedCards t.status = 'returned' AND t.branch_id = ? AND t.returned_at >= ? AND t.returned_at < ?", $args)[0]['n'];
        $campaigns = [];
        foreach ($by as $id => $c) {
            if (array_sum($c) > 0) {
                $campaigns[] = ['name' => (string) $names[$id]] + $c;
            }
        }
        return ['stickers' => self::added(self::STICKERS, $rows), 'cards' => $cards, 'campaigns' => $campaigns];
    }

    private const SOURCE = "CASE WHEN d.id IS NULL THEN 'none' WHEN d.sticker_reward_id IS NULL THEN 'points' ELSE 'card' END";

    /** SQL for a row of POINTS or STICKERS: the kind, with corrections split into added and removed. */
    private static function what(string $column): string
    {
        return "IF(t.kind = 'corrected', IF(t.$column > 0, 'added', 'removed'), t.kind) AS what";
    }

    /** @param array<string,mixed> $all POINTS or STICKERS @param list<array<string,mixed>> $found with what, n and total @return array{rows: array<string, array{n:int, sum:int}>, sum:int} */
    private static function added(array $all, array $found): array
    {
        $rows = array_fill_keys(array_keys($all), ['n' => 0, 'sum' => 0]);
        foreach ($found as $r) {
            $rows[$r['what']]['n'] += (int) $r['n'];
            $rows[$r['what']]['sum'] += (int) $r['total'];
        }
        return ['rows' => $rows, 'sum' => (int) array_sum(array_column($rows, 'sum'))];
    }

    /** @param list<int|string> $args @return list<array<string,mixed>> */
    private static function rows(string $sql, array $args): array
    {
        $s = Db::pdo()->prepare($sql);
        $s->execute($args);
        return $s->fetchAll();
    }
}
