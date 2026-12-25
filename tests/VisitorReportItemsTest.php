<?php
declare(strict_types=1);

// DineFlow Phase 9, Part B: items, groups, extras and preparation times. Expected figures are typed in by hand.
// Runs after VisitorReportTest, because it uses its helpers. Every sale there also checks that the items and the
// groups add up to gross sales (addsUp).

use Tto\Branch;
use Tto\Clock;
use Tto\Db;
use Tto\Migrator;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Order\Summary;
use Tto\Payment\PaymentService;
use Tto\Report\Items;
use Tto\Report\Period;
use Tto\Report\PrepTimes;
use Tto\Report\Sales;

/** @return array<string, array{list<string>, int, int, int}> groups, quantity, amount and refunds in pesos, by item */
function itemRows(array $r): array
{
    return array_combine(array_column($r['items'], 'name'), array_map(static fn (array $i): array => [$i['groups'], $i['qty'], intdiv($i['amount'], 100), intdiv($i['refunds'], 100)], $r['items']));
}

/** @return array<string, array{int, int}> quantity and amount in pesos, by group */
function groupRows(array $r): array
{
    return array_combine(array_column($r['groups'], 'name'), array_map(static fn (array $g): array => [$g['qty'], intdiv($g['amount'], 100)], $r['groups']));
}

function moveToGroup(string $item, string $slug): void
{
    Db::pdo()->prepare('UPDATE products SET category_id = (SELECT id FROM categories WHERE slug = ?) WHERE name = ?')->execute([$slug, $item]);
}

