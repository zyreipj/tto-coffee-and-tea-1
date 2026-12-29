<?php
declare(strict_types=1);

// DineFlow Phase 9, Part A: the period, the sales figures, the overview, the Reports page and the matching check for
// a period. Expected amounts are typed in by hand. Runs last: uses the helpers of the order, payment and reward tests.

use Tto\App;
use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Http\Request;
use Tto\Order\OrderService;
use Tto\Order\Summary;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;
use Tto\Report\Items;
use Tto\Report\Period;
use Tto\Report\Sales;

/** @param array<string,string> $q */
function reportPage(string $path, array $q = []): string
{
    $r = App::handle(new Request('GET', $path, [], $q));
    same(200, $r->status, $path);
    return html_entity_decode($r->body);
}

function between(string $from, string $to): Period
{
    $p = Period::fromQuery(['from' => $from, 'to' => $to], manila('2027-12-31 12:00'));
    same(null, $p->problem);
    return $p;
}

/**
 * An order made at this time in Manila, paid at once unless $method is null.
 * @param list<array{0:string, 1:?string, 2:int}> $items
 */
function soldOn(string $at, int $me, array $items, ?string $method = 'cash', bool $counter = true, string $to = 'picked_up', ?int $customer = null, ?string $reward = null): int
{
    Clock::fix(manila($at));
    $pay = $method === 'cash' ? ['method' => 'cash', 'cash_given' => 10000000, 'reference' => null, 'confirmed' => false] : ($method === 'reward' ? NOTHING_TO_PAY : GCASH);
    $r = OrderService::place(linesOf($items), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => substr($at, 0, 16)], aKey(), $customer, null, 'pickup',
        $counter ? ['user_id' => $me, 'device_id' => null, 'payment' => $pay, 'hand_over' => false] : null, $reward === null ? null : ['id' => rewardId($reward), 'code' => null]);
    truthy($r['order'] !== null, (string) $r['error']);
    $o = (int) $r['order']['id'];
    Db::pdo()->prepare('UPDATE orders SET created_at = ? WHERE id = ?')->execute([PaymentService::now(), $o]);
    if (!$counter && $method !== null) {
        $p = PaymentService::record($o, $pay, aKey(), $me, null, 'pos');
        same(true, $p['ok'], $p['message']);
    }
    foreach (['new' => [], 'picked_up' => [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']]][$to] as [$a, $b]) {
        $s = OrderService::changeStatus($o, $a, $b, 'team', $me, 'orders_screen');
        same(true, $s['ok'], $s['message'] ?? "$a to $b");
    }
    return $o;
}

/** Every way of adding up a period gives the same totals, and one day is the daily summary of that day. @return array<string,mixed> */
function addsUp(Period $p, string $what = ''): array
{
    $s = Sales::forPeriod($p);
    $raw = static function (string $sql) use ($p): int {
        $q = Db::pdo()->prepare($sql);
        $q->execute($p->forPayments());
        return (int) $q->fetchColumn();
    };
    same($raw("SELECT SUM(amount_centavos) FROM payments WHERE status = 'paid' AND branch_id = ? AND paid_at >= ? AND paid_at < ?") + $s['unrecorded'], $s['sales'], "$what: sales are the payments");
    same($s['sales'], $s['gross'] - $s['discounts'], "$what: gross sales minus discounts");
    same($s['net'], $s['sales'] - $s['refunds'], "$what: net sales");
    foreach (['by_method' => 'refunds_by_method', 'by_channel' => 'refunds_by_channel'] as $sales => $refunds) {
        same([$s['sales'], $s['refunds']], [array_sum($s[$sales]) + $s['unrecorded'], array_sum($s[$refunds])], "$what: $sales");
    }
    same($p->dates(), array_keys($s['days']), "$what: a row for each day");
    $total = array_fill_keys(['gross', 'discounts', 'sales', 'refunds', 'net', 'paid', 'free'], 0);
    foreach ($s['days'] as $date => $d) {
        $one = Summary::forDay(manila($date), $p->branch);
        foreach ($total as $k => $_) {
            $total[$k] += $d[$k];
            same($one[$k], $d[$k], "$what: $k on $date is the daily summary's");
        }
    }
    same($total, array_intersect_key($s, $total), "$what: the days");
    $i = Items::forPeriod($p);
    same([$s['gross'], $s['gross'], $s['gross']], [$i['gross'], array_sum(array_column($i['items'], 'amount')), array_sum(array_column($i['groups'], 'amount'))], "$what: the items and the groups");
    same([$i['qty'], $i['qty']], [array_sum(array_column($i['items'], 'qty')), array_sum(array_column($i['groups'], 'qty'))], "$what: quantities");
    same([$s['refunds'], $i['refunds']], [$i['refunds'] + $i['other_refunds'], array_sum(array_column($i['items'], 'refunds'))], "$what: refunds of items and others");
    same([$s['refunds'], $s['refund_count']], [array_sum(array_column($s['refund_kinds'], 'amount')), array_sum(array_column($s['refund_kinds'], 'n'))], "$what: refunds by reason");
    return $s;
}

/** The two days of the worked example in the plan. @return int who sold everything */
function workedExample(): int
{
    $me = posSession();
    foreach (['Butter Croissant' => 300, 'Classic Cinnamon Roll' => 250, 'Caramel Macchiato' => 120, 'Matcha Latte' => 80, 'Classic Spanish Latte' => 330, 'Café Americano' => 90] as $name => $price) {
        setPrice('products', $name, $price);
    }
    $first = soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 1]]);
    soldOn('2026-12-01 09:30', $me, [['Classic Cinnamon Roll', null, 1]], 'gcash', false);
    // ₱200, and the ₱80 item is taken off before paying
    $o = soldOn('2026-12-01 10:00', $me, [['Caramel Macchiato', 'iced', 1], ['Matcha Latte', 'iced', 1]], null, false, 'new');
    same(true, OrderService::removeItem($o, itemOf($o, 'Matcha Latte'), orderVersion($o), 'unavailable', $me)['ok']);
    same(true, PaymentService::record($o, ['method' => 'cash', 'cash_given' => 12000, 'reference' => null, 'confirmed' => false], aKey(), $me, null, 'pos')['ok']);
    // Recorded as cash by mistake, voided, then paid by GCash
    $o = soldOn('2026-12-01 11:00', $me, [['Classic Spanish Latte', 'hot', 1]]);
    same(true, PaymentService::void(paymentOf($o), 'wrong_method', '', false, $me)['ok']);
    payFor($o, $me);
    $o = soldOn('2026-12-01 12:00', $me, [['Café Americano', 'iced', 1]], null, false, 'new');
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out')['ok']);
    Clock::fix(manila('2026-12-02 09:00'));
    same(true, PaymentService::refund(paymentOf($first), 10000, 'quality', '', true, aKey(), $me)['ok']);
    return $me;
}

