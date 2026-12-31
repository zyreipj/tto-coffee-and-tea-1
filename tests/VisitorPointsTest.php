<?php
declare(strict_types=1);

// DineFlow Phase 7, Part A: collecting points (docs/modules/LOYALTY.md). Uses posSession(), posAdd(),
// payForm(), countOf() (VisitorPosTest), aKey(), asRole() (VisitorVoidTest), staffPost(), payFor()
// (StaffBoardTest), workElsewhere(), lastOrder() (VisitorOrderTest), orderVersion() (VisitorWorkflowTest),
// customerSignIn(), accountPost() (VisitorAccountTest), auditRows(), pid(), manila().

use Tto\Auth\Session;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rules;
use Tto\Mail\Mailer;
use Tto\Migrator;
use Tto\Order\Actor;
use Tto\Order\Cart;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Payment\Payments;
use Tto\Payment\Reconciliation;

const GCASH = ['method' => 'gcash', 'cash_given' => null, 'reference' => null, 'confirmed' => true];

/** Saves new rules the way the page does. @param array<string,mixed> $with */
function pointRules(int $user, array $with = []): void
{
    $now = Rules::current();
    $r = Rules::save($with + ['is_on' => 1] + array_intersect_key($now, array_flip(['pesos_per_point', 'minimum_order', 'category_ids', 'expiry_months'])), $now['id'], $user);
    same(true, $r['ok'], $r['message']);
}

function pointsCustomer(string $email = 'ana@example.test', string $phone = '0917 123 4567'): int
{
    return Customers::create($email, ['name' => 'Ana Reyes', 'phone' => $phone, 'marketing' => false], CUSTOMER_PW);
}

/** A cashier on a POS, a customer, and points switched on. @return array{0:int, 1:int} team member and customer id */
function pointsSession(array $rules = []): array
{
    $me = posSession();
    pointRules($me, $rules);
    return [$me, pointsCustomer()];
}

