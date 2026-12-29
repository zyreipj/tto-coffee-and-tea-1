<?php
declare(strict_types=1);

// DineFlow Phase 8, Part A: messages in the customer's account (docs/modules/MESSAGES.md). Uses stickerSession(), addStickers(), readyCards(),
// cardOrder(), saleNow(), campaignOn(), DRINKS_4 (VisitorStickerTest), rewardSession(), rewardOrder(), givePoints(), booksMatch(),
// itemOf(), CROISSANTS (VisitorRewardTest), memberOrder(), pointsSession(), pointsCustomer(), paymentOf(), GCASH (VisitorPointsTest),
// asRole(), aKey() (VisitorVoidTest), workElsewhere() (VisitorOrderTest) and the helpers listed there.

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Http\Request;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Message\Messages;
use Tto\Message\MessageText;
use Tto\Message\Reminders;
use Tto\Migrator;
use Tto\Order\Actor;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

/** The customer's messages as the page words them, newest first; "* " marks an unread one. @return list<string> */
function messagesOf(int $customer): array
{
    $names = array_column(Campaigns::all(), 'name', 'id');
    return array_map(static fn (array $m): string => ($m['read_at'] === null ? '* ' : '') . MessageText::of($m, Messages::wantsPoints($customer), $names), Messages::page($customer));
}

/** One order's line, with its number as "#". */
function lineOf(int $order): ?string
{
    $o = Db::pdo()->query("SELECT o.customer_id, o.order_number, n.id FROM orders o LEFT JOIN notifications n ON n.order_id = o.id WHERE o.id = $order")->fetchAll();
    same(1, count($o), 'at most one line for an order');
    foreach (Messages::page((int) $o[0]['customer_id']) as $m) {
        if ($m['id'] === $o[0]['id']) {
            return ($m['read_at'] === null ? '* ' : '') . str_replace($o[0]['order_number'], '#', MessageText::of($m, true, []));
        }
    }
    return null;
}

function readAll(int $customer): void
{
    Messages::markRead($customer, Messages::page($customer));
}

function moveTo(int $order, string $from, string $to, int $me, string $reason = ''): void
{
    $r = OrderService::changeStatus($order, $from, $to, 'team', $me, 'orders_screen', $reason);
    same(true, $r['ok'], $r['message']);
}

function giveBack(int $order, int $centavos, int $me, string $note = ''): void
{
    $r = PaymentService::refund(paymentOf($order), $centavos, $note === '' ? 'quality' : 'other', $note, true, aKey(), $me);
    same(true, $r['ok'], $r['message']);
}

/** Runs $fn at another moment of the test's clock. */
function atTime(string $at, callable $fn): mixed
{
    Clock::fix(manila($at));
    $r = $fn();
    Clock::fix(manila('2026-12-01 10:00'));
    return $r;
}

check('MESSAGES UPGRADE: nothing is made up for old orders, an open one gets its line when it changes, and undo loses only messages', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $up = static fn () => (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    $undo = static function () use ($pdo): void {
        foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . '/scripts/undo/0030_create_messages.sql')) as $sql) {
            $pdo->exec($sql);
        }
    };
    [$me, $ana] = pointsSession();
    [$done, $open] = [memberOrder($ana, $me, 'picked_up'), memberOrder($ana, $me, 'ready')];
    \Tto\Customer\Consent::set($ana, ['points_messages' => false], 'messages_page');
    same(2, countOf('notifications'));
    $rest = static fn (): array => array_map(static fn (string $t): array => $pdo->query("SELECT * FROM $t")->fetchAll(), ['orders', 'payments', 'loyalty_accounts', 'loyalty_transactions', 'order_status_history']);
    $was = $rest();
    foreach (['with messages', 'and without any'] as $what) {
        $undo();
        same([[], [], $was], [$pdo->query("SHOW TABLES LIKE 'notifications'")->fetchAll(), $pdo->query("SHOW COLUMNS FROM customers LIKE 'points_messages'")->fetchAll(), $rest()], "undone $what: the rest is as it was");
        same(['0030_create_messages.sql'], $up());
        same([[], true, $was], [messagesOf($ana), Messages::wantsPoints($ana), $rest()], "upgraded again $what: no messages, and the choice starts at on");
    }
    moveTo($open, 'ready', 'picked_up', $me);
    same('# was picked up. You collected 9 points.', lineOf($open), 'an order that was open during the upgrade');
    same(null, lineOf($done), 'a finished one stays without a line');
    giveBack($done, 9500, $me);
    same('* ₱95 was given back for #. 5 points were taken back.', lineOf($done), 'until something happens to it');
    Clock::fix(null);
});

