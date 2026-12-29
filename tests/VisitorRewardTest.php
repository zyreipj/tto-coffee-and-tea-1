<?php
declare(strict_types=1);

// DineFlow Phase 7, Part B: rewards and using points (docs/modules/LOYALTY.md). Uses pointsSession(),
// pointsCustomer(), pointRules(), pointRows(), paymentOf(), undoPoints(), GCASH (VisitorPointsTest) and
// the helpers listed there. Demo rewards: ₱50 off ₱200 or more (100 points), a free drink up to ₱165 (300).

use Tto\Auth\Session;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Loyalty\Rules;
use Tto\Migrator;
use Tto\Order\Cart;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Order\Summary;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;

const NOTHING_TO_PAY = ['method' => 'reward', 'cash_given' => null, 'reference' => null, 'confirmed' => false];
const CROISSANTS = [['Butter Croissant', null, 3]]; // ₱285, less ₱50 is ₱235
const DRINK_AND_MORE = [['Caramel Macchiato', 'iced', 1], ['Butter Croissant', null, 2]]; // ₱165 + ₱190

function rewardId(string $kind): int
{
    return (int) Db::pdo()->query("SELECT id FROM loyalty_rewards WHERE kind = '$kind' ORDER BY id LIMIT 1")->fetchColumn();
}

function givePoints(int $customer, int $me, int $points = 400): void
{
    same(true, LoyaltyService::correct($customer, $points, 'apology', aKey(), $me)['ok']);
}

/** A cashier on a POS, and a customer with points. @return array{0:int, 1:int} */
function rewardSession(int $points = 400): array
{
    [$me, $ana] = pointsSession();
    $points > 0 && givePoints($ana, $me, $points);
    return [$me, $ana];
}

/** @param list<array{0:string, 1:?string, 2:int, 3?:list<string>}> $items @return array<string,array<string,mixed>> */
function linesOf(array $items): array
{
    Cart::clear();
    foreach ($items as $i) {
        same(null, Cart::add(pid($i[0]), $i[1], array_map('extraId', $i[3] ?? []), $i[2], ''));
    }
    $lines = Cart::lines();
    Cart::clear();
    return $lines;
}

