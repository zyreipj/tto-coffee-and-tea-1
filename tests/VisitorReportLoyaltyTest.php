<?php
declare(strict_types=1);

// DineFlow Phase 9, Part E: discounts, points and stickers in the reports. Expected amounts are typed in by hand, or
// compared with the saved rows. Runs last, because it uses the helpers of the loyalty tests and the other report tests.
// Points: 1 for each ₱20 paid. ₱50 off costs 100 points, a free drink up to ₱165 costs 300.

use Tto\Auth\Auth;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Report\Csv;
use Tto\Report\Loyalty;
use Tto\Report\Period;
use Tto\Report\Sales;

const TWO_AND_ROLL = [['Butter Croissant', null, 2], ['Classic Cinnamon Roll', null, 1]]; // ₱190 + ₱120
const DRINKS_2 = [['Café Americano', 'hot', 2]]; // ₱220

/** The figures of a period, after comparing them with the saved rows and with the discounts of the sales report, also day by day. @return array<string,mixed> */
function loyaltyAddsUp(Period $p, string $what = ''): array
{
    $l = Loyalty::forPeriod($p);
    $s = Sales::forPeriod($p);
    $d = $l['discounts'];
    same([$s['discounts'], $s['discounts'], $s['discounts'], $s['discounts']], [$d['amount'], array_sum(array_column($d['sources'], 'amount')), array_sum(array_column($d['rewards'], 'amount')), array_sum(array_column(Loyalty::orders($p, null), 'amount'))], "$what: the discounts of the sales report");
    same([$d['n'], $d['n'], $d['n']], [array_sum(array_column($d['sources'], 'n')), array_sum(array_column($d['rewards'], 'n')), count(Loyalty::orders($p, null))], "$what: how many");
    foreach (['points' => 'loyalty_transactions', 'stickers' => 'sticker_transactions'] as $k => $table) {
        $q = Db::pdo()->prepare("SELECT COUNT(*), COALESCE(SUM($k), 0) FROM $table WHERE branch_id = ? AND created_at >= ? AND created_at < ?");
        $q->execute($p->forPayments());
        same(array_map('intval', $q->fetch(PDO::FETCH_NUM)), [array_sum(array_column($l[$k]['rows'], 'n')), $l[$k]['sum']], "$what: every row of $k");
        same($l[$k]['sum'], array_sum(array_column($l[$k]['rows'], 'sum')), "$what: the rows add up to the change of $k");
    }
    same([$l['stickers']['rows']['collected']['sum'], $l['cards']['completed'], $l['cards']['used']], array_map(static fn (string $k): int => (int) array_sum(array_column($l['campaigns'], $k)), ['given', 'completed', 'used']), "$what: the campaigns");
    if ($p->days() > 1) {
        $sum = array_fill(0, 6, 0);
        foreach ($p->dates() as $date) {
            $one = loyaltyAddsUp(Period::ofDay(manila($date), $p->branch), $date);
            foreach ([$one['discounts']['n'], $one['discounts']['amount'], $one['points']['sum'], $one['stickers']['sum'], $one['cards']['completed'], $one['cards']['used']] as $i => $n) {
                $sum[$i] += $n;
            }
        }
        same($sum, [$d['n'], $d['amount'], $l['points']['sum'], $l['stickers']['sum'], $l['cards']['completed'], $l['cards']['used']], "$what: the days");
    }
    return $l;
}

/** The rows with something in them, as [times, points or stickers]. @return array<string, array{int, int}> */
function happened(array $t): array
{
    return array_map('array_values', array_filter($t['rows'], static fn (array $r): bool => $r['n'] > 0));
}

function pointsBy(string $at, int $customer, int $me, int $points): void
{
    Clock::fix(manila($at));
    $r = LoyaltyService::correct($customer, $points, $points > 0 ? 'apology' : 'mistake', aKey(), $me);
    same(true, $r['ok'], $r['message']);
}

function refundAt(string $at, int $order, int $centavos, int $me): void
{
    Clock::fix(manila($at));
    $r = PaymentService::refund(paymentOf($order), $centavos, 'quality', '', true, aKey(), $me);
    same(true, $r['ok'], $r['message']);
}