check('AN ORDER HAS ONE LINE that shows where it is now, for every row of the order-change table', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    // Two croissants, ₱190: 9 points. The normal way
    $o = memberOrder($ana, $me, 'new', pay: false);
    same('# was received.', lineOf($o), 'not unread: the customer just sent it');
    moveTo($o, 'new', 'preparing', $me);
    same('# is being prepared.', lineOf($o));
    moveTo($o, 'preparing', 'ready', $me);
    same('* # is ready for pickup.', lineOf($o));
    payFor($o, $me);
    same('* # is ready for pickup.', lineOf($o), 'paying changes nothing to look at');
    moveTo($o, 'ready', 'picked_up', $me);
    same('# was picked up. You collected 9 points.', lineOf($o), 'the customer was there');
    // Cancelled before it was paid
    $o = memberOrder($ana, $me, 'new', pay: false);
    moveTo($o, 'new', 'cancelled', $me, 'An item ran out');
    same('* # was cancelled by the café. Reason: An item ran out.', lineOf($o), 'by the café');
    $o = memberOrder($ana, $me, 'new', pay: false);
    \Tto\Settings::set('customer_can_cancel', '1', $me);
    same(true, OrderService::cancelByCustomer(Orders::findByToken((string) Db::pdo()->query("SELECT public_token FROM orders WHERE id = $o")->fetchColumn()))['ok']);
    same('You cancelled #.', lineOf($o), 'by the customer: not unread');
    // Voided, keeping the order; then paid again
    $o = memberOrder($ana, $me, 'picked_up');
    same(true, PaymentService::void(paymentOf($o), 'wrong_method', '', false, $me)['ok']);
    same('# was picked up.', lineOf($o), 'voided and kept: not unread, and no points');
    payFor($o, $me);
    same('# was picked up. You collected 9 points.', lineOf($o), 'paid again');
    // Voided, cancelling the order
    same(true, PaymentService::void(paymentOf($o), 'wrong_order', '', true, $me)['ok']);
    same('* # was cancelled by the café. Reason: Wrong order.', lineOf($o), 'voided and cancelled');
    $o = memberOrder($ana, $me, 'ready');
    same(true, PaymentService::void(paymentOf($o), 'other', 'Ana Reyes 0917 123 4567 paid twice', true, $me)['ok']);
    same('* # was cancelled by the café.', lineOf($o), 'a typed note is never shown');
    // Full refund, before and after pickup
    $o = memberOrder($ana, $me, 'new');
    giveBack($o, 19000, $me);
    same('* # was cancelled by the café. Reason: Quality problem. Your payment was given back.', lineOf($o), 'before pickup');
    $o = memberOrder($ana, $me, 'picked_up');
    giveBack($o, 19000, $me);
    same('* Your payment for # was given back. 9 points were taken back.', lineOf($o), 'after pickup');
    // Partial refunds: 190 - 100 = 90 is 4 points, then 90 - 20.50 is 3
    $o = memberOrder($ana, $me, 'picked_up');
    giveBack($o, 10000, $me);
    same('* ₱100 was given back for #. 5 points were taken back.', lineOf($o));
    readAll($ana);
    giveBack($o, 2050, $me);
    same('* ₱120.50 was given back for #. 6 points were taken back.', lineOf($o), 'a second one is new again, with the whole amount');
    $o = memberOrder($ana, $me, 'new');
    giveBack($o, 5000, $me);
    same('* # was received. ₱50 was given back.', lineOf($o), 'before pickup');
    moveTo($o, 'new', 'preparing', $me);
    same('* # is being prepared. ₱50 was given back.', lineOf($o), 'still unread, because the customer did not see it');
    moveTo($o, 'preparing', 'ready', $me);
    readAll($ana);
    moveTo($o, 'ready', 'picked_up', $me);
    same('# was picked up. ₱50 was given back. You collected 7 points.', lineOf($o));
    // One item taken off, unpaid and paid
    $two = [['Butter Croissant', null, 1], ['Café Americano', 'hot', 1]];
    $o = memberOrder($ana, $me, 'new', $two, false);
    same(true, OrderService::removeItem($o, itemOf($o, 'Butter Croissant'), orderVersion($o), 'unavailable', $me)['ok']);
    same('* # was received. An item was taken off.', lineOf($o), 'unpaid');
    $o = memberOrder($ana, $me, 'new', $two);
    same(true, PaymentService::refundItem(paymentOf($o), itemOf($o, 'Butter Croissant'), orderVersion($o), 'unavailable', true, aKey(), $me)['ok']);
    same('* # was received. An item was taken off. ₱95 was given back.', lineOf($o), 'paid');
    // Taking off the last item that wasn't ready makes the order ready.
    $o = memberOrder($ana, $me, 'new', $two, false);
    $by = new Actor('team', $me, 'kitchen');
    foreach (['preparing', 'ready'] as $to) {
        same(true, OrderService::changeItem(itemOf($o, 'Café Americano'), itemVersion(itemOf($o, 'Café Americano')), $to, $by)['ok']);
    }
    same('# is being prepared.', lineOf($o), 'one of two ready');
    same(true, OrderService::removeItem($o, itemOf($o, 'Butter Croissant'), orderVersion($o), 'unavailable', $me)['ok']);
    same('* # is ready for pickup. An item was taken off.', lineOf($o));
    // Wrong payment method corrected
    $o = memberOrder($ana, $me, 'new');
    $was = Db::pdo()->query("SELECT * FROM notifications WHERE order_id = $o")->fetch();
    same(true, PaymentService::correctMethod(paymentOf($o), 'cash', true, $me, null)['ok']);
    same($was, Db::pdo()->query("SELECT * FROM notifications WHERE order_id = $o")->fetch(), 'method corrected: nothing');
    same(countOf('orders'), countOf('notifications'), 'one line for each order');
    booksMatch('after all of it');
    Clock::fix(null);
});