/** An online order with a reward, moved on and paid as asked. */
function rewardOrder(int $customer, int $me, string $kind, array $items, string $to = 'new', bool $pay = false): int
{
    $r = OrderService::place(linesOf($items), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $customer, null, 'pickup', null, ['id' => rewardId($kind), 'code' => null]);
    truthy($r['order'] !== null, (string) $r['error']);
    $o = (int) $r['order']['id'];
    if ($pay) {
        $p = PaymentService::record($o, (int) $r['order']['total'] === 0 ? NOTHING_TO_PAY : GCASH, aKey(), $me, null, 'pos');
        same(true, $p['ok'], $p['message']);
    }
    foreach (['new' => [], 'ready' => [['new', 'preparing'], ['preparing', 'ready']], 'picked_up' => [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']]][$to] as [$a, $b]) {
        same(true, OrderService::changeStatus($o, $a, $b, 'team', $me, 'orders_screen')['ok'], "$a to $b");
    }
    return $o;
}

/** Total, discount and what the reward is now. @return array{0:int, 1:int, 2:?string} */
function moneyOf(int $order): array
{
    $o = Db::pdo()->query("SELECT o.total, o.discount, d.status FROM orders o LEFT JOIN reward_redemptions d ON d.order_id = o.id WHERE o.id = $order")->fetch(PDO::FETCH_NUM);
    return [(int) $o[0], (int) $o[1], $o[2]];
}

/**
 * Every balance equals its rows, every payment its order, every order its items and reward.
 * @param bool $owed an order was voided after pickup, so the check rightly says it has no payment
 */
function booksMatch(string $what = '', bool $owed = false): void
{
    $owed = $owed ? ['Picked up, but no payment is recorded.'] : [];
    same([], LoyaltyService::mismatches(), "$what: balances and rows");
    same([], LoyaltyService::cardMismatches(), "$what: sticker cards and rows");
    same($owed, array_column(Reconciliation::forDay(manila('2026-12-01')), 'text'), "$what: payments, orders, rewards and points");
}

function balanceOf(int $customer): int
{
    return LoyaltyService::balance($customer)['balance'];
}

/** The item of an order with this name. */
function itemOf(int $order, string $name): int
{
    $s = Db::pdo()->prepare('SELECT id FROM order_items WHERE order_id = ? AND product_name = ?');
    $s->execute([$order, $name]);
    return (int) $s->fetchColumn();
}

/** The order form as the page shows it now, with its reward. @param array<string,mixed> $with @return array<string,mixed> */
function rewardForm(array $with = []): array
{
    preg_match_all('/name="shown\[([0-9a-f]+|reward)\]" value="([^"]+)"/', get('/order')->body, $s);
    return $with + ['shown' => array_combine($s[1], $s[2])] + checkoutForm(['pickup' => '2026-12-01 10:30', 'note' => '']);
}

/** The code on the customer's page, after opening it for this reward. */
function openCode(int $customer, string $kind = 'money_off'): string
{
    $r = Codes::create($customer, rewardId($kind));
    same(true, $r['ok'], $r['message']);
    return $r['code'];
}

/** Items on the POS and the customer's reward, ready to pay. */
function posReward(int $customer, string $kind, array $items): void
{
    foreach ($items as $i) {
        posAdd($i[0], $i[1], $i[3] ?? [], $i[2]);
    }
    staffPost('/pos/reward', ['code' => openCode($customer, $kind)]);
}

check('REWARDS UPGRADE: the approved rewards, undo without and with a used one, and past days stay the same', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $up = static fn () => (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    $undo = static function () use ($pdo): void {
        foreach (['0026_create_sticker_campaigns', '0025_create_rewards'] as $file) { // newest first
            foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$file.sql")) as $sql) {
                $pdo->exec($sql);
            }
        }
    };
    [$me, $ana] = rewardSession(400);
    $drinks = (int) $pdo->query("SELECT id FROM categories WHERE slug = 'drinks'")->fetchColumn();
    $rewards = static fn (): array => array_map(static fn ($r) => [$r['name'], $r['kind'], $r['points'], $r['amount'], $r['minimum_order'], $r['category_ids'], $r['is_shown']], Rewards::all());
    $want = [['₱50 off', 'money_off', 100, 50, 200, [], 1], ['Free drink', 'free_item', 300, 165, 0, [$drinks], 1]];
    same($want, $rewards());
    $done = memberOrder($ana, $me);
    $open = memberOrder($ana, $me, 'ready', [['Caramel Macchiato', 'iced', 1]], false);
    $day = static fn (): array => Summary::forDay(new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')));
    $before = [$day(), Summary::forDay(manila('2026-12-01'))];
    openCode($ana);
    $undo();
    same([[], [], []], [$pdo->query("SHOW TABLES LIKE 'reward%'")->fetchAll(), $pdo->query("SHOW TABLES LIKE 'loyalty_rewards'")->fetchAll(), $pdo->query("SHOW COLUMNS FROM orders LIKE 'discount'")->fetchAll()], 'never used: removed, with an open code');
    same(['0025_create_rewards.sql', '0026_create_sticker_campaigns.sql'], $up());
    same([$want, $before], [$rewards(), [$day(), Summary::forDay(manila('2026-12-01'))]], 'the same days after the upgrade');
    payFor($open, $me);
    same(true, OrderService::changeStatus($open, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    $o = rewardOrder($ana, $me, 'money_off', CROISSANTS, 'picked_up', true);
    booksMatch('orders from before and after');
    $was = [moneyOf($o), pointRows($o), balanceOf($ana)];
    $undo();
    same([235, 50], array_map('intval', $pdo->query("SELECT total, discount FROM orders WHERE id = $o")->fetch(PDO::FETCH_NUM)), 'a used reward explains a total, so it stays');
    same(['0025_create_rewards.sql', '0026_create_sticker_campaigns.sql'], $up());
    same([$want, $was], [$rewards(), [moneyOf($o), pointRows($o), balanceOf($ana)]], 'upgraded again: nothing twice');
    booksMatch('after undo and upgrade');
    Clock::fix(null);
});

check('A REWARD ONLINE: chosen, shown with the new total, and its points taken once when the order is sent', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    customerSignIn();
    $page = static fn (string $p = '/account/rewards'): string => html_entity_decode(get($p)->body);
    $b = $page();
    truthy(str_contains($b, '₱50 off') && str_contains($b, 'You need 100 points more.') && !str_contains($b, 'Use online') && !str_contains($b, "can't use points yet"), 'too few points');
    givePoints($ana, $me, 120);
    $b = $page();
    truthy(substr_count($b, 'Use online') === 1 && str_contains($b, 'You need 180 points more.'), 'only the one they can afford');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $b) && substr_count($b, '<h1') === 1, 'nothing the CSP blocks');
    Cart::add(pid('Butter Croissant'), null, [], 3, '');
    truthy(str_contains($page('/order'), 'Use your points'), 'offered on the order page');
    $id = (string) rewardId('money_off');
    same('/order', accountPost('/account/rewards/use', ['id' => $id])->headers['Location']);
    $b = $page('/order');
    foreach (['Reward: ₱50 off', '−₱50', '₱235', "shown[reward]\" value=\"$id:100:50\"", '<b>11 points</b>'] as $t) {
        truthy(str_contains($b, $t), "the order page shows $t");
    }
    same(120, balanceOf($ana), 'nothing is taken yet');
    accountPost('/account/rewards/use', ['id' => '0']);
    truthy(!str_contains($page('/order'), 'Reward: '), 'removed');
    accountPost('/account/rewards/use', ['id' => $id]);
    $form = rewardForm();
    foreach ([1, 2] as $time) {
        same(303, customerPost('/order', $form)->status, "sent $time times");
    }
    same([1, 20], [countOf('orders'), balanceOf($ana)], 'one order, points once');
    $o = (int) lastOrder()['id'];
    same([[235, 50, 'used'], [['used', -100]]], [moneyOf($o), pointRows($o)]);
    $r = Db::pdo()->query('SELECT name, kind, points, amount, discount, order_item_id FROM reward_redemptions')->fetch(PDO::FETCH_NUM);
    same(['₱50 off', 'money_off', 100, 50, 50, null], [$r[0], $r[1], (int) $r[2], (int) $r[3], (int) $r[4], $r[5]], 'its name and value are kept with the order');
    $b = $page('/order/' . lastOrder()['public_token']);
    foreach (['Reward: ₱50 off', '−₱50', '₱235', 'You\'ll collect 11 points'] as $t) {
        truthy(str_contains($b, $t), "the status page shows $t");
    }
    truthy(str_contains($page(), 'Used for ₱50 off'), 'in their history');
    truthy(!str_contains($page('/order'), 'Reward: '), 'the next order starts without it');
    same([1, 'customer', 'website'], [count($a = auditRows('reward.used')), $a[0]['actor_type'], json_decode($a[0]['details'], true)['source']], 'recorded');
    booksMatch();
    newVisitor();
    foreach (['use', 'code'] as $p) {
        same([303, 0], [($r = post("/account/rewards/$p", ['id' => $id]))->status, countOf('reward_codes')], "$p, signed out");
        truthy(str_contains($r->headers['Location'], '/account/login'), 'asked to sign in');
    }
    Clock::fix(null);
});

check('CHANGED OR FALSE REWARDS ONLINE: nothing is saved, and the page says why', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(150);
    pointsCustomer('bea@example.test', '0918 000 0000');
    customerSignIn();
    [$money, $drink] = [rewardId('money_off'), rewardId('free_item')];
    $choose = static fn (int $id) => accountPost('/account/rewards/use', ['id' => (string) $id]);
    Cart::add(pid('Butter Croissant'), null, [], 3, '');
    $refused = static function (string $what, string $says, array $form) use ($ana, &$points): void {
        $r = customerPost('/order', $form);
        same([422, 0, 0], [$r->status, countOf('orders'), countOf('reward_redemptions')], $what);
        truthy(str_contains(html_entity_decode($r->body), $says), "$what says: $says");
    };
    $choose($drink);
    $refused('costs too much', Rewards::NOT_ENOUGH, rewardForm());
    $choose($money);
    $good = rewardForm();
    foreach (['a false discount' => "$money:100:150", 'fewer points' => "$money:1:50", 'another reward' => "$drink:300:165", 'text' => 'free', 'a list' => ['50']] as $what => $v) {
        $refused($what, '₱50 off now takes ₱50 off this order, for 100 points.', ['shown' => ['reward' => $v] + $good['shown']] + $good);
    }
    $none = $good;
    unset($none['shown']['reward']);
    $refused('chosen in another tab', '₱50 off now takes', $none);
    $choose(0);
    $refused('removed in another tab', "The reward isn't on this order any more.", $good);
    $choose($money);
    Cart::setQuantity(array_key_first(Cart::lines()), 2);
    $refused('below its smallest order', '₱50 off needs an order of ₱200 or more. Add ₱10 more', rewardForm());
    Cart::setQuantity(array_key_first(Cart::lines()), 3);
    Db::pdo()->exec("UPDATE loyalty_rewards SET is_shown = 0 WHERE id = $money");
    $refused('hidden meanwhile', Rewards::GONE, $good);
    $choose($money);
    truthy(str_contains(html_entity_decode(get('/order')->body), Rewards::GONE), 'a hidden one can\'t be chosen');
    Db::pdo()->exec("UPDATE loyalty_rewards SET is_shown = 1, amount = 60 WHERE id = $money");
    $refused('worth something else now', 'now takes ₱60 off', $good);
    Db::pdo()->exec("UPDATE loyalty_rewards SET amount = 50 WHERE id = $money");
    LoyaltyService::correct($ana, -60, 'mistake', aKey(), $me);
    $refused('points gone meanwhile', Rewards::NOT_ENOUGH, $good);
    givePoints($ana, $me, 60);
    $choose(999);
    $choose($money);
    // Expired between opening the page and sending it
    $form = rewardForm(['pickup' => '2027-12-02 08:30']);
    Clock::fix(manila('2027-12-02 08:00'));
    $refused('points expired', Rewards::NOT_ENOUGH, $form);
    Clock::fix(manila('2026-12-01 10:00'));
    same([], array_filter(pointRows(), static fn ($r) => $r[0] === 'used'), 'no points were used');
    // The choice belongs to the person who made it.
    $chosen = Session::get('order_reward');
    customerSignIn('bea@example.test');
    Session::put('order_reward', $chosen);
    Cart::add(pid('Butter Croissant'), null, [], 3, '');
    truthy(!str_contains(get('/order')->body, 'Reward: '), 'another customer on the same browser');
    // A guest, or a counter order without a code, can never use one.
    $counter = ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => true];
    foreach ([[null, null], [$ana, $counter]] as [$who, $c]) {
        $r = OrderService::place(linesOf(CROISSANTS), ['name' => '', 'phone' => '', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $who, null, 'pickup', $c, ['id' => $money, 'code' => null]);
        same(null, $r['order'], (string) $r['error']);
    }
    same(0, countOf('orders'));
    Clock::fix(null);
});

