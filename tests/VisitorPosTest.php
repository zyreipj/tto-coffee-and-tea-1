<?php
declare(strict_types=1);

// DineFlow Phase 5, Part A: selling at the counter. Named to load after the files whose helpers it uses:
// staffSession(), staffPost(), makeOrder(), pollBoard() (StaffBoardTest), get(), newVisitor() (AuthTest),
// pid(), extraId(), manila(), auditRows(), lastOrder(), setPrice(), orderElsewhere() (VisitorOrderTest).

use Tto\Auth\Session;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Menu\Menu;
use Tto\Order\Cart;
use Tto\Order\OrderService;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;

/** A signed-in cashier on a registered POS, 1 Dec 2026, 10 AM. @return int the cashier's id */
function posSession(): int
{
    $id = staffSession();
    Devices::register('Counter', 'pos', $id);
    return $id;
}

/** The form at /pos/pay, as the page shows it now. @param array<string,mixed> $with @return array<string,mixed> */
function payForm(array $with = []): array
{
    $b = get('/pos/pay')->body;
    truthy((bool) preg_match('/name="key" value="([0-9a-f]{32})"/', $b, $m), 'the form has its one-time key');
    preg_match_all('/name="shown\[([0-9a-f]+)\]" value="([^"]+)"/', $b, $s);
    return $with + ['key' => $m[1], 'shown' => array_combine($s[1], $s[2]), 'method' => 'cash', 'cash_given' => '1000'];
}

function posAdd(string $item, ?string $temp = null, array $extras = [], int $qty = 1, string $note = ''): \Tto\Http\Response
{
    return staffPost('/pos/cart/add', ['product_id' => (string) pid($item), 'temperature' => (string) $temp, 'extras' => array_map('extraId', $extras), 'quantity' => (string) $qty, 'note' => $note]);
}

function countOf(string $table): int
{
    return (int) Db::pdo()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
}

check('MONEY is read and shown in centavos, never as a fraction', function () {
    foreach (['500' => 50000, '1,000' => 100000, '₱ 95.5' => 9550, '95.05' => 9505, '0' => 0] as $in => $out) {
        same($out, Money::parse((string) $in), (string) $in);
    }
    foreach (['', '-5', '1e3', '5.005', 'abc', '99999999', '1.', '.5'] as $bad) {
        same(null, Money::parse($bad), "\"$bad\"");
    }
    same(['₱1,234', '₱0.05', '−₱12.50'], [Money::format(123400), Money::format(5), Money::format(-1250)]);
});

check('COUNTER SALE: build, pay in cash, and the order, payment, history and records agree', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    same(303, get('/pos/pay')->status, 'nothing to pay yet');
    posAdd('Caramel Macchiato', 'iced', ['Oat milk'], 2, 'less ice'); // 2 x 195
    posAdd('Butter Croissant');                                     // 95
    $b = get('/pos')->body;
    foreach (['Iced, oat milk', 'less ice', '₱485', 'Pay ₱485'] as $t) {
        truthy(str_contains($b, $t), "order panel shows $t");
    }
    $r = staffPost('/pos/pay', payForm(['cash_given' => '500', 'name' => ' Bea ', 'note' => 'blue cup']));
    same(303, $r->status);
    $o = lastOrder();
    same(["/pos/orders/{$o['id']}", 'new', 'pos', 'pickup', 'Bea', '', 'blue cup', 485, 'paid', null], [$r->headers['Location'], $o['status'], $o['channel'], $o['order_type'], $o['customer_name'], $o['customer_phone'], $o['note'], (int) $o['total'], $o['payment_status'], $o['customer_id']]);
    $p = Db::pdo()->query('SELECT * FROM payments')->fetchAll();
    same(1, count($p));
    same([(int) $o['id'], 'cash', 48500, 50000, 1500, 'paid', $me, '2026-12-01 10:00:00'], [(int) $p[0]['order_id'], $p[0]['method'], (int) $p[0]['amount_centavos'], (int) $p[0]['cash_given_centavos'], (int) $p[0]['change_centavos'], $p[0]['status'], (int) $p[0]['taken_by'], $p[0]['paid_at']]);
    truthy((int) $p[0]['device_id'] > 0 && $p[0]['device_id'] === $o['device_id'], 'the tablet is recorded');
    same([['new', 'team', 'pos', $me]], array_map(static fn ($h) => [$h['to_status'], $h['actor_type'], $h['source'], (int) $h['changed_by']], Db::pdo()->query('SELECT * FROM order_status_history')->fetchAll()));
    same([1, 1, 1], [count(auditRows('payment.recorded')), count(auditRows('order.placed')), countOf('payment_events')]);
    truthy(!str_contains(implode('', array_column(array_merge(auditRows('payment.recorded'), auditRows('order.placed')), 'details')), 'Bea'), 'no name in the activity records');
    $page = get("/pos/orders/{$o['id']}")->body;
    truthy(str_contains($page, 'Change: ₱15') && str_contains($page, 'Paid ₱485 by Cash, from ₱500'), 'the change is shown');
    same([], Cart::lines(Cart::COUNTER), 'ready for the next customer');
    // The other screens
    $board = pollBoard()->body;
    truthy(str_contains($board, '₱485 paid') && !str_contains($board, 'cancel-box') && str_contains($board, '"counter":true'), 'orders screen: paid, no cancel button, no new-order sound');
    truthy(str_contains(get('/pos/orders')->body, $o['order_number']), 'in the open orders');
    Clock::fix(null);
});

