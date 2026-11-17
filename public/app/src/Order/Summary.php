<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * The owner's daily summary (docs/DEVELOPMENT-RULES.md): computed only from stored orders for one
 * Manila day (midnight to midnight). Picked-up orders count as sales; cancelled orders are listed
 * separately. Payment is taken at the counter, so this is an order summary, not an accounting record.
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
     * @return array{
     *   placed:int, picked_up:int, sales:int, average:int, cancelled:int, open:int,
     *   top: list<array{name:string, qty:int, amount:int}>,
     *   cancelled_orders: list<array<string,mixed>>
     * }
     */
    public static function forDay(\DateTimeImmutable $day): array
    {
        // Stored times are Manila time (the database session runs at +08:00), so the Manila day is
        // [00:00, next day 00:00) on created_at.
        $from = $day->format('Y-m-d') . ' 00:00:00';
        $to = $day->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        $pdo = Db::pdo();

        $s = $pdo->prepare(
            "SELECT
                COUNT(*) AS placed_all,
                SUM(status = 'picked_up') AS picked_up,
                COALESCE(SUM(CASE WHEN status = 'picked_up' THEN total END), 0) AS sales,
                SUM(status = 'cancelled') AS cancelled,
                SUM(status IN ('new', 'preparing', 'ready')) AS open_orders
             FROM orders WHERE created_at >= ? AND created_at < ?"
        );
        $s->execute([$from, $to]);
        $t = $s->fetch();
        $placedAll = (int) $t['placed_all'];
        $pickedUp = (int) $t['picked_up'];
        $sales = (int) $t['sales'];
        $cancelled = (int) $t['cancelled'];

        $top = $pdo->prepare(
            "SELECT i.product_name AS name, SUM(i.quantity) AS qty, SUM(i.line_total) AS amount
             FROM order_items i JOIN orders o ON o.id = i.order_id
             WHERE o.status = 'picked_up' AND o.created_at >= ? AND o.created_at < ?
             GROUP BY i.product_name ORDER BY qty DESC, amount DESC, name LIMIT " . self::TOP_ITEMS
        );
        $top->execute([$from, $to]);

        $c = $pdo->prepare(
            "SELECT order_number, created_at, total, cancelled_reason FROM orders
             WHERE status = 'cancelled' AND created_at >= ? AND created_at < ? ORDER BY created_at"
        );
        $c->execute([$from, $to]);

        return [
            'placed' => $placedAll - $cancelled,
            'picked_up' => $pickedUp,
            'sales' => $sales,
            'average' => $pickedUp > 0 ? (int) round($sales / $pickedUp) : 0,
            'cancelled' => $cancelled,
            'open' => (int) $t['open_orders'],
            'top' => array_map(static fn ($r) => ['name' => (string) $r['name'], 'qty' => (int) $r['qty'], 'amount' => (int) $r['amount']], $top->fetchAll()),
            'cancelled_orders' => $c->fetchAll(),
        ];
    }
}