check('A REWARD AT THE COUNTER: the code adds the account and the reward, and works once', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(400);
    posAdd('Butter Croissant', null, [], 3);
    $r = Codes::create($ana, rewardId('money_off'));
    truthy(preg_match('/^\d{6}$/', $r['code']) === 1, 'six numbers');
    $row = Db::pdo()->query('SELECT code_hash, expires_at FROM reward_codes')->fetch();
    truthy($row['code_hash'] !== $r['code'] && strlen($row['code_hash']) === 64, 'only a hash is stored');
    same('2026-12-01 10:05:00', $row['expires_at']);
    $page = static fn (string $p = '/pos/pay'): string => html_entity_decode(get($p)->body);
    same(303, staffPost('/pos/reward', ['code' => substr($r['code'], 0, 3) . ' ' . substr($r['code'], 3)])->status, 'typed with a space');
    foreach (['/pos/pay' => ['Ana Reyes', 'Reward: ₱50 off', '−₱50', '₱235 received'], '/pos' => ['Reward: ₱50 off', 'Pay ₱235']] as $p => $texts) {
        foreach ($texts as $t) {
            truthy(str_contains($page($p), $t), "$p shows $t");
        }
    }
    truthy(!str_contains($page(), 'ana@example.test') && !str_contains(withoutCodes($page()), '400'), 'not the full email, nor the balance');
    same(400, balanceOf($ana), 'nothing is taken before the sale is saved');
    $form = payForm();
    foreach (['a false discount' => ['shown' => ['reward' => rewardId('money_off') . ':100:285'] + $form['shown']], 'short' => ['cash_given' => '200']] as $what => $with) {
        same([422, 0], [staffPost('/pos/pay', $with + $form)->status, countOf('orders')], $what);
    }
    foreach ([1, 2] as $time) {
        same(303, staffPost('/pos/pay', $form)->status, "sent $time times");
    }
    same([1, 1, 0, 300], [countOf('orders'), countOf('payments'), countOf('reward_codes'), balanceOf($ana)]);
    $o = (int) lastOrder()['id'];
    same([[235, 50, 'used'], $ana, 23500], [moneyOf($o), (int) lastOrder()['customer_id'], (int) Payments::forOrder($o)['amount_centavos']]);
    foreach (["/pos/orders/$o" => ['Reward: ₱50 off', '−₱50'], "/pos/orders/$o/receipt" => ['Reward: ₱50 off', '−₱50', '₱235']] as $p => $texts) {
        foreach ($texts as $t) {
            truthy(str_contains($page($p), $t), "$p shows $t");
        }
    }
    posAdd('Butter Croissant', null, [], 3);
    truthy(!str_contains($page(), 'Reward: '), 'the next order starts without it');
    staffPost('/pos/reward', ['code' => $r['code']]);
    truthy(str_contains($page(), "That code doesn't work"), 'the same code again');
    // Ways a reward leaves the order without being used
    foreach (['removed' => ['/pos/reward', ['remove' => '1', 'from' => 'pay']], 'account removed' => ['/pos/customer', ['remove' => '1']], 'another account' => ['/pos/customer', ['find' => 'ana@example.test']], 'cleared' => ['/pos/cart/clear', []]] as $what => [$path, $post]) {
        staffPost('/pos/reward', ['code' => openCode($ana)]);
        truthy(str_contains($page(), 'Reward: '), "$what: it was on the order");
        same(303, staffPost($path, $post)->status, $what);
        posAdd('Butter Croissant', null, [], 3);
        truthy(!str_contains($page(), 'Reward: '), $what);
    }
    $j = json_decode(staffPost('/pos/reward', ['remove' => '1', '_ajax' => '1'])->body, true);
    truthy($j['ok'] && str_contains($j['html'], 'Current order'), 'removed from the order panel');
    same(300, balanceOf($ana));
    booksMatch();
    Clock::fix(null);
});

check('CODES: wrong, used, expired, replaced, typed by someone else, and too many tries', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(400);
    $claim = static fn (string $c): bool => Codes::claim($c, $me)['ok'];
    same([false, false, false, false], array_map($claim, ['', '12345', 'abcdef', '1234567']), 'not a code');
    [$old, $new] = [openCode($ana), openCode($ana, 'free_item')];
    same([false, 1], [$old !== $new && $claim($old), countOf('reward_codes')], 'replaced by a newer one');
    same([true, false], [$claim($new), $claim($new)], 'once');
    $last = openCode($ana);
    Clock::fix(manila('2026-12-01 10:05'));
    same(true, $claim($last), 'the last moment');
    $late = openCode($ana);
    Clock::fix(manila('2026-12-01 10:10:01'));
    same(false, $claim($late), 'expired');
    // The customer's page
    customerSignIn();
    accountPost('/account/rewards/code', ['id' => (string) rewardId('money_off')]);
    $shown = static function (): ?string {
        return preg_match('/aria-hidden="true">(\d{3}) (\d{3})</', get('/account/rewards')->body, $m) ? $m[1] . $m[2] : null;
    };
    $code = (string) $shown();
    truthy(str_contains(get('/account/rewards')->body, 'until <b>10:15 AM</b>'), 'says until when');
    same(true, $claim($code), 'the code on the page works');
    truthy(str_contains(get('/account/rewards')->body, 'The cashier has your code') && $shown() === null, 'after it was typed');
    Clock::fix(manila('2026-12-01 10:30'));
    truthy(!str_contains(get('/account/rewards')->body, 'code-h'), 'gone once it ended');
    LoyaltyService::correct($ana, -350, 'mistake', aKey(), $me);
    accountPost('/account/rewards/code', ['id' => (string) rewardId('money_off')]);
    truthy($shown() === null && str_contains(get('/account/rewards')->body, 'You need 50 points more.'), 'too few points');
    same(false, Codes::create($ana, 999)['ok'], 'no such reward');
    givePoints($ana, $me, 350);
    // Typed, but the sale is saved too late, by someone else, or for someone else
    Clock::fix(manila('2026-12-01 10:30'));
    $sale = static function (int $code, int $user, int $customer, string $kind = 'money_off'): ?string {
        $r = OrderService::place(linesOf(CROISSANTS), ['name' => '', 'phone' => '', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $customer, null, 'pickup', ['user_id' => $user, 'device_id' => null, 'payment' => GCASH, 'hand_over' => true], ['id' => rewardId($kind), 'code' => $code]);
        return $r['error'];
    };
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    givePoints($bea, $me, 400);
    $held = Codes::claim(openCode($ana), $me)['id'];
    foreach (['another cashier' => [$held, $me + 1, $ana], 'another customer' => [$held, $me, $bea], 'another reward' => [$held, $me, $ana, 'free_item'], 'no such code' => [$held + 5, $me, $ana]] as $what => $args) {
        same(Codes::REPLACED, $sale(...$args), $what);
    }
    Clock::fix(manila('2026-12-01 10:45:01'));
    same(Codes::REPLACED, $sale($held, $me, $ana), 'after 15 minutes');
    $held = Codes::claim(openCode($ana), $me)['id'];
    openCode($ana);
    same(Codes::REPLACED, $sale($held, $me, $ana), 'the customer opened a new one');
    $held = Codes::claim($typed = openCode($ana), $me)['id'];
    same([null, 0], [$sale($held, $me, $ana), countOf('reward_codes')], 'and the right one');
    same([1, 0], [countOf('orders'), count(array_filter(auditRows('reward.used'), static fn ($a) => str_contains($a['details'], $typed)))], 'the code is in no record');
    // Too many tries, for this person's session
    newVisitor();
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    \Tto\Devices\Devices::register('Second', 'pos', $me);
    posAdd('Butter Croissant', null, [], 3);
    for ($i = 0; $i < 20; $i++) {
        staffPost('/pos/reward', ['code' => '00000' . ($i % 10)]);
    }
    $right = openCode($ana);
    staffPost('/pos/reward', ['code' => $right]);
    $b = get('/pos/pay')->body;
    truthy(str_contains($b, 'Too many wrong codes') && !str_contains($b, 'Reward: '), 'even the right code waits');
    booksMatch();
    Clock::fix(null);
});