check('READY, UNDONE AND READY AGAIN in the kitchen: one line, right each time, and what the customer read stays read', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $o = memberOrder($ana, $me, 'new', [['Café Americano', 'hot', 1]]);
    $item = itemOf($o, 'Café Americano');
    $by = new Actor('team', $me, 'kitchen');
    $tap = static function (string $to) use (&$item, $by): void {
        same(true, OrderService::changeItem($item, itemVersion($item), $to, $by)['ok'], $to);
    };
    $row = static fn (): array => Db::pdo()->query('SELECT id, version FROM notifications WHERE order_id = 1')->fetch(PDO::FETCH_NUM);
    $tap('preparing');
    $tap('ready');
    same('* # is ready for pickup.', lineOf($o));
    $first = $row();
    $tap('ready');
    same($first, $row(), 'tapped twice: nothing is written again');
    $tap('preparing');
    same('# is being prepared.', lineOf($o), 'undone: no longer unread');
    $tap('ready');
    same('* # is ready for pickup.', lineOf($o), 'ready again');
    readAll($ana);
    $tap('preparing');
    same('# is being prepared.', lineOf($o), 'undone after it was read');
    same($first[0], $row()[0], 'always the same line');
    // Something the customer hasn't seen survives "ready" being undone.
    $o = memberOrder($ana, $me, 'new', [['Café Americano', 'hot', 1], ['Butter Croissant', null, 1]], false);
    $item = itemOf($o, 'Café Americano');
    $tap('preparing');
    OrderService::removeItem($o, itemOf($o, 'Butter Croissant'), orderVersion($o), 'unavailable', $me);
    $tap('ready');
    $tap('preparing');
    same('* # is being prepared. An item was taken off.', lineOf($o));
    Clock::fix(null);
});

check('AT THE COUNTER: a line when the account is used, not unread when handed over at once, and never for a guest', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession();
    $o = (int) saleNow($ana, $me)['order']['id'];
    same('# was picked up. You collected 22 points and 4 stickers.', lineOf($o), 'handed over at once');
    $o = (int) saleNow($ana, $me, DRINKS_4, false)['order']['id'];
    same('# was received.', lineOf($o));
    same(true, OrderService::changeAllItems($o, null, 'preparing', null, new Actor('team', $me, 'kitchen'))['ok']);
    same(true, OrderService::changeAllItems($o, null, 'ready', null, new Actor('team', $me, 'kitchen'))['ok']);
    same('* # is ready for pickup.', lineOf($o));
    $n = countOf('notifications');
    $g = memberOrder(null, $me, 'picked_up');
    giveBack($g, 5000, $me);
    saleNow(null, $me);
    same($n, countOf('notifications'), 'guests');
    // Paid at pickup in one step on the POS
    $o = memberOrder($ana, $me, 'ready', DRINKS_4, false);
    same(true, PaymentService::record($o, GCASH, aKey(), $me, null, 'pos', true)['ok']);
    truthy(str_starts_with((string) lineOf($o), '# was picked up.'), 'paid and picked up');
    // Nothing to pay: as any order
    givePoints($ana, $me, 400);
    $o = rewardOrder($ana, $me, 'free_item', [['Caramel Macchiato', 'iced', 1]], 'ready', true);
    same('* # is ready for pickup.', lineOf($o), 'paid completely by a reward');
    moveTo($o, 'ready', 'cancelled', $me, 'Not picked up');
    same('* # was cancelled by the café. Reason: Not picked up.', lineOf($o), 'nothing was given back in money');
    Clock::fix(null);
});

check('CARDS AND CORRECTIONS: one line for each full card, one for each correction, and none when switched off', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession(['name' => 'Eight drinks', 'most_cards' => 2]);
    $only = static fn (string $like): array => array_values(array_filter(messagesOf($ana), static fn (string $t): bool => str_contains($t, $like)));
    $a = (int) saleNow($ana, $me)['order']['id'];
    same([], $only('card'));
    $b = (int) saleNow($ana, $me)['order']['id'];
    same(['* Your card for Eight drinks is full. Its reward is on your Rewards page.'], $only('card'), 'eight stickers');
    giveBack($b, 44000, $me);
    same(["* Your full card for Eight drinks lost a sticker, so its reward can't be used now."], $only('card'), 'the same line');
    same('* Your payment for # was given back. 22 points and 4 stickers were taken back.', lineOf($b));
    readAll($ana);
    addStickers($ana, $me, 4);
    same(['* Your card for Eight drinks is full. Its reward is on your Rewards page.'], $only('full'), 'full again');
    same(['* The café added 4 stickers to your card for Eight drinks: sorry for a problem.'], $only('The café added'));
    // Used, and given back with the cancelled order
    $o = cardOrder($ana, $me, readyCards($ana)[0], [['Café Americano', 'hot', 1], ['Butter Croissant', null, 1]]);
    same(['You used your full card for Eight drinks.'], $only('full'), 'used: nothing to look at');
    moveTo($o, 'new', 'cancelled', $me, 'An item ran out');
    same(['Your card for Eight drinks is full. Its reward is on your Rewards page.'], $only('full'), 'back; the order\'s own line is the unread one');
    addStickers($ana, $me, 8);
    same(2, count($only('is full')), 'a second card has its own line');
    // Corrections of points, and the same form twice
    $key = aKey();
    foreach ([1, 2] as $time) {
        same(true, LoyaltyService::correct($ana, 20, 'apology', $key, $me)['ok']);
    }
    same(['* The café added 20 points: sorry for a problem.'], $only('added 20'), 'once');
    same(true, LoyaltyService::correct($ana, -1, 'mistake', aKey(), $me)['ok']);
    same(['* The café removed 1 point: points given by mistake.'], $only('removed'));
    // Switched off: no new ones, the old ones stay, and the order's line leaves the points out.
    readAll($ana);
    $n = count(messagesOf($ana));
    \Tto\Customer\Consent::set($ana, ['points_messages' => false], 'messages_page');
    LoyaltyService::correct($ana, 5, 'missing', aKey(), $me);
    addStickers($ana, $me, -8);
    same([$n, 0], [count(messagesOf($ana)), Messages::unread($ana)], 'nothing new');
    same(1, count($only("lost a sticker")), 'but a card\'s line still says what is true');
    saleNow($ana, $me);
    same(2, count(preg_grep('/^TTO-\d+ was picked up\.$/', messagesOf($ana))), 'and the lines of the orders stay, without their points');
    \Tto\Customer\Consent::set($ana, ['points_messages' => true], 'messages_page');
    same($n + 1, count(messagesOf($ana)), 'switched on again: nothing is made up');
    booksMatch('after the cards', false);
    Clock::fix(null);
});

