<?php
declare(strict_types=1);

// DineFlow Phase 5, Part B: paying at pickup, order slips, payment history, sales and reconciliation.
// Uses posSession(), posAdd(), payForm(), countOf() (VisitorPosTest), makeOrder(), payFor(), staffPost(),
// staffSession(), pollBoard() (StaffBoardTest), workElsewhere(), setPrice(), lastOrder() (VisitorOrderTest).

use Tto\Auth\Auth;
use Tto\Clock;
use Tto\Db;
use Tto\Order\OrderService;
use Tto\Order\Summary;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;

/** @return array<string,mixed> an online order moved to $status */
function onlineOrder(string $item, string $status, int $staff, string $name = 'Ana Reyes'): array
{
    $o = makeOrder([[$item, null, [], 1, '']], $name, '2026-12-01 10:30');
    foreach (['new' => [], 'preparing' => ['preparing'], 'ready' => ['preparing', 'ready']][$status] as $i => $to) {
        OrderService::changeStatus((int) $o['id'], $i === 0 ? 'new' : 'preparing', $to, 'team', $staff, 'orders_screen');
    }
    return $o;
}

/** @param array<string,mixed> $with */
function payOnline(array $order, array $with = []): \Tto\Http\Response
{
    return staffPost("/pos/orders/{$order['id']}/pay", $with + ['key' => bin2hex(random_bytes(16)), 'total' => (string) $order['total'], 'method' => 'cash', 'cash_given' => '1000']);
}

/** Puts orders and payments on this day, as the summary reads them. */
function onDay(string $day): void
{
    Db::pdo()->exec("UPDATE orders SET created_at = '$day 09:00:00'");
    Db::pdo()->exec("UPDATE payments SET paid_at = '$day 09:30:00'");
}

check('PICKUP NEEDS A PAYMENT: "Picked up" is refused until the POS has taken it, then paid and handed over in one step', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $o = onlineOrder('Butter Croissant', 'ready', $me);
    $r = OrderService::changeStatus((int) $o['id'], 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([false, 'ready'], [$r['ok'], $r['status']]);
    truthy(str_contains($r['message'], "isn't paid yet"), $r['message']);
    $before = json_decode(pollBoard()->body, true);
    truthy(str_contains($before['html'], 'Take payment') && !str_contains($before['html'], 'value="picked_up"'), 'orders screen offers the payment instead');
    foreach (['TTO-0001', 'tto 1', '1'] as $q) {
        same("/pos/orders/{$o['id']}", \Tto\App::handle(new \Tto\Http\Request('GET', '/pos/orders', [], ['find' => $q]))->headers['Location'] ?? '', "found by $q");
    }
    truthy(str_contains(get("/pos/orders/{$o['id']}")->body, '₱95 received, hand it over'), 'one button for both');
    $r = payOnline($o, ['pick_up' => '1', 'cash_given' => '100']);
    same(303, $r->status);
    same(['picked_up', 'paid'], [lastOrder()['status'], lastOrder()['payment_status']]);
    $p = Payments::forOrder((int) $o['id']);
    same([9500, 10000, 500, 'website'], [(int) $p['amount_centavos'], (int) $p['cash_given_centavos'], (int) $p['change_centavos'], $p['channel']]);
    truthy(str_contains(get('/order/' . $o['public_token'])->body, '<span>Paid</span>'), "the customer's page says paid");
    // Paid early, handed over later.
    $early = onlineOrder('Butter Croissant', 'new', $me);
    $was = json_decode(pollBoard()->body, true)['cursor'];
    payOnline($early, ['pick_up' => '1']);
    same(['new', 'paid'], [lastOrder()['status'], lastOrder()['payment_status']], 'an order that is not ready stays where it is');
    truthy($was !== json_decode(pollBoard()->body, true)['cursor'], 'the orders screen refreshes after a payment alone');
    Clock::fix(null);
});