check('A FREE ITEM: the one worth most, one of it, up to the limit; extras and the rest are paid', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $drink = Rewards::find(rewardId('free_item'));
    foreach ([
        'exactly the limit' => [[['Caramel Macchiato', 'iced', 1]], 165, 0],
        'cheaper' => [[['Café Americano', 'hot', 1]], 110, 0],
        'above the limit' => [[['Strawberry Matcha', 'iced', 1]], 165, 15],
        'extras are paid' => [[['Café Americano', 'hot', 1, ['Oat milk', 'Extra shot']]], 110, 70],
        'one of three' => [[['Café Americano', 'hot', 3]], 110, 220],
        'the one worth most' => [[['Café Americano', 'hot', 1], ['Café Mocha', 'hot', 1], ['Butter Croissant', null, 1]], 155, 205],
    ] as $what => [$items, $off, $total]) {
        $p = Rewards::apply(Cart::price(linesOf($items)), $drink, 300);
        same([$off, $total, []], [$p['discount'], $p['total'], $p['problems']], $what);
    }
    $p = Rewards::apply(Cart::price(linesOf([['Butter Croissant', null, 5]])), $drink, 300);
    same([0, 475, 1], [$p['discount'], $p['total'], count($p['problems'])], 'nothing from its groups');
    truthy(str_contains($p['problems'][0], 'needs an item from drinks'), $p['problems'][0]);
    $lines = linesOf(DRINK_AND_MORE);
    \Tto\Menu\Menu::setSoldOut(pid('Caramel Macchiato'), true);
    $p = Rewards::apply(Cart::price($lines), $drink, 300);
    same(0, $p['discount'], 'sold out');
    \Tto\Menu\Menu::setSoldOut(pid('Caramel Macchiato'), false);
    $o = rewardOrder($ana, $me, 'free_item', DRINK_AND_MORE);
    same([[190, 165, 'used'], 200], [moneyOf($o), balanceOf($ana)]);
    same(itemOf($o, 'Caramel Macchiato'), (int) Db::pdo()->query('SELECT order_item_id FROM reward_redemptions')->fetchColumn());
    same([165, 165], array_map('intval', Db::pdo()->query('SELECT unit_price, line_total FROM order_items WHERE id = ' . itemOf($o, 'Caramel Macchiato'))->fetch(PDO::FETCH_NUM)), 'the item keeps its menu price');
    booksMatch();
    Clock::fix(null);
});

check('REWARDS AND COLLECTING: only the money paid collects, also when the free item is in another group', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $on = ['is_on' => 1, 'pesos_per_point' => 20, 'minimum_order' => 0];
    foreach ([[28500, 0, 23500, 5000, 11], [28500, 5000, 18500, 5000, 9], [3000, 0, 10000, 5000, 0], [35500, 0, 19000, 16500, 9]] as [$items, $refunds, $kept, $off, $points]) {
        same($points, Rules::points($on, $items, $refunds, $kept, $off), "$items $refunds $kept $off");
    }
    [$me, $ana] = rewardSession(500);
    givePoints($ana, $me, 500);
    $gives = static function (string $kind, array $items) use ($me, $ana): int {
        $o = rewardOrder($ana, $me, $kind, $items, 'ready', true);
        $coming = LoyaltyService::order($o)['coming'];
        same(true, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
        same($coming, (int) Db::pdo()->query("SELECT points FROM loyalty_transactions WHERE order_id = $o AND kind = 'collected'")->fetchColumn(), 'as the page said');
        booksMatch();
        return $coming;
    };
    same(11, $gives('money_off', CROISSANTS), '₱235');
    same(9, $gives('free_item', DRINK_AND_MORE), '₱190');
    $pastries = (int) Db::pdo()->query("SELECT id FROM categories WHERE slug = 'pastries'")->fetchColumn();
    pointRules($me, ['category_ids' => [$pastries]]);
    same(9, $gives('free_item', DRINK_AND_MORE), 'the free drink collects nothing anyway');
    pointRules($me, ['is_on' => 0]);
    $o = rewardOrder($ana, $me, 'money_off', CROISSANTS, 'picked_up', true);
    same([['used', -100]], pointRows($o), 'points can still be used while collecting is off');
    booksMatch();
    Clock::fix(null);
});

