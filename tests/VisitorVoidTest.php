<?php
declare(strict_types=1);

// DineFlow Phase 5, Part C: refunds, voids, payment method corrections and requests to a manager.
// Uses posSession(), posAdd(), payForm(), countOf() (VisitorPosTest), onlineOrder() (VisitorSalesTest),
// payFor(), staffPost() (StaffBoardTest), workElsewhere(), lastOrder() (VisitorOrderTest), auditRows().

use Tto\Auth\Auth;
use Tto\Clock;
use Tto\Db;
use Tto\Order\OrderService;
use Tto\Order\Orders;
use Tto\Order\Summary;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;
use Tto\Payment\Requests;

function aKey(): string
{
    return bin2hex(random_bytes(16));
}

/** A paid counter order of ₱190. @return array{0:int, 1:int} order and payment id */
function soldAtCounter(array $with = []): array
{
    posAdd('Butter Croissant', null, [], 2);
    staffPost('/pos/pay', payForm($with));
    $o = (int) lastOrder()['id'];
    return [$o, (int) Payments::forOrder($o)['id']];
}

function asRole(int $id, string $role): void
{
    \Tto\Auth\Roles::change($id, $role);
    Auth::reset();
}

function orderRow(int $id): array
{
    return Db::pdo()->query("SELECT status, payment_status, cancelled_reason FROM orders WHERE id = $id")->fetch(PDO::FETCH_NUM);
}

check('REFUND: part, then the rest; never more than was paid; a full refund cancels an open order', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [$o, $p] = soldAtCounter();
    asRole($me, 'manager');
    $post = static fn (array $with) => staffPost("/admin/payments/$p/refund", $with + ['key' => aKey(), 'reason' => 'quality', 'amount' => '']);
    foreach (['too much' => ['amount' => '190.01'], 'zero' => ['amount' => '0'], 'not a number' => ['amount' => 'all'], 'no reason' => ['reason' => ''], 'a void reason' => ['reason' => 'wrong_method'], 'other without a note' => ['reason' => 'other'], 'no key' => ['key' => '']] as $what => $with) {
        same(422, $post($with)->status, $what);
    }
    same(0, countOf('refunds'));
    $key = aKey();
    same(303, $post(['amount' => '95', 'key' => $key, 'note' => 'Ana was upset'])->status);
    same(303, $post(['amount' => '95', 'key' => $key])->status, 'the same form again');
    same([1, ['new', 'partially_refunded', null]], [countOf('refunds'), orderRow($o)]);
    same(422, $post(['amount' => '95.01'])->status, 'more than is left');
    same(303, $post(['reason' => 'cancelled'])->status, 'empty means the rest');
    same([['cancelled', 'refunded', 'Order cancelled'], 2], [orderRow($o), countOf('refunds')]);
    same(422, $post([])->status, 'nothing left');
    truthy(!str_contains(implode('', array_column(auditRows('payment.refunded'), 'details')), 'Ana'), 'no typed text in the activity records');
    $b = get("/admin/payments/$p")->body;
    truthy(str_contains($b, '₱190, in full') && str_contains($b, 'Ana was upset') && str_contains($b, 'already refunded in full'), 'details');
    same([], Reconciliation::forDay(manila('2026-12-01')));
    $s = Summary::forDay(manila('2026-12-01'));
    same([19000, 19000, 0], [$s['sales'], $s['refunds'], $s['net']]);
    same(false, PaymentService::record($o, ['method' => 'gcash', 'cash_given' => null, 'reference' => null, 'confirmed' => true], aKey(), $me, null, 'pos')['ok'], 'a refunded order is not paid again');
    Clock::fix(null);
});

