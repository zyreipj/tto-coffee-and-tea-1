<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Db;
use Tto\Order\Preparation;

defined('TTO_PUBLIC') || exit;

/**
 * How long orders and items took (docs/phases/PHASE-9.md, "Preparation times"), from the taps in the kitchen and on
 * the orders screen. An item or order counts on the day it became ready for the last time, and only when it is known
 * when it was started. Everything left out is counted, so the page can say so. Never by team member.
 */
final class PrepTimes
{
    /** With fewer measured, one slow order would decide what "9 out of 10" says. */
    public const FEW = 10;

    /** For order o and a time in the period. Takes the values of Period::forOrders(). */
    private const WHEN = 'COALESCE(o.branch_id, ?) = ? AND %1$s >= ? AND %1$s < ?';

    /**
     * Times are in seconds. half: half were faster; most: 9 out of 10 stayed within it, null with fewer than FEW.
     * Each {n, half, most} is what stat() returns.
     * @return array{
     *   started: array{pos: array<string,?int>, website: array<string,?int>}, ready: array<string,?int>, late:int, late_minutes:int,
     *   online:int, on_time:int,
     *   items: array{all: array<string,?int>, pos: array<string,?int>, website: array<string,?int>}, groups: list<array{name:string, n:int, half:?int, most:?int}>,
     *   left_out: array{handed:int, unstarted:int, removed:int, before:int}, unsaved:int
     * } late: counter orders that took late_minutes or longer. on_time: of the "online" orders, ready by their pickup time.
     *   left_out: "handed" are orders, the others items. unsaved: measured items without a saved group
     */
    public static function forPeriod(Period $p): array
    {
        $late = Preparation::times()['kitchen_late_minutes'];
        return self::orders($p, $late) + self::items($p) + ['late_minutes' => $late];
    }