/** Runs $fn as if it was tapped at this time. */
function tappedAt(string $at, callable $fn): void
{
    $pdo = Db::pdo();
    $max = static fn (string $t): int => (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM $t")->fetchColumn();
    $was = [$max('order_item_events'), $max('order_status_history')];
    $r = $fn();
    same(true, $r['ok'], $r['message']);
    $pdo->exec("UPDATE order_item_events SET created_at = '$at' WHERE id > {$was[0]}");
    $pdo->exec("UPDATE order_status_history SET changed_at = '$at' WHERE id > {$was[1]}");
}

function tapItem(int $order, string $item, string $to, string $at, int $me): void
{
    $id = itemOf($order, $item);
    tappedAt($at, static fn (): array => OrderService::changeItem($id, (int) Db::pdo()->query("SELECT prep_version FROM order_items WHERE id = $id")->fetchColumn(), $to, new Actor('team', $me, 'kitchen')));
}

function tapOrder(int $order, string $to, string $at, int $me): void
{
    tappedAt($at, static fn (): array => OrderService::changeAllItems($order, null, $to, null, new Actor('team', $me, 'kitchen')));
}

check('ITEMS: a renamed item is one row; a moved item keeps its past sales in the old group; hidden, removed and older lines', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $pdo = Db::pdo();
    $cat = static fn (string $slug): string => (string) $pdo->query("SELECT name FROM categories WHERE slug = '$slug'")->fetchColumn();
    [$pastries, $drinks, $beans] = [$cat('pastries'), $cat('drinks'), $cat('beans')];
    $first = soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 2], ['Classic Cinnamon Roll', null, 1]]);    // ₱190 + ₱120
    soldOn('2026-12-01 10:00', $me, [['Matcha Latte', 'iced', 1, ['Oat milk']]], 'gcash', false);
    $latte = (int) $pdo->query("SELECT line_total FROM order_items WHERE product_name = 'Matcha Latte'")->fetchColumn();
    $was = Items::forPeriod(between('2026-12-01', '2026-12-01'));
    same(['Butter Croissant' => [[$pastries], 2, 190, 0], 'Matcha Latte' => [[$drinks], 1, $latte, 0], 'Classic Cinnamon Roll' => [[$pastries], 1, 120, 0]],
        array_replace(array_flip(['Butter Croissant', 'Matcha Latte', 'Classic Cinnamon Roll']), itemRows($was)));

    // The croissant gets a new name and another group, the roll is hidden, and prices change
    $pdo->exec("UPDATE products SET name = 'Plain Croissant', price = 100 WHERE name = 'Butter Croissant'");
    moveToGroup('Plain Croissant', 'beans');
    $pdo->exec("UPDATE products SET is_active = 0 WHERE name = 'Classic Cinnamon Roll'");
    same([$was['gross'], groupRows($was), array_column($was['items'], 'amount')], [Items::forPeriod(between('2026-12-01', '2026-12-01'))['gross'], groupRows(Items::forPeriod(between('2026-12-01', '2026-12-01'))), array_column(Items::forPeriod(between('2026-12-01', '2026-12-01'))['items'], 'amount')], 'the past day stays');
    truthy(isset(itemRows(Items::forPeriod(between('2026-12-01', '2026-12-01')))['Butter Croissant']), 'under the name it had then');
    soldOn('2026-12-02 09:00', $me, [['Plain Croissant', null, 3]]);                                                   // ₱300
    $both = between('2026-12-01', '2026-12-02');
    addsUp($both, 'renamed and moved');
    $r = Items::forPeriod($both);
    same([[$beans, $pastries], 5, 490, 0], itemRows($r)['Plain Croissant'], 'one row, the last name, both groups');
    same(3, count($r['items']));
    $groups = groupRows($r);
    ksort($groups);
    $want = [$beans => [3, 300], $drinks => [1, $latte], $pastries => [3, 310]];
    ksort($want);
    same($want, $groups, 'groups');
    same(0, $r['unsaved'], 'every new line has its group');
    same([['name' => 'Plain Croissant', 'qty' => 3, 'amount' => 300]], Summary::forDay(manila('2026-12-02'))['top'], 'the daily summary');

    // Lines from before the group was saved count in today's group, and the page says so
    $pdo->exec("UPDATE order_items SET category_id = NULL WHERE order_id = $first");
    $r = Items::forPeriod(between('2026-12-01', '2026-12-01'));
    same([2, [2, 190], [1, 120]], [$r['unsaved'], groupRows($r)[$beans], groupRows($r)[$pastries]]);
    // One without any link to the menu goes by its saved name
    $pdo->exec("UPDATE order_items SET product_id = NULL WHERE order_id = $first AND product_name = 'Classic Cinnamon Roll'");
    $r = Items::forPeriod($both);
    same([['Group not known'], 1, 120, 0], itemRows($r)['Classic Cinnamon Roll']);
    same([1, 120], groupRows($r)['Group not known']);
    addsUp($both, 'without a link or a group');
    asRole($me, 'manager');
    $b = reportPage('/admin/reports/items', ['from' => '2026-12-01', 'to' => '2026-12-02']);
    foreach (['This period has 2 order lines from before the group was saved', 'Group not known. Removed from the menu', 'Total, gross sales', '>Oat milk</span><b class="num">1<'] as $t) {
        truthy(str_contains($b, $t), "page shows: $t");
    }
    truthy(!str_contains(reportPage('/admin/reports/items', ['from' => '2026-12-02', 'to' => '2026-12-02']), 'before the group was saved'), 'not when the period has none');
    Clock::fix(null);
});