/** An order placed by this customer, moved on and paid as asked. @param list<array{0:string, 1:?string, 2:int}> $items */
function memberOrder(?int $customer, int $me, string $to = 'picked_up', array $items = [['Butter Croissant', null, 2]], bool $pay = true): int
{
    Cart::clear();
    foreach ($items as [$name, $temp, $qty]) {
        Cart::add(pid($name), $temp, [], $qty, '');
    }
    $r = OrderService::place(Cart::lines(), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $customer);
    Cart::clear();
    truthy($r['order'] !== null, (string) $r['error']);
    $id = (int) $r['order']['id'];
    $pay && payFor($id, $me);
    foreach (['new' => [], 'ready' => [['new', 'preparing'], ['preparing', 'ready']], 'picked_up' => [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']]][$to] as [$a, $b]) {
        same(true, OrderService::changeStatus($id, $a, $b, 'team', $me, 'orders_screen')['ok'], "$a to $b");
    }
    return $id;
}

function paymentOf(int $order): int
{
    return (int) Payments::forOrder($order)['id'];
}

/** The balance, after checking that every balance equals its rows and every order its payment. */
function pointsNow(int $customer): int
{
    same([], LoyaltyService::mismatches(), 'balances and rows');
    same([], array_filter(Reconciliation::forDay(manila('2026-12-01')), static fn ($i) => str_contains($i['text'], 'should have given')), 'orders and rows');
    return LoyaltyService::balance($customer)['balance'];
}

/** @return list<array{0:string, 1:int}> kind and points, oldest first */
function pointRows(?int $order = null): array
{
    return array_map(static fn ($r) => [$r['kind'], (int) $r['points']], Db::pdo()->query('SELECT kind, points FROM loyalty_transactions' . ($order === null ? '' : " WHERE order_id = $order") . ' ORDER BY id')->fetchAll());
}

function undoPoints(): void
{
    foreach (['0032_create_news', '0031_create_referrals', '0026_create_sticker_campaigns', '0025_create_rewards', '0024_create_points'] as $undo) { // newest first
        foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$undo.sql")) as $sql) {
            Db::pdo()->exec($sql);
        }
    }
}

check('POINTS UPGRADE: off, with the approved settings; earlier orders never collect; undo keeps points once given', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $up = static fn () => (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    $me = posSession();
    $ana = pointsCustomer();
    $r = Rules::current();
    same([0, 20, 0, 4, 12], [$r['is_on'], $r['pesos_per_point'], $r['minimum_order'], count($r['category_ids']), $r['expiry_months']]);
    $may = static fn (): array => $pdo->query("SELECT r.code, rp.permission_code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE rp.permission_code LIKE 'loyalty%' ORDER BY 1, 2")->fetchAll(PDO::FETCH_NUM);
    same([['manager', 'loyalty.adjust'], ['manager', 'loyalty.manage'], ['owner', 'loyalty.adjust'], ['owner', 'loyalty.manage']], $may());
    $open = memberOrder($ana, $me, 'ready');
    undoPoints();
    same([[], [], []], [$pdo->query("SHOW TABLES LIKE 'loyalty%'")->fetchAll(), $pdo->query("SHOW COLUMNS FROM order_items LIKE 'category_id'")->fetchAll(), $may()], 'nothing given: removed');
    same(['0024_create_points.sql', '0025_create_rewards.sql', '0026_create_sticker_campaigns.sql', '0031_create_referrals.sql', '0032_create_news.sql'], $up());
    pointRules($me);
    same(true, OrderService::changeStatus($open, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    same([0, []], [pointsNow($ana), pointRows()], 'an order open during the upgrade');
    $o = memberOrder($ana, $me);
    same(9, pointsNow($ana));
    truthy((int) $pdo->query("SELECT category_id FROM order_items WHERE order_id = $o")->fetchColumn() === (int) $pdo->query("SELECT id FROM categories WHERE slug = 'pastries'")->fetchColumn(), 'the line keeps its menu group');
    $was = [$pdo->query('SELECT * FROM loyalty_transactions')->fetchAll(), $pdo->query('SELECT * FROM loyalty_accounts')->fetchAll(), $pdo->query('SELECT * FROM loyalty_rules')->fetchAll()];
    undoPoints();
    same([], $may(), 'permissions go');
    $up();
    same($was, [$pdo->query('SELECT * FROM loyalty_transactions')->fetchAll(), $pdo->query('SELECT * FROM loyalty_accounts')->fetchAll(), $pdo->query('SELECT * FROM loyalty_rules')->fetchAll()], 'points and rules survive undo and upgrade');
    same(9, pointsNow($ana));
    Clock::fix(null);
});

check('POINTS ARE GIVEN once an order is paid and picked up, on every path, and never to guests', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    // Counter, prepared first. ₱190 gives 9.
    $attach = static fn () => staffPost('/pos/customer', ['find' => 'ana@example.test']);
    posAdd('Butter Croissant', null, [], 2);
    $attach();
    truthy(str_contains(get('/pos/pay')->body, 'ana@') === false, 'the email stays partly hidden');
    staffPost('/pos/pay', payForm());
    $a = (int) lastOrder()['id'];
    same([$ana, 0], [(int) lastOrder()['customer_id'], pointsNow($ana)], 'paid, not picked up');
    foreach ([['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']] as [$from, $to]) {
        OrderService::changeStatus($a, $from, $to, 'team', $me, 'orders_screen');
    }
    same(9, pointsNow($ana), 'counter');
    // Hand over now
    posAdd('Butter Croissant');
    $attach();
    staffPost('/pos/pay', payForm(['hand_over' => '1']));
    same(['picked_up', 13], [lastOrder()['status'], pointsNow($ana)], 'handed over at once: ₱95 gives 4');
    // Online, paid and handed over in one step
    $o = memberOrder($ana, $me, 'ready', [['Butter Croissant', null, 2]], false);
    same(13, pointsNow($ana), 'ready, not paid');
    $key = aKey();
    foreach ([1, 2] as $time) {
        same(303, staffPost("/pos/orders/$o/pay", ['key' => $key, 'total' => '190', 'method' => 'cash', 'cash_given' => '200', 'pick_up' => '1'])->status);
        same(22, pointsNow($ana), "sent $time times");
    }
    same(false, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    // The right payment after a void
    PaymentService::void(paymentOf($o), 'wrong_method', '', false, $me);
    same(13, pointsNow($ana), 'voided');
    same(true, PaymentService::record($o, GCASH, aKey(), $me, null, 'pos')['ok']);
    same([22, [['collected', 9], ['taken_back', -9], ['collected', 9]]], [pointsNow($ana), pointRows($o)], 'paid again');
    // Guests
    memberOrder(null, $me);
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm(['hand_over' => '1']));
    same([22, 1], [pointsNow($ana), countOf('loyalty_accounts')], 'guest orders give nothing');
    $row = Db::pdo()->query('SELECT * FROM loyalty_transactions ORDER BY id LIMIT 1')->fetch();
    same(['team', $me, '2026-12-01 10:00:00', 1], [$row['actor_type'], (int) $row['actor_id'], $row['created_at'], (int) $row['branch_id']], 'who, when and where');
    Clock::fix(null);
});

check('POINTS WHEN AN ORDER CHANGES: every row of the table in the plan', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $refund = static fn (int $o, ?int $amount = null) => PaymentService::refund(paymentOf($o), $amount ?? (int) Payments::forOrder($o)['amount_centavos'], 'quality', '', true, aKey(), $me);
    $cases = [
        'cancelled before it was paid' => ['new', false, fn ($o) => OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up'), 0, []],
        'full refund before pickup' => ['ready', true, fn ($o) => $refund($o), 0, []],
        'full refund after pickup' => ['picked_up', true, fn ($o) => $refund($o), 0, [['collected', 9], ['taken_back', -9]]],
        'partial refund before pickup' => ['ready', true, function ($o) use ($refund, $me) {
            $refund($o, 5000);
            return OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
        }, 7, [['collected', 7]]],
        'partial refund after pickup' => ['picked_up', true, fn ($o) => $refund($o, 1001), 8, [['collected', 9], ['taken_back', -1]]],
        'a refund too small to matter' => ['picked_up', true, fn ($o) => $refund($o, 1000), 9, [['collected', 9]]],
        'voided, order kept' => ['picked_up', true, fn ($o) => PaymentService::void(paymentOf($o), 'wrong_method', '', false, $me), 0, [['collected', 9], ['taken_back', -9]]],
        'voided, order cancelled' => ['picked_up', true, fn ($o) => PaymentService::void(paymentOf($o), 'wrong_order', '', true, $me), 0, [['collected', 9], ['taken_back', -9]]],
        'voided before pickup' => ['ready', true, fn ($o) => PaymentService::void(paymentOf($o), 'wrong_order', '', true, $me), 0, []],
        'method corrected' => ['picked_up', true, fn ($o) => PaymentService::correctMethod(paymentOf($o), 'cash', true, $me, null), 9, [['collected', 9]]],
    ];
    foreach ($cases as $what => [$to, $pay, $change, $points, $rows]) {
        $before = pointsNow($ana);
        $o = memberOrder($ana, $me, $to, [['Butter Croissant', null, 2]], $pay);
        $r = $change($o);
        same(true, $r['ok'], "$what: {$r['message']}");
        same([$points, $rows], [pointsNow($ana) - $before, pointRows($o)], $what);
    }
    // Three refunds in a row, then nothing is left.
    $before = pointsNow($ana);
    $o = memberOrder($ana, $me);
    foreach ([[5000, 7], [9000, 2], [5001, null], [5000, 0]] as [$amount, $left]) {
        same($left !== null, $refund($o, $amount)['ok'], "refund $amount");
        $left === null || same($left, pointsNow($ana) - $before, "after $amount");
    }
    Clock::fix(null);
});

check('POINTS AND ITEMS TAKEN OFF: the item never counts, paid or not, also with another refund', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $items = [['Butter Croissant', null, 2], ['Caramel Macchiato', 'iced', 1]]; // 190 + 165
    $last = static fn (int $o): int => (int) Db::pdo()->query("SELECT MAX(id) FROM order_items WHERE order_id = $o")->fetchColumn();
    $pickUp = static fn (int $o) => OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    $o = memberOrder($ana, $me, 'ready', $items, false);
    same(17, LoyaltyService::order($o)['coming']);
    same(true, OrderService::removeItem($o, $last($o), orderVersion($o), 'unavailable', $me)['ok']);
    same(9, LoyaltyService::order($o)['coming'], 'the order page says the new number');
    payFor($o, $me);
    $pickUp($o);
    same(9, pointsNow($ana), 'not paid');
    $o = memberOrder($ana, $me, 'ready', $items);
    same(true, PaymentService::refundItem(paymentOf($o), $last($o), orderVersion($o), 'unavailable', true, aKey(), $me)['ok']);
    PaymentService::refund(paymentOf($o), 5000, 'quality', '', true, aKey(), $me);
    $pickUp($o);
    same(16, pointsNow($ana), 'paid: ₱190 less ₱50 gives 7');
    same([], Reconciliation::forDay(manila('2026-12-01')));
    Clock::fix(null);
});

check('POINTS RULES: groups, smallest order, rounding; an order keeps the rules it was placed under', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $on = ['is_on' => 1, 'pesos_per_point' => 20, 'minimum_order' => 200];
    foreach ([[20000, 0, 20000, 10], [19999, 0, 19999, 0], [20000, 0, 35000, 10], [20000, 5000, 30000, 7], [30000, 0, 25000, 12], [0, 0, 50000, 0], [3000, 5000, 40000, 0], [23999, 0, 23999, 11]] as [$items, $refunds, $kept, $points]) {
        same($points, Rules::points($on, $items, $refunds, $kept), "$items $refunds $kept");
    }
    same(0, Rules::points(['is_on' => 0] + $on, 90000, 0, 90000), 'off');
    [$me, $ana] = pointsSession();
    $drinks = (int) Db::pdo()->query("SELECT id FROM categories WHERE slug = 'drinks'")->fetchColumn();
    $both = [['Butter Croissant', null, 2], ['Caramel Macchiato', 'iced', 1]];
    $first = memberOrder($ana, $me, 'ready', $both);
    pointRules($me, ['category_ids' => [$drinks], 'pesos_per_point' => 10, 'minimum_order' => 300]);
    $second = memberOrder($ana, $me, 'ready', $both);
    $small = memberOrder($ana, $me, 'ready', [['Caramel Macchiato', 'iced', 1]]);
    pointRules($me, ['is_on' => 0]);
    $off = memberOrder($ana, $me, 'ready', $both);
    pointRules($me);
    foreach ([[$first, 17], [$second, 16], [$small, 0], [$off, 0]] as [$o, $points]) {
        $before = pointsNow($ana);
        OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
        same($points, pointsNow($ana) - $before, "order $o");
    }
    PaymentService::refund(paymentOf($second), 5501, 'quality', '', true, aKey(), $me);
    same(17, pointsNow($ana), 'what is kept no longer reaches the smallest order');
    Db::pdo()->exec("UPDATE products SET category_id = $drinks WHERE name = 'Butter Croissant'");
    same([], Reconciliation::forDay(manila('2026-12-01')), 'moving an item to another group changes no old order');
    Clock::fix(null);
});