check('REMINDERS: 14 days before points expire, 7 days before a campaign or full card ends, once, and gone when no longer true', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession(['name' => 'Eight drinks', 'most_cards' => 2]); // 1 to 30 December, rewards until 29 January
    givePoints($ana, $me, 120); // 1 December 2026: good until 1 December 2027
    addStickers($ana, $me, 8);
    readAll($ana);
    $id = campaignId();
    $on = static function (string $at) use ($ana): array {
        return atTime($at, static function () use ($ana): array {
            Reminders::make($ana);
            return array_values(array_filter(messagesOf($ana), static fn (string $t): bool => (bool) preg_match('/can be used until|could be used|ends on|ended on/', $t)));
        });
    };
    same([], $on('2026-12-22 23:59'), 'eight days before');
    same(['* Eight drinks ends on 30 December 2026. Orders placed until then count.'], $on('2026-12-23 00:00'), 'seven days before, from midnight in Manila');
    readAll($ana);
    same(['Eight drinks ends on 30 December 2026. Orders placed until then count.'], $on('2026-12-30 23:59'), 'not again, and still on the last day');
    same(['Eight drinks ended on 30 December 2026.'], $on('2026-12-31 00:00'), 'the day after');
    $card = 'The reward of your full card for Eight drinks can be used until 29 January 2027.';
    same(["* $card", 'Eight drinks ended on 30 December 2026.'], $on('2027-01-22 00:00'), 'the full card');
    // Moving the last day later takes the old reminder away.
    $c = Campaigns::find($id);
    atTime('2027-01-23 10:00', fn () => same(true, Campaigns::save(['name' => 'Eight drinks', 'description' => '', 'reward_last_day' => '2027-02-28'] + array_intersect_key($c, array_flip(['first_day', 'last_day', 'give', 'minimum_order', 'most_per_order', 'category_ids', 'needed', 'most_cards', 'reward_id'])), $id, $me)['ok']));
    same(['Eight drinks ended on 30 December 2026.'], $on('2027-01-23 10:05'));
    // Points
    same([], array_filter($on('2027-11-16 23:59'), static fn ($t) => str_contains($t, 'points')), '15 days before');
    $points = '* Your 120 points can be used until 1 December 2027.';
    truthy(in_array($points, $on('2027-11-17 00:00'), true), '14 days before');
    atTime('2027-11-18 09:00', fn () => LoyaltyService::correct($ana, -20, 'mistake', aKey(), $me));
    truthy(in_array('* Your 100 points can be used until 1 December 2027.', $on('2027-11-18 10:00'), true), 'the number is kept up to date');
    truthy(in_array('* Your 100 points could be used until 1 December 2027.', $on('2027-12-02 00:00'), true), 'after they expired');
    // Collecting more moves the day, also when nobody opened the account in between.
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    givePoints($bea, $me, 40);
    $of = static fn (string $at): array => atTime($at, function () use ($bea) { Reminders::make($bea); return array_values(array_filter(messagesOf($bea), static fn ($t) => str_contains($t, 'used until'))); });
    same(['* Your 40 points can be used until 1 December 2027.'], $of('2027-11-20 10:00'));
    atTime('2027-11-25 10:00', fn () => saleNow($bea, $me));
    same([], $of('2027-12-20 10:00'), 'they never expired, so the reminder is gone');
    // Switched off, no points account, or an account that is gone
    $cy = pointsCustomer('cy@example.test', '0919 000 0000');
    givePoints($cy, $me, 30);
    \Tto\Customer\Consent::set($cy, ['points_messages' => false], 'messages_page');
    atTime('2027-11-20 10:00', fn () => Reminders::make($cy));
    same([], array_filter(messagesOf($cy), static fn ($t) => str_contains($t, 'until')), 'switched off');
    $dan = pointsCustomer('dan@example.test', '0920 000 0000');
    Reminders::make($dan);
    Reminders::make(99999);
    same([[], 0], [messagesOf($dan), (int) Db::pdo()->query("SELECT COUNT(*) FROM loyalty_accounts WHERE customer_id = $dan")->fetchColumn()], 'nothing to remind of');
    // A campaign that was stopped, and one whose cards are all full
    same(true, useTestDatabase());
    [$me, $ana] = stickerSession(['name' => 'One card']);
    same(['* One card ends on 30 December 2026. Orders placed until then count.'], $on('2026-12-28 10:00'));
    addStickers($ana, $me, 8);
    same([], $on('2026-12-28 11:00'), 'every card is full');
    addStickers($ana, $me, -1);
    same(1, count($on('2026-12-28 12:00')));
    atTime('2026-12-28 12:30', fn () => Campaigns::stop(campaignId(), $me));
    same([], $on('2026-12-28 13:00'), 'stopped');
    Clock::fix(null);
});