check('ITEMS: refunds beside the item they were for, items taken off, rewards, extras, sorting and shares', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $two = [['Butter Croissant', null, 2], ['Classic Cinnamon Roll', null, 1]];                       // ₱190 + ₱120
    $o = soldOn('2026-12-01 09:00', $me, $two, 'gcash', false, 'new');
    Clock::fix(manila('2026-12-02 09:00'));                                                            // the roll goes back the next day
    same(true, PaymentService::refundItem(paymentOf($o), itemOf($o, 'Classic Cinnamon Roll'), orderVersion($o), 'unavailable', true, aKey(), $me)['ok']);
    $o = soldOn('2026-12-01 10:00', $me, $two, null, false, 'new');                                    // this one is taken off before paying
    same(true, OrderService::removeItem($o, itemOf($o, 'Classic Cinnamon Roll'), orderVersion($o), 'unavailable', $me)['ok']);
    payFor($o, $me);
    $o = soldOn('2026-12-01 11:00', $me, [['Butter Croissant', null, 1]]);
    PaymentService::refund(paymentOf($o), 2000, 'quality', '', true, aKey(), $me);
    $one = Items::forPeriod(between('2026-12-01', '2026-12-01'));
    same([['Butter Croissant', 'Classic Cinnamon Roll'], [5, 475, 0], [1, 120, 0], 0, 2000], [array_column($one['items'], 'name'), array_slice(itemRows($one)['Butter Croissant'], 1), array_slice(itemRows($one)['Classic Cinnamon Roll'], 1), $one['refunds'], $one['other_refunds']], 'sold on the first day');
    $next = Items::forPeriod(between('2026-12-02', '2026-12-02'));
    same([0, 120], array_slice(itemRows($next)['Classic Cinnamon Roll'], 2), 'given back on the second day, with nothing sold');
    same([[], 0], [Items::top($next['items']), count($next['groups'])], 'so it is no top item');
    addsUp(between('2026-12-01', '2026-12-02'), 'items refunded and taken off');

    // By quantity: three rolls (₱360) against one expensive bag of beans
    setPrice('products', 'House Blend', 900);
    soldOn('2026-12-03 09:00', $me, [['House Blend', null, 1], ['Classic Cinnamon Roll', null, 3]]);
    $day = between('2026-12-03', '2026-12-03');
    same([['House Blend', 'Classic Cinnamon Roll'], ['Classic Cinnamon Roll', 'House Blend']], [array_column(Items::forPeriod($day)['items'], 'name'), array_column(Items::forPeriod($day, 'quantity')['items'], 'name')]);
    same(['71.4%', '28.6%', '0.0%', 'under 0.1%', '100.0%', '0.0%'], [Items::share(90000, 126000), Items::share(36000, 126000), Items::share(0, 5), Items::share(1, 100000), Items::share(5, 5), Items::share(0, 0)]);
    asRole($me, 'manager');
    $b = reportPage('/admin/reports/items', ['from' => '2026-12-03', 'to' => '2026-12-03', 'sort' => 'quantity']);
    truthy(strpos($b, '<th scope="row">Classic Cinnamon Roll') < strpos($b, '<th scope="row">House Blend') && str_contains($b, '71.4%'), 'sorted by quantity');
    truthy(str_contains($b, '?period=last7&sort=quantity') && str_contains($b, '<input type="hidden" name="sort" value="quantity">'), 'other periods keep the order');
    $b = reportPage('/admin/reports/items', ['sort' => '"><script>']);
    truthy(strpos($b, '<th scope="row">House Blend') < strpos($b, '<th scope="row">Classic Cinnamon Roll') && !str_contains($b, '"><script>'), 'an unknown order is by amount');
    truthy(str_contains(reportPage('/admin/reports/items', ['period' => 'last_month']), 'Nothing was sold in this period.'), 'an empty period');
    $b = reportPage('/admin/reports/items', ['from' => '2026-12-01', 'to' => '2026-12-02']);
    truthy(str_contains($b, 'Another ₱20 was refunded for whole orders') && preg_match('#Classic Cinnamon Roll<br>.*?data-l="Refunds">₱120<#s', $b) === 1, 'refunds');

    // Extras: once for each piece, under the last name, and also when the extra is gone
    asRole($me, 'cashier');
    soldOn('2026-12-04 09:00', $me, [['Matcha Latte', 'iced', 2, ['Oat milk', 'Extra shot']], ['Café Americano', 'iced', 1, ['Extra shot']]]);
    Db::pdo()->exec("UPDATE extras SET name = 'Espresso shot' WHERE name = 'Extra shot'");
    soldOn('2026-12-05 09:00', $me, [['Café Americano', 'iced', 1, ['Espresso shot']]]);
    $o = soldOn('2026-12-05 10:00', $me, [['Café Americano', 'iced', 1, ['Oat milk']]], null, false, 'new');
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out')['ok']);
    same([['name' => 'Espresso shot', 'qty' => 4], ['name' => 'Oat milk', 'qty' => 2]], Items::extras(between('2026-12-04', '2026-12-05')));
    addsUp(between('2026-12-04', '2026-12-05'), 'extras are part of the item');
    Clock::fix(null);
});