check('REPORTS, THE WORKED EXAMPLE of the approved plan, with the amounts typed in by hand', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = workedExample();
    foreach ([
        // gross, discounts, sales, refunds, net, paid orders, cash and GCash after refunds, average, voids, voided, cancelled
        ['2026-12-01', '2026-12-01', [100000, 0, 100000, 0, 100000, 4, 42000, 58000, 25000, 1, 33000, 1]],
        ['2026-12-02', '2026-12-02', [0, 0, 0, 10000, -10000, 0, -10000, 0, 0, 0, 0, 0]],
        ['2026-12-01', '2026-12-02', [100000, 0, 100000, 10000, 90000, 4, 32000, 58000, 25000, 1, 33000, 1]],
    ] as [$from, $to, $want]) {
        $s = addsUp(between($from, $to), "$from to $to");
        same($want, [$s['gross'], $s['discounts'], $s['sales'], $s['refunds'], $s['net'], $s['paid'], $s['by_method']['cash'] - $s['refunds_by_method']['cash'], $s['by_method']['gcash'] - $s['refunds_by_method']['gcash'], $s['average'], $s['voids'], $s['voided'], $s['cancelled']], "$from to $to");
    }
    same([], Reconciliation::forPeriod(between('2026-12-01', '2026-12-02')));
    asRole($me, 'manager');
    $b = reportPage('/admin/reports', ['from' => '2026-12-01', 'to' => '2026-12-02']);
    foreach (['Gross sales' => '₱1,000', 'Discounts' => '₱0', 'Sales' => '₱1,000', 'Refunds' => '−₱100', 'Net sales' => '₱900', 'Average order' => '₱250', 'Cancelled' => '1'] as $label => $amount) {
        truthy(preg_match('#<div class="line"><span>(<b>)?' . $label . '(</b>)?<br>.*?</span></span><b class="num">' . preg_quote($amount, '#') . '</b></div>#', $b) === 1, "$label is $amount on the page");
    }
    truthy(preg_match('#<th scope="row">Wed 2 Dec.*?data-l="Net sales">−₱100<#s', $b) === 1, 'the second day is negative');
    truthy(str_contains($b, 'Voided payments: 1, ₱330') && str_contains($b, 'Wrong payment method, Cash') && str_contains($b, 'Quality problem, Cash') && str_contains($b, 'Payments and orders match.'), 'voids and refunds');
    $b = reportPage('/admin', ['from' => '2026-12-01', 'to' => '2026-12-02']);
    truthy(preg_match('#Net sales</span><b>₱900</b>.*?Sales</span><b>₱1,000</b>.*?Paid orders</span><b>4</b>.*?Average order</span><b>₱250</b>#s', $b) === 1 && str_contains($b, '?from=2026-12-01&to=2026-12-02">See the full report'), 'overview');
    Clock::fix(null);
});