/** A free drink for the customer's full card, with two croissants (₱190 to pay), paid by GCash. */
function cardSale(string $at, int $customer, int $me): int
{
    Clock::fix(manila($at));
    $card = readyCards($customer)[0];
    $r = OrderService::place(linesOf(DRINK_AND_MORE), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => substr($at, 0, 16)], aKey(), $customer, null, 'pickup', null, ['id' => Campaigns::cardReward($card, $customer)['id'], 'code' => null, 'card' => $card]);
    truthy($r['order'] !== null, (string) $r['error']);
    $o = (int) $r['order']['id'];
    Db::pdo()->prepare('UPDATE orders SET created_at = ? WHERE id = ?')->execute([PaymentService::now(), $o]);
    payFor($o, $me);
    return $o;
}

check('LOYALTY REPORT, POINTS AND DISCOUNTS over three days, with refunds and a cancelled order, typed in by hand', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    pointsBy('2026-12-01 08:00', $ana, $me, 500);
    $off = soldOn('2026-12-01 09:00', $me, TWO_AND_ROLL, 'gcash', false, 'picked_up', $ana, 'money_off'); // ₱310 - ₱50 = ₱260: 13 points
    soldOn('2026-12-01 10:00', $me, DRINK_AND_MORE, 'gcash', false, 'picked_up', $ana, 'free_item');       // ₱355 - ₱165 = ₱190: 9 points
    $plain = soldOn('2026-12-01 11:00', $me, [['Butter Croissant', null, 2]], 'gcash', false, 'picked_up', $ana); // ₱190: 9 points
    refundAt('2026-12-02 09:00', $off, 26000, $me);   // all of it: 13 taken back, and the 100 of the reward given back
    refundAt('2026-12-02 10:00', $plain, 5000, $me);  // ₱140 left is 7 points: 2 taken back
    pointsBy('2026-12-02 11:00', $ana, $me, -30);
    $o = soldOn('2026-12-03 09:00', $me, TWO_AND_ROLL, null, false, 'new', $ana, 'money_off');            // never paid, and cancelled
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out')['ok']);

    $of = static fn (string $from, string $to): array => loyaltyAddsUp(between($from, $to), "$from to $to");
    $one = $of('2026-12-01', '2026-12-01');
    same(['collected' => [3, 31], 'used' => [2, -400], 'added' => [1, 500]], happened($one['points']));
    same(131, $one['points']['sum']);
    same([['name' => 'Free drink', 'kind' => 'free_item', 'source' => 'points', 'n' => 1, 'amount' => 16500], ['name' => '₱50 off', 'kind' => 'money_off', 'source' => 'points', 'n' => 1, 'amount' => 5000]], $one['discounts']['rewards']);
    same([2, 21500, ['points' => ['n' => 2, 'amount' => 21500], 'card' => ['n' => 0, 'amount' => 0]]], [$one['discounts']['n'], $one['discounts']['amount'], $one['discounts']['sources']]);
    $two = $of('2026-12-02', '2026-12-02');
    same([['returned' => [1, 100], 'taken_back' => [2, -15], 'removed' => [1, -30]], 55, 0], [happened($two['points']), $two['points']['sum'], $two['discounts']['n']]);
    $three = $of('2026-12-03', '2026-12-03');
    same([['used' => [1, -100], 'returned' => [1, 100]], 0, 0], [happened($three['points']), $three['points']['sum'], $three['discounts']['n']], 'a cancelled order is no discount');
    $all = $of('2026-12-01', '2026-12-03');
    same([186, 21500, ['points' => 186, 'accounts' => 1, 'owed' => 0, 'owing' => 0], 186], [$all['points']['sum'], $all['discounts']['amount'], $all['held'], balanceOf($ana)], 'the refund leaves the discount of the first day');

    asRole($me, 'manager');
    $q = ['from' => '2026-12-01', 'to' => '2026-12-03'];
    $b = reportPage('/admin/reports/loyalty', $q);
    $row = static fn (string $name, string ...$cells): bool => preg_match('#<th scope="row">' . preg_quote($name, '#') . '(<br>.*?)?</th>' . implode('', array_map(static fn (string $c): string => '<td class="num" data-l="[^"]+">' . preg_quote($c, '#') . '</td>', $cells)) . '</tr>#u', $b) === 1;
    // Gross sales are ₱310 + ₱355 + ₱190 = ₱855
    foreach ([['Free drink', '1', '₱165', '19.3%'], ['₱50 off', '1', '₱50', '5.8%'], ['Total discounts', '2', '₱215', '25.1%'], ['Earned', '3', '31'], ['Used', '3', '−500'], ['Given back', '2', '200'], ['Taken back', '2', '−15'], ['Given for invitations', '0', '0'], ['Taken back for invitations', '0', '0'], ['Expired', '0', '0'], ['Added by hand', '1', '500'], ['Removed by hand', '1', '−30'], ['Change in this period', '12', '186']] as $r) {
        truthy($row(...$r), implode(', ', $r));
    }
    truthy(str_contains($b, '₱855 in this period') && str_contains($b, 'On 1 account, as of now') && str_contains($b, 'No stickers were given in this period') && str_contains($b, '/admin/payments/' . paymentOf($off) . '"'), 'the rest of the page');
    truthy(preg_match('#Rewards from points, ×\x{A0}2</span><b class="num">₱215</b>.*?Points earned</span><b class="num">31</b>.*?Points used</span><b class="num">500</b>.*?hold now</span><b class="num">186</b>#su', $o = reportPage('/admin', $q)) === 1, 'the overview');
    truthy(str_contains($o, '/admin/reports/loyalty?from=2026-12-01&to=2026-12-03">See discounts and loyalty'), 'and its link');

    asRole($me, 'owner');
    $rows = fileRows($r = download('loyalty', '2026-12-01', '2026-12-03'));
    same('attachment; filename="tto-discounts-and-loyalty-2026-12-01-to-2026-12-03.csv"', $r->headers['Content-Disposition']);
    same([['Free drink', 'Free item', 'Rewards from points', '1', '165.00', '19.30'], ['₱50 off', 'Money off', 'Rewards from points', '1', '50.00', '5.85'], ['Total', '', '', '2', '215.00', '25.15']], tableUnder($rows, 'Reward', 'Kind'));
    same([['2026-12-01 09:00', 'TTO-0001', 'Online', '₱50 off', 'Money off', 'Rewards from points', '50.00'], ['2026-12-01 10:00', 'TTO-0002', 'Online', 'Free drink', 'Free item', 'Rewards from points', '165.00'], ['Total', '', '', '', '', '', '215.00']], tableUnder($rows, 'Paid on', 'Order number'));
    same([['Earned', '3', '31'], ['Used', '3', '-500'], ['Given back', '2', '200'], ['Taken back', '2', '-15'], ['Given for invitations', '0', '0'], ['Taken back for invitations', '0', '0'], ['Expired', '0', '0'], ['Added by hand', '1', '500'], ['Removed by hand', '1', '-30'], ['Ended with deleted accounts', '0', '0'], ['Change in this period', '', '186']], tableUnder($rows, 'Points', 'Times'));
    truthy(in_array(['Points customers held when this file was made, at every branch', '186'], $rows, true), 'held');
    Clock::fix(null);
});