check('OVERVIEW: the top five items and the groups, from the same figures', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    asRole($me, 'manager');
    same(2, substr_count(reportPage('/admin'), 'Nothing sold yet.'), 'nothing yet');
    $names = ['Butter Croissant', 'Classic Cinnamon Roll', 'House Blend', 'Matcha Latte', 'Café Americano', 'Caramel Macchiato'];
    foreach ($names as $k => $name) {
        setPrice('products', $name, 600 - $k * 100);
        soldOn('2026-12-01 09:00', $me, [[$name, $k > 2 ? 'iced' : null, 1]]);                          // ₱600, 500, 400, 300, 200 and 100
    }
    $b = reportPage('/admin', ['from' => '2026-12-01', 'to' => '2026-12-01']);
    preg_match_all('#<div class="bar"><span>([^<]+)</span>.*?<b>(₱\d+)</b> · 1 sold#', $b, $m);
    same([array_slice($names, 0, 5), ['₱600', '₱500', '₱400', '₱300', '₱200']], [$m[1], $m[2]]);
    foreach (['pastries' => '52.4%</span><b class="num">₱1,100', 'drinks' => '28.6%</span><b class="num">₱600', 'beans' => '19.0%</span><b class="num">₱400'] as $slug => $t) {
        truthy(str_contains($b, Db::pdo()->query("SELECT name FROM categories WHERE slug = '$slug'")->fetchColumn() . ', ' . $t), $slug);
    }
    truthy(str_contains($b, '/admin/reports/items?from=2026-12-01&to=2026-12-01">See all items'), 'link to the list, same period');
    Clock::fix(null);
});