check('WHEN AN ORDER WITH A REWARD CHANGES: every row of the table in the plan, for both kinds', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $refund = static fn (int $o, ?int $amount = null) => PaymentService::refund(paymentOf($o), $amount ?? (int) Payments::forOrder($o)['amount_centavos'], 'quality', '', true, aKey(), $me);
    $void = static fn (bool $cancel) => static fn (int $o) => PaymentService::void(paymentOf($o), 'wrong_order', '', $cancel, $me);
    $cancel = static fn (string $from) => static fn (int $o) => OrderService::changeStatus($o, $from, 'cancelled', 'team', $me, 'orders_screen', 'Not picked up');
    $byCustomer = static fn (int $o) => OrderService::cancelByCustomer(Db::pdo()->query("SELECT * FROM orders WHERE id = $o")->fetch());
    // [status, paid, what happens, points collected that stay, the reward comes back]
    $cases = [
        'cancelled, new' => ['new', false, $cancel('new'), 0, true],
        'cancelled by the customer' => ['new', false, $byCustomer, 0, true],
        'cancelled, ready' => ['ready', false, $cancel('ready'), 0, true],
        'voided before pickup, kept' => ['ready', true, $void(false), 0, false],
        'voided before pickup, cancelled' => ['ready', true, $void(true), 0, true],
        'voided after pickup, kept' => ['picked_up', true, $void(false), 0, false],
        'voided after pickup, cancelled' => ['picked_up', true, $void(true), 0, true],
        'full refund before pickup' => ['ready', true, fn ($o) => $refund($o), 0, true],
        'full refund after pickup' => ['picked_up', true, fn ($o) => $refund($o), 0, true],
        'partial refund after pickup' => ['picked_up', true, fn ($o) => $refund($o, 5000), null, false],
        'refunded in two parts' => ['picked_up', true, function ($o) use ($refund) {
            $refund($o, 5000);
            return $refund($o, (int) Payments::forOrder($o)['amount_centavos'] - 5000);
        }, 0, true],
        'method corrected' => ['picked_up', true, fn ($o) => PaymentService::correctMethod(paymentOf($o), 'cash', true, $me, null), null, false],
    ];
    \Tto\Settings::set('customer_can_cancel', '1', null);
    foreach (['money_off' => [CROISSANTS, 100, [235, 50]], 'free_item' => [DRINK_AND_MORE, 300, [190, 165]]] as $kind => [$items, $price, $money]) {
        foreach ($cases as $what => [$to, $pay, $change, $collected, $back]) {
            $what = "$kind, $what";
            givePoints($ana, $me, $price);
            $before = balanceOf($ana);
            $o = rewardOrder($ana, $me, $kind, $items, $to, $pay);
            $r = $change($o);
            same(true, $r['ok'], "$what: {$r['message']}");
            $kept = array_sum(array_map(static fn ($r) => in_array($r[0], ['collected', 'taken_back'], true) ? $r[1] : 0, pointRows($o)));
            $collected === null || same($collected, $kept, "$what: points collected");
            same([...$money, $back ? 'returned' : 'used'], moneyOf($o), $what);
            same($before - ($back ? 0 : $price) + $kept, balanceOf($ana), "$what: balance");
            same($back ? 1 : 0, count(array_filter(pointRows($o), static fn ($r) => $r === ['returned', $price])), "$what: returned once");
            $owed = orderRow($o)[0] === 'picked_up' && orderRow($o)[1] === 'voided';
            booksMatch($what, $owed);
            if ($owed) {
                payFor($o, $me); // the right payment
                booksMatch("$what, paid again");
            }
            LoyaltyService::correct($ana, -min(500, balanceOf($ana)), 'mistake', aKey(), $me);
        }
    }
    // Voided, kept, and paid again: nothing is used twice.
    givePoints($ana, $me, 100);
    $o = rewardOrder($ana, $me, 'money_off', CROISSANTS, 'picked_up', true);
    $void(false)($o);
    same(true, PaymentService::record($o, GCASH, aKey(), $me, null, 'pos')['ok']);
    same([['used', -100], ['collected', 11], ['taken_back', -11], ['collected', 11]], pointRows($o));
    // The points of this order were already spent: below zero, and the reward still comes back.
    LoyaltyService::correct($ana, -balanceOf($ana), 'mistake', aKey(), $me);
    $refund($o);
    same(89, balanceOf($ana), '-11 and 100');
    booksMatch();
    Clock::fix(null);
});

check('ITEMS TAKEN OFF an order with a reward: the total never goes up, and only money that was paid goes back', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $off = static fn (int $o, string $name) => OrderService::removeItem($o, itemOf($o, $name), orderVersion($o), 'unavailable', $me);
    $back = static fn (int $o, string $name, bool $sent = true, ?string $key = null, ?int $v = null) => PaymentService::refundItem(paymentOf($o), itemOf($o, $name), $v ?? orderVersion($o), 'unavailable', $sent, $key ?? aKey(), $me);
    $refunded = static fn (int $o): int => (int) Payments::forOrder($o)['refunded_centavos'];
    $top = static fn (int $o): array => array_column(Payments::receipt($o)['order']['items'], 'product_name');
    $many = [['Butter Croissant', null, 1], ['Chocolate Chip Cookie', null, 1], ['Café Americano', 'hot', 1]]; // 95 + 75 + 110
    $fill = static function () use ($ana, $me): void {
        LoyaltyService::correct($ana, -balanceOf($ana), 'mistake', aKey(), $me);
        givePoints($ana, $me, 300);
    };

    // Not paid, money off: two items in a row, below the smallest order.
    $o = rewardOrder($ana, $me, 'money_off', $many, 'ready');
    same([230, 50, 'used'], moneyOf($o));
    truthy(str_contains($off($o, 'Café Americano')['message'], 'The new total is ₱120.'), 'the reward stays');
    same([120, 50, 'used'], moneyOf($o));
    $off($o, 'Butter Croissant');
    same([25, 50, 'used'], moneyOf($o));
    booksMatch('money off, two items off');
    // Never more than the items that are left
    $fill();
    $o = rewardOrder($ana, $me, 'money_off', $many, 'ready');
    Db::pdo()->exec("UPDATE order_items SET unit_price = 30, line_total = 30 WHERE id = " . itemOf($o, 'Chocolate Chip Cookie'));
    Db::pdo()->exec("UPDATE orders SET total = 185 WHERE id = $o");
    $off($o, 'Café Americano');
    $off($o, 'Butter Croissant');
    same([0, 30, 'used'], moneyOf($o), 'at most what is left');
    booksMatch('capped');
    // Not paid, the free item: the reward goes back.
    $fill();
    $o = rewardOrder($ana, $me, 'free_item', DRINK_AND_MORE, 'ready');
    truthy(str_contains(($r = $off($o, 'Caramel Macchiato'))['message'], 'The new total is ₱190. The reward went back'), $r['message']);
    same([[190, 0, 'returned'], 300], [moneyOf($o), balanceOf($ana)]);
    booksMatch('free item off, not paid');
    // Not paid, another item: the reward stays.
    $o = rewardOrder($ana, $me, 'free_item', DRINK_AND_MORE, 'ready');
    $off($o, 'Butter Croissant');
    same([[0, 165, 'used'], 0], [moneyOf($o), balanceOf($ana)]);
    booksMatch('other item off, not paid');

    // Paid, money off
    $fill();
    $o = rewardOrder($ana, $me, 'money_off', $many, 'ready', true);
    same(true, $back($o, 'Café Americano')['ok']);
    same([[230, 50, 'used'], 11000], [moneyOf($o), $refunded($o)], 'its price goes back, the total stays');
    booksMatch('paid, money off');
    PaymentService::refund(paymentOf($o), 5000, 'quality', '', true, aKey(), $me);
    same(false, $back($o, 'Butter Croissant')['ok'], 'too much was already refunded');
    booksMatch('after a partial refund');
    // Paid, and the reward would pay for all that is left
    $fill();
    $o = rewardOrder($ana, $me, 'free_item', DRINK_AND_MORE, 'ready', true);
    $r = $back($o, 'Butter Croissant');
    truthy(!$r['ok'] && str_contains($r['message'], 'Refund the order in full instead'), $r['message']);
    same([[190, 165, 'used'], 0], [moneyOf($o), $refunded($o)]);
    // Paid, the free item it paid for completely: no money, no refund row, and no GCash tick
    $v = orderVersion($o);
    asRole($me, 'manager');
    truthy(str_contains($b = html_entity_decode(get('/admin/payments/' . paymentOf($o))->body), '(nothing goes back)') && str_contains($b, '₱50 off') === false && str_contains($b, 'Free drink, ₱165 off'), 'the page says so before');
    $key = aKey();
    $r = $back($o, 'Caramel Macchiato', false, $key, $v);
    truthy($r['ok'] && str_contains($r['message'], 'no money goes back'), $r['message']);
    same([true, 0, 0], [$back($o, 'Caramel Macchiato', false, $key, $v)['ok'], $refunded($o), countOf("refunds WHERE payment_id = " . paymentOf($o))], 'the same form sent twice');
    same([[190, 165, 'returned'], 300], [moneyOf($o), balanceOf($ana)]);
    truthy(in_array('Caramel Macchiato', $top($o), true), 'still on the slip: it was sold');
    truthy(in_array('Caramel Macchiato', array_column(Summary::forDay(manila('2026-12-01'))['top'], 'name'), true), 'and in the top items');
    booksMatch('free item off, paid');
    // Voided after that: the right payment is for the other items.
    same(true, PaymentService::void(paymentOf($o), 'wrong_method', '', false, $me)['ok']);
    same([190, 0, 'returned'], moneyOf($o));
    payFor($o, $me);
    booksMatch('voided after the free item went');
    truthy(!in_array('Caramel Macchiato', $top($o), true), 'the new payment never charged it');
    // Paid, a free item with extras: only what was paid for it goes back.
    $o = rewardOrder($ana, $me, 'free_item', [['Strawberry Matcha', 'iced', 1, ['Oat milk']], ['Butter Croissant', null, 1]], 'ready', true);
    same([140, 165, 'used'], moneyOf($o));
    same(false, $back($o, 'Strawberry Matcha', false)['ok'], 'GCash needs the tick');
    same([true, 4500, 300], [$back($o, 'Strawberry Matcha')['ok'], $refunded($o), balanceOf($ana)], '₱15 above the limit and ₱30 oat milk');
    booksMatch('free item with extras');
    Clock::fix(null);
});