check('REPORTS, PERIODS: every choice, month ends, 29 February, 366 and 367 days, and wrong dates', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $of = static function (array $q, string $now): array {
        $p = Period::fromQuery($q, new DateTimeImmutable($now, new DateTimeZone('Asia/Manila')));
        return [$p->first->format('Y-m-d'), $p->last->format('Y-m-d'), $p->days(), $p->problem];
    };
    foreach ([
        ['2026-12-25 14:00', [], '2026-12-25', '2026-12-25', 1],
        ['2026-12-25 14:00', ['period' => 'today'], '2026-12-25', '2026-12-25', 1],
        ['2027-01-01 00:00', ['period' => 'yesterday'], '2026-12-31', '2026-12-31', 1],
        ['2027-01-03 00:00', ['period' => 'last7'], '2026-12-28', '2027-01-03', 7],
        ['2026-12-31 23:59', ['period' => 'month'], '2026-12-01', '2026-12-31', 31],
        ['2026-12-01 00:00', ['period' => 'month'], '2026-12-01', '2026-12-01', 1],
        ['2026-12-31 12:00', ['period' => 'last_month'], '2026-11-01', '2026-11-30', 30],
        ['2027-01-31 12:00', ['period' => 'last_month'], '2026-12-01', '2026-12-31', 31],
        ['2027-03-31 12:00', ['period' => 'last_month'], '2027-02-01', '2027-02-28', 28],
        ['2028-03-31 12:00', ['period' => 'last_month'], '2028-02-01', '2028-02-29', 29],
        ['2028-03-01 12:00', ['from' => '2028-02-29', 'to' => '2028-02-29'], '2028-02-29', '2028-02-29', 1],
        ['2028-03-01 12:00', ['from' => '2027-03-02', 'to' => '2028-03-01'], '2027-03-02', '2028-03-01', 366],
        ['2026-12-25 12:00', ['from' => '2026-12-25', 'to' => '2026-12-25'], '2026-12-25', '2026-12-25', 1],
    ] as [$now, $q, $first, $last, $days]) {
        same([$first, $last, $days, null], $of($q, $now), json_encode($q) . " on $now");
    }
    foreach ([
        'Choose at most 366 days. Today is shown.' => ['from' => '2025-12-23', 'to' => '2026-12-24'],
        'The first date is after the last one. Today is shown.' => ['from' => '2026-12-24', 'to' => '2026-12-01'],
        'Choose dates up to today. Today is shown.' => ['from' => '2026-12-20', 'to' => '2026-12-26'],
        'Choose both dates. Today is shown.' => ['from' => '2026-12-20'],
        "That period isn't available. Today is shown." => ['period' => 'always'],
    ] as $message => $q) {
        same(['2026-12-25', '2026-12-25', 1, $message], $of($q, '2026-12-25 14:00'));
    }
    foreach (['2026-02-29', '2026-13-01', '1 Dec 2026', "2026-12-01' OR 1=1", '2026-12-1', "2026-12-01\n", '0000-00-00'] as $bad) {
        same("That isn't a date. Today is shown.", $of(['from' => $bad, 'to' => '2026-12-02x'], '2026-12-25 14:00')[3], $bad);
    }
    same('2026-12-02', Period::fromQuery([], new DateTimeImmutable('2026-12-01 17:00', new DateTimeZone('UTC')))->last->format('Y-m-d'), 'today is the day in Manila');
    same(['2026-12-25', '2026-12-25', 1, null], $of(['period' => 'today', 'from' => 'x', 'to' => 'y'], '2026-12-25 14:00'), 'a named period goes first');

    ownerSession();
    Clock::fix(manila('2026-12-25 14:00'));
    $labels = ['today' => 'Today, Friday 25 December 2026', 'last7' => 'Last 7 days, 19 December to 25 December 2026', 'last_month' => 'Last month, 1 November to 30 November 2026'];
    foreach ($labels as $k => $label) {
        foreach (['/admin', '/admin/reports'] as $path) {
            $b = reportPage($path, ['period' => $k]);
            truthy(str_contains($b, $label) && preg_match('#aria-current="true">' . Period::CHOICES[$k] . '</a>#', $b) === 1 && !str_contains($b, 'role="alert"'), "$path $k");
        }
    }
    truthy(str_contains(reportPage('/admin'), $labels['today']), 'the overview opens on today');
    $b = reportPage('/admin/reports', ['from' => '2026-12-24', 'to' => '2026-12-01']);
    truthy(str_contains($b, 'The first date is after the last one. Today is shown.') && str_contains($b, $labels['today']) && str_contains($b, 'value="2026-12-25"'), 'a clear message, and today');
    truthy(str_contains(reportPage('/admin/reports', ['from' => '"><script>', 'to' => 'x']), "That isn't a date."), 'never shown back');
    Clock::fix(null);
});