check('REFUND WINDOW: 7 days, on the day it is given, and GCash only after sending it back', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [$o, $p] = soldAtCounter(['method' => 'gcash', 'confirmed' => '1', 'hand_over' => '1']);
    same(false, PaymentService::refund($p, 9500, 'wrong_item', '', false, aKey(), $me)['ok'], 'not sent yet');
    Clock::fix(manila('2026-12-08 23:59'));
    same(true, PaymentService::refund($p, 9500, 'wrong_item', '', true, aKey(), $me)['ok'], 'day 7');
    same(['picked_up', 'partially_refunded', null], orderRow($o));
    Clock::fix(manila('2026-12-09 00:00'));
    truthy(str_contains(PaymentService::refund($p, 9500, 'wrong_item', '', true, aKey(), $me)['message'], 'up to 7 days'), 'day 8');
    [$paid, $given] = [Summary::forDay(manila('2026-12-01')), Summary::forDay(manila('2026-12-08'))];
    same([19000, 0, 0, 9500, -9500], [$paid['net'], $paid['refunds'], $given['sales'], $given['refunds_by_method']['gcash'], $given['net']], 'the paid day does not change');
    asRole($me, 'manager');
    truthy(str_contains(\Tto\App::handle(new \Tto\Http\Request('GET', '/admin/payments', [], ['day' => '2026-12-08']))->body, 'Refunds given this day'), 'listed on its day');
    $slip = get("/admin/payments/$p/receipt")->body;
    truthy(str_contains($slip, 'Refunded') && str_contains($slip, '−₱95'), 'the slip says so');
    Clock::fix(null);
});

check('TWO REFUNDS at the same moment never give back more than was paid', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [, $p] = soldAtCounter();
    PaymentService::refund($p, 1000, 'quality', '', true, aKey(), $me); // the order's status won't change below
    Db::pdo()->beginTransaction();
    PaymentService::refund($p, 10000, 'quality', '', true, aKey(), $me);
    $other = workElsewhere(['refund' => $p, 'amount' => 10000, 'key' => aKey(), 'user' => $me]);
    usleep(1500000); // it is waiting for the lock by now
    Db::pdo()->commit();
    $r = $other();
    truthy(!$r['ok'] && str_contains($r['message'], 'up to ₱80'), json_encode($r, JSON_UNESCAPED_UNICODE));
    same(11000, (int) Db::pdo()->query('SELECT SUM(amount_centavos) FROM refunds')->fetchColumn());
    Clock::fix(null);
});

check('REFUNDS OF TWO SALES at the same moment don\'t wait for each other, and two cashiers who ask at once both get an answer', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [, $one] = soldAtCounter();
    [, $two] = soldAtCounter();
    // The first sale's refund is being saved. The second's goes through meanwhile, on a connection that waits one second at most.
    $a = Db::pdo();
    $a->beginTransaction();
    same(true, PaymentService::refund($one, 5000, 'quality', '', true, aKey(), $me)['ok']);
    Db::reset();
    Db::pdo()->exec('SET innodb_lock_wait_timeout = 1');
    try {
        same(true, PaymentService::refund($two, 5000, 'quality', '', true, aKey(), $me)['ok'], "the second refund doesn't wait for the first");
    } finally {
        $a->commit();
        Db::reset();
    }
    same([5000, 5000], array_map('intval', Db::pdo()->query('SELECT amount_centavos FROM refunds ORDER BY payment_id')->fetchAll(PDO::FETCH_COLUMN)));
    // Two cashiers ask a manager about the same payment. It ended in database error 1062 for the second one.
    Db::pdo()->beginTransaction();
    same(true, Requests::ask($one, 'refund', 'quality', null, '', $me, null)['ok']);
    $other = workElsewhere(['ask' => $one, 'user' => $me]);
    Db::pdo()->commit();
    same(['ok' => false, 'message' => 'A manager was already asked about this payment.'], $other());
    same(1, countOf('payment_requests'));
    Clock::fix(null);
});