check('ORDERS WORTH ₱0: saved with "Nothing to pay", never as cash, and cancelled or voided without money', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    givePoints($ana, $me, 500);
    givePoints($ana, $me, 500);
    $drink = [['Caramel Macchiato', 'iced', 1]];
    $page = static fn (string $p): string => html_entity_decode(get($p)->body);
    posReward($ana, 'free_item', $drink);
    truthy(str_contains($page('/pos'), '>Nothing to pay<'), 'on the order');
    $b = $page('/pos/pay');
    truthy(str_contains($b, 'Nothing to pay, save order') && !str_contains($b, 'cash_given'), 'no cash is asked for');
    $form = array_diff_key(payForm(), ['cash_given' => 1]);
    foreach (['cash', 'gcash', ''] as $m) {
        same([422, 0], [staffPost('/pos/pay', ['method' => $m, 'cash_given' => '100', 'confirmed' => '1'] + $form)->status, countOf('orders')], "paid by \"$m\"");
    }
    same(303, staffPost('/pos/pay', ['method' => 'reward'] + $form)->status);
    $o = (int) lastOrder()['id'];
    truthy(str_contains($page("/pos/orders/$o"), 'is saved. Nothing to pay.'), 'never called paid');
    $p = Payments::forOrder($o);
    same([[0, 165, 'used'], 'reward', 0, null, 'paid'], [moneyOf($o), $p['method'], (int) $p['amount_centavos'], $p['cash_given_centavos'], lastOrder()['payment_status']]);
    truthy(str_contains($page("/pos/orders/$o"), 'Nothing to pay: a reward covered it'), 'on the order');
    truthy(str_contains($page("/pos/orders/$o/receipt"), 'Nothing to pay') && !str_contains($page("/pos/orders/$o/receipt"), 'Paid by'), 'on the slip');
    truthy(!str_contains($page("/pos/orders/$o"), 'Correct payment method') && !PaymentService::correctMethod((int) $p['id'], 'gcash', true, $me, null)['ok'], 'no method to correct');
    truthy(str_contains($page('/pos/payments'), 'Reward'), 'in today\'s payments');
    // The cashier can ask for a void, not for a refund.
    same([422, 303], [staffPost("/pos/orders/$o/ask", ['what' => 'refund:quality'])->status, staffPost("/pos/orders/$o/ask", ['what' => 'void:wrong_order'])->status]);
    // "Reward" can never stand for money.
    posAdd('Butter Croissant');
    same(422, staffPost('/pos/pay', payForm(['method' => 'reward']))->status, 'an order that costs something');
    staffPost('/pos/cart/clear', []);
    // Cancelled from the orders screen, also the next day
    Clock::fix(manila('2026-12-02 10:00'));
    truthy(!OrderService::changeStatus($o, 'new', 'cancelled', 'customer', null, 'website', 'Cancelled by customer')['ok'], 'not by the customer once it was saved');
    truthy(str_contains($page('/staff'), 'nothing to pay'), 'on the orders screen');
    $points = balanceOf($ana);
    same(303, staffPost("/staff/orders/$o/status", ['from_status' => 'new', 'to_status' => 'cancelled', 'reason' => array_key_first(\Tto\Order\Status::CANCEL_REASONS)])->status);
    same([['cancelled', 'voided'], [0, 165, 'returned'], $points + 300], [array_slice(orderRow($o), 0, 2), moneyOf($o), balanceOf($ana)]);
    same(['voided', null], [Db::pdo()->query("SELECT status FROM payments WHERE id = {$p['id']}")->fetchColumn(), Payments::forOrder($o)], 'its ₱0 payment ends with it');
    Clock::fix(manila('2026-12-01 10:00'));
    booksMatch('cancelled');
    // Online, paid nothing at pickup, then voided by a manager the same day
    $o = rewardOrder($ana, $me, 'free_item', $drink, 'ready');
    same(false, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok'], 'pickup still needs the tap');
    truthy(str_contains($page("/pos/orders/$o"), 'Nothing to pay, hand it over') && str_contains($page('/staff'), 'Nothing to pay, hand over'), 'on both screens');
    same(303, staffPost("/pos/orders/$o/pay", ['key' => aKey(), 'total' => '0', 'method' => 'reward', 'pick_up' => '1'])->status);
    same(['picked_up', 'paid'], array_slice(orderRow($o), 0, 2));
    same([['used', -300]], pointRows($o), 'nothing was paid, so nothing is collected');
    booksMatch('picked up');
    $s = Summary::forDay(manila('2026-12-01'));
    same([0, 1, 0, 16500, ['cash' => 0, 'gcash' => 0], 0], [$s['paid'], $s['free'], $s['sales'], $s['rewards'], $s['by_method'], $s['average']], 'counted on its own');
    asRole($me, 'manager');
    $id = paymentOf($o);
    truthy(str_contains($page("/admin/payments/$id"), 'Nothing was paid, so there is nothing to give back'), 'no refund');
    same(false, PaymentService::refund($id, 0, 'quality', '', true, aKey(), $me)['ok']);
    same(303, staffPost("/admin/payments/$id/void", ['reason' => 'wrong_order', 'cancel' => '1'])->status);
    same([['cancelled', 'voided'], 'returned'], [array_slice(orderRow($o), 0, 2), moneyOf($o)[2]]);
    booksMatch('voided');
    Clock::fix(null);
});