    /** @return array<string,mixed> */
    private static function orders(Period $p, int $lateMinutes): array
    {
        $started = ['pos' => [], 'website' => []];
        $ready = [];
        $days = self::days($p);
        $late = $online = $onTime = 0;
        // h: the last time the order became ready, and it wasn't undone since. f: the first tap on any of its items.
        $s = self::run('SELECT o.channel, TIMESTAMPDIFF(SECOND, o.created_at, f.created_at), TIMESTAMPDIFF(SECOND, o.created_at, h.changed_at), h.changed_at <= o.pickup_at
             FROM ' . self::READY_ORDERS . " JOIN orders o ON o.id = h.order_id
             JOIN (SELECT x.order_id, MIN(x.id) AS id FROM (SELECT DISTINCT order_id FROM order_status_history WHERE to_status = 'ready' AND changed_at >= ? AND changed_at < ?) r JOIN order_item_events x ON x.order_id = r.order_id WHERE " . self::TAP . ' GROUP BY x.order_id) t ON t.order_id = o.id
             JOIN order_item_events f ON f.id = t.id
             WHERE ' . sprintf(self::WHEN, 'h.changed_at') . ' AND ' . self::STARTED, [...$days, ...$days, ...$p->forOrders()]);
        while ($r = $s->fetch(\PDO::FETCH_NUM)) {
            [$channel, $toStart, $toReady] = [(string) $r[0], max(0, (int) $r[1]), max(0, (int) $r[2])];
            $started[$channel][$toStart] = ($started[$channel][$toStart] ?? 0) + 1;
            if ($channel === 'pos') {
                $ready[$toReady] = ($ready[$toReady] ?? 0) + 1;
                $late += $toReady >= $lateMinutes * 60 ? 1 : 0; // from this minute on the kitchen screen says "Late"
            } else {
                $online++;
                $onTime += (int) $r[3];
            }
        }
        return ['started' => array_map(self::stat(...), $started), 'ready' => self::stat($ready), 'late' => $late, 'online' => $online, 'on_time' => $onTime];
    }

    /** @return array<string,mixed> */
    private static function items(Period $p): array
    {
        $names = Items::groupNames();
        $times = ['all' => [], 'pos' => [], 'website' => []];
        $groups = [];
        $left = ['handed' => 0, 'unstarted' => 0, 'removed' => 0, 'before' => 0];
        $unsaved = 0;
        // e: the last time the item became ready, and it wasn't undone since. f: the first tap on it. HAVING leaves out items
        // taken off. The taps are grouped once: looking them up for each item took seven times as long for a year.
        $rows = self::run('SELECT o.channel, ' . Items::GROUP . ' AS group_id, i.category_id IS NULL AS unsaved, TIMESTAMPDIFF(SECOND, f.created_at, e.created_at) AS seconds, COUNT(*) AS n,
                CASE WHEN ' . self::STARTED . " THEN 'timed' WHEN f.from_status <=> 'queued' THEN IF(" . self::HANDED_OVER . ", 'handed', 'unstarted') ELSE 'before' END AS kind
             FROM (SELECT x.order_item_id, MIN(IF(" . self::TAP . ', x.id, NULL)) AS first_tap, MAX(IF(' . self::TAP . ", x.id, NULL)) AS last_tap
                FROM (SELECT DISTINCT order_item_id FROM order_item_events WHERE to_status = 'ready' AND created_at >= ? AND created_at < ?) r JOIN order_item_events x ON x.order_item_id = r.order_item_id
                GROUP BY x.order_item_id HAVING MAX(x.reason IS NOT NULL) = 0) t
             JOIN order_item_events f ON f.id = t.first_tap JOIN order_item_events e ON e.id = t.last_tap AND e.to_status = 'ready'
             JOIN orders o ON o.id = e.order_id JOIN order_items i ON i.id = e.order_item_id LEFT JOIN products m ON m.id = i.product_id
             WHERE " . sprintf(self::WHEN, 'e.created_at') . ' GROUP BY o.channel, group_id, unsaved, seconds, kind', [...self::days($p), ...$p->forOrders()]);
        foreach ($rows as $r) {
            $n = (int) $r['n'];
            if ($r['kind'] !== 'timed') {
                $left[$r['kind']] += $n;
                continue;
            }
            $group = isset($names[(int) $r['group_id']]) ? (int) $r['group_id'] : 0;
            $groups[$group] ??= [];
            $seconds = max(0, (int) $r['seconds']);
            foreach ([&$times['all'], &$times[$r['channel']], &$groups[$group]] as &$list) {
                $list[$seconds] = ($list[$seconds] ?? 0) + $n;
            }
            unset($list);
            $unsaved += (int) $r['unsaved'] * $n;
        }
        $count = static fn (string $sql, array $first = []): int => (int) self::run($sql, [...$first, ...$p->forOrders()])->fetchColumn();
        $left['handed'] = $count( // orders, not their items
            "SELECT COUNT(*) FROM order_status_history h JOIN orders o ON o.id = h.order_id WHERE h.to_status = 'picked_up' AND h.from_status = 'new' AND " . sprintf(self::WHEN, 'h.changed_at'));
        $left['removed'] = $count("SELECT COUNT(DISTINCT e.order_item_id) FROM order_item_events e JOIN orders o ON o.id = e.order_id WHERE e.to_status = 'cancelled' AND e.reason IS NOT NULL AND " . sprintf(self::WHEN, 'e.created_at'));
        // Orders that became ready without a single tap on this item: finished before Phase 6.
        $left['before'] += $count('SELECT COUNT(*) FROM ' . self::READY_ORDERS . ' JOIN orders o ON o.id = h.order_id JOIN order_items i ON i.order_id = o.id
             WHERE ' . sprintf(self::WHEN, 'h.changed_at') . ' AND NOT EXISTS (SELECT 1 FROM order_item_events x WHERE x.order_item_id = i.id AND (' . self::TAP . ' OR x.reason IS NOT NULL))', self::days($p));
        $groups = array_map(static fn (int $id, array $list): array => ['name' => $names[$id]] + self::stat($list), array_keys($groups), $groups);
        usort($groups, static fn (array $a, array $b): int => [$b['n'], $a['name']] <=> [$a['n'], $b['name']]);
        return ['items' => array_map(self::stat(...), $times), 'groups' => $groups, 'left_out' => $left, 'unsaved' => $unsaved];
    }

    /** A change x that someone tapped, not a cancelled order. */
    private const TAP = "x.to_status IN ('preparing', 'ready')";

    /** The first tap f was the start. Otherwise the item went straight to ready, or was started before this was recorded. */
    private const STARTED = "f.from_status <=> 'queued' AND f.to_status = 'preparing'";

    /** h: the last time an order became ready, when it wasn't undone since. Takes the values of days(). */
    private const READY_ORDERS = "(SELECT n.order_id, MAX(n.id) AS id FROM (SELECT DISTINCT order_id FROM order_status_history WHERE to_status = 'ready' AND changed_at >= ? AND changed_at < ?) r
        JOIN order_status_history n ON n.order_id = r.order_id WHERE n.to_status IN ('preparing', 'ready') GROUP BY n.order_id) l JOIN order_status_history h ON h.id = l.id AND h.to_status = 'ready'";

    /** "Hand over now" on the POS is the only way from new to picked up. */
    private const HANDED_OVER = "EXISTS (SELECT 1 FROM order_status_history n WHERE n.order_id = o.id AND n.from_status = 'new' AND n.to_status = 'picked_up')";

    /** @param array<int,int> $list how many took each number of seconds @return array{n:int, half:?int, most:?int} */
    public static function stat(array $list): array
    {
        ksort($list);
        $n = (int) array_sum($list);
        $at = static function (int $place) use ($list): int { // the time of the 1st, 2nd, ... fastest
            foreach ($list as $seconds => $count) {
                if (($place -= $count) <= 0) {
                    return $seconds;
                }
            }
            return 0;
        };
        return [
            'n' => $n,
            'half' => $n === 0 ? null : (int) round(($at(intdiv($n + 1, 2)) + $at(intdiv($n, 2) + 1)) / 2),
            'most' => $n < self::FEW ? null : $at(intdiv($n * 9 + 9, 10)),
        ];
    }

    /** "45 s", "4 min 30 s" or "1 h 5 min" */
    public static function text(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => "$seconds s",
            $seconds < 3600 => intdiv($seconds, 60) . ' min' . ($seconds % 60 ? ' ' . $seconds % 60 . ' s' : ''),
            default => number_format(intdiv($seconds, 3600)) . ' h' . (intdiv($seconds % 3600, 60) ? ' ' . intdiv($seconds % 3600, 60) . ' min' : ''),
        };
    }

    /** @return list<int|string> when the period starts and ends */
    private static function days(Period $p): array
    {
        return array_slice($p->forPayments(), 1);
    }

    /** @param list<int|string> $args */
    private static function run(string $sql, array $args): \PDOStatement
    {
        $s = Db::pdo()->prepare($sql);
        $s->execute($args);
        return $s;
    }
}