check('PAYMENT PROBLEMS save nothing: too little cash, no method, GCash not confirmed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    posSession();
    posAdd('Butter Croissant');
    $bad = [
        'short' => [['cash_given' => '90'], 'The cash is ₱5 short of ₱95.'],
        'empty' => [['cash_given' => ''], 'Enter the cash'],
        'negative' => [['cash_given' => '-100'], 'Enter the cash'],
        'no method' => [['method' => ''], 'Choose how'],
        'unknown method' => [['method' => 'card'], 'Choose how'],
        'nested' => [['method' => ['cash']], 'Choose how'],
        'gcash not checked' => [['method' => 'gcash'], 'tick the box'],
        'odd reference' => [['method' => 'gcash', 'confirmed' => '1', 'reference' => '<b>1</b>'], 'reference number can have'],
        'no key' => [['key' => ''], 'Nothing was saved'],
    ];
    foreach ($bad as $what => [$with, $says]) {
        $r = staffPost('/pos/pay', payForm($with));
        same(422, $r->status, $what);
        truthy(str_contains(html_entity_decode($r->body), $says), "$what: $says");
    }
    same([0, 0], [countOf('orders'), countOf('payments')]);
    same(303, staffPost('/pos/pay', payForm(['method' => 'gcash', 'confirmed' => '1', 'reference' => '1234 567 890', 'amount' => '1', 'total' => '1']))->status);
    $p = Db::pdo()->query('SELECT * FROM payments')->fetch();
    same(['gcash', 9500, null, null, '1234 567 890'], [$p['method'], (int) $p['amount_centavos'], $p['cash_given_centavos'], $p['change_centavos'], $p['reference']], 'an amount sent by the browser is ignored');
    Clock::fix(null);
});

check('PRICE OR MENU CHANGES before paying: nothing is saved until the cashier takes the new total', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    posSession();
    posAdd('Butter Croissant', null, [], 2);
    $form = payForm();
    setPrice('products', 'Butter Croissant', 105);
    $r = staffPost('/pos/pay', $form);
    same(422, $r->status);
    foreach (['Nothing was saved, because the order changed.', 'Butter Croissant is now ₱105 (was ₱95).', 'The total is now ₱210.'] as $t) {
        truthy(str_contains($r->body, $t), $t);
    }
    Menu::setSoldOut(pid('Butter Croissant'), true);
    same(422, staffPost('/pos/pay', ['shown' => [], 'key' => $form['key'], 'method' => 'cash', 'cash_given' => '1000'])->status, 'sold out');
    truthy(str_contains(get('/pos')->body, 'sold out now'), 'the order says why');
    same(422, staffPost('/pos/cart/add', ['product_id' => (string) pid('Butter Croissant'), '_ajax' => '1'])->status, "can't be added");
    Menu::setSoldOut(pid('Butter Croissant'), false);
    same([0, 0], [countOf('orders'), countOf('payments')]);
    same(303, staffPost('/pos/pay', payForm())->status, 'taking the new total works');
    same(21000, (int) Db::pdo()->query('SELECT amount_centavos FROM payments')->fetchColumn());
    Clock::fix(null);
});

check('SENDING THE PAYMENT TWICE, also at the same moment, makes one order and one payment', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    posAdd('Butter Croissant');
    $form = payForm();
    $a = staffPost('/pos/pay', $form)->headers['Location'];
    same($a, staffPost('/pos/pay', $form)->headers['Location'], 'the same form goes to the same order');
    same([1, 1], [countOf('orders'), countOf('payments')]);

    posAdd('Butter Croissant');
    $form = payForm();
    $lines = Cart::lines(Cart::COUNTER);
    $payment = PaymentService::fromForm(['method' => 'cash', 'cash_given' => '100']);
    $counter = ['user_id' => $me, 'device_id' => 1, 'payment' => $payment, 'hand_over' => false];
    Db::pdo()->beginTransaction();
    OrderService::place($lines, ['name' => '', 'phone' => '', 'note' => '', 'pickup' => '2026-12-01 10:00'], $form['key'], null, $form['shown'], 'pickup', $counter);
    $other = orderElsewhere($lines, $form['shown'], $form['key'], $counter);
    Db::pdo()->commit();
    $r = $other();
    same([(int) lastOrder()['id'], false], [(int) $r['order'], $r['created']], 'the second gets the first one\'s order');
    same([2, 2], [countOf('orders'), countOf('payments')]);
    $twice = false;
    try {
        Db::pdo()->exec("INSERT INTO payments (branch_id, order_id, live_order_id, method, amount_centavos, status, idempotency_key, taken_by, paid_at) VALUES (1, 1, 1, 'cash', 1, 'paid', 'x', $me, NOW())");
    } catch (PDOException $e) {
        $twice = $e->getCode() === '23000';
    }
    truthy($twice, 'the database itself refuses a second live payment');
    Clock::fix(null);
});