check('PREPARATION TIMES: counted from the taps, with undo, a late night, skipped starts, items taken off and "Hand over now"', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $cup = [['Matcha Latte', 'iced', 1], ['Butter Croissant', null, 1]];
    $empty = PrepTimes::forPeriod(between('2026-12-01', '2026-12-01'));
    same([0, null, null, 0, 0, []], [$empty['items']['all']['n'], $empty['items']['all']['half'], $empty['ready']['most'], $empty['late'], $empty['online'], $empty['groups']], 'no data');

    // A: counter. Started after 2 min; the latte takes 3 min, is undone and ready again after 10 min in all; the order is ready after 15 min: late
    $a = soldOn('2026-12-01 09:00:00', $me, $cup, 'cash', true, 'new');
    tapItem($a, 'Matcha Latte', 'preparing', '2026-12-01 09:02:00', $me);
    tapItem($a, 'Butter Croissant', 'preparing', '2026-12-01 09:03:00', $me);
    tapItem($a, 'Matcha Latte', 'ready', '2026-12-01 09:05:00', $me);
    tapItem($a, 'Butter Croissant', 'ready', '2026-12-01 09:07:00', $me);                                // 4 min; the order is ready for the first time
    tapItem($a, 'Matcha Latte', 'preparing', '2026-12-01 09:08:00', $me);
    tapItem($a, 'Matcha Latte', 'ready', '2026-12-01 09:12:00', $me);
    tapItem($a, 'Matcha Latte', 'preparing', '2026-12-01 09:13:00', $me);
    $t = PrepTimes::forPeriod(between('2026-12-01', '2026-12-01'));
    same([1, 240, 0], [$t['items']['all']['n'], $t['items']['all']['half'], $t['ready']['n']], 'undone and not ready again: only the croissant counts');
    tapItem($a, 'Matcha Latte', 'ready', '2026-12-01 09:15:00', $me);                                    // 13 min in all
    // B: counter. The croissant is never started: "All ready" for the whole order. 14 min 59 s: not late
    $b = soldOn('2026-12-01 10:00:00', $me, $cup, 'cash', true, 'new');
    tapItem($b, 'Matcha Latte', 'preparing', '2026-12-01 10:01:00', $me);
    tapOrder($b, 'ready', '2026-12-01 10:14:59', $me);                                                   // latte 13 min 59 s
    // C: online, ready exactly at its pickup time (11:00); D: one second late
    $c = soldOn('2026-12-01 11:00:00', $me, [['Butter Croissant', null, 3]], null, false, 'new');
    Db::pdo()->exec("UPDATE orders SET created_at = '2026-12-01 08:00:00' WHERE id = $c");
    tapOrder($c, 'preparing', '2026-12-01 10:50:00', $me);
    tapOrder($c, 'ready', '2026-12-01 11:00:00', $me);                                                   // 10 min
    $d = soldOn('2026-12-01 11:00:00', $me, [['Butter Croissant', null, 1]], null, false, 'new');
    Db::pdo()->exec("UPDATE orders SET created_at = '2026-12-01 09:00:00' WHERE id = $d");
    tapOrder($d, 'preparing', '2026-12-01 10:58:01', $me);
    tapOrder($d, 'ready', '2026-12-01 11:00:01', $me);                                                   // 2 min
    // E: counter, received before midnight and ready after it. F: an item is taken off after it was ready
    $e = soldOn('2026-12-01 23:50:00', $me, [['Matcha Latte', 'hot', 1]], 'cash', true, 'new');
    tapOrder($e, 'preparing', '2026-12-01 23:55:00', $me);
    tapOrder($e, 'ready', '2026-12-02 00:10:00', $me);                                                   // 15 min; 20 for the order
    $f = soldOn('2026-12-02 09:00:00', $me, $cup, null, false, 'new');
    tapItem($f, 'Butter Croissant', 'preparing', '2026-12-02 09:01:00', $me);
    tapItem($f, 'Butter Croissant', 'ready', '2026-12-02 09:02:00', $me);
    tappedAt('2026-12-02 09:03:00', static fn (): array => OrderService::removeItem($f, itemOf($f, 'Butter Croissant'), orderVersion($f), 'cancelled', $me));
    // G: handed over at once. H: finished before Phase 6, so without taps on its items
    $r = OrderService::place(linesOf($cup), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-02 10:00'], aKey(), null, null, 'pickup', ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => true]);
    $g = (int) $r['order']['id'];
    $h = soldOn('2026-12-02 10:00:00', $me, $cup, null, false, 'new');
    tapOrder($h, 'preparing', '2026-12-02 10:01:00', $me);
    tapOrder($h, 'ready', '2026-12-02 10:02:00', $me);
    $pdo = Db::pdo();
    $pdo->exec("UPDATE order_item_events SET created_at = '2026-12-02 10:00:00' WHERE order_id = $g");
    $pdo->exec("UPDATE order_status_history SET changed_at = '2026-12-02 10:00:00' WHERE order_id = $g");
    $pdo->exec("DELETE FROM order_item_events WHERE order_id = $h");
    $pdo->exec("UPDATE order_items SET prep_status = NULL WHERE order_id = $h");
    // I: started before Phase 6, finished after it: when it was started isn't known
    $i = soldOn('2026-12-02 11:00:00', $me, [['Matcha Latte', 'iced', 1]], 'cash', true, 'new');
    tapOrder($i, 'preparing', '2026-12-02 11:01:00', $me);
    $pdo->exec("DELETE FROM order_item_events WHERE order_id = $i");
    tapOrder($i, 'ready', '2026-12-02 11:30:00', $me);

    $few = static fn (int $n, ?int $half): array => ['n' => $n, 'half' => $half, 'most' => null];
    $t = PrepTimes::forPeriod(between('2026-12-01', '2026-12-01'));
    // Items: latte 780 and 839 s, croissants 240, 600 and 120 s
    same([$few(5, 600), $few(3, 780), $few(2, 360)], array_values($t['items']), 'items: all, counter, online');
    $group = static fn (string $slug): string => (string) $pdo->query("SELECT name FROM categories WHERE slug = '$slug'")->fetchColumn();
    same([['name' => $group('pastries')] + $few(3, 240), ['name' => $group('drinks')] + $few(2, 810)], $t['groups'], 'by group');
    same([$few(2, 90), $few(2, 8641)], array_values($t['started']), 'until started: 2 and 1 min; online 10,200 and 7,081 s');
    same([$few(2, 900), 1, 15], [$t['ready'], $t['late'], $t['late_minutes']], 'counter orders: 15 min and 14 min 59 s');
    same([2, 1], [$t['online'], $t['on_time']], 'exactly on time is on time');
    same(['handed' => 0, 'unstarted' => 1, 'removed' => 0, 'before' => 0], $t['left_out']);
    $t = PrepTimes::forPeriod(between('2026-12-02', '2026-12-02'));
    same([$few(1, 900), $few(1, 1200), 1, 0], [$t['items']['all'], $t['ready'], $t['late'], $t['online']], 'counted on the day it was ready');
    same(['handed' => 1, 'unstarted' => 0, 'removed' => 1, 'before' => 3], $t['left_out']);

    // Cancelling later doesn't change a past day
    $before = PrepTimes::forPeriod(between('2026-12-01', '2026-12-02'));
    same(true, OrderService::changeStatus($c, 'ready', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out')['ok']);
    same($before, PrepTimes::forPeriod(between('2026-12-01', '2026-12-02')), 'cancelled after it was ready');
    asRole($me, 'manager');
    $p = reportPage('/admin/reports/preparation', ['from' => '2026-12-01', 'to' => '2026-12-02']);
    foreach (['66.7%', '2 of 3 took 15 minutes or longer', '50.0%', '1 of 2 were ready at or before their pickup time', '<th scope="row">All items</th><td class="num" data-l="Half within">11 min 30 s</td><td class="num" data-l="9 of 10 within">–</td><td class="num" data-l="Measured">6</td>', 'Orders handed over at once', 'Items from before times were recorded', 'They measure taps, not work'] as $text) {
        truthy(str_contains($p, $text), "page shows: $text");
    }
    foreach (['Ana Reyes', '0917 123'] as $private) {
        truthy(!str_contains($p, $private), 'no customer details');
    }
    truthy(str_contains(reportPage('/admin/reports/preparation', ['period' => 'last_month']), 'No preparation times were recorded in this period.'), 'an empty period');
    \Tto\Settings::set('kitchen_late_minutes', '14', $me);
    same(2, PrepTimes::forPeriod(between('2026-12-01', '2026-12-01'))['late'], 'the setting decides');
    Clock::fix(null);
});

check('PREPARATION TIMES: the middle, 9 out of 10, and times in words', function () {
    same([['n' => 0, 'half' => null, 'most' => null], ['n' => 9, 'half' => 5, 'most' => null], ['n' => 10, 'half' => 6, 'most' => 9], ['n' => 11, 'half' => 6, 'most' => 10]],
        array_map(static fn (int $n): array => PrepTimes::stat($n === 0 ? [] : array_fill_keys(range(1, $n), 1)), [0, 9, 10, 11])); // 5.5 is rounded up
    same(['n' => 100, 'half' => 60, 'most' => 60], PrepTimes::stat([3600 => 10, 60 => 90]), 'one in ten took an hour');
    same(['n' => 100, 'half' => 60, 'most' => 3600], PrepTimes::stat([3600 => 11, 60 => 89]));
    same(['0 s', '59 s', '1 min', '4 min 30 s', '59 min 59 s', '1 h', '2 h 5 min', '1,000 h'], array_map(PrepTimes::text(...), [0, 59, 60, 270, 3599, 3600, 7530, 3600000]));
});

check('ITEMS AND PREPARATION, BRANCH: another branch is never in these figures', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    foreach ([1, 4] as $k => $qty) {
        $o[$k] = soldOn('2026-12-01 09:00', $me, [['Matcha Latte', 'iced', $qty, ['Oat milk']], ['Butter Croissant', null, $qty]], 'cash', true, 'new');
        tapOrder($o[$k], 'preparing', '2026-12-01 09:01:00', $me);
        tapOrder($o[$k], 'ready', '2026-12-01 09:0' . (2 + $k) . ':00', $me);
        same(true, PaymentService::refundItem(paymentOf($o[$k]), itemOf($o[$k], 'Butter Croissant'), orderVersion($o[$k]), 'unavailable', true, aKey(), $me)['ok']);
        Db::pdo()->exec("UPDATE order_item_events SET created_at = '2026-12-01 09:05:00' WHERE reason IS NOT NULL");
    }
    $pdo = Db::pdo();
    $pdo->exec("INSERT INTO branches (code, name) VALUES ('second', 'Second branch')");
    $two = (int) $pdo->lastInsertId();
    $pdo->exec("UPDATE orders SET branch_id = $two WHERE id = {$o[1]}");
    $pdo->exec("UPDATE payments SET branch_id = $two WHERE order_id = {$o[1]}");
    foreach ([[Branch::currentId(), 1, 95, 60], [$two, 4, 380, 120]] as [$branch, $qty, $back, $seconds]) {
        $p = Period::ofDay(manila('2026-12-01'), $branch);
        $i = Items::forPeriod($p);
        same([$qty, $back], [itemRows($i)['Matcha Latte'][1], itemRows($i)['Butter Croissant'][3]]);
        same([Sales::forPeriod($p)['gross'], [['name' => 'Oat milk', 'qty' => $qty]]], [$i['gross'], Items::extras($p)]);
        $t = PrepTimes::forPeriod($p);
        same([1, $seconds, 1, 1], [$t['items']['all']['n'], $t['items']['all']['half'], $t['ready']['n'], $t['left_out']['removed']]);
    }
    Clock::fix(null);
});

check('REPORT INDEXES: added, undone and added again; the groups and every figure stay the same', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $o = soldOn('2026-12-01 09:00', $me, [['Matcha Latte', 'iced', 1], ['Butter Croissant', null, 1]], 'cash', true, 'new');
    tapOrder($o, 'preparing', '2026-12-01 09:01:00', $me);
    tapOrder($o, 'ready', '2026-12-01 09:03:00', $me);
    $pdo = Db::pdo();
    $names = ['order_item_events_status_date', 'order_status_history_status_date', 'payment_events_created_at'];
    $has = static fn (): array => $pdo->query("SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND INDEX_NAME IN ('" . implode("', '", $names) . "') ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    $day = between('2026-12-01', '2026-12-01');
    $all = static fn (): array => [Items::forPeriod($day), PrepTimes::forPeriod($day), Sales::forPeriod($day), $pdo->query('SELECT category_id FROM order_items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN), $pdo->query('CHECKSUM TABLE order_items, order_item_events, order_status_history, payment_events, payments')->fetchAll()];
    $was = $all();
    truthy(!in_array(null, $was[3], true), 'each new line has its group');
    same($names, $has());
    foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . '/scripts/undo/0027_add_report_fields.sql')) as $sql) {
        $pdo->exec($sql);
    }
    same([[], $was], [$has(), $all()], 'undone');
    same(['0027_add_report_fields.sql'], (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate());
    same([$names, $was], [$has(), $all()], 'upgraded again');
    Clock::fix(null);
});