check('POINTS ALREADY GONE: the balance goes below zero and new points fill it; the database refuses a second row', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $o = memberOrder($ana, $me);
    same(true, LoyaltyService::correct($ana, -9, 'mistake', aKey(), $me)['ok']);
    PaymentService::refund(paymentOf($o), 19000, 'quality', '', true, aKey(), $me);
    same([-9, null], [pointsNow($ana), LoyaltyService::balance($ana)['last_day']]);
    same(false, LoyaltyService::correct($ana, -1, 'mistake', aKey(), $me)['ok'], 'a correction never lowers it further');
    $o = memberOrder($ana, $me, 'picked_up', [['Butter Croissant', null, 4]]);
    same(10, pointsNow($ana), '-9 and 19');
    foreach ([null, 'refund:999'] as $cause) {
        LoyaltyService::settle(Db::pdo(), $o, new Actor('team', $me, 'pos'), $cause);
    }
    same(10, pointsNow($ana), 'asking again changes nothing');
    try {
        Db::pdo()->exec("INSERT INTO loyalty_transactions (account_id, branch_id, order_id, kind, points, source_key, actor_type, created_at) SELECT account_id, branch_id, order_id, kind, points, source_key, actor_type, created_at FROM loyalty_transactions WHERE order_id = $o");
        truthy(false, 'a second row for the same payment must be refused');
    } catch (PDOException $e) {
        same('23000', $e->getCode());
    }
    // Changed behind the app's back: reported, not corrected.
    Db::pdo()->exec('UPDATE loyalty_accounts SET balance = 50');
    Db::pdo()->exec("UPDATE loyalty_transactions SET points = 5 WHERE order_id = $o");
    asRole($me, 'manager');
    truthy(str_contains(get('/admin/loyalty')->body, 'the balance is 50, but its rows add up to -4'), 'on the points page');
    truthy(str_contains(html_entity_decode(\Tto\App::handle(new \Tto\Http\Request('GET', '/admin/summary', [], ['day' => date('Y-m-d')]))->body . json_encode(Reconciliation::forDay(new DateTimeImmutable('today')))), 'should have given 19 points, but its records add up to 5'), 'with the payments');
    same([50, 5], array_map('intval', [Db::pdo()->query('SELECT balance FROM loyalty_accounts')->fetchColumn(), Db::pdo()->query("SELECT points FROM loyalty_transactions WHERE order_id = $o")->fetchColumn()]));
    Clock::fix(null);
});