check('THE MESSAGES PAGE: unread number in the menu, read once opened, pages, only your own, and the way back after signing in', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    $o = memberOrder($ana, $me, 'ready');
    memberOrder($bea, $me, 'picked_up', CROISSANTS);
    givePoints($ana, $me, 20);
    newVisitor();
    truthy(!str_contains(get('/menu')->body, '/account/messages'), 'signed out: not in the menu');
    $r = get('/account/messages');
    same([303, url('/account/login') . '?next=' . rawurlencode('/account/messages')], [$r->status, $r->headers['Location']]);
    truthy(str_contains(App::handle(new Request('GET', '/account/login', [], ['next' => '/account/messages']))->body, 'value="/account/messages"'), 'the form keeps it');
    $r = accountPost('/account/login', ['email' => 'ana@example.test', 'password' => CUSTOMER_PW, 'next' => '/account/messages']);
    same('/account/messages', $r->headers['Location'], 'and leads back');
    truthy(substr_count(get('/menu')->body, '<span class="count">2<span class="sr"> unread</span></span>') === 2, 'the number is in both menus');
    truthy(str_contains(get('/account')->body, 'Messages <span class="count">2'), 'and on the account page');
    App::handle(new Request('HEAD', '/account/messages'));
    same(2, Messages::unread($ana), 'a HEAD request reads nothing');
    $page = get('/account/messages');
    $b = html_entity_decode($page->body);
    $token = (string) Db::pdo()->query("SELECT public_token FROM orders WHERE id = $o")->fetchColumn();
    foreach (['TTO-0001 is ready for pickup.', 'The café added 20 points: sorry for a problem.', "/order/$token", '1 Dec 2026, 10:00 AM', 'See your rewards'] as $t) {
        truthy(str_contains($b, $t), "the page shows: $t");
    }
    same([2, 1, false], [substr_count($b, 'class="tag-new"'), substr_count($b, '<h1'), str_contains($b, 'class="count">2')], 'new on this page, and no longer counted in its menu');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $page->body) && $page->headers['Cache-Control'] === 'no-store, private', 'nothing the CSP blocks, and never kept');
    truthy(!str_contains($b, 'TTO-0002'), "another customer's order");
    same([0, 0], [Messages::unread($ana), substr_count(get('/account/messages')->body, 'class="tag-new"')], 'read');
    same(0, Messages::unread($bea), 'picked up is not unread');
    // A message that changed while the page was being made stays unread.
    $rows = Messages::page($ana);
    moveTo($o, 'ready', 'picked_up', $me);
    giveBack($o, 5000, $me);
    Messages::markRead($ana, array_map(static fn ($m) => ['read_at' => null] + $m, $rows));
    same(1, Messages::unread($ana));
    Messages::markRead($bea, Messages::page($ana));
    same(1, Messages::unread($ana), "nobody can read another customer's");
    // Many
    Db::pdo()->exec("INSERT INTO notifications (customer_id, kind, event_key, details, happened_at) SELECT $ana, 'points_corrected', CONCAT('t', seq), '{\"points\":7,\"reason\":\"undo\"}', '2026-11-01 10:00:00' + INTERVAL seq MINUTE FROM seq_1_to_60");
    $at = static fn (string $p): string => App::handle(new Request('GET', '/account/messages', [], ['page' => $p]))->body;
    truthy(str_contains(get('/menu')->body, '<span class="count">61<'), 'the whole number');
    same([30, 30, 2, 0], array_map(static fn (string $p): int => preg_match_all('/<li( class="is-new")?><div>/', $at($p)), ['1', '2', '3', '4']));
    truthy(str_contains($at('1'), '?page=2">Older') && !str_contains($at('1'), 'Newer') && str_contains($at('3'), '?page=2">Newer') && !str_contains($at('3'), 'Older'), 'links');
    truthy(str_contains($at('4'), 'no older messages') && str_contains($at('-5'), 'Older') && $at('x') !== '', 'odd page numbers');
    // A team member who isn't a customer
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    Session::forget('customer_id');
    truthy(!str_contains(get('/menu')->body, '/account/messages') && get('/account/messages')->status === 303, 'the team has no way in');
    Clock::fix(null);
});