check('LOYALTY REPORT, STICKERS: given, cards completed, used and given back, and one that lost a sticker, typed in by hand', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $id] = stickerSession(['name' => 'Four drinks', 'needed' => 4, 'most_cards' => 3]);
    soldOn('2026-12-01 11:00', $me, DRINKS_4, 'gcash', false, 'picked_up', $ana);          // 4: the first card
    $back = soldOn('2026-12-01 12:00', $me, DRINKS_2, 'gcash', false, 'picked_up', $ana);  // 6
    soldOn('2026-12-02 09:00', $me, DRINKS_2, 'gcash', false, 'picked_up', $ana);          // 8: the second card
    refundAt('2026-12-02 10:00', $back, 22000, $me);                                       // 6: the second card isn't full any more
    $used = cardSale('2026-12-03 09:00', $ana, $me);                                       // the first card: ₱165 off
    same([6, 2, ['used', 'withdrawn']], cardOf($ana, $id));

    $of = static fn (string $from, string $to): array => loyaltyAddsUp(between($from, $to), "$from to $to");
    $cards = static fn (int ...$n): array => array_combine(['completed', 'withdrawn', 'used', 'returned'], $n);
    $l = $of('2026-12-01', '2026-12-01');
    same([['collected' => [2, 6]], $cards(1, 0, 0, 0), [['name' => 'Four drinks', 'given' => 6, 'completed' => 1, 'used' => 0]]], [happened($l['stickers']), $l['cards'], $l['campaigns']]);
    $l = $of('2026-12-02', '2026-12-02');
    same([['collected' => [1, 2], 'taken_back' => [1, -2]], $cards(1, 1, 0, 0)], [happened($l['stickers']), $l['cards']]);
    $l = $of('2026-12-03', '2026-12-03');
    same([[], $cards(0, 0, 1, 0), [1, 16500], [['name' => 'Free drink', 'kind' => 'free_item', 'source' => 'card', 'n' => 1, 'amount' => 16500]]], [happened($l['stickers']), $l['cards'], array_values($l['discounts']['sources']['card']), $l['discounts']['rewards']], 'the free drink, for a card');
    same([], happened($l['points']), 'a card costs no points');

    refundAt('2026-12-04 09:00', $used, 19000, $me);   // refunded before pickup: the card can be used again
    addStickers($ana, $me, 3, $id);                    // 9: the second card is full again, which is no new card
    addStickers($ana, $me, -1, $id);
    $l = $of('2026-12-04', '2026-12-04');
    same([['added' => [1, 3], 'removed' => [1, -1]], $cards(0, 0, 0, 1), 0], [happened($l['stickers']), $l['cards'], $l['discounts']['n']]);
    $all = $of('2026-12-01', '2026-12-04');
    same([8, $cards(2, 0, 1, 1), [['name' => 'Four drinks', 'given' => 8, 'completed' => 2, 'used' => 1]], 16500], [$all['stickers']['sum'], $all['cards'], $all['campaigns'], $all['discounts']['amount']]);
    same([8, 0, ['ready', 'ready']], cardOf($ana, $id));

    asRole($me, 'owner');
    $b = reportPage('/admin/reports/loyalty', ['from' => '2026-12-01', 'to' => '2026-12-04']);
    truthy(preg_match('#Four drinks</th><td class="num" data-l="Stickers given">8</td><td class="num" data-l="Cards completed">2</td><td class="num" data-l="Rewards used">1</td>#', $b) === 1 && str_contains($b, 'Rewards given back') && str_contains($b, 'Free item, for a full sticker card'), 'the page');
    truthy(str_contains(reportPage('/admin', ['from' => '2026-12-03', 'to' => '2026-12-03']), "Rewards from full sticker cards, ×\u{A0}1"), 'the overview');
    $rows = fileRows(download('loyalty', '2026-12-01', '2026-12-04'));
    same([['Given', '3', '8'], ['Taken back', '1', '-2'], ['Added by hand', '1', '3'], ['Removed by hand', '1', '-1'], ['Ended with deleted accounts', '0', '0'], ['Change in this period', '', '8']], tableUnder($rows, 'Stickers', 'Times'));
    same([['Four drinks', '8', '2', '1'], ['Total', '8', '2', '1']], tableUnder($rows, 'Sticker campaign', 'Stickers given'));

    // The account is deleted before the order is cancelled: nobody gets the card back, and the stickers left end
    $late = cardSale('2026-12-05 09:00', $ana, $me);
    Customers::delete($ana, 'customer');
    refundAt('2026-12-05 10:00', $late, 19000, $me);
    same('lost', LoyaltyService::rewardOn($late)['status']);
    $l = $of('2026-12-05', '2026-12-05');
    same([['closed' => [1, -8]], $cards(0, 0, 1, 0)], [happened($l['stickers']), $l['cards']], 'a deleted account');
    Clock::fix(null);
});