check('POINTS EXPIRY: the last day counts, midnight ends it, and a shorter time never starts within 30 days', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $v = static fn (string $at, ?int $months): array => ['created_at' => "$at 09:00:00", 'expiry_months' => $months];
    foreach ([
        'plain' => ['2027-12-01', [$v('2026-01-01', 12)]],
        'rules saved before the last activity' => ['2027-06-01', [$v('2026-01-01', 12), $v('2026-02-01', 6)]],
        'shorter later' => ['2027-06-01', [$v('2026-01-01', 12), $v('2026-12-10', 6)]],
        'shorter, already past' => ['2027-08-31', [$v('2026-01-01', 12), $v('2027-08-01', 6)]],
        'shorter, near the old end' => ['2027-12-01', [$v('2026-01-01', 12), $v('2027-11-20', 6)]],
        'saved again, same months' => ['2027-08-31', [$v('2026-01-01', 12), $v('2027-08-01', 6), $v('2027-08-20', 6)]],
        'longer' => ['2028-12-01', [$v('2026-01-01', 12), $v('2027-01-01', 24)]],
        'longer, too late' => ['2027-12-01', [$v('2026-01-01', 12), $v('2027-12-02', 24)]],
        'never' => [null, [$v('2026-01-01', 12), $v('2027-01-01', null)]],
        'never, then 3 months' => ['2027-03-01', [$v('2026-01-01', null), $v('2027-01-10', 3)]],
    ] as $what => [$day, $versions]) {
        same($day, Rules::lastDay('2026-12-01 10:00:00', $versions), $what);
    }
    same('2027-02-28', Rules::lastDay('2026-08-31 10:00:00', [$v('2026-01-01', 6)]), 'end of a month');
    [$me, $ana] = pointsSession();
    $o = memberOrder($ana, $me);
    same(['balance' => 9, 'last_day' => '2027-12-01'], array_slice(LoyaltyService::balance($ana), 1));
    Clock::fix(manila('2027-06-01 10:00'));
    LoyaltyService::correct($ana, 5, 'apology', aKey(), $me);
    same('2027-12-01', LoyaltyService::balance($ana)['last_day'], 'a correction does not extend it');
    Clock::fix(manila('2027-12-01 23:59'));
    same([0, 14], [LoyaltyService::expireDue(), LoyaltyService::balance($ana)['balance']], 'the last minute');
    Clock::fix(manila('2027-12-02 00:00'));
    same([1, 0, 0], [LoyaltyService::expireDue(), LoyaltyService::expireDue(), pointsNow($ana)], 'midnight, once');
    same([['collected', 9], ['corrected', 5], ['expired', -14]], pointRows());
    LoyaltyService::correct($ana, 3, 'apology', aKey(), $me);
    same([3, '2028-12-02'], [LoyaltyService::balance($ana)['balance'], LoyaltyService::balance($ana)['last_day']], 'points added to an empty balance get the full time');
    Clock::fix(manila('2028-12-03 08:00'));
    same(0, LoyaltyService::balance($ana)['balance'], 'opening the page is enough');
    LoyaltyService::correct($ana, 3, 'apology', aKey(), $me);
    Clock::fix(manila('2029-12-04 08:00'));
    $r = LoyaltyService::correct($ana, 2, 'apology', aKey(), $me);
    truthy(str_contains($r['message'], 'now 2 points'), 'expired points go before new ones arrive: ' . $r['message']);
    same([], LoyaltyService::mismatches());
    Clock::fix(null);
});