check('PAYING ONCE: a repeat, a second tablet, a cancelled and an older order never take money twice or wrongly', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $o = onlineOrder('Butter Croissant', 'ready', $me);
    $key = bin2hex(random_bytes(16));
    same(422, payOnline($o, ['total' => '1'])->status, 'another total than the page showed');
    same(303, payOnline($o, ['key' => $key])->status);
    same(303, payOnline($o, ['key' => $key])->status, 'the same form again');
    $again = payOnline($o);
    truthy($again->status === 422 && str_contains(html_entity_decode($again->body), "was already paid at 10:00 AM, taken by Jun. Don't take the money again."), 'a second tablet is told');
    same(1, countOf('payments'));

    // Two at the same moment: the second waits for the first, then is told.
    $o = onlineOrder('Butter Croissant', 'ready', $me);
    $gcash = ['method' => 'gcash', 'cash_given' => null, 'reference' => null, 'confirmed' => true];
    Db::pdo()->beginTransaction();
    PaymentService::record((int) $o['id'], $gcash, bin2hex(random_bytes(16)), $me, null, 'pos');
    $other = workElsewhere(['pay' => (int) $o['id'], 'payment' => $gcash, 'key' => bin2hex(random_bytes(16)), 'user' => $me]);
    Db::pdo()->commit();
    $r = $other();
    truthy(!$r['ok'] && str_contains($r['message'], 'already paid'), json_encode($r));
    same(2, countOf('payments'));

    // Cancelled at the same moment as the payment.
    $o = onlineOrder('Butter Croissant', 'ready', $me);
    Db::pdo()->beginTransaction();
    OrderService::changeStatus((int) $o['id'], 'ready', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up');
    $other = workElsewhere(['pay' => (int) $o['id'], 'payment' => $gcash, 'key' => bin2hex(random_bytes(16)), 'user' => $me]);
    Db::pdo()->commit();
    $r = $other();
    truthy(!$r['ok'] && str_contains($r['message'], 'is cancelled'), json_encode($r));

    $old = onlineOrder('Butter Croissant', 'new', $me);
    Db::pdo()->exec("UPDATE orders SET status = 'picked_up', payment_status = NULL WHERE id = {$old['id']}");
    same(false, PaymentService::record((int) $old['id'], $gcash, bin2hex(random_bytes(16)), $me, null, 'pos')['ok'], 'finished before payments: never marked paid');
    same(2, countOf('payments'));
    Clock::fix(null);
});

check('ORDER SLIP: comes from the saved order, never from the menu, and claims nothing about tax', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    posSession();
    posAdd('Caramel Macchiato', 'iced', ['Oat milk'], 2, '');
    staffPost('/pos/pay', payForm(['cash_given' => '400', 'name' => 'Bea']));
    $path = '/pos/orders/' . lastOrder()['id'] . '/receipt';
    $was = get($path)->body;
    foreach (['TTO-0001', '2 × Caramel Macchiato', 'Iced, oat milk +₱30', '₱195 each', '₱390', '₱400', '₱10', 'Not an official receipt', '1 Dec 2026, 10:00 AM', 'data-print'] as $t) {
        truthy(str_contains($was, $t), "slip shows $t");
    }
    foreach (['VAT', 'TIN', 'Bea', 'Sample St.'] as $t) {
        truthy(!str_contains($was, $t), "slip doesn't show $t");
    }
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $was), 'nothing the CSP would block');
    truthy(str_contains($was, '<link rel="icon"'), 'its own icon: without one the browser asks for /favicon.ico, which is not there');
    setPrice('products', 'Caramel Macchiato', 999);
    setPrice('extras', 'Oat milk', 99);
    Db::pdo()->exec("UPDATE products SET name = 'Renamed', is_active = 0 WHERE name = 'Caramel Macchiato'");
    same($was, get($path)->body, 'unchanged after the menu changed');
    $unpaid = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana', '2026-12-01 10:30');
    same(404, get("/pos/orders/{$unpaid['id']}/receipt")->status, 'no slip without a payment');
    Clock::fix(null);
});

check('PAYMENT HISTORY: a cashier sees today only; people with permission see any day', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    foreach (['Butter Croissant', 'Butter Croissant'] as $i) {
        posAdd($i);
        staffPost('/pos/pay', payForm(['hand_over' => '1']));
    }
    Db::pdo()->exec("UPDATE payments SET paid_at = '2026-11-30 15:00:00', method = 'gcash' WHERE order_id = 1");
    $b = get('/pos/payments')->body;
    truthy(str_contains($b, 'TTO-0002') && !str_contains($b, 'TTO-0001'), "today's only");
    foreach (['/pos/orders/1', '/pos/orders/1/receipt'] as $p) {
        same(404, get($p)->status, "another day's payment: $p");
    }
    same(422, staffPost('/pos/orders/2/pay', ['key' => 'x'])->status);
    foreach (['/admin/payments', '/admin/payments/1', '/admin/payments/1/receipt'] as $p) {
        same(403, get($p)->status, "cashier $p");
    }
    \Tto\Auth\Roles::change($me, 'manager');
    Auth::reset();
    $list = static fn (array $q): string => \Tto\App::handle(new \Tto\Http\Request('GET', '/admin/payments', [], $q))->body;
    truthy(str_contains($list(['day' => '2026-11-30']), 'TTO-0001') && !str_contains($list(['day' => '2026-11-30']), 'TTO-0002'), 'by day');
    truthy(str_contains($list(['q' => 'tto-1']), 'TTO-0001'), 'by number, any day');
    truthy(!str_contains($list(['method' => 'gcash']), 'TTO-0002') && str_contains($list(['method' => 'cash']), 'TTO-0002'), 'by method');
    same(200, \Tto\App::handle(new \Tto\Http\Request('GET', '/admin/payments', [], ['q' => "' OR 1=1", 'day' => 'x', 'method' => 'zz']))->status, 'odd searches');
    truthy(str_contains(get('/admin/payments/1')->body, '30 Nov 2026, 3:00 PM by Jun on Counter'), 'details');
    same(200, get('/admin/payments/1/receipt')->status);
    Clock::fix(null);
});