check('LOYALTY REPORT, VOIDS AND ITEMS TAKEN OFF: a discount counts once, for what the order that was paid still has', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    pointsBy('2026-12-01 08:00', $ana, $me, 500);
    pointsBy('2026-12-01 08:01', $ana, $me, 500);
    $again = soldOn('2026-12-01 09:00', $me, TWO_AND_ROLL, 'gcash', false, 'new', $ana, 'money_off'); // voided, then paid again: once
    same(true, PaymentService::void(paymentOf($again), 'wrong_method', '', false, $me)['ok']);
    same(0, loyaltyAddsUp(between('2026-12-01', '2026-12-01'))['discounts']['n'], 'voided and not paid again');
    payFor($again, $me);
    $gone = soldOn('2026-12-01 09:10', $me, TWO_AND_ROLL, 'gcash', false, 'new', $ana, 'money_off');  // voided and cancelled: none
    same(true, PaymentService::void(paymentOf($gone), 'wrong_order', '', true, $me)['ok']);
    $l = loyaltyAddsUp(between('2026-12-01', '2026-12-01'));
    same([1, 5000, [1, 100]], [$l['discounts']['n'], $l['discounts']['amount'], happened($l['points'])['returned']]);

    // The free drink is taken off after paying: that sale stays as it was. Voided and paid again, it is a sale without a discount
    $free = soldOn('2026-12-02 09:00', $me, DRINK_AND_MORE, 'gcash', false, 'new', $ana, 'free_item');
    same(true, PaymentService::refundItem(paymentOf($free), itemOf($free, 'Caramel Macchiato'), orderVersion($free), 'unavailable', true, aKey(), $me)['ok']);
    same([1, 16500], array_slice(array_values(loyaltyAddsUp(between('2026-12-02', '2026-12-02'))['discounts']), 0, 2));
    same(true, PaymentService::void(paymentOf($free), 'wrong_method', '', false, $me)['ok']);
    payFor($free, $me);
    same(0, loyaltyAddsUp(between('2026-12-02', '2026-12-02'))['discounts']['n']);

    // ₱230 less ₱50; the ₱200 roll is taken off before paying, so the reward pays the ₱30 that are left
    setPrice('products', 'Butter Croissant', 30);
    setPrice('products', 'Classic Cinnamon Roll', 200);
    $small = soldOn('2026-12-03 09:00', $me, [['Butter Croissant', null, 1], ['Classic Cinnamon Roll', null, 1]], null, false, 'new', $ana, 'money_off');
    same(true, OrderService::removeItem($small, itemOf($small, 'Classic Cinnamon Roll'), orderVersion($small), 'unavailable', $me)['ok']);
    same(true, PaymentService::record($small, NOTHING_TO_PAY, aKey(), $me, null, 'pos')['ok']);
    $l = loyaltyAddsUp(between('2026-12-03', '2026-12-03'));
    same([1, 3000, 3000], [$l['discounts']['n'], $l['discounts']['amount'], Sales::forPeriod(between('2026-12-03', '2026-12-03'))['gross']], '₱30, not the ₱50 of the reward');
    loyaltyAddsUp(between('2026-12-01', '2026-12-03'), 'all');

    // A discount without its reward is never left out, and the matching check names the order
    Db::pdo()->exec("DELETE FROM reward_redemptions WHERE order_id = $again");
    $l = loyaltyAddsUp(between('2026-12-01', '2026-12-01'));
    same([['n' => 1, 'amount' => 5000], 'No reward recorded'], [$l['discounts']['sources']['none'], $l['discounts']['rewards'][0]['name']]);
    asRole($me, 'owner');
    truthy(str_contains(reportPage('/admin/reports/loyalty', ['from' => '2026-12-01', 'to' => '2026-12-01']), 'The matching check on the Sales report lists these orders.') && str_contains(reportPage('/admin/reports', ['from' => '2026-12-01', 'to' => '2026-12-01']), '₱50 was taken off, but no reward is recorded.'), 'said on both pages');
    same(['No reward recorded', '', 'No reward recorded', '1', '50.00'], array_slice(tableUnder(fileRows(download('loyalty', '2026-12-01', '2026-12-01')), 'Reward', 'Kind')[0], 0, 5));
    Clock::fix(null);
});