check('VOID: same day only, kept in the list, not counted; then paid again or cancelled', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [$o, $p] = soldAtCounter(['hand_over' => '1']);
    [$o2, $p2] = soldAtCounter(['hand_over' => '1']);
    [$o3, $p3] = soldAtCounter();
    [, $p4] = soldAtCounter();
    asRole($me, 'manager');
    same(422, staffPost("/admin/payments/$p/void", ['reason' => 'wrong_method'])->status, 'what happens to the order?');
    same(422, staffPost("/admin/payments/$p/void", ['reason' => 'quality', 'cancel' => '0'])->status, 'a refund reason');
    same(303, staffPost("/admin/payments/$p/void", ['reason' => 'wrong_method', 'cancel' => '0'])->status);
    same(['picked_up', 'voided', null], orderRow($o));
    same(422, staffPost("/admin/payments/$p/void", ['reason' => 'wrong_method', 'cancel' => '0'])->status, 'once');
    same(422, staffPost("/admin/payments/$p/refund", ['reason' => 'quality', 'key' => aKey()])->status, 'a voided payment is not refunded');
    truthy(str_contains(Reconciliation::forDay(manila('2026-12-01'))[0]['text'], 'no payment is recorded'), 'reported until it is paid');
    truthy(str_contains(get('/pos/orders')->body, 'TTO-0001'), 'the counter still sees it');
    truthy(str_contains(get("/pos/orders/$o")->body, 'The earlier payment was voided'), 'and can take the right payment');
    $old = Db::pdo()->query("SELECT idempotency_key FROM payments WHERE id = $p")->fetchColumn();
    $pay = static fn (string $key) => staffPost("/pos/orders/$o/pay", ['key' => $key, 'total' => '190', 'method' => 'gcash', 'confirmed' => '1']);
    same(422, $pay($old)->status, 'the old form cannot pay again');
    same(303, $pay(aKey())->status);
    same(['picked_up', 'paid', null], orderRow($o));
    // Entered by mistake: cancelled in the same step, handed over or not.
    foreach ([[$o2, $p2], [$o3, $p3]] as [$order, $payment]) {
        same(303, staffPost("/admin/payments/$payment/void", ['reason' => 'wrong_order', 'cancel' => '1'])->status);
        same(['cancelled', 'voided', 'Wrong order'], orderRow($order));
    }
    same([], Reconciliation::forDay(manila('2026-12-01')));
    $s = Summary::forDay(manila('2026-12-01'));
    same([38000, 2, 3, 0], [$s['sales'], $s['paid'], $s['voids'], $s['to_pay']]);
    same(5, count(Payments::list(manila('2026-12-01'))), 'voided ones stay in the list');
    same(3, count(Payments::list(manila('2026-12-01'), '', '', 'voided')));
    same(false, OrderService::cancelVoided($o, 'x', $me)['ok'], 'a paid order is not cancelled after pickup');
    Clock::fix(manila('2026-12-02 00:00'));
    truthy(str_contains(PaymentService::void($p4, 'wrong_method', '', false, $me)['message'], 'only on the day'), 'next day');
    Clock::fix(null);
});

check('CORRECT PAYMENT METHOD: only by the cashier who took it, within 15 minutes; the sale stays', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [$o, $p] = soldAtCounter();
    truthy(str_contains(get("/pos/orders/$o")->body, 'Correct payment method'), 'offered');
    same(422, staffPost("/pos/orders/$o/correct", ['method' => 'gcash'])->status, 'GCash not checked');
    same(422, staffPost("/pos/orders/$o/correct", ['method' => 'card', 'confirmed' => '1'])->status);
    same(303, staffPost("/pos/orders/$o/correct", ['method' => 'gcash', 'confirmed' => '1'])->status);
    $r = Payments::find($p);
    same(['gcash', 19000, null, 'paid', 'Cash to GCash'], [$r['method'], (int) $r['amount_centavos'], $r['cash_given_centavos'], $r['status'], $r['events'][1]['detail']]);
    $s = Summary::forDay(manila('2026-12-01'));
    same([19000, 0, 19000, 1], [$s['sales'], $s['by_method']['cash'], $s['by_method']['gcash'], $s['corrections']]);
    same(1, count(auditRows('payment.corrected')));
    \Tto\Auth\Users::create('Lia', 'lia@tto.test', 'role-password-123', 'cashier');
    $someone = (int) Db::pdo()->query("SELECT id FROM users WHERE email = 'lia@tto.test'")->fetchColumn();
    same(false, PaymentService::correctMethod($p, 'cash', false, $someone, null)['ok'], 'someone else');
    Clock::fix(manila('2026-12-01 10:15'));
    same(true, PaymentService::correctMethod($p, 'cash', false, $me, null)['ok'], '15 minutes');
    Clock::fix(manila('2026-12-01 10:16'));
    same(false, PaymentService::correctMethod($p, 'gcash', true, $me, null)['ok'], '16 minutes');
    truthy(!str_contains(get("/pos/orders/$o")->body, 'Correct payment method'), 'not offered any more');
    // Never across midnight, so a finished day doesn't change.
    Db::pdo()->exec("UPDATE payments SET paid_at = '2026-12-01 23:55:00' WHERE id = $p");
    Clock::fix(manila('2026-12-02 00:01'));
    same(false, PaymentService::correctMethod($p, 'gcash', true, $me, null)['ok'], 'the next day');
    Clock::fix(null);
});