check('REPORTS, MIDNIGHT: a payment, an order and a refund at 23:59:59 and at 00:00:00 are on different days', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $a = soldOn('2026-11-30 10:00', $me, [['Butter Croissant', null, 1]]);
    $b = soldOn('2026-11-30 10:00', $me, [['Butter Croissant', null, 2]]);
    PaymentService::refund(paymentOf($a), 1000, 'quality', '', true, aKey(), $me);
    PaymentService::refund(paymentOf($b), 2000, 'quality', '', true, aKey(), $me);
    foreach ([[$a, '2026-11-30 23:59:59'], [$b, '2026-12-01 00:00:00']] as [$o, $at]) {
        Db::pdo()->exec("UPDATE orders SET created_at = '$at' WHERE id = $o");
        Db::pdo()->exec("UPDATE refunds SET refunded_at = '$at' WHERE payment_id = " . paymentOf($o));
        Db::pdo()->exec("UPDATE payments SET paid_at = '$at' WHERE order_id = $o");
    }
    $of = static fn (string $from, string $to): array => array_values(array_intersect_key(addsUp(between($from, $to)), array_flip(['sales', 'refunds', 'placed'])));
    same([[1, 9500, 1000], [1, 19000, 2000], [2, 28500, 3000], [0, 0, 0]], array_map(static function (array $d) use ($of): array {
        [$x, $y, $z] = [Sales::forPeriod(between(...$d))['placed'], Sales::forPeriod(between(...$d))['sales'], Sales::forPeriod(between(...$d))['refunds']];
        $of(...$d);
        return [$x, $y, $z];
    }, [['2026-11-01', '2026-11-30'], ['2026-12-01', '2026-12-31'], ['2026-11-30', '2026-12-01'], ['2026-12-02', '2026-12-02']]));
    Clock::fix(null);
});