check('YOUR CHOICES: messages about points are on, saved on their own, and "Your details" changes neither choice by accident', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    pointsSession();
    customerSignIn();
    $ana = (int) Session::get('customer_id');
    $now = static fn (): array => array_map('intval', Db::pdo()->query("SELECT points_messages, marketing_opt_in FROM customers WHERE id = $ana")->fetch(PDO::FETCH_NUM));
    same([1, 0], $now(), 'at the start');
    $box = static fn (): bool => (bool) preg_match('/name="points_messages" value="1" checked/', get('/account/messages')->body);
    $words = ['wording' => \Tto\Customer\Consent::version('messages_page')];
    same(true, $box());
    same(303, accountPost('/account/messages/choices', $words + ['shown' => 'points_messages'])->status);
    same([[0, 0], false], [$now(), $box()], 'switched off');
    same(303, accountPost('/account/details', ['name' => 'Ana', 'phone' => '', 'marketing' => '1'])->status);
    same([0, 0], $now(), 'saving the details, also from a page that was open before the news box moved');
    accountPost('/account/messages/choices', $words + ['shown' => '', 'points_messages' => '1', 'news_by_email' => '1']);
    same([[1, 1], true], [$now(), $box()], 'both on');
    accountPost('/account/details', ['name' => 'Ana', 'phone' => '']);
    same([1, 1], $now());
    same(403, post('/account/messages/choices', [], false)->status, 'needs the form\'s key');
    newVisitor();
    truthy(str_contains(accountPost('/account/messages/choices')->headers['Location'], '/account/login'), 'signed out');
    same([1, 1], $now());
    Clock::fix(null);
});

check('ALL OR NOTHING: when the message cannot be saved, the change is not saved either', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession();
    $pdo = Db::pdo();
    $new = memberOrder($ana, $me, 'new', [['Butter Croissant', null, 1], ['Café Americano', 'hot', 1]]);
    [$ready, $done] = [memberOrder($ana, $me, 'ready'), memberOrder($ana, $me, 'picked_up')];
    $unpaid = memberOrder($ana, $me, 'new', pay: false);
    $all = static fn (): array => array_map(static fn (string $t): array => $pdo->query("SELECT * FROM $t")->fetchAll(), ['orders', 'order_items', 'order_status_history', 'payments', 'payment_events', 'refunds', 'loyalty_accounts', 'loyalty_transactions', 'sticker_transactions', 'sticker_rewards', 'campaign_enrollments', 'audit_logs', 'notifications']);
    $was = $all();
    foreach (['INSERT', 'UPDATE'] as $when) {
        $pdo->exec("CREATE TRIGGER no_message_$when BEFORE $when ON notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'no messages today'");
    }
    $enrollment = Campaigns::cards($ana, true)[0]['enrollment_id'];
    foreach ([
        'a new order' => fn () => memberOrder($ana, $me, 'new', pay: false),
        'a counter sale' => fn () => saleNow($ana, $me),
        'started' => fn () => OrderService::changeStatus($unpaid, 'new', 'preparing', 'team', $me, 'orders_screen'),
        'picked up' => fn () => OrderService::changeStatus($ready, 'ready', 'picked_up', 'team', $me, 'orders_screen'),
        'cancelled' => fn () => OrderService::changeStatus($unpaid, 'new', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out'),
        'an item off' => fn () => PaymentService::refundItem(paymentOf($new), itemOf($new, 'Butter Croissant'), orderVersion($new), 'unavailable', true, aKey(), $me),
        'a refund' => fn () => PaymentService::refund(paymentOf($done), 5000, 'quality', '', true, aKey(), $me),
        'a full refund' => fn () => PaymentService::refund(paymentOf($new), 20500, 'quality', '', true, aKey(), $me),
        'a void' => fn () => PaymentService::void(paymentOf($done), 'wrong_method', '', false, $me),
        'points' => fn () => LoyaltyService::correct($ana, 20, 'apology', aKey(), $me),
        'stickers' => fn () => LoyaltyService::correctStickers($ana, $enrollment, 2, 'apology', aKey(), $me),
    ] as $what => $change) {
        $failed = false;
        try {
            $r = $change();
        } catch (PDOException $e) {
            $failed = str_contains($e->getMessage(), 'no messages today');
        }
        same(true, $failed, "$what: stopped by its message " . json_encode($r ?? null, JSON_PARTIAL_OUTPUT_ON_ERROR));
        same($was, $all(), "$what: nothing is saved");
    }
    atTime('2026-12-28 10:00', fn () => Reminders::make($ana)); // only logged
    same($was, $all(), 'a reminder that fails keeps nobody out');
    // The database itself refuses a second message for the same event.
    $pdo->exec('DROP TRIGGER no_message_INSERT');
    $refused = false;
    try {
        $pdo->exec("INSERT INTO notifications (customer_id, order_id, kind, event_key, details, happened_at) SELECT customer_id, order_id, kind, event_key, details, happened_at FROM notifications WHERE order_id = $new");
    } catch (PDOException $e) {
        $refused = $e->errorInfo[1] === 1062;
    }
    same(true, $refused);
    Clock::fix(null);
});