check('SALES: orders from before payments count when picked up, all others by their payment, each once', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $old = onlineOrder('Butter Croissant', 'new', $me);          // ₱95, finished the earlier way
    Db::pdo()->exec("UPDATE orders SET status = 'picked_up', payment_status = NULL WHERE id = {$old['id']}");
    payFor((int) onlineOrder('Butter Croissant', 'ready', $me)['id'], $me); // ₱95 GCash, paid but not picked up
    onlineOrder('Butter Croissant', 'ready', $me);               // ₱95 not paid
    posAdd('Butter Croissant', null, [], 2);                     // ₱190 cash at the counter
    staffPost('/pos/pay', payForm());
    onDay('2026-12-01');
    $s = Summary::forDay(manila('2026-12-01'));
    same([38000, 3, 9500, 1, 4], [$s['sales'], $s['paid'], $s['unrecorded'], $s['to_pay'], $s['placed']]);
    same([['cash' => 19000, 'gcash' => 9500], ['pos' => 19000, 'website' => 9500]], [$s['by_method'], $s['by_channel']]);
    same([['name' => 'Butter Croissant', 'qty' => 4, 'amount' => 380]], $s['top']);
    // Paid the next day: that day's sale, not this one's.
    Db::pdo()->exec("UPDATE payments SET paid_at = '2026-12-02 08:00:00' WHERE method = 'gcash'");
    same([28500, 9500], [Summary::forDay(manila('2026-12-01'))['sales'], Summary::forDay(manila('2026-12-02'))['sales']]);
    \Tto\Auth\Roles::change($me, 'manager');
    Auth::reset();
    $b = \Tto\App::handle(new \Tto\Http\Request('GET', '/admin/summary', [], ['day' => '2026-12-01']))->body;
    foreach (['₱285', 'Before payments were recorded', 'Cash from sales should be ₱190', 'Payments and orders match.'] as $t) {
        truthy(str_contains($b, $t), "summary shows $t");
    }
    truthy(str_contains(get('/admin')->body, 'Net sales'), 'overview');
    Clock::fix(null);
});

check('RECONCILIATION finds each kind of mismatch, and nothing on a good day', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $ids = [];
    foreach (range(1, 5) as $i) {
        $o = onlineOrder('Butter Croissant', 'ready', $me);
        payFor($ids[] = (int) $o['id'], $me);
    }
    onDay('2026-12-01');
    $day = manila('2026-12-01');
    same([], Reconciliation::forDay($day), 'all match');
    $pdo = Db::pdo();
    $pdo->exec("UPDATE payments SET amount_centavos = 9000 WHERE order_id = $ids[0]");
    $pdo->exec("UPDATE orders SET status = 'cancelled' WHERE id = $ids[1]");
    $pdo->exec("UPDATE payments SET status = 'voided', live_order_id = NULL WHERE order_id = $ids[2]");
    $pdo->exec("UPDATE orders SET status = 'picked_up', payment_status = 'voided' WHERE id = $ids[2]");
    $pdo->exec("UPDATE orders SET payment_status = 'unpaid' WHERE id = $ids[3]");
    same([
        ['TTO-0001', 'The payment is ₱90, but the order is ₱95.'],
        ['TTO-0002', 'Cancelled, but still paid.'],
        ['TTO-0003', 'Picked up, but no payment is recorded.'],
        ['TTO-0004', 'The order says "To pay", but its payment record says otherwise.'],
    ], array_map(static fn ($i) => [$i['number'], $i['text']], Reconciliation::forDay($day)));
    same([], Reconciliation::forDay(manila('2026-12-02')), 'only that day');
    Clock::fix(null);
});