/** November 2026 with every kind of case, and the first two days of December. @return int who sold everything */
function wholeMonth(): int
{
    [$me, $ana] = rewardSession(500);
    givePoints($ana, $me, 500);
    $pay = static fn (int $o): int => paymentOf($o);
    $refund = static function (string $at, int $o, ?int $amount, string $reason) use ($me): void {
        Clock::fix(manila($at));
        $r = PaymentService::refund(paymentOf($o), $amount ?? (int) Db::pdo()->query("SELECT total * 100 FROM orders WHERE id = $o")->fetchColumn(), $reason, '', true, aKey(), $me);
        same(true, $r['ok'], $r['message']);
    };
    $roll = [['Classic Cinnamon Roll', null, 1]];      // ₱120
    $two = [['Butter Croissant', null, 2], ['Classic Cinnamon Roll', null, 1]]; // ₱190 + ₱120 = ₱310
    // From before payments were recorded: ₱120 and ₱310, and one that was cancelled
    foreach ([['2026-11-02 09:00', $roll, 'picked_up'], ['2026-11-02 10:00', $two, 'picked_up'], ['2026-11-03 10:00', $two, 'cancelled']] as [$at, $items, $status]) {
        $o = soldOn($at, $me, $items, null, false, 'new');
        Db::pdo()->exec("UPDATE orders SET status = '$status', payment_status = NULL WHERE id = $o");
    }
    $cash = soldOn('2026-11-05 09:00', $me, $two);                                  // ₱310 cash, counter
    $online = soldOn('2026-11-05 10:00', $me, $two, 'gcash', false);                // ₱310 GCash, online
    $refund('2026-11-05 11:00', $cash, 5000, 'quality');                            // part, the same day
    $refund('2026-11-07 11:00', $online, null, 'wrong_item');                       // all, two days later
    $late = soldOn('2026-11-28 09:00', $me, $roll);                                 // ₱120 cash
    $refund('2026-12-02 09:00', $late, null, 'quality');                            // all, in the next month
    $open = soldOn('2026-11-10 09:00', $me, $two, 'cash', true, 'new');             // ₱310 cash, refunded in full before pickup: cancelled
    $refund('2026-11-10 09:30', $open, null, 'cancelled');
    $void = soldOn('2026-11-11 09:00', $me, $two, 'cash', true, 'new');             // voided and cancelled
    same(true, PaymentService::void($pay($void), 'wrong_order', '', true, $me)['ok']);
    $void = soldOn('2026-11-11 10:00', $me, $two);                                  // voided, paid again: ₱310 GCash
    same(true, PaymentService::void($pay($void), 'wrong_method', '', false, $me)['ok']);
    payFor($void, $me);
    $fix = soldOn('2026-11-12 09:00', $me, $roll);                                  // ₱120 cash, corrected to GCash
    same(true, PaymentService::correctMethod($pay($fix), 'gcash', true, $me, null)['ok']);
    $before = soldOn('2026-11-13 09:00', $me, $two, null, false, 'new');            // the roll is taken off before paying: ₱190 cash
    same(true, OrderService::removeItem($before, itemOf($before, 'Classic Cinnamon Roll'), orderVersion($before), 'unavailable', $me)['ok']);
    same(true, PaymentService::record($before, ['method' => 'cash', 'cash_given' => 19000, 'reference' => null, 'confirmed' => false], aKey(), $me, null, 'pos')['ok']);
    $after = soldOn('2026-11-13 10:00', $me, $two, 'gcash', false, 'new');          // and here after paying: ₱310, ₱120 back
    same(true, PaymentService::refundItem($pay($after), itemOf($after, 'Classic Cinnamon Roll'), orderVersion($after), 'unavailable', true, aKey(), $me)['ok']);
    $o = soldOn('2026-11-14 09:00', $me, $two, null, false, 'new');                 // cancelled, never paid
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out')['ok']);
    soldOn('2026-11-14 10:00', $me, $two, null, false, 'new');                      // never paid
    $next = soldOn('2026-11-30 20:00', $me, $roll, null, false, 'new');             // made in November, paid in December: ₱120
    Clock::fix(manila('2026-12-01 08:00'));
    payFor($next, $me);
    // Rewards: ₱50 off ₱310 (₱260 GCash), a free drink worth ₱165 with two croissants (₱190 GCash), and an order that costs nothing
    soldOn('2026-11-20 09:00', $me, $two, 'gcash', false, 'picked_up', $ana, 'money_off');
    $free = soldOn('2026-11-20 10:00', $me, DRINK_AND_MORE, 'gcash', false, 'new', $ana, 'free_item');
    soldOn('2026-11-21 09:00', $me, [['Caramel Macchiato', 'iced', 1]], 'reward', false, 'picked_up', $ana, 'free_item');
    // Another free one is cancelled the next day: its ₱0 payment ends, but nobody entered it by mistake
    $gone = soldOn('2026-11-21 10:00', $me, [['Caramel Macchiato', 'iced', 1]], 'reward', false, 'new', $ana, 'free_item');
    Clock::fix(manila('2026-11-22 09:00'));
    same(true, OrderService::changeStatus($gone, 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out')['ok']);
    // The free drink is taken off after paying. It cost nothing, so no money goes back
    Clock::fix(manila('2026-11-20 10:30'));
    same(true, PaymentService::refundItem($pay($free), itemOf($free, 'Caramel Macchiato'), orderVersion($free), 'unavailable', true, aKey(), $me)['ok']);

    Clock::fix(manila('2026-12-02 12:00'));
    return $me;
}

check('REPORTS, A WHOLE MONTH with every kind of case adds up in every direction, and the check finds nothing', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = wholeMonth();
    $month = between('2026-11-01', '2026-11-30');
    same([], Reconciliation::forPeriod(between('2026-11-01', '2026-12-02')), 'everything matches');
    $s = addsUp($month, 'November');
    same([
        'unrecorded' => 43000, 'unrecorded_orders' => 2,
        'gross' => 43000 + 31000 * 2 + 12000 + 31000 + 31000 + 12000 + 19000 + 31000 + 31000 + 35500 + 16500,
        'discounts' => 5000 + 16500 + 16500,
        'refunds' => 5000 + 31000 + 31000 + 12000,
        'paid' => 12, 'free' => 1,
        'voids' => 2, 'voided' => 62000, 'corrections' => 1, 'corrected' => 12000,
        'cancelled' => 5, 'to_pay' => 1, 'members' => 1,
    ], array_intersect_key($s, array_flip(['gross', 'discounts', 'refunds', 'unrecorded', 'unrecorded_orders', 'free', 'paid', 'voids', 'voided', 'corrections', 'corrected', 'cancelled', 'to_pay', 'members'])), 'typed in by hand');
    same([['cash' => 31000 + 12000 + 31000 + 19000, 'gcash' => 31000 + 31000 + 12000 + 31000 + 26000 + 19000], ['cash' => 36000, 'gcash' => 43000]], [$s['by_method'], $s['refunds_by_method']]);
    same(['pos' => 31000 + 12000 + 31000 + 31000 + 12000, 'website' => 31000 + 19000 + 31000 + 26000 + 19000], $s['by_channel']);
    $dec = addsUp(between('2026-12-01', '2026-12-02'), 'December');
    same([12000, 12000, 0, 1], [$dec['sales'], $dec['refunds'], $dec['net'], $dec['paid']], 'the late payment and the late refund');
    addsUp(between('2026-11-01', '2026-12-02'), 'both');
    asRole($me, 'manager');
    $b = reportPage('/admin/reports', ['from' => '2026-11-01', 'to' => '2026-11-30']);
    foreach (['Before payments were recorded', 'Orders with nothing to pay', 'Corrected payment methods: 1, ₱120', 'Cash to GCash', 'Voided payments: 2, ₱620', 'Item not available, GCash', 'Payments and orders match.'] as $t) {
        truthy(str_contains($b, $t), "page shows: $t");
    }
    same(30, preg_match_all('#<th scope="row">\w{3} \d+ Nov<#', $b), '30 days');
    $b = reportPage('/admin', ['from' => '2026-11-01', 'to' => '2026-11-30']);
    truthy(str_contains($b, 'Discounts, not in sales') && str_contains($b, 'With nothing to pay'), 'the overview shows discounts once they exist');
    truthy(!str_contains(reportPage('/admin', ['from' => '2026-12-01', 'to' => '2026-12-02']), 'Discounts, not in sales'), 'and not before');
    Clock::fix(null);
});

check('REPORTS, BRANCH: another branch is never in these figures, and the choice lists only allowed branches', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 1]]);               // ₱95 here
    $there = soldOn('2026-12-01 09:30', $me, [['Butter Croissant', null, 4]]);      // ₱380 there
    $mistake = soldOn('2026-12-01 09:40', $me, [['Butter Croissant', null, 1]], 'cash', true, 'new');
    PaymentService::void($void = paymentOf($mistake), 'wrong_order', '', true, $me);
    PaymentService::correctMethod(paymentOf($there), 'gcash', true, $me, null);
    PaymentService::refund(paymentOf($there), 1000, 'quality', '', true, aKey(), $me);
    $old = soldOn('2026-12-01 09:50', $me, [['Butter Croissant', null, 2]], null, false, 'new'); // ₱190, before payments, without a branch
    $pdo = Db::pdo();
    $pdo->exec("UPDATE orders SET status = 'picked_up', payment_status = NULL, branch_id = NULL WHERE id = $old");
    asRole($me, 'manager');
    $q = ['from' => '2026-12-01', 'to' => '2026-12-01'];
    truthy(!str_contains(reportPage('/admin/reports', $q), 'name="branch"'), 'one branch: nothing to choose');
    $pdo->exec("INSERT INTO branches (code, name) VALUES ('second', 'Second branch')");
    $two = (int) $pdo->lastInsertId();
    $pdo->exec("UPDATE orders SET branch_id = $two, total = 381 WHERE id = $there");
    $pdo->exec("UPDATE orders SET branch_id = $two WHERE id = $mistake");
    $pdo->exec("UPDATE payments SET branch_id = $two WHERE order_id IN ($there, $mistake)");
    foreach (['/admin', '/admin/reports', '/admin/summary'] as $path) {
        $b = reportPage($path, $q + ['day' => '2026-12-01', 'branch' => (string) $two]);
        truthy(!str_contains($b, 'name="branch"') && !str_contains($b, 'Second branch') && str_contains($b, '₱285'), "$path: another branch, where this person has no role");
        truthy(str_contains($b, "That branch isn't available"), "$path says so");
    }
    $figures = static fn (int $branch): array => array_map(static fn (string $k): mixed => Sales::forPeriod(Period::ofDay(manila('2026-12-01'), $branch))[$k], ['gross', 'sales', 'refunds', 'paid', 'placed', 'cancelled', 'voids', 'corrections', 'unrecorded']);
    same([28500, 28500, 0, 2, 2, 0, 0, 0, 19000], $figures(Branch::currentId()), 'here, with the order that has no branch');
    same([38000, 38000, 1000, 1, 1, 1, 1, 1, 0], $figures($two), 'there');
    $changes = Sales::changes(Period::ofDay(manila('2026-12-01')));
    same([[], [], []], array_values($changes), 'no refund, void or correction from there');
    same([], Reconciliation::forDay(manila('2026-12-01')), 'its mismatch is not reported here');
    $s = Summary::forDay(manila('2026-12-01'));
    same([[['name' => 'Butter Croissant', 'qty' => 3, 'amount' => 285]], []], [$s['top'], $s['cancelled_orders']], 'top items and cancelled orders');

    // A role there, without reports: still nothing to choose. With reports: both are offered.
    $role = static fn (string $code) => $pdo->exec("REPLACE INTO user_roles (user_id, branch_id, role_id) SELECT $me, $two, id FROM roles WHERE code = '$code'");
    $role('cashier');
    truthy(!str_contains(reportPage('/admin/reports', $q), 'name="branch"'), 'a cashier there');
    $role('manager');
    foreach (['/admin' => '₱370', '/admin/reports' => '₱370', '/admin/summary' => '₱370'] as $path => $net) {
        $b = reportPage($path, $q + ['day' => '2026-12-01', 'branch' => (string) $two]);
        truthy(str_contains($b, '<option value="' . $two . '" selected>Second branch</option>') && str_contains($b, $net), "$path: chosen");
        truthy(str_contains($b, 'Its items come to ₱380, but its total is ₱381.') && !str_contains($b, '/admin/payments/'), "$path: its mismatch, without a link that would not open");
    }
    truthy(str_contains(reportPage('/admin/reports', $q + ['branch' => (string) $two]), '?period=last7&branch=' . $two), 'the other periods stay on that branch');
    $pdo->exec("UPDATE branches SET is_active = 0 WHERE id = $two");
    truthy(!str_contains(reportPage('/admin/reports', $q + ['branch' => (string) $two]), 'Second branch'), 'a closed branch is not offered');
    Clock::fix(null);
});