check('HOURS: the online pause and closing time stop online orders, not the counter', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    \Tto\Cafe\Ordering::setPaused(true, $me);
    posAdd('Butter Croissant');
    same(303, staffPost('/pos/pay', payForm())->status, 'while paused');
    $online = OrderService::place(['x' => ['product_id' => pid('Butter Croissant'), 'temperature' => null, 'extra_ids' => [], 'quantity' => 1, 'note' => '']], ['name' => 'A', 'phone' => '', 'note' => '', 'pickup' => '2026-12-01 10:30'], bin2hex(random_bytes(16)));
    same(null, $online['order'], 'online is refused');
    \Tto\Cafe\Ordering::setPaused(false, $me);
    $close = \Tto\Cafe\Hours::on(manila('2026-12-01 10:00'))['closes'];
    Clock::fix($close->modify('-10 minutes'));
    posAdd('Butter Croissant');
    same(303, staffPost('/pos/pay', payForm())->status, 'in the last minutes before closing');
    same(2, countOf('orders'));
    Clock::fix(null);
});

check('HAND OVER NOW finishes a counter order at once; no other order can skip the kitchen', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm(['hand_over' => '1']));
    $o = lastOrder();
    same('picked_up', $o['status']);
    same(['new', 'picked_up'], Db::pdo()->query("SELECT to_status FROM order_status_history WHERE order_id = {$o['id']} ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));
    truthy(!str_contains(get('/pos/orders')->body, "/pos/orders/{$o['id']}\""), 'not in the open orders');
    same(200, get("/pos/orders/{$o['id']}")->status, 'its change is still shown');
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm());
    same(false, OrderService::changeStatus((int) lastOrder()['id'], 'new', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    Clock::fix(null);
});

check('A PAID ORDER cannot be cancelled, by the team or online', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm());
    $o = lastOrder();
    $r = OrderService::changeStatus((int) $o['id'], 'new', 'cancelled', 'team', $me, 'orders_screen', 'The customer asked to cancel');
    same([false, 'new'], [$r['ok'], $r['status']]);
    truthy(str_contains($r['message'], 'is paid'), $r['message']);
    \Tto\Settings::set('customer_can_cancel', '1', null);
    same(false, OrderService::cancelByCustomer($o)['ok'], 'a counter order');
    $online = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana', '2026-12-01 10:30');
    Db::pdo()->exec("UPDATE orders SET payment_status = 'paid' WHERE id = {$online['id']}");
    $online = \Tto\Order\Orders::findByToken($online['public_token']);
    truthy(str_contains(OrderService::cancelByCustomer($online)['message'], 'is paid'), 'a paid online order');
    $page = get('/order/' . $online['public_token'])->body;
    truthy(!str_contains($page, 'Cancel order') && !str_contains($page, 'Pay when you pick up') && !str_contains($page, 'To pay at pickup'), 'its page says paid and offers no cancelling');
    Db::pdo()->exec("UPDATE orders SET payment_status = 'unpaid' WHERE id = {$online['id']}");
    same(true, OrderService::cancelByCustomer($online)['ok'], 'an unpaid one still can');
    Clock::fix(null);
});