check('LOYALTY REPORT, A WHOLE MONTH with every kind of case, and a renamed reward: the page, the file and the saved rows agree', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = wholeMonth();
    $l = loyaltyAddsUp(between('2026-11-01', '2026-11-30'), 'November');
    // ₱50 off, a free drink that was taken off after paying, and one on an order that cost nothing. The cancelled one isn't there
    same([3, 38000, ['Free drink' => [2, 33000], '₱50 off' => [1, 5000]]], [$l['discounts']['n'], $l['discounts']['amount'], array_map(static fn (array $r): array => [$r['n'], $r['amount']], array_column($l['discounts']['rewards'], null, 'name'))]);
    foreach ([['2026-12-01', '2026-12-02'], ['2026-11-01', '2026-12-02'], ['2026-10-01', '2026-10-31']] as [$from, $to]) {
        loyaltyAddsUp(between($from, $to), "$from to $to");
    }
    Db::pdo()->exec("UPDATE reward_redemptions SET name = 'Any drink' WHERE order_id = (SELECT id FROM (SELECT MAX(order_id) AS id FROM reward_redemptions WHERE status = 'used') x)");
    asRole($me, 'owner');
    $rows = fileRows(download('loyalty', '2026-11-01', '2026-11-30'));
    same([['Any drink', '2', '330.00'], ['₱50 off', '1', '50.00'], ['Total', '3', '380.00']], array_map(static fn (array $r): array => [$r[0], $r[3], $r[4]], tableUnder($rows, 'Reward', 'Kind')), 'one row, under the last name');
    $points = tableUnder($rows, 'Points', 'Times');
    same([...array_map(static fn (array $r): array => [(string) $r['n'], (string) $r['sum']], array_values($l['points']['rows'])), ['', (string) $l['points']['sum']]], array_map(static fn (array $r): array => [$r[1], $r[2]], $points), 'points');
    same(Csv::pesos(Sales::forPeriod(between('2026-11-01', '2026-11-30'))['discounts']), tableUnder(fileRows(download('sales', '2026-11-01', '2026-11-30')), 'Day', 'Gross sales (PHP)')[30][2], 'and the sales file');
    truthy(str_contains(reportPage('/admin/reports/loyalty', ['from' => '2026-11-01', 'to' => '2026-11-30']), 'Any drink'), 'the page');
    Clock::fix(null);
});