check('MESSAGES AT THE SAME MOMENT: two screens, a reader, a deleted account and two sign-ins, with two processes', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $pdo = Db::pdo();
    $race = static function (callable $here, array $there) use ($pdo): array {
        $pdo->beginTransaction();
        $here();
        $wait = workElsewhere($there);
        $pdo->commit();
        return $wait();
    };
    $ready = static fn (int $o): array => ['all' => $o, 'version' => null, 'to' => 'ready', 'user' => $me];
    $cook = static fn (int $o) => OrderService::changeStatus($o, 'new', 'preparing', 'team', $me, 'orders_screen');
    $o = memberOrder($ana, $me, 'new');
    $cook($o);
    $version = static fn (int $o): int => (int) Db::pdo()->query("SELECT version FROM notifications WHERE order_id = $o")->fetchColumn();
    $v = $version($o);
    same(true, $race(fn () => moveTo($o, 'preparing', 'ready', $me), $ready($o))['ok'], 'ready on two screens');
    same(['* # is ready for pickup.', $v + 1], [lineOf($o), $version($o)], 'written once');
    // The kitchen waits while the customer's own row is being changed, as signing in does. It must not fail on it.
    $o = memberOrder($ana, $me, 'new');
    $cook($o);
    same(true, $race(fn () => $pdo->exec("UPDATE customers SET last_login_at = NOW() - INTERVAL 1 MINUTE WHERE id = $ana"), $ready($o))['ok'], 'while the customer signs in');
    same('* # is ready for pickup.', lineOf($o));
    // Being read while it changes: the new state stays unread.
    $o = memberOrder($ana, $me, 'new');
    $cook($o);
    same(true, $race(fn () => readAll($ana) ?? $pdo->query("SELECT id FROM notifications WHERE order_id = $o FOR UPDATE")->fetchAll(), $ready($o))['ok']);
    same('* # is ready for pickup.', lineOf($o), 'read, then ready');
    // The same correction sent twice
    $key = aKey();
    same(true, $race(fn () => LoyaltyService::correct($ana, 30, 'mistake', $key, $me), ['correct' => $ana, 'points' => 30, 'key' => $key, 'user' => $me])['ok']);
    same(1, count(preg_grep('/added 30 points/', messagesOf($ana))), 'one message');
    // Two sign-ins at once make one reminder.
    $id = campaignOn($me, ['name' => 'Soon over', 'first_day' => '2026-12-01', 'last_day' => '2026-12-05', 'reward_last_day' => '2026-12-05']);
    LoyaltyService::join($ana, $id);
    $race(fn () => Reminders::make($ana), ['remind' => $ana]);
    same(1, count(preg_grep('/^\* Soon over ends on 5 December 2026/', messagesOf($ana))));
    // The account is deleted just before, and just after.
    $o = memberOrder($ana, $me, 'new');
    $cook($o);
    same(true, $race(fn () => Customers::delete($ana, 'customer asked'), $ready($o))['ok'], 'the café still finishes the order');
    same(['ready', 0], [statusOf($o), countOf('notifications')], 'deleted first: no message is left or made');
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    $o = memberOrder($bea, $me, 'new');
    $cook($o);
    same(true, $race(fn () => moveTo($o, 'preparing', 'ready', $me), ['delete' => $bea])['ok']);
    same(['ready', 0], [statusOf($o), countOf('notifications')], 'deleted after');
    $cy = pointsCustomer('cy@example.test', '0919 000 0000');
    givePoints($cy, $me, 50);
    same([false, 0], [$race(fn () => Customers::delete($cy, 'customer asked'), ['correct' => $cy, 'points' => 5, 'key' => aKey(), 'user' => $me])['ok'], countOf('notifications')], 'a correction');
    $dan = pointsCustomer('dan@example.test', '0920 000 0000');
    LoyaltyService::join($dan, $id);
    $race(fn () => Customers::delete($dan, 'customer asked'), ['remind' => $dan]);
    same(0, countOf('notifications'), 'a reminder');
    booksMatch('afterwards');
    Clock::fix(null);
});

