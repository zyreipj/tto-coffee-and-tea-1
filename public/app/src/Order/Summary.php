<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Db;
use Tto\Report\Items;
use Tto\Report\Period;
use Tto\Report\Sales;

defined('TTO_PUBLIC') || exit;

/**
 * The daily summary, for closing one Manila day (docs/DEVELOPMENT-RULES.md). Its figures are Report\Sales for that day, so
 * they can't differ from the reports. Not an accounting record.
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
     * Sales::forPeriod() for one day, plus the top items and the cancelled orders. Amounts are in centavos, except in "top" and "cancelled_orders".
     * @param ?int $branch null for the current branch
     * @return array<string,mixed> also with rewards:int (the discounts), top: list<array{name:string, qty:int, amount:int}>, cancelled_orders: list<array<string,mixed>>
     */
    public static function forDay(\DateTimeImmutable $day, ?int $branch = null): array
    {
        $p = Period::ofDay($day, $branch);
        $s = Sales::forPeriod($p);
        $c = Db::pdo()->prepare(
            "SELECT o.order_number, o.created_at, o.total, o.cancelled_reason FROM orders o
             WHERE o.status = 'cancelled' AND " . Period::ORDERS . ' ORDER BY o.created_at'
        );
        $c->execute($p->forOrders());
        return $s + [
            'rewards' => $s['discounts'],
            'top' => array_map(static fn (array $i): array => ['name' => $i['name'], 'qty' => $i['qty'], 'amount' => intdiv($i['amount'], 100)], Items::top(Items::forPeriod($p, 'quantity')['items'], self::TOP_ITEMS)),
            'cancelled_orders' => $c->fetchAll(),
        ];
    }
}