check('LOYALTY REPORT, POINTS HELD NOW: expired, below zero and deleted accounts', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    $eve = pointsCustomer('eve@example.test', '0918 000 0001');
    pointsBy('2026-12-01 08:00', $ana, $me, 95);
    pointsBy('2026-12-01 08:00', $bea, $me, 40);
    pointsBy('2026-12-01 08:00', $eve, $me, 7);
    $o = soldOn('2026-12-01 09:00', $me, TWO_AND_ROLL, 'gcash', false, 'picked_up', $ana);                   // ₱310: 15, so 110
    soldOn('2026-12-01 10:00', $me, TWO_AND_ROLL, 'gcash', false, 'new', $ana, 'money_off');                 // 10 left
    refundAt('2026-12-02 09:00', $o, 31000, $me);                                                            // 15 taken back: 5 below zero
    same(['points' => 47, 'accounts' => 2, 'owed' => 5, 'owing' => 1], LoyaltyService::held());
    asRole($me, 'manager');
    truthy(preg_match('#Points below zero now<br>.*?</span></span><b class="num">−5</b>#', $b = reportPage('/admin/reports/loyalty')) === 1 && str_contains($b, 'On 2 accounts, as of now'), 'on the page');
    Customers::delete($eve, 'customer');
    $l = loyaltyAddsUp(between('2026-12-02', '2026-12-02'));
    same([[1, -7], 40], [happened($l['points'])['closed'], $l['held']['points']], 'a deleted account');

    // 12 months later Bea's points are past their last day, before anyone wrote that down
    Clock::fix(manila('2027-12-01 12:00'));
    same(40, LoyaltyService::held()['points'], 'the last day');
    Clock::fix(manila('2027-12-02 00:00'));
    $rows = (int) Db::pdo()->query('SELECT COUNT(*) FROM loyalty_transactions')->fetchColumn();
    same(['points' => 0, 'accounts' => 0, 'owed' => 5, 'owing' => 1], LoyaltyService::held(), 'the day after');
    reportPage('/admin/reports/loyalty');
    same($rows, (int) Db::pdo()->query('SELECT COUNT(*) FROM loyalty_transactions')->fetchColumn(), 'the report writes nothing');
    same(1, LoyaltyService::expireDue());
    $l = loyaltyAddsUp(between('2027-12-02', '2027-12-02'));
    same([['expired' => [1, -40]], 0], [happened($l['points']), $l['held']['points']]);
    Clock::fix(null);
});