check('REPORTS, MATCHING CHECK: a whole period, items that do not add up, the first 50 listed and all counted; nothing is corrected', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $a = soldOn('2026-12-01 09:00', $me, [['Butter Croissant', null, 1]]);
    $b = soldOn('2026-12-03 09:00', $me, [['Butter Croissant', null, 2]], 'gcash', false);
    $old = soldOn('2026-12-05 09:00', $me, [['Butter Croissant', null, 1]], null, false, 'new');
    $pdo = Db::pdo();
    $pdo->exec("UPDATE orders SET status = 'picked_up', payment_status = NULL WHERE id = $old");
    $week = between('2026-12-01', '2026-12-07');
    same([], Reconciliation::forPeriod($week), 'a good week');
    $pdo->exec("UPDATE order_items SET line_total = 90 WHERE order_id = $a");
    $pdo->exec("DELETE FROM order_items WHERE order_id = $b");
    $pdo->exec("UPDATE orders SET total = 100 WHERE id = $old");
    same([
        ['TTO-0001', 'Its items come to ₱90, but its total is ₱95.'],
        ['TTO-0002', 'Its items come to ₱0, but its total is ₱190.'],
        ['TTO-0003', 'Its items come to ₱95, but its total is ₱100.'],
    ], array_map(static fn (array $i): array => [$i['number'], $i['text']], Reconciliation::forPeriod($week)));
    same(['TTO-0002'], array_column(Reconciliation::forPeriod(between('2026-12-02', '2026-12-04')), 'number'), 'only that period');

    // 60 more orders that were picked up without a payment
    $pdo->exec("INSERT INTO orders (branch_id, order_number, public_token, status, customer_name, customer_phone, pickup_at, total, payment_status, idempotency_key, created_at)
        SELECT 1, CONCAT('TTO-9', seq), SHA2(seq, 256), 'picked_up', 'x', 'x', NOW(), 0, 'unpaid', MD5(seq), '2026-12-06 09:00:00' FROM seq_101_to_160");
    asRole($me, 'manager');
    Clock::fix(manila('2026-12-07 12:00'));
    $sums = static fn (): array => $pdo->query('CHECKSUM TABLE orders, order_items, order_item_events, payments, payment_events, refunds, reward_redemptions, loyalty_transactions, audit_logs')->fetchAll();
    $was = $sums();
    foreach (['/admin', '/admin/reports'] as $path) {
        $page = reportPage($path, ['period' => 'last7']);
        truthy(str_contains($page, '63 problems. The first 50 are listed.'), "$path: the full count");
        same(50, preg_match_all('#<li>(<a href="/admin/payments/\d+">)?TTO-\d+(</a>)?: #', $page), "$path: 50 listed");
        truthy(strpos($page, "Payments and orders don't match:") < strpos($page, 'Net sales</'), "$path: on top");
    }
    truthy(str_contains(reportPage('/admin/summary', ['day' => '2026-12-06']), '60 problems. The first 50 are listed.'), 'the daily summary too');
    same($was, $sums(), 'the pages changed nothing');
    Clock::fix(null);
});

