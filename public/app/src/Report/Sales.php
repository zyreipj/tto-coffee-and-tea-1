<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Db;
use Tto\Order\Orders;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The sales figures of a period: the only calculation behind the overview, the reports and the daily summary.
 * The definitions are in docs/phases/PHASE-9.md, "What each figure means". Only stored orders, payments and refunds
 * are read, never today's menu, and nothing is changed. Amounts are in centavos.
 *
 * A sale counts on the day it was paid, a refund on the day the money went back. Orders finished before
 * payments were recorded (no payment status) count when picked up, on the day they were made.
 */
final class Sales
{
    public const LIST_LIMIT = 50;

    /** The items of order o that were sold, at their menu price with extras. In pesos. */
    private const ITEMS = '(SELECT COALESCE(SUM(i.line_total), 0) FROM order_items i WHERE i.order_id = o.id AND ' . Orders::SOLD . ')';

    private const BEFORE_PAYMENTS = "o.payment_status IS NULL AND o.status = 'picked_up'";

    /**
     * gross - discounts = sales (the payments taken), and sales - refunds = net. The days, the methods and the
     * channels each add up to the same totals; "unrecorded" is the part whose method and channel aren't counted.
     * "paid" and "average" leave out the "free" orders, which a reward paid for completely.
     * @return array{
     *   gross:int, discounts:int, sales:int, refunds:int, net:int, paid:int, free:int, average:int, unrecorded:int, unrecorded_orders:int,
     *   placed:int, picked_up:int, cancelled:int, open:int, to_pay:int, members:int,
     *   by_method: array<string,int>, refunds_by_method: array<string,int>, by_channel: array{pos:int, website:int}, refunds_by_channel: array{pos:int, website:int},
     *   days: array<string, array{gross:int, discounts:int, sales:int, refunds:int, net:int, paid:int, free:int}>,
     *   refund_kinds: list<array{reason:?string, method:string, n:int, amount:int}>, void_kinds: list<array{reason:?string, method:string, n:int, amount:int}>,
     *   correction_kinds: list<array{detail:?string, n:int, amount:int}>, voids:int, voided:int, corrections:int, corrected:int, refund_count:int
     * }
     */
    public static function forPeriod(Period $p): array
    {
        $methods = array_fill_keys(array_keys(PaymentService::METHODS), 0);
        $channels = ['pos' => 0, 'website' => 0];
        $t = ['by_method' => $methods, 'refunds_by_method' => $methods, 'by_channel' => $channels, 'refunds_by_channel' => $channels, 'unrecorded' => 0, 'unrecorded_orders' => 0];
        $days = array_fill_keys($p->dates(), ['gross' => 0, 'discounts' => 0, 'sales' => 0, 'refunds' => 0, 'net' => 0, 'paid' => 0, 'free' => 0]);
        $add = static function (array $r) use (&$days): void {
            $day = &$days[$r['day']];
            $day['gross'] += (int) $r['items'] * 100;
            $day['discounts'] += (int) $r['discount'] * 100;
            $day['sales'] += (int) $r['amount'];
        };

        foreach (self::rows('SELECT DATE(p.paid_at) AS day, p.method, o.channel, COUNT(*) AS n, SUM(p.amount_centavos) AS amount, SUM(o.discount) AS discount, SUM(' . self::ITEMS . ") AS items
             FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'paid' AND " . Period::PAYMENTS . ' GROUP BY day, p.method, o.channel', $p->forPayments()) as $r) {
            $add($r);
            $free = $r['method'] === PaymentService::REWARD;
            $days[$r['day']][$free ? 'free' : 'paid'] += (int) $r['n'];
            if (!$free) {
                $t['by_method'][$r['method']] = ($t['by_method'][$r['method']] ?? 0) + (int) $r['amount'];
                $t['by_channel'][$r['channel']] += (int) $r['amount'];
            }
        }
        foreach (self::rows('SELECT DATE(o.created_at) AS day, COUNT(*) AS n, SUM(o.total) * 100 AS amount, SUM(o.discount) AS discount, SUM(' . self::ITEMS . ') AS items
             FROM orders o WHERE ' . self::BEFORE_PAYMENTS . ' AND ' . Period::ORDERS . ' GROUP BY day', $p->forOrders()) as $r) {
            $add($r);
            $days[$r['day']]['paid'] += (int) $r['n'];
            $t['unrecorded'] += (int) $r['amount'];
            $t['unrecorded_orders'] += (int) $r['n'];
        }

        $kinds = [];
        foreach (self::rows('SELECT DATE(r.refunded_at) AS day, r.method, o.channel, r.reason, COUNT(*) AS n, SUM(r.amount_centavos) AS amount
             FROM refunds r JOIN payments p ON p.id = r.payment_id JOIN orders o ON o.id = p.order_id WHERE ' . Period::REFUNDS . ' GROUP BY day, r.method, o.channel, r.reason', $p->forPayments()) as $r) {
            $amount = (int) $r['amount'];
            $days[$r['day']]['refunds'] += $amount;
            $t['refunds_by_method'][$r['method']] = ($t['refunds_by_method'][$r['method']] ?? 0) + $amount;
            $t['refunds_by_channel'][$r['channel']] += $amount;
            $kind = &$kinds[$r['reason'] . '|' . $r['method']];
            $kind ??= ['reason' => (string) $r['reason'], 'method' => (string) $r['method'], 'n' => 0, 'amount' => 0];
            $kind['n'] += (int) $r['n'];
            $kind['amount'] += $amount;
            unset($kind);
        }
        usort($kinds, static fn (array $a, array $b): int => [$b['amount'], $b['n'], $a['reason'], $a['method']] <=> [$a['amount'], $a['n'], $b['reason'], $b['method']]);
        foreach ($days as &$day) {
            $day['net'] = $day['sales'] - $day['refunds'];
        }
        unset($day);
        $t += ['days' => $days, 'refund_kinds' => $kinds, 'refund_count' => array_sum(array_column($kinds, 'n'))];
        foreach (['gross', 'discounts', 'sales', 'refunds', 'net', 'paid', 'free'] as $k) {
            $t[$k] = (int) array_sum(array_column($days, $k));
        }
        $t['average'] = $t['paid'] > 0 ? (int) round($t['sales'] / $t['paid'] / 100) * 100 : 0;

        // Voided and corrected only on the day the payment was taken, so the payment's day is also the day it happened.
        $voids = self::rows('SELECT e.reason, p.method, COUNT(*) AS n, SUM(p.amount_centavos) AS amount ' . self::VOIDS . ' GROUP BY e.reason, p.method ORDER BY amount DESC, n DESC, e.reason, p.method', $p->forPayments());
        $fixes = self::rows('SELECT e.detail, COUNT(*) AS n, SUM(e.amount_centavos) AS amount ' . self::CORRECTIONS . ' GROUP BY e.detail ORDER BY amount DESC, n DESC, e.detail', $p->forPayments());
        $number = static fn (array $r): array => ['n' => (int) $r['n'], 'amount' => (int) $r['amount']] + $r;
        $t['void_kinds'] = array_map($number, $voids);
        $t['correction_kinds'] = array_map($number, $fixes);
        $sum = static fn (string $list, string $k): int => (int) array_sum(array_column($t[$list], $k));
        $t += ['voids' => $sum('void_kinds', 'n'), 'voided' => $sum('void_kinds', 'amount'), 'corrections' => $sum('correction_kinds', 'n'), 'corrected' => $sum('correction_kinds', 'amount')];

        $o = self::rows(
            "SELECT COUNT(*) AS placed_all, SUM(o.status = 'picked_up') AS picked_up, SUM(o.status = 'cancelled') AS cancelled, SUM(o.status IN ('new', 'preparing', 'ready')) AS open_orders,
                SUM(o.status <> 'cancelled' AND o.payment_status IN ('unpaid', 'voided')) AS to_pay
             FROM orders o WHERE " . Period::ORDERS, $p->forOrders()
        )[0];
        return $t + [
            'placed' => (int) $o['placed_all'] - (int) $o['cancelled'],
            'picked_up' => (int) $o['picked_up'],
            'cancelled' => (int) $o['cancelled'],
            'open' => (int) $o['open_orders'],
            'to_pay' => (int) $o['to_pay'],
            'members' => self::members($p),
        ];
    }

    /** A ₱0 payment that ended because its order was cancelled wasn't entered by mistake, so it isn't one of these. */
    private const VOIDS = "FROM payments p JOIN orders o ON o.id = p.order_id LEFT JOIN payment_events e ON e.payment_id = p.id AND e.event = 'voided'
        WHERE p.status = 'voided' AND NOT (p.amount_centavos = 0 AND e.reason IS NULL) AND " . Period::PAYMENTS;

    private const CORRECTIONS = "FROM payments p JOIN orders o ON o.id = p.order_id JOIN payment_events e ON e.payment_id = p.id AND e.event = 'corrected' WHERE " . Period::PAYMENTS;

    /**
     * The newest refunds, voids and corrections, up to LIST_LIMIT of each, with the payment behind them.
     * @return array{refunds: list<array<string,mixed>>, voids: list<array<string,mixed>>, corrections: list<array<string,mixed>>} each with payment_id, order_number, at, amount and what
     */
    public static function changes(Period $p): array
    {
        $end = ' LIMIT ' . self::LIST_LIMIT;
        $method = static fn (array $r): string => PaymentService::methodLabel((string) $r['method']);
        $list = static fn (array $rows, callable $what): array => array_map(static fn (array $r): array => ['payment_id' => (int) $r['payment_id'], 'order_number' => (string) $r['order_number'], 'at' => (string) $r['at'], 'amount' => (int) $r['amount'], 'what' => $what($r)], $rows);
        return [
            'refunds' => $list(self::rows('SELECT p.id AS payment_id, o.order_number, r.refunded_at AS at, r.amount_centavos AS amount, r.method, r.reason FROM refunds r JOIN payments p ON p.id = r.payment_id JOIN orders o ON o.id = p.order_id WHERE ' . Period::REFUNDS . ' ORDER BY r.refunded_at DESC, r.id DESC' . $end, $p->forPayments()),
                static fn (array $r): string => self::reason('refund', $r['reason']) . ', ' . $method($r)),
            'voids' => $list(self::rows('SELECT p.id AS payment_id, o.order_number, p.paid_at AS at, p.amount_centavos AS amount, p.method, e.reason ' . self::VOIDS . ' ORDER BY p.paid_at DESC, p.id DESC' . $end, $p->forPayments()),
                static fn (array $r): string => self::reason('void', $r['reason']) . ', ' . $method($r)),
            'corrections' => $list(self::rows('SELECT p.id AS payment_id, o.order_number, e.created_at AS at, e.amount_centavos AS amount, e.detail ' . self::CORRECTIONS . ' ORDER BY e.id DESC' . $end, $p->forPayments()),
                static fn (array $r): string => (string) $r['detail']),
        ];
    }

    public static function reason(string $kind, ?string $reason): string
    {
        return $reason === null ? 'No reason recorded' : PaymentService::reasonLabel($kind, $reason);
    }

    /**
     * The orders whose items count as sold in the period, as a query that gives their id once.
     * @return array{string, list<int|string>}
     */
    public static function soldOrders(Period $p): array
    {
        return ["SELECT p.order_id AS id FROM payments p WHERE p.status = 'paid' AND " . Period::PAYMENTS . ' UNION SELECT o.id FROM orders o WHERE ' . self::BEFORE_PAYMENTS . ' AND ' . Period::ORDERS, [...$p->forPayments(), ...$p->forOrders()]];
    }

    /** Customer accounts with at least one paid order. An order that a reward paid for completely isn't one. */
    private static function members(Period $p): int
    {
        return (int) self::rows("SELECT COUNT(DISTINCT m.customer_id) AS n FROM (SELECT o.customer_id FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'paid' AND p.method <> ? AND " . Period::PAYMENTS
            . ' UNION ALL SELECT o.customer_id FROM orders o WHERE ' . self::BEFORE_PAYMENTS . ' AND ' . Period::ORDERS . ') m', [PaymentService::REWARD, ...$p->forPayments(), ...$p->forOrders()])[0]['n'];
    }

    /** @param list<int|string> $args @return list<array<string,mixed>> */
    private static function rows(string $sql, array $args): array
    {
        $s = Db::pdo()->prepare($sql);
        $s->execute($args);
        return $s->fetchAll();
    }
}