check('CUSTOMER ACCOUNT: found only by a full email or number, shown partly hidden, limited, and optional', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    posSession();
    $id = Customers::create('mika.santos@example.test', ['name' => 'Mika Santos', 'phone' => '0917 123 4567', 'marketing' => false], 'customer-password-1');
    Customers::create('other@example.test', ['name' => 'Other One', 'phone' => '0918 000 0000', 'marketing' => false], 'customer-password-1');
    Customers::create('third@example.test', ['name' => 'Third One', 'phone' => '0918 000 0000', 'marketing' => false], 'customer-password-1');
    posAdd('Butter Croissant');
    foreach (['mika', 'mika.santos', '%@example.test', '0917', '', 'Mika Santos', '09180000000'] as $q) {
        staffPost('/pos/customer', ['find' => $q]);
        truthy(!str_contains(get('/pos/pay')->body, 'Remove from this order'), "\"$q\" finds nobody");
    }
    staffPost('/pos/customer', ['find' => '+63 917 123 4567']);
    $b = get('/pos/pay')->body;
    truthy(str_contains($b, 'Mika Santos') && str_contains($b, 'm•••@example.test'), 'found by number');
    truthy(!str_contains($b, 'mika.santos') && !str_contains($b, '0917 123'), 'email and number not shown in full');
    staffPost('/pos/customer', ['remove' => '1']);
    truthy(!str_contains(get('/pos/pay')->body, 'Mika Santos'), 'removed');
    staffPost('/pos/customer', ['find' => 'MIKA.santos@example.test']);
    staffPost('/pos/pay', payForm());
    same([$id, 'Mika Santos', ''], [(int) lastOrder()['customer_id'], lastOrder()['customer_name'], lastOrder()['customer_phone']]);
    same(1, count(Customers::orders($id)), "in the customer's account");
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm());
    same(null, lastOrder()['customer_id'], 'not carried over to the next order');
    posAdd('Butter Croissant');
    for ($i = 0; $i < 25; $i++) {
        staffPost('/pos/customer', ['find' => "try$i@example.test"]);
    }
    staffPost('/pos/customer', ['find' => 'mika.santos@example.test']);
    truthy(str_contains($b = get('/pos/pay')->body, 'Too many searches') && !str_contains($b, 'Mika Santos'), 'searching is limited');
    Clock::fix(null);
});

check("THE COUNTER ORDER is apart from the website cart and doesn't pass to the next person", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    posSession();
    posAdd('Butter Croissant');
    same([0, 1], [count(Cart::lines()), count(Cart::lines(Cart::COUNTER))]);
    Cart::add(pid('Matcha Latte'), 'iced', [], 1, '');
    truthy(!str_contains(json_encode(Cart::lines(Cart::COUNTER)), (string) pid('Matcha Latte') . ','), 'the website cart stays out');
    Session::put('pos_customer', ['id' => 1]);
    \Tto\Auth\Auth::logout();
    same([[], null], [Cart::lines(Cart::COUNTER), Session::get('pos_customer')], 'cleared on sign-out');
    Clock::fix(null);
});

check('POS ACCESS: a revoked tablet or a signed-out person can sell nothing', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    posAdd('Butter Croissant');
    $form = payForm();
    Devices::revoke((int) Devices::current('pos')['id'], $me);
    same(403, staffPost('/pos/pay', $form)->status, 'revoked');
    \Tto\Auth\Auth::logout();
    get('/team/login');
    same('/team/login?next=%2Fstaff', staffPost('/pos/pay', $form)->headers['Location'], 'signed out');
    same([0, 0], [countOf('orders'), countOf('payments')]);
    Clock::fix(null);
});

check('PAYMENT TABLES: open orders become unpaid, finished ones stay unrecorded, and undo never deletes payments', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    $pdo = Db::pdo();
    $undo = static function () use ($pdo): void {
        foreach (['0021_create_refunds.sql', '0020_add_payment_history_permission.sql', '0019_create_payments.sql', '0018_add_counter_orders.sql'] as $f) {
            foreach (\Tto\Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$f")) as $sql) {
                $pdo->exec($sql);
            }
        }
    };
    $up = static fn () => (new \Tto\Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    $open = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana', '2026-12-01 10:30');
    $done = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ben', '2026-12-01 10:30');
    $pdo->exec("UPDATE orders SET status = 'picked_up' WHERE id = {$done['id']}");
    $may = static fn (): array => $pdo->query("SELECT r.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE rp.permission_code = 'payments.refund' OR rp.permission_code = 'payments.view' GROUP BY r.code HAVING COUNT(*) = 2 ORDER BY r.code")->fetchAll(PDO::FETCH_COLUMN);
    $undo();
    same([], $pdo->query("SHOW TABLES LIKE 'payment%'")->fetchAll(), 'no payments: removed');
    same([], $may(), 'payment history permission removed');
    $up();
    same(['manager', 'owner'], $may(), 'and back');
    same(['unpaid', null], $pdo->query('SELECT payment_status FROM orders ORDER BY id')->fetchAll(PDO::FETCH_COLUMN), 'open and finished');
    same(['website', 'website'], $pdo->query('SELECT channel FROM orders')->fetchAll(PDO::FETCH_COLUMN));
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm());
    $was = $pdo->query('SELECT * FROM payments')->fetchAll();
    $undo();
    $up();
    same($was, $pdo->query('SELECT * FROM payments')->fetchAll(), 'payments survive undo and upgrade');
    same('paid', lastOrder()['payment_status']);
    Clock::fix(null);
});
