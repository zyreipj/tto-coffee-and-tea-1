<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Db;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * The owner's daily summary (docs/DEVELOPMENT-RULES.md): computed only from stored orders and payments for one
 * Manila day (midnight to midnight). Sales are the payments taken that day. Orders finished before
 * payments were recorded (no payment status) still count when picked up, on the day they were made,
 * so earlier days don't change and no order counts twice. Refunds count on the day they are given. Not an accounting record.
 */
final class Summary
{
    public const TOP_ITEMS = 8;

    /** The day to show: a valid Y-m-d no later than today (Manila), else today. */
    public static function day(?string $input, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $tz = new \DateTimeZone('Asia/Manila');
        $today = new \DateTimeImmutable($now->setTimezone($tz)->format('Y-m-d'), $tz);
        if ($input !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $input, $tz);
            if ($d && $d->format('Y-m-d') === $input && $d <= $today) {
                return $d;
            }
        }
        return $today;
    }

    /**
     * Amounts are in centavos.
     * @return array{
     *   placed:int, picked_up:int, paid:int, free:int, rewards:int, sales:int, average:int, unrecorded:int, cancelled:int, open:int, to_pay:int,
     *   refunds:int, net:int, refunds_by_method: array<string,int>, voids:int, corrections:int,
     *   by_method: array<string,int>, by_channel: array{pos:int, website:int},
     *   top: list<array{name:string, qty:int, amount:int}>,
     *   cancelled_orders: list<array<string,mixed>>
     * }
     */
    public static function forDay(\DateTimeImmutable $day): array
    {
        // Stored times are Manila time (the database session runs at +08:00), so the Manila day is
        // [00:00, next day 00:00).
        $from = $day->format('Y-m-d') . ' 00:00:00';
        $to = $day->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        $pdo = Db::pdo();

        $s = $pdo->prepare(
            "SELECT
                COUNT(*) AS placed_all,
                SUM(status = 'picked_up') AS picked_up,
                SUM(status = 'picked_up' AND payment_status IS NULL) AS old_sales,
                COALESCE(SUM(CASE WHEN status = 'picked_up' AND payment_status IS NULL THEN total END), 0) AS old_total,
                SUM(status = 'cancelled') AS cancelled,
                SUM(status IN ('new', 'preparing', 'ready')) AS open_orders,
                SUM(status <> 'cancelled' AND payment_status IN ('unpaid', 'voided')) AS to_pay
             FROM orders WHERE created_at >= ? AND created_at < ?"
        );
        $s->execute([$from, $to]);
        $t = $s->fetch();
        $cancelled = (int) $t['cancelled'];

        $byMethod = array_fill_keys(array_keys(PaymentService::METHODS), 0);
        $byChannel = ['pos' => 0, 'website' => 0];
        $paid = 0;
        // Rewards aren't sales, and an order that a reward paid for completely isn't in the average.
        $free = 0;
        $rewards = 0;
        $p = $pdo->prepare("SELECT p.method, o.channel, COUNT(*) AS n, SUM(p.amount_centavos) AS amount, SUM(o.discount) AS discount FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'paid' AND p.paid_at >= ? AND p.paid_at < ? GROUP BY p.method, o.channel");
        $p->execute([$from, $to]);
        foreach ($p->fetchAll() as $r) {
            $rewards += (int) $r['discount'] * 100;
            if ($r['method'] === PaymentService::REWARD) {
                $free += (int) $r['n'];
                continue;
            }
            $paid += (int) $r['n'];
            $byMethod[$r['method']] = ($byMethod[$r['method']] ?? 0) + (int) $r['amount'];
            $byChannel[$r['channel']] += (int) $r['amount'];
        }
        // Refunds count on the day the money went back, whatever day it was paid.
        $back = array_fill_keys(array_keys(PaymentService::METHODS), 0);
        $r = $pdo->prepare('SELECT method, SUM(amount_centavos) AS amount FROM refunds WHERE refunded_at >= ? AND refunded_at < ? GROUP BY method');
        $r->execute([$from, $to]);
        foreach ($r->fetchAll() as $row) {
            $back[$row['method']] = (int) $row['amount'];
        }
        $e = $pdo->prepare("SELECT COALESCE(SUM(event = 'voided'), 0) AS voids, COALESCE(SUM(event = 'corrected'), 0) AS corrections FROM payment_events WHERE created_at >= ? AND created_at < ?");
        $e->execute([$from, $to]);
        $changes = $e->fetch();
        $old = (int) $t['old_total'] * 100;
        $sales = $old + array_sum($byMethod);
        $count = (int) $t['old_sales'] + $paid;

        $top = $pdo->prepare(
            "SELECT i.product_name AS name, SUM(i.quantity) AS qty, SUM(i.line_total) AS amount
             FROM order_items i JOIN orders o ON o.id = i.order_id
             WHERE ((o.payment_status IS NULL AND o.status = 'picked_up' AND o.created_at >= ? AND o.created_at < ?)
                OR o.id IN (SELECT order_id FROM payments WHERE status = 'paid' AND paid_at >= ? AND paid_at < ?))
               -- an item taken off before paying was never sold; one taken off later was, like any refund
               AND NOT (EXISTS (SELECT 1 FROM order_item_events e WHERE e.order_item_id = i.id AND e.reason IS NOT NULL) AND NOT " . Orders::WAS_CHARGED . ")
             GROUP BY i.product_name ORDER BY qty DESC, amount DESC, name LIMIT " . self::TOP_ITEMS
        );
        $top->execute([$from, $to, $from, $to]);

        $c = $pdo->prepare(
            "SELECT order_number, created_at, total, cancelled_reason FROM orders
             WHERE status = 'cancelled' AND created_at >= ? AND created_at < ? ORDER BY created_at"
        );
        $c->execute([$from, $to]);

        return [
            'placed' => (int) $t['placed_all'] - $cancelled,
            'picked_up' => (int) $t['picked_up'],
            'paid' => $count,
            'free' => $free,
            'rewards' => $rewards,
            'sales' => $sales,
            'average' => $count > 0 ? (int) round($sales / $count / 100) * 100 : 0,
            'refunds' => array_sum($back),
            'net' => $sales - array_sum($back),
            'refunds_by_method' => $back,
            'voids' => (int) $changes['voids'],
            'corrections' => (int) $changes['corrections'],
            'unrecorded' => $old,
            'cancelled' => $cancelled,
            'open' => (int) $t['open_orders'],
            'to_pay' => (int) $t['to_pay'],
            'by_method' => $byMethod,
            'by_channel' => $byChannel,
            'top' => array_map(static fn ($r) => ['name' => (string) $r['name'], 'qty' => (int) $r['qty'], 'amount' => (int) $r['amount']], $top->fetchAll()),
            'cancelled_orders' => $c->fetchAll(),
        ];
    }
}