check('LOYALTY REPORT, BRANCH: another branch is never in these figures, and a full card belongs to the branch that filled it', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $id] = stickerSession(['name' => 'Four drinks', 'needed' => 4, 'most_cards' => 3]);
    pointsBy('2026-12-01 11:00', $ana, $me, 200);
    $here = soldOn('2026-12-01 12:00', $me, DRINKS_2, 'gcash', false, 'picked_up', $ana, 'money_off');      // ₱170: 8 points, 2 stickers
    $there = soldOn('2026-12-01 13:00', $me, DRINKS_2, 'gcash', false, 'picked_up', $ana, 'money_off');     // the same there: the card is full
    $pdo = Db::pdo();
    $pdo->exec("INSERT INTO branches (code, name) VALUES ('second', 'Second branch')");
    $two = (int) $pdo->lastInsertId();
    foreach (['orders' => 'id', 'payments' => 'order_id', 'loyalty_transactions' => 'order_id', 'sticker_transactions' => 'order_id', 'reward_redemptions' => 'order_id'] as $table => $column) {
        $pdo->exec("UPDATE $table SET branch_id = $two WHERE $column = $there");
    }
    $day = manila('2026-12-01');
    $a = loyaltyAddsUp(Period::ofDay($day), 'here');
    $b = loyaltyAddsUp(Period::ofDay($day, $two), 'there');
    same([['collected' => [1, 8], 'used' => [1, -100], 'added' => [1, 200]], ['collected' => [1, 8], 'used' => [1, -100]]], [happened($a['points']), happened($b['points'])]);
    same([[1, 5000, 2, 0], [1, 5000, 2, 1]], array_map(static fn (array $l): array => [$l['discounts']['n'], $l['discounts']['amount'], $l['stickers']['sum'], $l['cards']['completed']], [$a, $b]));
    same([16, 16], [$a['held']['points'], $b['held']['points']], 'points belong to no branch');
    $number = static fn (int $o): string => (string) $pdo->query("SELECT order_number FROM orders WHERE id = $o")->fetchColumn();
    asRole($me, 'owner');
    $q = ['from' => '2026-12-01', 'to' => '2026-12-01'];
    $page = reportPage('/admin/reports/loyalty', $q);
    truthy(str_contains($page, $number($here)) && !str_contains($page, $number($there)) && !str_contains($page, 'at every branch'), 'only the order here');
    $pdo->exec("REPLACE INTO user_roles (user_id, branch_id, role_id) SELECT $me, $two, id FROM roles WHERE code = 'owner'");
    Auth::reset();
    $page = reportPage('/admin/reports/loyalty', $q + ['branch' => (string) $two]);
    truthy(str_contains($page, "<b>{$number($there)}</b>") && !str_contains($page, $number($here)) && !str_contains($page, '/admin/payments/') && str_contains($page, 'at every branch'), 'the order there, without a link');
    $file = download('loyalty', '2026-12-01', '2026-12-01', ['branch' => (string) $two])->body;
    truthy(str_contains($file, $number($there)) && !str_contains($file, $number($here)) && str_contains($file, 'Second branch'), 'and in its file');
    Clock::fix(null);
});

check('LOYALTY REPORT, PRIVACY AND SAFETY: no customer or team member anywhere, payments only for people who may open them, no formulas', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession(['name' => '=1+1 "Card"', 'needed' => 4]);
    pointsBy('2026-12-01 11:00', $ana, $me, 200);
    Db::pdo()->exec("UPDATE loyalty_rewards SET name = '@SUM(A1)' WHERE kind = 'money_off'");
    $o = soldOn('2026-12-01 12:00', $me, DRINKS_4, 'gcash', false, 'picked_up', $ana, 'money_off');
    Db::pdo()->exec("UPDATE customers SET name = 'Zenaida Cruz', email = 'zenaida@example.test', phone = '0999 555 1234'");
    Db::pdo()->exec("UPDATE orders SET customer_name = 'Zenaida Cruz', customer_phone = '0999 555 1234', note = 'Zenaida: less ice'");
    Db::pdo()->exec("UPDATE users SET name = 'Rosalinda Team' WHERE id = $me");
    asRole($me, 'owner');
    $q = ['from' => '2026-12-01', 'to' => '2026-12-01'];
    $file = download('loyalty', ...array_values($q));
    $page = reportPage('/admin/reports/loyalty', $q);
    foreach (['Zenaida', 'Cruz', '555 1234', 'example.test', 'less ice'] as $private) {
        truthy(!str_contains($page, $private) && !str_contains($file->body, $private), "no \"$private\"");
    }
    truthy(!str_contains($file->body, 'Rosalinda') && substr_count($page, 'Rosalinda') === substr_count(reportPage('/admin/reports/preparation', $q), 'Rosalinda'), 'a team member only as the one signed in');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $page) && str_contains($page, '>@SUM(A1)<') && str_contains($page, '>=1+1 "Card"<'), 'names are unchanged on the screen');
    $cells = array_merge(...fileRows($file));
    foreach ($cells as $cell) {
        truthy(!preg_match('/^\s*[=+@]|^\s*-(?!\d+(\.\d+)?$)/', $cell), "\"$cell\" can't start a formula");
    }
    truthy(in_array("'@SUM(A1)", $cells, true) && in_array("'=1+1 \"Card\"", $cells, true) && in_array('-100', $cells, true), 'and harmless in the file, where a number below zero stays a number');
    truthy(str_contains($page, '/admin/payments/' . paymentOf($o)), 'a link for the owner');
    asRole($me, 'manager');
    Db::pdo()->exec("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'manager' AND rp.permission_code = 'payments.view'");
    Auth::reset();
    $page = reportPage('/admin/reports/loyalty', $q);
    truthy(str_contains($page, '<b>TTO-0001</b>') && !str_contains($page, '/admin/payments') && !str_contains($page, 'Download'), 'the order without its payment');
    Clock::fix(null);
});