check('MESSAGES KEEP SECRETS: no name, phone, email, reference, note, typed reason or private link is saved, and only named details show', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession();
    $pdo = Db::pdo();
    $r = OrderService::place(linesOf([['Butter Croissant', null, 2]]), ['name' => 'Zenaida Quizon', 'phone' => '0917 555 0199', 'note' => 'SECRETNOTE', 'pickup' => '2026-12-01 10:30'], aKey(), $ana);
    $o = (int) $r['order']['id'];
    same(true, PaymentService::record($o, ['reference' => 'GC4455667788'] + GCASH, aKey(), $me, null, 'pos')['ok']);
    moveTo($o, 'new', 'preparing', $me);
    moveTo($o, 'preparing', 'ready', $me);
    moveTo($o, 'ready', 'picked_up', $me);
    giveBack($o, 5000, $me, 'SECRETREFUND for Zenaida');
    $p = memberOrder($ana, $me, 'new', pay: false);
    moveTo($p, 'new', 'cancelled', $me, 'SECRETREASON from Jun 0917');
    same('* # was cancelled by the café.', lineOf($p), 'a typed reason: the link leads to the order');
    givePoints($ana, $me, 20);
    addStickers($ana, $me, 8);
    customerSignIn();
    $page = html_entity_decode(get('/account/messages')->body);
    $saved = json_encode($pdo->query('SELECT kind, event_key, details FROM notifications')->fetchAll(), JSON_UNESCAPED_UNICODE);
    $jun = (string) $pdo->query("SELECT name FROM users WHERE id = $me")->fetchColumn();
    same('Jun', $jun);
    foreach (['Zenaida', '555', '0917', 'SECRET', 'GC4455', 'ana@example.test', 'board-staff', 'Jun', 'Reyes'] as $secret) {
        truthy(!str_contains(withoutCodes($saved), $secret), "saved: $secret");
        truthy(!str_contains(withoutCodes($page), $secret), "shown: $secret");
    }
    truthy(!preg_match('/[0-9a-f]{64}/', $saved), 'no private link is saved');
    // Words for every kind, and nothing from a detail that is not named or looks wrong
    $say = static fn (string $kind, array $d): string => MessageText::of(['kind' => $kind, 'details' => $d], true, [7 => 'Eight drinks']);
    foreach (array_keys(MessageText::DETAILS) as $kind) {
        same($kind === 'order' ? 'Something changed on one of your orders.' : 'Something changed on your Rewards page.', $say($kind, ['name' => 'Zenaida', 'reason' => 'Zenaida']), "$kind without its details");
    }
    same('TTO-0012 was cancelled by the café.', $say('order', ['number' => 'TTO-0012', 'status' => 'cancelled', 'by' => 'team', 'reason' => 'Zenaida', 'back' => '<b>9</b>', 'note' => 'x']));
    same('Something changed on one of your orders.', $say('order', ['number' => "TTO-0012\nZenaida", 'status' => 'ready']));
    same('The café added 5 points.', $say('points_corrected', ['points' => 5, 'reason' => 'zenaida']));
    same('Something changed on your Rewards page.', $say('something_new', ['points' => 5]));
    same("Your full card for a sticker campaign lost a sticker, so its reward can't be used now.", $say('card', ['campaign' => 99, 'state' => 'withdrawn']));
    $pdo->beginTransaction();
    $stopped = false;
    try {
        Messages::corrected($pdo, $ana, 'points_corrected', aKey(), ['points' => 5, 'phone' => '0917']);
    } catch (LogicException) {
        $stopped = true;
    }
    $pdo->rollBack();
    same(true, $stopped, 'an unnamed detail is refused while saving');
    Clock::fix(null);
});

check('MESSAGES END: with the account, after 12 months, and nobody sees the line of an order that is no longer theirs', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    $o = memberOrder($ana, $me, 'ready');
    memberOrder($bea, $me, 'ready');
    Customers::delete($ana, 'customer asked');
    same([1, 0], [countOf('notifications'), (int) Db::pdo()->query("SELECT COUNT(*) FROM notifications WHERE order_id = $o")->fetchColumn()], 'deleted with the account');
    moveTo($o, 'ready', 'picked_up', $me);
    same(1, countOf('notifications'), 'and the open order makes no new one');
    // Closed after 24 months without a sign-in
    Db::pdo()->exec("UPDATE customers SET last_login_at = NOW() - INTERVAL 25 MONTH, closing_notice_at = NOW() - INTERVAL 31 DAY WHERE id = $bea");
    same(1, Customers::closeInactive(0)['closed']);
    same(0, countOf('notifications'));
    // Twelve months, when a team member signs in
    $cy = pointsCustomer('cy@example.test', '0919 000 0000');
    givePoints($cy, $me, 10);
    givePoints($cy, $me, 11);
    Db::pdo()->exec("UPDATE notifications SET happened_at = '2026-11-30 09:59:59' ORDER BY id LIMIT 1");
    $signIn = static function (string $at): int {
        Clock::fix(manila($at));
        Session::reset();
        signIn('board-staff@tto.test', 'staff-password-123');
        return countOf('notifications');
    };
    same([2, 1, 1, 0], [$signIn('2027-11-30 09:00'), $signIn('2027-11-30 10:00'), $signIn('2027-12-01 09:59'), $signIn('2027-12-01 10:01')]);
    foreach (['12 months', 'messages in your account'] as $t) {
        truthy(str_contains(html_entity_decode(get('/privacy')->body), $t), "the draft privacy page says: $t");
    }
    Clock::fix(null);
});

check('THE ORDER PAGE: "Ready" in the tab, and a sound to turn on, for guests too', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me] = pointsSession();
    $o = memberOrder(null, $me, 'new');
    $link = '/order/' . Db::pdo()->query("SELECT public_token FROM orders WHERE id = $o")->fetchColumn();
    newVisitor();
    $now = static function () use ($link): array {
        $b = html_entity_decode(get($link)->body);
        preg_match('/<title>(.*?) \|/', $b, $t);
        return [$t[1], str_contains($b, 'data-sound-box hidden') && str_contains($b, "Turn on a sound for when it's ready") && str_contains($b, 'not when your phone is locked'), str_contains($b, 'js/sound.js')];
    };
    same(['Your order TTO-0001', true, true], $now());
    moveTo($o, 'new', 'preparing', $me);
    moveTo($o, 'preparing', 'ready', $me);
    same(['Ready: TTO-0001', true, true], $now());
    moveTo($o, 'ready', 'picked_up', $me);
    same(['Your order TTO-0001', false, true], $now(), 'finished: nothing to wait for');
    // The team's screens keep their own words.
    $js = (string) file_get_contents(TTO_PUBLIC . '/assets/js/sound.js');
    truthy(str_contains($js, "'Turn on sound for new orders'") && str_contains($js, 'data-off'), 'words for staff when the button has none');
    truthy(!str_contains(get('/menu')->body, 'sound.js'), 'only on the order page');
    Clock::fix(null);
});