check('THE DAILY SUMMARY keeps rewards apart from sales, and the checks report what does not match', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    givePoints($ana, $me, 500);
    $a = rewardOrder($ana, $me, 'money_off', CROISSANTS, 'picked_up', true);
    $b = rewardOrder($ana, $me, 'free_item', DRINK_AND_MORE, 'picked_up', true);
    rewardOrder($ana, $me, 'free_item', [['Caramel Macchiato', 'iced', 1]], 'picked_up', true);
    $c = rewardOrder($ana, $me, 'money_off', CROISSANTS);
    onDay('2026-12-01');
    $day = manila('2026-12-01');
    $s = Summary::forDay($day);
    same([2, 1, 42500, 21300, 38000, 42500], [$s['paid'], $s['free'], $s['sales'], (int) $s['average'], $s['rewards'], $s['net']], '₱235 and ₱190; the unpaid order gives nothing yet');
    $names = array_column($s['top'], 'amount', 'name');
    same([95 * 5, 165 * 2], [$names['Butter Croissant'], $names['Caramel Macchiato']], 'top items stay at menu prices');
    asRole($me, 'manager');
    $page = html_entity_decode(\Tto\App::handle(new \Tto\Http\Request('GET', '/admin/summary', [], ['day' => '2026-12-01']))->body);
    truthy(preg_match('/Given as rewards.*?₱380/s', $page) === 1 && str_contains($page, '1 with nothing to pay') && str_contains($page, 'Payments and orders match.'), 'on the page');
    same(1, count(Payments::list($day, '', 'reward')), 'the payments list can show them');
    booksMatch();
    $says = static function (string $sql, string $text) use ($day): void {
        Db::pdo()->beginTransaction();
        Db::pdo()->exec($sql);
        $all = implode(' | ', array_column(Reconciliation::forDay($day), 'text'));
        Db::pdo()->rollBack();
        truthy(str_contains($all, $text), "$sql should say \"$text\", said: $all");
    };
    $says("DELETE FROM reward_redemptions WHERE order_id = $a", '₱50 was taken off, but no reward is recorded.');
    $says("UPDATE orders SET discount = 0 WHERE id = $b", 'A reward was used, but nothing was taken off.');
    $says("UPDATE orders SET discount = 60 WHERE id = $a", 'Its items minus its reward come to ₱225, but its total is ₱235.');
    $says("UPDATE orders SET status = 'cancelled' WHERE id = $c", 'its reward was not returned');
    booksMatch('nothing was corrected');
    Clock::fix(null);
});

check('DELETING AN ACCOUNT ends its codes; an order keeps its reward, and nothing is returned later', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $open = rewardOrder($ana, $me, 'money_off', CROISSANTS, 'ready', true);
    $later = rewardOrder($ana, $me, 'money_off', CROISSANTS);
    $code = openCode($ana);
    Customers::delete($ana, 'customer asked');
    same([0, false], [countOf('reward_codes'), Codes::claim($code, $me)['ok']]);
    same([[235, 50, 'used'], [['closed', -300]]], [moneyOf($open), array_slice(pointRows(), -1)]);
    same(true, PaymentService::refund(paymentOf($open), 23500, 'quality', '', true, aKey(), $me)['ok']);
    same(true, OrderService::changeStatus($later, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']);
    same([[235, 50, 'lost'], [235, 50, 'lost'], 4], [moneyOf($open), moneyOf($later), countOf('loyalty_transactions')], 'nobody is left to give it back to');
    booksMatch();
    Clock::fix(null);
});

check('THE OWNER\'S REWARDS: checks what is typed, fixes the value once used, hides and renames', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    same([403, 403], [get('/admin/loyalty/rewards')->status, staffPost('/admin/loyalty/rewards', ['name' => 'x'])->status], 'a cashier');
    asRole($me, 'manager');
    $page = static fn (string $q = ''): string => html_entity_decode(\Tto\App::handle(new \Tto\Http\Request('GET', '/admin/loyalty/rewards', [], $q === '' ? [] : ['edit' => $q]))->body);
    truthy(str_contains($page(), '₱50 off') && substr_count($page(), '<h1') === 1 && !preg_match('/\s(style|on[a-z]+)="/', $page()), 'the page');
    $drinks = (string) Db::pdo()->query("SELECT id FROM categories WHERE slug = 'drinks'")->fetchColumn();
    $money = ['name' => '₱100 off', 'kind' => 'money_off', 'points' => '180', 'amount' => '100', 'minimum_order' => '400', 'is_shown' => '1'];
    $item = ['name' => 'Free pastry', 'kind' => 'free_item', 'points' => '200', 'amount' => '125', 'groups' => [$drinks], 'is_shown' => '1'];
    foreach (['no name' => ['name' => ''], 'long name' => ['name' => str_repeat('a', 61)], 'taken name' => ['name' => '₱50 OFF'], 'no points' => ['points' => '0'], 'half points' => ['points' => '1.5'], 'no amount' => ['amount' => ''], 'the whole order' => ['minimum_order' => '100'], 'no smallest order' => ['minimum_order' => ''], 'a kind that isn\'t there' => ['kind' => 'cash'], 'nested' => ['points' => ['1']]] as $what => $with) {
        same([422, 2], [staffPost('/admin/loyalty/rewards', $with + $money)->status, countOf('loyalty_rewards')], $what);
    }
    foreach ([[], ['999']] as $g) {
        same(422, staffPost('/admin/loyalty/rewards', ['groups' => $g] + $item)->status, 'no menu group');
    }
    same([303, 303], [staffPost('/admin/loyalty/rewards', $money)->status, staffPost('/admin/loyalty/rewards', $item)->status]);
    same([422, 4], [staffPost('/admin/loyalty/rewards', $money)->status, countOf('loyalty_rewards')], 'the same form sent twice');
    same(2, count(auditRows('reward.added')));
    $id = (int) Db::pdo()->query("SELECT id FROM loyalty_rewards WHERE name = '₱100 off'")->fetchColumn();
    same(303, staffPost("/admin/loyalty/rewards/$id", ['points' => '190'] + $money)->status, 'never used: its value can change');
    same([190, 404], [Rewards::find($id)['points'], staffPost('/admin/loyalty/rewards/999', $money)->status]);
    // While a customer has a code, and after it was used
    $used = rewardId('money_off');
    $change = ['name' => '₱50 off your order', 'kind' => 'money_off', 'points' => '1', 'amount' => '900', 'minimum_order' => '901', 'is_shown' => '1'];
    openCode($ana);
    same(1, Rewards::find($used)['is_used'], 'a code is open');
    Clock::fix(manila('2026-12-01 10:06'));
    same(0, Rewards::find($used)['is_used'], 'and ended');
    $r = Rewards::validate(['points' => '90', 'amount' => '50', 'minimum_order' => '200', 'kind' => 'money_off', 'name' => '₱50 off', 'is_shown' => '1'], Rewards::find($used)); // the page was open before
    $o = rewardOrder($ana, $me, 'money_off', CROISSANTS);
    $s = Rewards::save($r['data'], $used, $me);
    truthy(!$s['ok'] && str_contains($s['message'], 'used this reward meanwhile'), $s['message']);
    truthy(str_contains($page((string) $used), "its value can't change") && !str_contains($page((string) $used), 'name="points"'), 'the page says so');
    same(303, staffPost("/admin/loyalty/rewards/$used", $change)->status);
    $r = Rewards::find($used);
    same(['₱50 off your order', 100, 50, 200], [$r['name'], $r['points'], $r['amount'], $r['minimum_order']], 'only the name changed');
    same('₱50 off', Orders::reward(['id' => $o, 'discount' => 50])['name'], 'the order keeps the old one');
    same(303, staffPost("/admin/loyalty/rewards/$used", ['name' => '₱50 off your order'])->status);
    truthy(str_contains($page(), 'Hidden') && !in_array($used, array_column(Rewards::shown(), 'id'), true), 'hidden');
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']);
    same([500, 'returned'], [balanceOf($ana), moneyOf($o)[2]], 'a hidden reward still comes back');
    booksMatch();
    Clock::fix(null);
});