check('REPORTS, MEMBERS: each account with a paid order counts once; guests, unpaid and free orders do not', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $ben = pointsCustomer('ben@example.test', '0917 765 4321');
    $croissant = [['Butter Croissant', null, 1]];
    $members = static fn (string $from, string $to): int => Sales::forPeriod(between($from, $to))['members'];
    soldOn('2026-12-01 09:00', $me, $croissant, 'gcash', false);
    same(0, $members('2026-12-01', '2026-12-01'), 'a guest');
    soldOn('2026-12-01 09:10', $me, $croissant, null, false, 'new', $ana);
    same(0, $members('2026-12-01', '2026-12-01'), 'not paid yet');
    soldOn('2026-12-01 09:20', $me, [['Caramel Macchiato', 'iced', 1]], 'reward', false, 'picked_up', $ana, 'free_item');
    same(0, $members('2026-12-01', '2026-12-01'), 'only an order a reward paid for');
    soldOn('2026-12-01 09:30', $me, $croissant, 'gcash', false, 'picked_up', $ana);
    soldOn('2026-12-01 09:40', $me, $croissant, 'gcash', false, 'picked_up', $ana);
    $o = soldOn('2026-12-02 09:40', $me, $croissant, null, false, 'new', $ben); // before payments were recorded
    Db::pdo()->exec("UPDATE orders SET status = 'picked_up', payment_status = NULL WHERE id = $o");
    same([1, 1, 2], [$members('2026-12-01', '2026-12-01'), $members('2026-12-02', '2026-12-02'), $members('2026-12-01', '2026-12-02')], 'once each');
    Customers::delete($ben, 'customer asked');
    same([0, 1], [$members('2026-12-02', '2026-12-02'), $members('2026-12-01', '2026-12-02')], 'a deleted account');
    same([9500, 1], [Sales::forPeriod(between('2026-12-02', '2026-12-02'))['sales'], Sales::forPeriod(between('2026-12-02', '2026-12-02'))['paid']], 'its sale stays');
    Clock::fix(null);
});