check('POINTS CORRECTIONS: only with the permission, up to 500, a chosen reason, once per form, recorded', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    same(403, staffPost('/admin/loyalty/find', ['find' => 'ana@example.test'])->status, 'a cashier');
    asRole($me, 'manager');
    $fix = static fn (array $with = []) => staffPost('/admin/loyalty/correct', $with + ['customer' => (string) $ana, 'do' => 'add', 'points' => '20', 'reason' => 'missing', 'key' => aKey()]);
    same([303, []], [$fix()->status, pointRows()], 'no account was found first');
    foreach (['ana', 'ana@', '0917'] as $part) {
        staffPost('/admin/loyalty/find', ['find' => $part]);
        truthy(!str_contains(get('/admin/loyalty/account')->body, 'Ana Reyes'), "\"$part\" finds nobody");
    }
    foreach (['0917 123 4567', 'ANA@example.test'] as $full) {
        same('/admin/loyalty/account', staffPost('/admin/loyalty/find', ['find' => $full])->headers['Location'], 'nothing personal in the address');
        $b = get('/admin/loyalty/account')->body;
        truthy(str_contains($b, 'Ana Reyes') && !str_contains($b, 'ana@example.test'), 'found, with the email partly hidden');
    }
    foreach (['none' => ['points' => ''], 'zero' => ['points' => '0'], 'too many' => ['points' => '501'], 'below zero' => ['points' => '-5'], 'part of a point' => ['points' => '1.5'], 'typed reason' => ['reason' => 'Ana called'], 'no reason' => ['reason' => ''], 'no choice' => ['do' => ''], 'more than there is' => ['do' => 'remove'], 'no key' => ['key' => '']] as $what => $with) {
        same(422, $fix($with)->status, $what);
    }
    same(303, $fix(['customer' => '99'])->status, 'another account in another tab');
    same([], pointRows());
    $key = aKey();
    same([303, 303], [$fix(['key' => $key, 'points' => '500'])->status, $fix(['key' => $key, 'points' => '500'])->status]);
    same([500, 422, 303], [pointsNow($ana), $fix(['do' => 'remove', 'points' => '501'])->status, $fix(['do' => 'remove', 'points' => '30', 'reason' => 'mistake'])->status]);
    same([470, 2], [pointsNow($ana), count(auditRows('loyalty.corrected'))]);
    truthy(!str_contains(json_encode(auditRows('loyalty.corrected')), 'Ana'), 'no name in the activity records');
    truthy(str_contains(get('/admin/loyalty/account')->body, 'Removed by the café: points given by mistake'), 'in the history');
    for ($i = 0; $i < 25; $i++) {
        staffPost('/admin/loyalty/find', ['find' => 'x@example.test']);
    }
    truthy(str_contains(get('/admin/loyalty/account')->body, 'Too many searches'), 'searches are limited');
    // Someone else on the same browser doesn't get the account that was open.
    Session::put('loyalty_customer', ['id' => $ana, 'name' => 'Ana Reyes', 'email' => 'a•••', 'by' => $me + 1]);
    truthy(!str_contains(get('/admin/loyalty/account')->body, 'Ana Reyes'), 'found by another person');
    Clock::fix(null);
});