check('REWARDS STAY OUT OF THE KITCHEN, and a POS is needed for a code', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(500);
    $o = rewardOrder($ana, $me, 'free_item', DRINK_AND_MORE);
    \Tto\Devices\Devices::register('Bar', 'kds', $me);
    foreach (['/kds', '/kds/orders.json'] as $p) {
        $b = get($p)->body;
        truthy(str_contains($b, 'Caramel Macchiato') && !preg_match('/points|reward|loyalty|discount|Ana|Free drink/i', $b), "$p has the drink and nothing about the reward");
    }
    $status = get('/order/' . Db::pdo()->query("SELECT public_token FROM orders WHERE id = $o")->fetchColumn() . '/status.json')->body;
    truthy(!preg_match('/reward|discount/i', $status), 'nor the status check');
    $code = openCode($ana);
    Db::pdo()->exec("UPDATE devices SET revoked_at = NOW() WHERE type = 'pos'");
    $r = staffPost('/pos/reward', ['code' => $code]);
    truthy($r->status !== 200 && Db::pdo()->query('SELECT claimed_by FROM reward_codes')->fetchColumn() === null, 'a revoked tablet');
    newVisitor();
    staffPost('/pos/reward', ['code' => $code]);
    same(null, Db::pdo()->query('SELECT claimed_by FROM reward_codes')->fetchColumn(), 'signed out');
    Clock::fix(null);
});

check('REWARDS AT THE SAME MOMENT: the same points or code can never be used twice, with two processes', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    $pdo = Db::pdo();
    $money = rewardId('money_off');
    $race = static function (callable $here, array $there) use ($pdo): array {
        $pdo->beginTransaction();
        $here();
        $wait = workElsewhere($there);
        $pdo->commit();
        return $wait();
    };
    /** Exactly this many points, whatever happened before. */
    $points = static function (int $n) use ($ana, $me): void {
        $d = $n - balanceOf($ana);
        $d === 0 || same(true, LoyaltyService::correct($ana, $d, $d > 0 ? 'apology' : 'mistake', aKey(), $me)['ok']);
    };
    $lines = linesOf(CROISSANTS);
    $shown = array_map([Cart::class, 'shownValue'], array_column(Cart::price($lines)['lines'], null, 'key')) + ['reward' => "$money:100:50"];
    $checkout = ['name' => 'Ana', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 10:30'];
    $place = static fn (string $key) => static fn () => same(true, OrderService::place($lines, $checkout, $key, $ana, $shown, 'pickup', null, ['id' => $money, 'code' => null])['created']);
    $there = static fn (string $key, array $with = []): array => $with + ['lines' => $lines, 'shown' => $shown, 'key' => $key, 'customer' => $ana, 'reward' => ['id' => $money, 'code' => null]];
    $counter = ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => true];

    $points(100);
    $r = $race($place(aKey()), $there(aKey()));
    same([null, Rewards::NOT_ENOUGH, 1, 0], [$r['order'], $r['error'], countOf('orders'), balanceOf($ana)], 'two phones, points for one');
    // A phone and a tablet
    $points(100);
    $held = Codes::claim(openCode($ana), $me)['id'];
    $r = $race($place(aKey()), $there(aKey(), ['counter' => $counter, 'reward' => ['id' => $money, 'code' => $held]]));
    same([null, 2, 0, 0], [$r['order'], countOf('orders'), countOf('payments'), balanceOf($ana)], 'neither an order nor a payment for the second: ' . $r['error']);
    // The same code on two tablets
    $points(200);
    $code = openCode($ana);
    $r = $race(fn () => same(true, Codes::claim($code, $me)['ok']), ['claim' => $code, 'user' => $me]);
    same(false, $r['ok'], 'typed on two tablets');
    $held = (int) $pdo->query('SELECT id FROM reward_codes')->fetchColumn();
    $sell = fn () => same(true, OrderService::place($lines, $checkout, aKey(), $ana, $shown, 'pickup', $counter, ['id' => $money, 'code' => $held])['created']);
    $r = $race($sell, $there(aKey(), ['counter' => $counter, 'reward' => ['id' => $money, 'code' => $held]]));
    same([null, Codes::REPLACED, 3, 1], [$r['order'], $r['error'], countOf('orders'), countOf('payments')], 'one code, two sales, points for both');
    // The same form sent twice
    $points(200);
    $key = aKey();
    $r = $race($place($key), $there($key));
    same([false, (int) lastOrder()['id'], 4, 100], [$r['created'], (int) $r['order'], countOf('orders'), balanceOf($ana)], 'one order, points once');
    booksMatch('used once');
    // Using points while an earlier order is refunded
    $points(1);
    $earlier = memberOrder($ana, $me, 'picked_up', [['House Blend', null, 6]]); // 2,100 gives 105
    same(106, balanceOf($ana));
    $back = ['refund' => paymentOf($earlier), 'amount' => 210000, 'key' => aKey(), 'user' => $me];
    same([true, -99], [$race($place(aKey()), $back)['ok'], balanceOf($ana)], 'used first: below zero');
    booksMatch('used, then refunded');
    $points(1);
    $earlier = memberOrder($ana, $me, 'picked_up', [['House Blend', null, 6]]);
    $n = countOf('orders');
    $r = $race(fn () => same(true, PaymentService::refund(paymentOf($earlier), 210000, 'quality', '', true, aKey(), $me)['ok']), $there(aKey()));
    same([null, Rewards::NOT_ENOUGH, $n, 1], [$r['order'], $r['error'], countOf('orders'), balanceOf($ana)], 'refunded first: refused');
    // The order is cancelled while its payment is taken, and on two screens
    $points(100);
    $place(aKey())();
    $o = (int) lastOrder()['id'];
    $cancel = ['status' => $o, 'from' => 'new', 'to' => 'cancelled', 'user' => $me];
    $r = $race(fn () => same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']), $cancel);
    same([false, 100, 'returned'], [$r['ok'], balanceOf($ana), moneyOf($o)[2]], 'returned once');
    $place(aKey())();
    $o = (int) lastOrder()['id'];
    $r = $race(fn () => payFor($o, $me), ['status' => $o] + $cancel);
    same([false, 0, 'used'], [$r['ok'], balanceOf($ana), moneyOf($o)[2]], 'paid first: not cancelled');
    booksMatch('cancelled');
    // Points returned by one order pay for the next, one after the other.
    $r = $race(fn () => same(true, PaymentService::refund(paymentOf($o), 23500, 'quality', '', true, aKey(), $me)['ok']), $there(aKey()));
    same([true, 0], [$r['created'], balanceOf($ana)], 'returned, then used again');
    // Deleting the account
    $points(100);
    $n = countOf('orders');
    $r = $race(fn () => Customers::delete($ana, 'customer asked'), $there(aKey()));
    same([null, OrderService::ACCOUNT_GONE, $n], [$r['order'], $r['error'], countOf('orders')], 'deleted first');
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    givePoints($bea, $me, 100);
    $race(fn () => same(true, OrderService::place($lines, $checkout, aKey(), $bea, $shown, 'pickup', null, ['id' => $money, 'code' => null])['created']), ['delete' => $bea]);
    same([null, [235, 50, 'used']], [lastOrder()['customer_id'], moneyOf((int) lastOrder()['id'])], 'ordered first: the order keeps its reward');
    booksMatch('deleted');
    Clock::fix(null);
});