check('LOYALTY REPORT, EMPTY: nothing at all, a period without anything, and more orders than the list shows', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    asRole($me, 'owner');
    foreach (['today' => ' yet.', 'last_month' => '.'] as $period => $end) {
        $b = reportPage('/admin/reports/loyalty', ['period' => $period]);
        foreach (['No discounts in this period', 'No points were earned or used in this period', 'No stickers were given in this period'] as $t) {
            truthy(str_contains($b, $t . $end), "$period: $t");
        }
        truthy(str_contains($b, 'Nobody has points.') && !str_contains($b, '<table'), 'no empty tables');
        truthy(!str_contains($b = reportPage('/admin', ['period' => $period]), '<h2 class="h-md">Discounts and loyalty</h2>') && str_contains($b, 'See discounts and loyalty'), 'nothing on the overview');
    }
    $rows = fileRows(download('loyalty', '2026-11-01', '2026-11-30'));
    same([[['Total', '', '', '0', '0.00', '0.00']], [['Total', '', '', '', '', '', '0.00']], 11, [['Total', '0', '0', '0']]], [tableUnder($rows, 'Reward', 'Kind'), tableUnder($rows, 'Paid on', 'Order number'), count(tableUnder($rows, 'Points', 'Times')), tableUnder($rows, 'Sticker campaign', 'Stickers given')]);
    same(422, download('loyalty', '2026-12-04', '2026-12-01')->status, 'a wrong period');

    [$me, $ana] = [$me, pointsCustomer()];
    pointRules($me);
    $o = null;
    foreach (range(1, 6) as $i) {
        pointsBy("2026-12-01 08:0$i", $ana, $me, 500);
    }
    $o = soldOn('2026-12-01 09:00', $me, TWO_AND_ROLL, 'gcash', false, 'picked_up', $ana, 'money_off');
    $pdo = Db::pdo();
    foreach (range(1, 50) as $i) { // copies of that order
        $pdo->exec("INSERT INTO orders (branch_id, customer_id, public_token, order_number, order_type, channel, customer_name, customer_phone, note, pickup_at, status, total, discount, payment_status, idempotency_key, created_at) SELECT branch_id, customer_id, SHA2(CONCAT('t', $i), 256), CONCAT('COPY-', $i), order_type, channel, customer_name, customer_phone, note, pickup_at, status, total, discount, payment_status, MD5($i), created_at FROM orders WHERE id = $o");
        $new = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO payments (branch_id, order_id, live_order_id, method, amount_centavos, status, idempotency_key, taken_by, paid_at) SELECT branch_id, $new, $new, method, amount_centavos, status, MD5(CONCAT('p', $i)), taken_by, paid_at + INTERVAL $i MINUTE FROM payments WHERE order_id = $o");
    }
    $b = reportPage('/admin/reports/loyalty', ['from' => '2026-12-01', 'to' => '2026-12-01']);
    same([true, 50, false], [str_contains($b, 'Show the orders (the newest 50)'), substr_count($b, '<div class="cl-top">'), str_contains($b, '>TTO-0001<')], 'the newest 50 of 51');
    same(52, count(tableUnder(fileRows(download('loyalty', '2026-12-01', '2026-12-01')), 'Paid on', 'Order number')), 'all of them in the file');
    Clock::fix(null);
});