check('POINTS RULES PAGE: checks what is typed, saves versions, and refuses an old screen', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = posSession();
    asRole($me, 'manager');
    $b = get('/admin/loyalty')->body;
    truthy(str_contains($b, 'Points are off') && str_contains($b, 'Every balance and sticker card matches') && substr_count($b, '<h1') === 1, 'starts off');
    $ids = array_map('strval', Rules::current()['category_ids']);
    $save = static fn (array $with = []) => staffPost('/admin/loyalty/rules', $with + ['version' => (string) Rules::current()['id'], 'is_on' => '1', 'pesos_per_point' => '20', 'minimum_order' => '', 'groups' => $ids, 'expiry_months' => '12']);
    foreach (['no pesos' => ['pesos_per_point' => ''], 'zero' => ['pesos_per_point' => '0'], 'centavos' => ['pesos_per_point' => '20.5'], 'minimum' => ['minimum_order' => '-1'], 'no group' => ['groups' => []], 'unknown group' => ['groups' => ['999']], 'one month' => ['expiry_months' => '1'], 'too long' => ['expiry_months' => '61'], 'nested' => ['pesos_per_point' => ['20']]] as $what => $with) {
        same(422, $save($with)->status, $what);
    }
    same(1, countOf('loyalty_rules'));
    same(303, $save()->status);
    same(303, $save()->status, 'nothing changed');
    same([2, 1], [countOf('loyalty_rules'), count(auditRows('loyalty.rules_changed'))]);
    same([422, 2], [$save(['version' => '1', 'pesos_per_point' => '50'])->status, countOf('loyalty_rules')], 'an old screen');
    same(303, $save(['expiry_months' => '', 'minimum_order' => '100', 'groups' => [$ids[0]]])->status);
    $r = Rules::current();
    same([null, 100, [(int) $ids[0]]], [$r['expiry_months'], $r['minimum_order'], $r['category_ids']]);
    Clock::fix(null);
});

check('REWARDS PAGE: the balance, the last day and every row, for the customer only; the kitchen sees nothing', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    pointsCustomer('bea@example.test', '0918 000 0000');
    $o = memberOrder($ana, $me);
    $open = memberOrder($ana, $me, 'ready');
    PaymentService::refund(paymentOf($o), 5000, 'quality', '', true, aKey(), $me);
    LoyaltyService::correct($ana, 5, 'apology', aKey(), $me);
    $token = static fn (int $id): string => (string) Db::pdo()->query("SELECT public_token FROM orders WHERE id = $id")->fetchColumn();
    truthy(str_contains(html_entity_decode(get('/order/' . $token($open))->body), "You'll collect 9 points when"), 'before pickup');
    truthy(str_contains(get('/order/' . $token($o))->body, 'You collected 7 points'), 'after pickup and a refund');
    truthy(!str_contains(get('/order/' . $token(memberOrder(null, $me)))->body, 'points'), 'a guest order says nothing');
    \Tto\Devices\Devices::register('Bar', 'kds', $me);
    foreach (['/kds', '/kds/orders.json'] as $p) {
        truthy(!preg_match('/points|reward|loyalty/i', get($p)->body), "$p has nothing about points");
    }
    truthy(!preg_match('/\b(12|7) points/', get("/pos/orders/$o")->body), 'nor the POS a balance');
    newVisitor();
    truthy(str_ends_with(get('/account/rewards')->headers['Location'], '/account/login?next=%2Faccount%2Frewards'), 'signed out');
    truthy(str_contains(get('/account/login?next=/account/rewards')->body . \Tto\App::handle(new \Tto\Http\Request('GET', '/account/login', [], ['next' => '/account/rewards']))->body, 'value="/account/rewards"'), 'and back after signing in');
    customerSignIn();
    $b = html_entity_decode(get('/account/rewards')->body);
    foreach (['<b>12</b> points', 'Good until 1 December 2027', 'Collected', 'Taken back, because money was returned', 'Added by the café: sorry for a problem', '+9', '−2', '+5', '1 point for every ₱20', 'TTO-0001'] as $t) {
        truthy(str_contains($b, $t), "shows $t");
    }
    truthy(!str_contains($b, 'Jun') && substr_count($b, '<h1') === 1 && str_contains($b, 'noindex'), 'no team names');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $b), 'nothing the CSP blocks');
    truthy(str_contains(get('/account')->body, '<b>12</b> points'), 'on the account page');
    Cart::add(pid('Butter Croissant'), null, [], 2, '');
    truthy(str_contains(get('/order')->body, '<b>9 points</b>'), 'before sending the order');
    customerSignIn('bea@example.test');
    truthy(str_contains(get('/account/rewards')->body, 'No points yet'), 'another customer sees their own');
    // More than one page
    Db::pdo()->exec("INSERT INTO loyalty_transactions (account_id, branch_id, kind, points, reason, source_key, actor_type, created_at) SELECT 1, 1, 'corrected', IF(seq % 2, 1, -1), 'undo', CONCAT('t', seq), 'team', NOW() FROM seq_1_to_60");
    customerSignIn();
    $second = \Tto\App::handle(new \Tto\Http\Request('GET', '/account/rewards', [], ['page' => '2']))->body;
    truthy(str_contains(get('/account/rewards')->body, '>Older<') && str_contains($second, 'TTO-0001') && !str_contains($second, '>Older<'), 'older rows');
    Clock::fix(null);
});

