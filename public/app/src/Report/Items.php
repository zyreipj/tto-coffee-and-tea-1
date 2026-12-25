<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Db;
use Tto\Order\Orders;

defined('TTO_PUBLIC') || exit;

/**
 * What was sold in a period, by item, by menu group and by extra (docs/phases/PHASE-9.md, "Items and groups").
 * It reads the same orders and items as gross sales in Report\Sales, so the items and the groups each add up to
 * it exactly. Amounts are in centavos, before discounts and refunds.
 */
final class Items
{
    public const TOP = 5;

    /** @var array<string,string> what the lists can be sorted by, for the address ("?sort=quantity") */
    public const SORTS = ['amount' => 'Amount', 'quantity' => 'Quantity'];

    /** The group saved with the line, or for an older line the group its item is in today. For items i and products m. */
    public const GROUP = 'COALESCE(i.category_id, m.category_id)';

    /**
     * An item is one row, under the last name it was sold with in the period. One with no link to the menu goes by
     * its saved name. An item that only got money back in the period has quantity 0.
     * @param string $sort a key of SORTS @return array{
     *   items: list<array{name:string, on_menu:bool, groups:list<string>, qty:int, amount:int, refunds:int}>,
     *   groups: list<array{name:string, qty:int, amount:int}>,
     *   gross:int, qty:int, refunds:int, other_refunds:int, unsaved:int
     * } groups of an item: the latest first. refunds: only those given for one item; other_refunds: the rest.
     *   unsaved: how many order lines were made before the group was saved
     */
    public static function forPeriod(Period $p, string $sort = 'amount'): array
    {
        [$sold, $args] = Sales::soldOrders($p);
        $names = self::groupNames();
        $items = $groups = [];
        $t = ['gross' => 0, 'qty' => 0, 'refunds' => 0, 'other_refunds' => 0, 'unsaved' => 0];
        $which = 'i.product_id, IF(i.product_id IS NULL, i.product_name, NULL) AS own_name, ' . self::GROUP . ' AS group_id, ' . self::lastName('i.id', 'i.product_name');
        $new = static fn (array $r): array => ['name' => '', 'on_menu' => $r['product_id'] !== null, 'groups' => [], 'qty' => 0, 'amount' => 0, 'refunds' => 0, 'last' => ''];
        $groupOf = static fn (array $r): int => isset($names[(int) $r['group_id']]) ? (int) $r['group_id'] : 0;
        $key = static fn (array $r): string => $r['product_id'] === null ? 'name ' . mb_strtolower((string) $r['own_name']) : 'id ' . $r['product_id'];

        foreach (self::rows("SELECT $which, SUM(i.quantity) AS qty, SUM(i.line_total) AS amount, SUM(i.category_id IS NULL) AS unsaved
             FROM ($sold) sold JOIN order_items i ON i.order_id = sold.id LEFT JOIN products m ON m.id = i.product_id
             WHERE " . Orders::SOLD . ' GROUP BY i.product_id, own_name, group_id', $args) as $r) {
            [$qty, $amount, $group] = [(int) $r['qty'], (int) $r['amount'] * 100, $groupOf($r)];
            $item = $items[$key($r)] ?? $new($r);
            $item['qty'] += $qty;
            $item['amount'] += $amount;
            $item['last'] = max($item['last'], (string) $r['last_sold']);
            $item['groups'][$group] = max($item['groups'][$group] ?? '', (string) $r['last_sold']);
            $items[$key($r)] = $item;
            $groups[$group] ??= ['name' => $names[$group], 'qty' => 0, 'amount' => 0];
            $groups[$group]['qty'] += $qty;
            $groups[$group]['amount'] += $amount;
            $t['qty'] += $qty;
            $t['gross'] += $amount;
            $t['unsaved'] += (int) $r['unsaved'];
        }
        // Money given back in the period, on the day it went back, like every refund.
        foreach (self::rows("SELECT $which, SUM(r.amount_centavos) AS amount FROM refunds r JOIN payments p ON p.id = r.payment_id
             LEFT JOIN order_items i ON i.id = r.order_item_id LEFT JOIN products m ON m.id = i.product_id
             WHERE " . Period::REFUNDS . ' GROUP BY i.id IS NULL, i.product_id, own_name, group_id', $p->forPayments()) as $r) {
            if ($r['last_sold'] === null) {
                $t['other_refunds'] += (int) $r['amount'];
                continue;
            }
            $item = $items[$key($r)] ?? $new($r);
            $item['refunds'] += (int) $r['amount'];
            if ($item['qty'] === 0) { // sold earlier
                $item['last'] = max($item['last'], (string) $r['last_sold']);
                $item['groups'][$groupOf($r)] = (string) $r['last_sold'];
            }
            $items[$key($r)] = $item;
            $t['refunds'] += (int) $r['amount'];
        }

        $items = array_map(static function (array $item) use ($names): array {
            arsort($item['groups'], SORT_STRING);
            $item['groups'] = array_map(static fn (int $id): string => $names[$id], array_keys($item['groups']));
            $item['name'] = self::nameIn($item['last']);
            unset($item['last']);
            return $item;
        }, array_values($items));
        return ['items' => self::sorted($items, $sort), 'groups' => self::sorted(array_values($groups), $sort)] + $t;
    }

    /** The first items that were sold in the period. @param list<array<string,mixed>> $items from forPeriod() @return list<array<string,mixed>> */
    public static function top(array $items, int $n = self::TOP): array
    {
        return array_slice(array_values(array_filter($items, static fn (array $i): bool => $i['qty'] > 0)), 0, $n);
    }

    /** How often each extra was sold: once for each piece of the item it was on. Its price is already in the item's amount. @return list<array{name:string, qty:int}> */
    public static function extras(Period $p): array
    {
        [$sold, $args] = Sales::soldOrders($p);
        $rows = self::rows('SELECT x.extra_id, IF(x.extra_id IS NULL, x.extra_name, NULL) AS own_name, SUM(i.quantity) AS qty, ' . self::lastName('x.order_item_id', 'x.extra_name') . "
             FROM ($sold) sold JOIN order_items i ON i.order_id = sold.id JOIN order_item_extras x ON x.order_item_id = i.id
             WHERE " . Orders::SOLD . ' GROUP BY x.extra_id, own_name', $args);
        $out = array_map(static fn (array $r): array => ['name' => self::nameIn((string) $r['last_sold']), 'qty' => (int) $r['qty']], $rows);
        usort($out, static fn (array $a, array $b): int => [$b['qty'], $a['name']] <=> [$a['qty'], $b['name']]);
        return $out;
    }

    /** @return array<int,string> every group's name today, also of hidden ones, and 0 for a line whose group isn't known */
    public static function groupNames(): array
    {
        return [0 => 'Group not known'] + Db::pdo()->query('SELECT id, name FROM categories')->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    /** "12.5%" */
    public static function share(int $part, int $whole): string
    {
        $percent = $whole > 0 ? $part / $whole * 100 : 0;
        return $percent > 0 && $percent < 0.05 ? 'under 0.1%' : number_format($percent, 1) . '%';
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private static function sorted(array $rows, string $sort): array
    {
        [$first, $then] = $sort === 'quantity' ? ['qty', 'amount'] : ['amount', 'qty'];
        usort($rows, static fn (array $a, array $b): int => [$b[$first], $b[$then], $b['refunds'] ?? 0, $a['name']] <=> [$a[$first], $a[$then], $a['refunds'] ?? 0, $b['name']]);
        return $rows;
    }

    /** SQL for last_sold: the name on the newest line, with that line's id in front so the newest is the highest. */
    private static function lastName(string $id, string $name): string
    {
        return "MAX(CONCAT(LPAD($id, 10, '0'), $name)) AS last_sold";
    }

    private static function nameIn(string $lastSold): string
    {
        return substr($lastSold, 10);
    }

    /** @param list<int|string> $args @return list<array<string,mixed>> */
    private static function rows(string $sql, array $args): array
    {
        $s = Db::pdo()->prepare($sql);
        $s->execute($args);
        return $s->fetchAll();
    }
}