check('REPORTS, ACCESS: owner and manager only, payments only for people who may open them, and a role change counts at the next click', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [, $p] = soldAtCounter(['hand_over' => '1']);
    PaymentService::refund($p, 1000, 'quality', '', true, aKey(), $me);
    onDay('2026-12-01');
    $paths = ['/admin', '/admin/reports', '/admin/summary', '/admin/reports/items', '/admin/reports/preparation', '/admin/reports/loyalty'];
    $all = static fn (int $status): array => array_fill(0, count($paths), $status);
    $statuses = static fn (): array => array_map(static fn (string $path): int => App::handle(new Request('GET', $path, [], ['period' => 'today']))->status, $paths);
    same($all(403), $statuses(), 'cashier');
    truthy(!str_contains(get('/staff')->body, '>Reports</a>'), 'no tab for a cashier');
    asRole($me, 'kitchen');
    same($all(403), $statuses(), 'kitchen');
    asRole($me, 'manager');
    same($all(200), $statuses(), 'manager');
    $b = reportPage('/admin/reports');
    truthy(str_contains($b, '<a href="/admin/reports" class="on" aria-current="page">Reports</a>') && str_contains($b, 'Show the payments') && str_contains($b, "/admin/payments/$p\""), 'tab and payments');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $b) && !str_contains($b, 'method="post" action="/admin/reports'), 'read-only, and nothing the CSP would block');
    foreach (['Ana', '0917'] as $private) {
        truthy(!str_contains(withoutCodes($b), $private), 'no customer details');
    }
    Db::pdo()->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'manager' AND rp.permission_code = 'payments.view'");
    Auth::reset();
    $b = reportPage('/admin/reports');
    truthy(str_contains($b, 'Refunds: 1, ₱10') && !str_contains($b, 'Show the payments') && !str_contains($b, '/admin/payments'), 'the totals stay, without the payments behind them');
    asRole($me, 'cashier');
    same($all(403), $statuses(), 'after the role change');
    newVisitor();
    same($all(303), $statuses(), 'signed out');
    Clock::fix(null);
});

check('REPORTS with no orders at all, and a long list of changes', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    asRole($me, 'manager');
    foreach (['today', 'last_month'] as $period) {
        $b = reportPage('/admin/reports', ['period' => $period]);
        truthy(str_contains($b, 'Refunds: 0') && str_contains($b, 'None in this period.') && str_contains($b, 'Payments and orders match.'), $period);
        truthy(str_contains($b, 'Day by day') === ($period === 'last_month'), 'one day needs no list of days');
        reportPage('/admin', ['period' => $period]);
    }
    asRole($me, 'cashier');
    [, $p] = soldAtCounter(['hand_over' => '1']);
    Db::pdo()->exec("INSERT INTO refunds (payment_id, amount_centavos, method, reason, idempotency_key, refunded_by, refunded_at) SELECT $p, 100, 'cash', 'quality', MD5(seq), $me, '2026-12-01 10:00:00' FROM seq_1_to_60");
    Db::pdo()->exec("UPDATE orders SET payment_status = 'partially_refunded'");
    asRole($me, 'manager');
    $b = reportPage('/admin/reports');
    truthy(str_contains($b, 'Refunds: 60, ₱60') && str_contains($b, 'Show the payments (the newest 50)'), 'all are counted');
    same(50, substr_count($b, "<a href=\"/admin/payments/$p\">"), '50 are listed');
    Clock::fix(null);
});