check('ASK A MANAGER: a cashier changes nothing; the manager approves or declines', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [$o, $p] = soldAtCounter();
    foreach (["/admin/payments/$p/refund", "/admin/payments/$p/void", "/admin/payments/$p/decline"] as $path) {
        same(403, staffPost($path, ['key' => aKey(), 'reason' => 'quality', 'cancel' => '1'])->status, "cashier $path");
    }
    $ask = static fn (array $with) => staffPost("/pos/orders/$o/ask", $with + ['what' => 'refund:quality']);
    foreach (['nothing chosen' => ['what' => ''], 'made up' => ['what' => 'refund:free'], 'other kind' => ['what' => 'gift:quality'], 'too much' => ['amount' => '191'], 'odd amount' => ['amount' => 'x']] as $what => $with) {
        same(422, $ask($with)->status, $what);
    }
    same(303, $ask(['amount' => '95', 'note' => 'spilled'])->status);
    same(422, $ask([])->status, 'one request at a time');
    same([['new', 'paid', null], 0, 1], [orderRow($o), countOf('refunds'), countOf('payment_requests')], 'nothing changed yet');
    truthy(str_contains(get("/pos/orders/$o")->body, 'Waiting for a manager'), 'the cashier sees it waits');
    asRole($me, 'manager');
    foreach (['/admin', '/admin/payments', '/admin/summary'] as $path) {
        truthy(str_contains(get($path)->body, '1 request is waiting'), $path);
    }
    $b = get("/admin/payments/$p")->body;
    truthy(str_contains($b, 'Request from Jun') && str_contains($b, 'name="amount" inputmode="decimal" autocomplete="off" maxlength="12" value="95"') && str_contains($b, 'value="quality" required checked') && str_contains($b, 'spilled'), 'the form is filled in');
    same(303, staffPost("/admin/payments/$p/decline", [])->status);
    same(422, staffPost("/admin/payments/$p/decline", [])->status, 'answered once');
    asRole($me, 'cashier');
    truthy(str_contains(get("/pos/orders/$o")->body, 'Declined by Jun'), 'the cashier sees the answer');
    same(303, $ask(['what' => 'void:wrong_order'])->status, 'can ask again');
    asRole($me, 'manager');
    same(303, staffPost("/admin/payments/$p/void", ['reason' => 'wrong_order', 'cancel' => '1'])->status);
    same(['declined', 'approved'], Db::pdo()->query('SELECT status FROM payment_requests ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    same([], Requests::open());
    Clock::fix(null);
});

check('TYPED NOTES go after 30 days, on payments and cancelled orders; chosen reasons stay', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    [$o, $p] = soldAtCounter();
    Requests::ask($p, 'refund', 'quality', null, 'Ana, 0917', $me, null);
    PaymentService::refund($p, 9500, 'other', 'Ana, 0917', true, aKey(), $me);
    $a = onlineOrder('Butter Croissant', 'new', $me);
    $b = onlineOrder('Butter Croissant', 'new', $me);
    OrderService::changeStatus((int) $a['id'], 'new', 'cancelled', 'team', $me, 'orders_screen', 'Ana called, 0917');
    OrderService::changeStatus((int) $b['id'], 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out');
    $pdo = Db::pdo();
    $read = static fn (): array => array_merge(
        $pdo->query("SELECT note FROM payment_events WHERE event = 'refunded'")->fetchAll(PDO::FETCH_COLUMN),
        $pdo->query('SELECT note FROM payment_requests')->fetchAll(PDO::FETCH_COLUMN),
        $pdo->query("SELECT cancelled_reason FROM orders WHERE status = 'cancelled' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN),
        $pdo->query("SELECT reason FROM order_status_history WHERE to_status = 'cancelled' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN)
    );
    $age = static function (int $days) use ($pdo): void {
        $pdo->exec("UPDATE payment_events SET created_at = NOW() - INTERVAL $days DAY");
        $pdo->exec("UPDATE payment_requests SET requested_at = NOW() - INTERVAL $days DAY");
        $pdo->exec("UPDATE order_status_history SET changed_at = NOW() - INTERVAL $days DAY");
        PaymentService::removeOldNotes();
        Orders::removeOldTypedReasons();
    };
    $age(29);
    same(['Ana, 0917', 'Ana, 0917', 'Ana called, 0917', 'An item ran out', 'Ana called, 0917', 'An item ran out'], $read(), '29 days');
    $age(31);
    same([null, null, 'Other', 'An item ran out', 'Other', 'An item ran out'], $read(), '31 days');
    same('other', $pdo->query("SELECT reason FROM payment_events WHERE event = 'refunded'")->fetchColumn(), 'the chosen reason stays');
    truthy(str_contains((string) file_get_contents(TTO_PUBLIC . '/app/src/Auth/Auth.php'), 'removeOldNotes'), 'runs at sign-in');
    Clock::fix(null);
});

check('CUSTOMER PAGES and undo: refunds are shown plainly, typed notes never, and undo keeps the records', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $o = onlineOrder('Butter Croissant', 'ready', $me);
    payFor((int) $o['id'], $me);
    PaymentService::refund((int) Payments::forOrder((int) $o['id'])['id'], 9500, 'other', 'secret words', true, aKey(), $me);
    $b = get('/order/' . $o['public_token'])->body;
    truthy(str_contains($b, 'Your payment was given back.') && str_contains($b, '<span>Refunded</span>') && !str_contains($b, 'secret words') && !str_contains($b, 'Reason:'), 'refunded and cancelled');
    $o = onlineOrder('Butter Croissant', 'ready', $me);
    payFor((int) $o['id'], $me);
    PaymentService::refund((int) Payments::forOrder((int) $o['id'])['id'], 5000, 'quality', '', true, aKey(), $me);
    truthy(str_contains(get('/order/' . $o['public_token'])->body, 'Part of this payment was given back.'), 'partly refunded');
    same(true, OrderService::changeStatus((int) $o['id'], 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok'], 'still handed over');
    $was = Db::pdo()->query('SELECT * FROM refunds')->fetchAll();
    foreach (\Tto\Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . '/scripts/undo/0021_create_refunds.sql')) as $sql) {
        Db::pdo()->exec($sql);
    }
    (new \Tto\Migrator(Db::pdo(), TTO_PUBLIC . '/migrations'))->migrate();
    same($was, Db::pdo()->query('SELECT * FROM refunds')->fetchAll(), 'refunds survive undo and upgrade');
    // Reconciliation finds more given back than was paid.
    Db::pdo()->exec('UPDATE refunds SET amount_centavos = 9900 WHERE id = 2');
    truthy(str_contains(implode(' ', array_column(Reconciliation::forDay(manila('2026-12-01')), 'text')), 'more than the payment'), 'too much refunded');
    Clock::fix(null);
});