check('DELETING AN ACCOUNT ends its points for good, after saying so, and the rows stay without a name', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $done = memberOrder($ana, $me);
    $open = memberOrder($ana, $me, 'ready');
    Clock::fix(manila('2026-12-01 11:00'));
    customerSignIn();
    truthy(str_contains(get('/account/details')->body, 'You have 9 points.'), 'said before deleting');
    same(303, accountPost('/account/delete', ['delete_password' => CUSTOMER_PW])->status);
    same([['collected', 9], ['closed', -9]], pointRows());
    $a = Db::pdo()->query('SELECT customer_id, balance, closed_at FROM loyalty_accounts')->fetch(PDO::FETCH_NUM);
    same([null, 0, '2026-12-01 11:00:00'], [$a[0], (int) $a[1], $a[2]]);
    same(true, OrderService::changeStatus($open, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    same(true, PaymentService::refund(paymentOf($done), 19000, 'quality', '', true, aKey(), $me)['ok']);
    same(2, countOf('loyalty_transactions'), 'nothing more is given or taken back');
    $again = pointsCustomer();
    same(0, pointsNow($again), 'the same email starts at zero');
    Customers::delete($ana, 'customer asked');
    same([1, 0], [count(auditRows('customer.deleted')), pointsNow($again)], 'deleted twice');
    // An order for an account that is gone
    Cart::clear();
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    $r = OrderService::place(Cart::lines(), ['name' => 'A', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 11:30'], aKey(), $ana);
    same([null, OrderService::ACCOUNT_GONE], [$r['order'], $r['error']]);
    // Closed after 24 months, with an email that mentions the points
    Clock::fix(null); // the 24 months use the database's clock
    LoyaltyService::correct($again, 40, 'apology', aKey(), $me);
    $quiet = pointsCustomer('quiet@example.test', '0918 000 0000');
    Db::pdo()->exec('UPDATE customers SET last_login_at = NOW() - INTERVAL 25 MONTH');
    Mailer::$outbox = [];
    same(2, Customers::closeInactive()['notified']);
    same([true, false], [str_contains(Mailer::$outbox[0]['text'], 'Your 40 points will be lost too.'), str_contains(Mailer::$outbox[1]['text'], 'points')]);
    Db::pdo()->exec('UPDATE customers SET closing_notice_at = NOW() - INTERVAL 31 DAY');
    same(2, Customers::closeInactive()['closed']);
    same([['closed', -40]], array_slice(pointRows(), -1));
    same([], LoyaltyService::mismatches());
});

check('POINTS AT THE SAME MOMENT: pickup against a refund, a deletion or another order, with two processes', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $pdo = Db::pdo();
    $pickUp = static fn (int $o): array => ['status' => $o, 'from' => 'ready', 'to' => 'picked_up', 'user' => $me];
    $refund = static fn (int $o): array => ['refund' => paymentOf($o), 'amount' => 19000, 'key' => aKey(), 'user' => $me];
    /** Does $here in this process, and $there in another one that has to wait for it. */
    $race = static function (callable $here, array $there) use ($pdo): array {
        $pdo->beginTransaction();
        $here();
        $wait = workElsewhere($there);
        $pdo->commit();
        return $wait();
    };
    $here = static fn (int $o) => fn () => same(true, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);

    $o = memberOrder($ana, $me, 'ready');
    same([true, 0, [['collected', 9], ['taken_back', -9]]], [$race($here($o), $refund($o))['ok'], pointsNow($ana), pointRows($o)], 'picked up, then refunded');
    $o = memberOrder($ana, $me, 'ready');
    same([false, 0, []], [$race(fn () => PaymentService::refund(paymentOf($o), 19000, 'quality', '', true, aKey(), $me), $pickUp($o))['ok'], pointsNow($ana), pointRows($o)], 'refunded, then not picked up');
    $o = memberOrder($ana, $me, 'ready');
    same([false, 9], [$race($here($o), $pickUp($o))['ok'], pointsNow($ana)], 'picked up on two screens');
    // Two orders of one customer: both count.
    [$o, $p] = [memberOrder($ana, $me, 'ready'), memberOrder($ana, $me, 'ready')];
    same([true, 27], [$race($here($o), $pickUp($p))['ok'], pointsNow($ana)], 'two orders at once');
    // A correction that would no longer fit
    same([false, 7], [$race(fn () => LoyaltyService::correct($ana, -20, 'mistake', aKey(), $me), ['correct' => $ana, 'points' => -20, 'key' => aKey(), 'user' => $me])['ok'], pointsNow($ana)], 'two corrections');
    // Each holds what the other needs: the database stops one, and it starts again by itself.
    $o = memberOrder($ana, $me, 'ready');
    $pdo->beginTransaction();
    LoyaltyService::lockAccount($pdo, $ana);
    $wait = workElsewhere($pickUp($o));
    try {
        $pdo->query("SELECT id FROM orders WHERE id = $o FOR UPDATE")->fetchAll();
        $pdo->commit();
    } catch (PDOException $e) {
        same(1213, $e->errorInfo[1]);
        $pdo->inTransaction() && $pdo->rollBack();
    }
    same([true, 16, [['collected', 9]]], [$wait()['ok'], pointsNow($ana), pointRows($o)], 'after a deadlock');
    // Deleting the account
    $o = memberOrder($ana, $me, 'ready');
    same([true, 0, 1], [$race($here($o), ['delete' => $ana])['ok'], (int) $pdo->query('SELECT SUM(points) FROM loyalty_transactions')->fetchColumn(), count(pointRows($o))], 'picked up, then deleted');
    $bea = pointsCustomer('bea@example.test');
    $o = memberOrder($bea, $me, 'ready');
    same([true, []], [$race(fn () => Customers::delete($bea, 'customer asked'), $pickUp($o))['ok'], pointRows($o)], 'deleted, then picked up');
    $lines = [['product_id' => pid('Butter Croissant'), 'temperature' => null, 'extra_ids' => [], 'quantity' => 2, 'note' => '']];
    $counter = ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => true];
    $shown = ['0' => '2x95'];
    $cai = pointsCustomer('cai@example.test');
    $n = countOf('orders');
    $r = $race(fn () => Customers::delete($cai, 'customer asked'), ['lines' => $lines, 'shown' => $shown, 'key' => aKey(), 'customer' => $cai, 'counter' => $counter]);
    same([null, OrderService::ACCOUNT_GONE, $n, 0], [$r['order'], $r['error'], countOf('orders'), (int) $pdo->query("SELECT COUNT(*) FROM payments WHERE order_id > $n")->fetchColumn()], 'deleted, then ordered');
    $dan = pointsCustomer('dan@example.test');
    $race(fn () => same(true, OrderService::place($lines, ['name' => '', 'phone' => '', 'note' => '', 'pickup' => '2026-12-01 10:00'], aKey(), $dan, $shown, 'pickup', $counter)['created']), ['delete' => $dan]);
    same([null, [['collected', 9]]], [lastOrder()['customer_id'], pointRows((int) lastOrder()['id'])], 'ordered, then deleted');
    same([['closed', -9], []], [pointRows()[array_key_last(pointRows())], LoyaltyService::mismatches()]);
    Clock::fix(null);
});

check('FIRST ORDERS AT THE SAME MOMENT: new customers don\'t wait for each other, and never end in database error 1467', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $bea = pointsCustomer('bea@example.test');
    $order = static fn (int $customer): array => OrderService::place(linesNow([['Butter Croissant', 2]]), ['name' => 'Bea', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $customer);
    // Ana's first order is being saved. Bea's goes through meanwhile, on a connection that waits one second at most.
    $a = Db::pdo();
    $a->beginTransaction();
    same(true, $order($ana)['created']);
    Db::reset();
    Db::pdo()->exec('SET innodb_lock_wait_timeout = 1');
    try {
        same(true, $order($bea)['created'], "Bea's order doesn't wait for Ana's");
    } finally {
        $a->rollBack();
        Db::reset();
    }
    // The same for two corrections of customers without a points account. Each now holds what the other needs: the
    // database stops one of them, and it must say so with 1213, which is tried again. It said 1467 before, which wasn't.
    $pdo = Db::pdo();
    $old = array_map(static function (string $email) use ($pdo): int {
        $pdo->prepare("INSERT INTO customers (name, email, password_hash, marketing_changed_at) VALUES ('Cy', ?, 'x', NOW())")->execute([$email]); // never had a row: a deleted one still counts for the locks
        return (int) $pdo->lastInsertId();
    }, ['cy@example.test', 'dee@example.test']);
    $pdo->beginTransaction();
    $pdo->query("SELECT * FROM loyalty_accounts WHERE customer_id = $old[0] FOR UPDATE")->fetchAll();
    $wait = workElsewhere(['correct' => $old[1], 'points' => 20, 'key' => aKey(), 'user' => $me]);
    try {
        LoyaltyService::lockAccount($pdo, $old[0]);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->inTransaction() && $pdo->rollBack();
        same(1213, $e->errorInfo[1], 'what the database says');
    }
    same(true, $wait()['ok'], 'the other correction is saved');
    same(20, LoyaltyService::balance($old[1])['balance']);
    same([], LoyaltyService::mismatches());
    Clock::fix(null);
});

/** @param list<array{0:string, 1:int}> $items name and quantity @return array<string,array<string,mixed>> like Cart::lines() */
function linesNow(array $items): array
{
    return array_column(array_map(static fn (array $i): array => ['key' => sha1($i[0]), 'line' => ['product_id' => pid($i[0]), 'temperature' => null, 'extra_ids' => [], 'quantity' => $i[1], 'note' => '']], $items), 'line', 'key');
}
