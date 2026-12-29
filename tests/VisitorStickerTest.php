<?php
declare(strict_types=1);

// DineFlow Phase 7, Part C: sticker campaigns (docs/modules/LOYALTY.md). Uses rewardSession(), rewardOrder(),
// rewardForm(), rewardId(), linesOf(), moneyOf(), booksMatch(), balanceOf(), itemOf(), givePoints() (VisitorRewardTest),
// memberOrder(), pointsCustomer(), pointRows(), paymentOf(), undoPoints(), GCASH (VisitorPointsTest) and the helpers listed there.
// Demo campaign: 1 sticker for each drink, at most 4 per order, 8 for a free drink up to ₱165, one card.

use Tto\App;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Mail\Mailer;
use Tto\Migrator;
use Tto\Order\Cart;
use Tto\Order\OrderService;
use Tto\Order\Summary;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;

/** Back from the customer's phone to the counter. */
function backToCounter(int $me): void
{
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    Devices::register('Counter 2', 'pos', $me);
}

const DRINKS_4 = [['Café Americano', 'hot', 4]]; // ₱440

function campaignId(): int
{
    return (int) Db::pdo()->query('SELECT MAX(id) FROM sticker_campaigns')->fetchColumn();
}

/** The demo campaign with other settings, turned on. Its three dates are 1 to 30 December and 29 January unless given. @param array<string,mixed> $with */
function campaignOn(int $me, array $with = []): int
{
    static $name = 'A'; // then B, C and so on: a random name could contain a number that a check looks for
    $c = Campaigns::find((int) Db::pdo()->query('SELECT MIN(id) FROM sticker_campaigns')->fetchColumn());
    $data = $with + array_intersect_key($c, array_flip(['description', 'give', 'minimum_order', 'most_per_order', 'category_ids', 'needed', 'most_cards', 'reward_id']))
        + ['name' => 'Campaign ' . $name++, 'first_day' => null, 'last_day' => null, 'reward_last_day' => null];
    $r = Campaigns::save($data, null, $me);
    same(true, $r['ok'], $r['message']);
    $id = campaignId();
    $r = Campaigns::turnOn($id, $me);
    same(true, $r['ok'], $r['message']);
    return $id;
}

/** A cashier on a POS, and a customer who joined a campaign. @param array<string,mixed> $with its settings @return array{0:int, 1:int, 2:int} */
function stickerSession(array $with = []): array
{
    [$me, $ana] = rewardSession(0);
    $id = campaignOn($me, $with);
    same(true, LoyaltyService::join($ana, $id)['ok']);
    return [$me, $ana, $id];
}

/** This campaign's card as the customer sees it: all stickers, stickers on the card, and what each full card's reward is. @return array{0:int, 1:?int, 2:list<string>} */
function cardOf(int $customer, ?int $campaign = null): array
{
    $c = array_column(Campaigns::cards($customer, true), null, 'id')[$campaign ?? campaignId()];
    return [$c['stickers'], $c['on_card'], array_column($c['rewards'], 'status')];
}

function addStickers(int $customer, int $me, int $n, ?int $campaign = null): void
{
    $e = array_column(Campaigns::cards($customer, true), 'enrollment_id', 'id')[$campaign ?? campaignId()];
    $r = LoyaltyService::correctStickers($customer, $e, $n, $n > 0 ? 'apology' : 'mistake', aKey(), $me);
    same(true, $r['ok'], $r['message']);
}

/** The rewards of full cards this customer can use now. @return list<int> */
function readyCards(int $customer): array
{
    return array_column(Campaigns::ready($customer), 'id');
}

/** @return list<array{0:string, 1:int}> what an order did to stickers */
function stickerRowsOf(int $order): array
{
    return array_map(static fn ($r) => [$r['kind'], (int) $r['stickers']], Db::pdo()->query("SELECT kind, stickers FROM sticker_transactions WHERE order_id = $order ORDER BY id")->fetchAll());
}

/** An order that uses a full card, online, moved on and paid as asked. */
function cardOrder(int $customer, int $me, int $card, array $items, string $to = 'new', bool $pay = false): int
{
    $r = OrderService::place(linesOf($items), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $customer, null, 'pickup', null, ['id' => Campaigns::cardReward($card, $customer)['id'], 'code' => null, 'card' => $card]);
    truthy($r['order'] !== null, (string) $r['error']);
    $o = (int) $r['order']['id'];
    $pay && same(true, PaymentService::record($o, (int) $r['order']['total'] === 0 ? NOTHING_TO_PAY : GCASH, aKey(), $me, null, 'pos')['ok']);
    foreach (['new' => [], 'ready' => [['new', 'preparing'], ['preparing', 'ready']], 'picked_up' => [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']]][$to] as [$a, $b]) {
        same(true, OrderService::changeStatus($o, $a, $b, 'team', $me, 'orders_screen')['ok'], "$a to $b");
    }
    return $o;
}

/** A counter sale, handed over at once. Opening hours don't matter for it. */
function saleNow(?int $customer, int $me, array $items = DRINKS_4, bool $handOver = true, ?array $reward = null): array
{
    return OrderService::place(linesOf($items), ['name' => '', 'phone' => '', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $customer, null, 'pickup', ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => $handOver], $reward);
}

check('STICKERS UPGRADE: the approved campaign, switched off; undo removes it only when nobody ever joined', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $up = static fn () => (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    $undo = static function (string $file) use ($pdo): void {
        foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$file.sql")) as $sql) {
            $pdo->exec($sql);
        }
    };
    [$me, $ana] = rewardSession(500);
    $drinks = (int) $pdo->query("SELECT id FROM categories WHERE slug = 'drinks'")->fetchColumn();
    $demo = static fn (): array => array_map(static fn ($c) => [$c['name'], $c['state'], $c['give'], $c['most_per_order'], $c['category_ids'], $c['needed'], $c['most_cards'], $c['reward_id'], $c['first_day'], $c['joined']], Campaigns::all());
    $want = [['Eight drinks, one free', 'off', 'per_item', 4, [$drinks], 8, 1, rewardId('free_item'), null, 0]];
    same($want, $demo());
    same([[], []], [Campaigns::joinable($ana), Campaigns::cards($ana)], 'nobody sees it');
    $done = memberOrder($ana, $me, 'picked_up', DRINKS_4);
    $open = rewardOrder($ana, $me, 'money_off', CROISSANTS);
    $day = static fn (): array => Summary::forDay(new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')));
    $was = [$day(), balanceOf($ana), moneyOf($open)];
    $undo('0026_create_sticker_campaigns');
    same([[], [], [], []], [$pdo->query("SHOW TABLES LIKE '%sticker%'")->fetchAll(), $pdo->query("SHOW TABLES LIKE 'campaign%'")->fetchAll(), $pdo->query("SHOW COLUMNS FROM reward_redemptions LIKE '%sticker%'")->fetchAll(), $pdo->query("SHOW COLUMNS FROM orders LIKE 'campaign_ids'")->fetchAll()], 'nobody joined: removed');
    same(['0026_create_sticker_campaigns.sql'], $up());
    same([$want, $was], [$demo(), [$day(), balanceOf($ana), moneyOf($open)]], 'upgraded again');
    same([], stickerRowsOf($done), 'earlier orders give nothing');
    // Someone joined, and has a code for a full card.
    $id = campaignId();
    Campaigns::turnOn($id, $me);
    LoyaltyService::join($ana, $id);
    addStickers($ana, $me, 8);
    same(true, Codes::create($ana, rewardId('free_item'), readyCards($ana)[0])['ok']);
    $used = cardOrder($ana, $me, readyCards($ana)[0], DRINK_AND_MORE, 'picked_up', true);
    addStickers($ana, $me, 2);
    $state = [cardOf($ana), $demo(), moneyOf($used), Campaigns::cards($ana)];
    $undo('0026_create_sticker_campaigns');
    same($state, [cardOf($ana), $demo(), moneyOf($used), Campaigns::cards($ana)], 'someone joined: everything stays');
    same(['0026_create_sticker_campaigns.sql'], $up());
    same($state, [cardOf($ana), $demo(), moneyOf($used), Campaigns::cards($ana)], 'and nothing is added twice');
    booksMatch('after undo and upgrade');
    // Joined without any points or used reward: the older undo scripts must not break on what stayed.
    same(true, useTestDatabase());
    [$me, $ana] = stickerSession();
    undoPoints();
    same(5, count($up()));
    same([0, 0, []], cardOf($ana), 'undone back to before points, and upgraded again');
    Clock::fix(null);
});

check('JOINING AND COLLECTING: only orders placed after joining, at pickup, on every path; never guests', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    $page = static fn (string $p = '/account/rewards'): string => html_entity_decode(get($p)->body);
    customerSignIn();
    truthy(!str_contains($page(), 'Eight drinks'), 'switched off: not shown');
    $id = campaignId();
    accountPost('/account/rewards/join', ['id' => (string) $id]);
    same(0, countOf('campaign_enrollments'), 'nor joined');
    Campaigns::turnOn($id, $me);
    truthy(str_contains($page('/account'), 'join on your Rewards page'), 'the account page says so');
    foreach (['Eight drinks, one free', 'Collect a sticker for every drink.', '1 sticker for each item from drinks, at most 4 per order.', '8 stickers fill a card', '1 December 2026 to 30 December 2026', 'by 29 January 2027'] as $t) {
        truthy(str_contains($page(), $t), "the page shows: $t");
    }
    $before = memberOrder($ana, $me, 'ready', DRINKS_4);
    foreach ([1, 2] as $time) {
        same(303, accountPost('/account/rewards/join', ['id' => (string) $id])->status, "joined $time times");
        truthy(str_contains($page(), "You've joined Eight drinks, one free."), 'said so');
    }
    same(1, countOf('campaign_enrollments'));
    OrderService::changeStatus($before, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([[], [0, 0, []]], [stickerRowsOf($before), cardOf($ana)], 'placed before joining');
    // Online, paid at pickup
    Cart::add(pid('Café Americano'), 'hot', [], 2, '');
    truthy(str_contains($page('/order'), '<b>11 points</b> and <b>2 stickers</b> for Eight drinks, one free'), 'the order page says what it gives');
    same(303, customerPost('/order', rewardForm())->status);
    $o = (int) lastOrder()['id'];
    $link = '/order/' . lastOrder()['public_token'];
    truthy(str_contains($page($link), "You'll collect 11 points and 2 stickers for Eight drinks, one free"), 'and so does the status page');
    foreach ([['new', 'preparing'], ['preparing', 'ready']] as [$a, $b]) {
        OrderService::changeStatus($o, $a, $b, 'team', $me, 'orders_screen');
    }
    payFor($o, $me);
    same([], stickerRowsOf($o), 'paid, not picked up');
    OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([[['collected', 2]], [2, 2, []]], [stickerRowsOf($o), cardOf($ana)]);
    truthy(str_contains($page($link), 'You collected 11 points and 2 stickers'), 'after pickup');
    truthy(str_contains($page(), '<b>2 of 8 stickers</b>, 6 to go') && str_contains($page(), 'Eight drinks, one free · 1 Dec 2026'), 'on the card and in the history');
    truthy(str_contains($page('/account'), '2 of 8 stickers'), 'on the account page');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $page()) && substr_count($page(), '<h1') === 1, 'nothing the CSP blocks');
    // At the counter with "Hand over now", and one without an account
    backToCounter($me);
    posAdd('Café Americano', 'hot');
    staffPost('/pos/customer', ['find' => 'ana@example.test']);
    truthy(!preg_match('/sticker/i', $page('/pos/pay')), 'the cashier sees no card');
    staffPost('/pos/pay', payForm(['hand_over' => '1']));
    same([3, 3, []], cardOf($ana), 'handed over at once');
    $guest = saleNow(null, $me)['order'];
    same(['', []], [$guest['campaign_ids'], stickerRowsOf((int) $guest['id'])], 'a guest');
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    same([], stickerRowsOf((int) saleNow($bea, $me)['order']['id']), 'an account that never joined');
    // Points switched off: stickers don't depend on them.
    pointRules($me, ['is_on' => 0]);
    $o = (int) saleNow($ana, $me, [['Café Americano', 'hot', 1], ['Butter Croissant', null, 1]])['order']['id'];
    same([[], [['collected', 1]]], [pointRows($o), stickerRowsOf($o)]);
    booksMatch();
    newVisitor();
    truthy(str_contains(post('/account/rewards/join', ['id' => (string) $id])->headers['Location'], '/account/login'), 'signed out');
    Clock::fix(null);
});

check('HOW MANY STICKERS: both ways of giving, the limits, a free item, and what is kept after a refund', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $item = ['give' => 'per_item', 'most_per_order' => 4, 'minimum_order' => 0, 'category_ids' => [1, 2]];
    $order = ['give' => 'per_order', 'minimum_order' => 150] + $item;
    $l = static fn (string $key, int $group, int $qty): array => ['key' => $key, 'category_id' => $group, 'quantity' => $qty];
    foreach ([
        'one drink' => [$item, [$l('a', 1, 1)], 11000, null, 1],
        'two lines and another group' => [$item, [$l('a', 1, 2), $l('b', 2, 1), $l('c', 3, 5)], 90000, null, 3],
        'at most four' => [$item, [$l('a', 1, 3), $l('b', 1, 3)], 90000, null, 4],
        'the free one of three' => [$item, [$l('a', 1, 3)], 22000, 'a', 2],
        'only the free one' => [$item, [$l('a', 1, 1), $l('c', 3, 1)], 9500, 'a', 0],
        'nobody paid' => [$item, [$l('a', 1, 2)], 0, null, 0],
        'part kept' => [$item, [$l('a', 1, 2)], 100, null, 2],
        'order: reached' => [$order, [$l('a', 1, 3)], 15000, null, 1],
        'order: ₱0.01 short' => [$order, [$l('a', 1, 3)], 14999, null, 0],
        'order: nothing that qualifies' => [$order, [$l('c', 3, 3)], 90000, null, 0],
        'order: only the free one qualifies' => [$order, [$l('a', 1, 1), $l('c', 3, 3)], 90000, 'a', 0],
        'order: no smallest amount' => [['minimum_order' => 0] + $order, [$l('a', 1, 1)], 1, null, 1],
        'order: no smallest amount, nobody paid' => [['minimum_order' => 0] + $order, [$l('a', 1, 1)], 0, null, 0],
    ] as $what => [$c, $lines, $kept, $free, $n]) {
        same($n, Campaigns::stickers($c, $lines, $kept, $free), $what);
    }
    // Two campaigns from one order, and an item moved to another group later
    [$me, $ana, $first] = stickerSession(['needed' => 20]);
    $second = campaignOn($me, ['give' => 'per_order', 'minimum_order' => 200, 'most_per_order' => 1]);
    LoyaltyService::join($ana, $second);
    $o = memberOrder($ana, $me, 'ready', DRINKS_4);
    Db::pdo()->exec("UPDATE products SET category_id = (SELECT id FROM categories WHERE slug = 'pastries') WHERE name = 'Café Americano'");
    OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([[4, 4, []], [1, 1, []]], [cardOf($ana, $first), cardOf($ana, $second)]);
    booksMatch();
    Clock::fix(null);
});

check('CAMPAIGN DAYS: just before and after midnight in Manila, stopping and extending', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    $at = static fn (string $t) => Clock::fix(manila($t));
    $id = campaignOn($me, ['first_day' => '2026-12-05', 'last_day' => '2026-12-10', 'reward_last_day' => '2026-12-15', 'needed' => 2, 'most_cards' => 3, 'most_per_order' => 2]);
    $sell = static fn (bool $over = true): int => (int) saleNow($ana, $me, [['Café Americano', 'hot', 1]], $over)['order']['id'];
    $gives = static function (string $when, int $n, string $what) use ($at, $sell): void {
        $at($when);
        same($n === 0 ? [] : [['collected', $n]], stickerRowsOf($sell()), $what);
    };
    same(['coming', true], [Campaigns::find($id)['state'], LoyaltyService::join($ana, $id)['ok']], 'joining before it starts');
    $gives('2026-12-04 23:59:59', 0, 'the day before');
    $gives('2026-12-05 00:00:00', 1, 'the first moment');
    $gives('2026-12-10 23:59:59', 1, 'the last moment');
    $late = $sell(false);
    $at('2026-12-11 00:00:00');
    same('ended', Campaigns::find($id)['state']);
    $gives('2026-12-11 00:00:00', 0, 'the day after');
    foreach ([['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']] as [$a, $b]) {
        OrderService::changeStatus($late, $a, $b, 'team', $me, 'orders_screen');
    }
    same([['collected', 1]], stickerRowsOf($late), 'placed in time, picked up later');
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    same([false, []], [LoyaltyService::join($bea, $id)['ok'], Campaigns::joinable($bea)], 'too late to join');
    same([3, 1, ['ready']], cardOf($ana));
    // The reward's own last day
    $card = readyCards($ana)[0];
    $use = static fn () => saleNow($ana, $me, [['Caramel Macchiato', 'iced', 1], ['Butter Croissant', null, 1]], true, ['id' => rewardId('free_item'), 'card' => $card, 'code' => Codes::claim((string) (Codes::create($ana, rewardId('free_item'), $card)['code'] ?? ''), $me)['id'] ?? null]);
    $at('2026-12-15 23:58:00');
    $code = Codes::claim(Codes::create($ana, rewardId('free_item'), $card)['code'], $me);
    $at('2026-12-16 00:00:00');
    same([Campaigns::CARD_GONE, []], [saleNow($ana, $me, DRINK_AND_MORE, true, ['id' => $code['reward_id'], 'code' => $code['id'], 'card' => $card])['error'], readyCards($ana)], 'typed before midnight, saved after');
    same(['ok' => false, 'message' => Campaigns::CARD_GONE], Codes::create($ana, rewardId('free_item'), $card));
    same([], Campaigns::cards($ana), 'gone from their page');
    // Moved later, also after it ended: the reward can be used again, and orders in between still don't count.
    $data = static fn (array $with): array => $with + array_intersect_key(Campaigns::find($id), array_flip(['name', 'description', 'first_day', 'last_day', 'reward_last_day', 'give', 'minimum_order', 'most_per_order', 'category_ids', 'needed', 'most_cards', 'reward_id']));
    foreach ([['last_day' => '2026-12-09'], ['reward_last_day' => '2026-12-14'], ['last_day' => '2026-12-20'], ['needed' => 1]] as $bad) {
        same(false, Campaigns::save($data($bad), $id, $me)['ok'], (string) json_encode($bad));
    }
    same(true, Campaigns::save($data(['last_day' => '2026-12-20', 'reward_last_day' => '2026-12-20']), $id, $me)['ok']);
    $gives('2026-12-20 23:59:59', 1, 'extended');
    same([4, 0, ['ready', 'ready']], cardOf($ana));
    same(true, ($r = $use())['created'], (string) $r['error']);
    $at('2026-12-21 00:00:00');
    same(null, $use()['order'], 'past the new last day');
    // Stopped early
    $at('2026-12-01 10:00');
    $id = campaignOn($me, ['needed' => 2, 'most_cards' => 2]);
    LoyaltyService::join($ana, $id);
    addStickers($ana, $me, 2);
    $open = memberOrder($ana, $me, 'ready', [['Café Americano', 'hot', 1]]);
    truthy(str_contains(($r = Campaigns::stop($id, $me))['message'], 'is stopped. New orders give no stickers.'), $r['message']);
    $after = memberOrder($ana, $me, 'picked_up', [['Café Americano', 'hot', 1]]);
    OrderService::changeStatus($open, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([[], [['collected', 1]], [3, 1, ['ready']]], [stickerRowsOf($after), stickerRowsOf($open), cardOf($ana, $id)], 'orders sent before it was stopped still count');
    same([false, 'stopped'], [LoyaltyService::join($bea, $id)['ok'], Campaigns::turnOn($id, $me)['ok'] ? Campaigns::find($id)['state'] : ''], 'it can\'t start again');
    same(true, cardOrder($ana, $me, readyCards($ana)[0], DRINK_AND_MORE) > 0, 'its reward stays valid');
    booksMatch();
    Clock::fix(null);
});

check('A FULL CARD gives its reward once, online; the extra stickers go to the next card', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $id] = stickerSession(['most_cards' => 2]);
    $page = static fn (string $p = '/account/rewards'): string => html_entity_decode(get($p)->body);
    customerSignIn();
    memberOrder($ana, $me, 'picked_up', DRINKS_4);
    addStickers($ana, $me, 2);
    same([6, 6, []], cardOf($ana));
    memberOrder($ana, $me, 'picked_up', DRINKS_4);
    same([10, 2, ['ready']], cardOf($ana), '6 and 4: one full, 2 on the next');
    $b = $page();
    foreach (['<b>2 of 8 stickers</b>, 6 to go', 'on card 2 of 2', 'Use it until 29 January 2027', 'name="card"'] as $t) {
        truthy(str_contains($b, $t), "shows $t");
    }
    truthy(str_contains($page('/account'), 'a full card is ready to use'), 'on the account page');
    [$card] = readyCards($ana);
    $points = balanceOf($ana);
    Cart::add(pid('Caramel Macchiato'), 'iced', [], 1, '');
    Cart::add(pid('Café Americano'), 'hot', [], 1, '');
    truthy(str_contains($page('/order'), 'Your full card, '), 'offered on the order page');
    same('/order', accountPost('/account/rewards/use', ['card' => (string) $card])->headers['Location']);
    $b = $page('/order');
    foreach (['Reward: Free drink', 'A full sticker card', '−₱165', '₱110', '<b>1 sticker</b>'] as $t) {
        truthy(str_contains($b, $t), "the order page shows $t");
    }
    $form = rewardForm();
    foreach (['a false discount' => ':0:275', 'paid with points' => ':300:165'] as $what => $v) {
        $r = customerPost('/order', ['shown' => ['reward' => rewardId('free_item') . $v] + $form['shown']] + $form);
        same(422, $r->status, $what);
        truthy(str_contains(html_entity_decode($r->body), 'now takes ₱165 off this order, for a full sticker card.'), $what);
    }
    foreach ([1, 2] as $time) {
        same(303, customerPost('/order', $form)->status, "sent $time times");
    }
    $o = (int) lastOrder()['id'];
    same([[110, 165, 'used'], [], $points, 3], [moneyOf($o), pointRows($o), balanceOf($ana), countOf('orders')], 'no points were taken');
    same([[10, 2, ['used']], []], [cardOf($ana), readyCards($ana)]);
    truthy(str_contains($page(), 'Used on order') && str_contains($page('/order/' . lastOrder()['public_token']), 'A full sticker card'), 'on both pages');
    accountPost('/account/rewards/use', ['card' => (string) $card]);
    truthy(str_contains($page('/order'), Campaigns::CARD_GONE), 'the same card again');
    same(['points' => 0, 'card' => $card], array_intersect_key(json_decode(auditRows('reward.used')[0]['details'], true), ['card' => 1, 'points' => 1]), 'recorded');
    foreach ([['new', 'preparing'], ['preparing', 'ready']] as [$a, $b]) {
        OrderService::changeStatus($o, $a, $b, 'team', $me, 'orders_screen');
    }
    payFor($o, $me);
    OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([['collected', 1]], stickerRowsOf($o), 'the free drink gives no sticker, the paid one does');
    // The second card, and no more after that
    addStickers($ana, $me, 5);
    same([16, null, ['used', 'ready']], cardOf($ana));
    truthy(str_contains($page(), 'All cards are full.'), 'no card left');
    same('', Db::pdo()->query('SELECT campaign_ids FROM orders WHERE id = ' . memberOrder($ana, $me, 'picked_up', DRINKS_4))->fetchColumn(), 'orders don\'t count any more');
    same([16, null, ['used', 'ready']], cardOf($ana));
    booksMatch();
    Clock::fix(null);
});

check('A FULL CARD AT THE COUNTER: the code works once, and nobody else can use the card', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession(['most_cards' => 2]);
    addStickers($ana, $me, 8);
    addStickers($ana, $me, 8);
    [$card, $second] = readyCards($ana);
    customerSignIn();
    Cart::add(pid('Caramel Macchiato'), 'iced', [], 1, '');
    same(1, substr_count(get('/order')->body, 'name="card"'), 'two full cards of one campaign: offered once');
    $page = static fn (string $p = '/pos/pay'): string => html_entity_decode(get($p)->body);
    customerSignIn();
    accountPost('/account/rewards/code', ['card' => (string) $card]);
    $b = html_entity_decode(get('/account/rewards')->body);
    truthy(preg_match('/aria-hidden="true">(\d{3}) (\d{3})</', $b, $m) === 1 && str_contains($b, 'Your full card is used only when'), 'the code on their page');
    backToCounter($me);
    posAdd('Caramel Macchiato', 'iced', [], 1);
    posAdd('Butter Croissant', null, [], 1);
    staffPost('/pos/reward', ['code' => $m[1] . $m[2]]);
    foreach (['Ana Reyes', 'Reward: Free drink', 'A full sticker card', '−₱165', '₱95 received'] as $t) {
        truthy(str_contains($page(), $t), "the POS shows $t");
    }
    truthy(!preg_match('~of 8|\d stickers?~', $page()), 'not the stickers');
    same(303, staffPost('/pos/pay', payForm(['hand_over' => '1']))->status);
    same([[95, 165, 'used'], ['used', 'ready'], 0], [moneyOf((int) lastOrder()['id']), cardOf($ana)[2], countOf('reward_codes')]);
    // Only the card that was typed, by this person, for this customer
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    $free = rewardId('free_item');
    same([Campaigns::CARD_GONE, Campaigns::CARD_GONE, Campaigns::CARD_GONE], [Codes::create($bea, $free, $second)['message'], Codes::create($ana, $free, $card)['message'], Codes::create($ana, rewardId('money_off'), $second)['message']], 'another customer, a used card, another reward');
    $held = Codes::claim(Codes::create($ana, $free, $second)['code'], $me)['id'];
    $n = countOf('orders');
    foreach (['the used card' => [$ana, $me, $card], 'no card: that would cost points' => [$ana, $me, null], 'another cashier' => [$ana, $me + 1, $second], 'another customer' => [$bea, $me, $second]] as $what => [$who, $user, $c]) {
        $r = saleNow($who, $user, DRINK_AND_MORE, true, ['id' => $free, 'code' => $held, 'card' => $c]);
        same([null, $n], [$r['order'], countOf('orders')], "$what: {$r['error']}");
    }
    same(true, saleNow($ana, $me, DRINK_AND_MORE, true, ['id' => $free, 'code' => $held, 'card' => $second])['created'], 'and the right one');
    // Someone else's card, online
    customerSignIn('bea@example.test');
    accountPost('/account/rewards/use', ['card' => (string) $second]);
    truthy(str_contains(html_entity_decode(get('/order')->body), Campaigns::CARD_GONE), 'online');
    // Without an own reward in points, a card still works when the reward is hidden.
    LoyaltyService::join($bea, campaignId());
    addStickers($bea, $me, 8);
    Db::pdo()->exec("UPDATE loyalty_rewards SET is_shown = 0 WHERE id = $free");
    same([165, 'used'], array_slice(moneyOf(cardOrder($bea, $me, readyCards($bea)[0], DRINK_AND_MORE)), 1), 'a hidden reward');
    booksMatch();
    Clock::fix(null);
});

check('WHEN AN ORDER CHANGES: every row of the table in the plan, for both sticker kinds and a card with both reward kinds', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    $refund = static fn (int $o, ?int $amount = null) => PaymentService::refund(paymentOf($o), $amount ?? (int) Payments::forOrder($o)['amount_centavos'], 'quality', '', true, aKey(), $me);
    $void = static fn (bool $cancel) => static fn (int $o) => PaymentService::void(paymentOf($o), 'wrong_order', '', $cancel, $me);
    $cancel = static fn (string $from) => static fn (int $o) => OrderService::changeStatus($o, $from, 'cancelled', 'team', $me, 'orders_screen', 'Not picked up');
    // [status, paid, what happens, the stickers stay: per item, per order, the card comes back]
    $cases = [
        'cancelled, new' => ['new', false, $cancel('new'), false, false, true],
        'voided before pickup, kept' => ['ready', true, $void(false), false, false, false],
        'voided before pickup, cancelled' => ['ready', true, $void(true), false, false, true],
        'voided after pickup, kept' => ['picked_up', true, $void(false), false, false, false],
        'voided after pickup, cancelled' => ['picked_up', true, $void(true), false, false, true],
        'full refund before pickup' => ['ready', true, fn ($o) => $refund($o), false, false, true],
        'full refund after pickup' => ['picked_up', true, fn ($o) => $refund($o), false, false, true],
        'partial refund, ₱200 kept' => ['picked_up', true, fn ($o) => $refund($o, (int) Payments::forOrder($o)['amount_centavos'] - 20000), true, true, false],
        'partial refund, less kept' => ['picked_up', true, fn ($o) => $refund($o, (int) Payments::forOrder($o)['amount_centavos'] - 19900), true, false, false],
        'method corrected' => ['picked_up', true, fn ($o) => PaymentService::correctMethod(paymentOf($o), 'cash', true, $me, null), true, true, false],
    ];
    $n = 0;
    foreach (['free_item' => [165, 2], 'money_off' => [50, 3]] as $kind => [$off, $drinks]) {
        foreach ($cases as $what => [$to, $pay, $change, $itemStays, $orderStays, $back]) {
            $what = "$kind, $what";
            $c = pointsCustomer('c' . ++$n . '@example.test', '');
            $full = campaignOn($me, ['reward_id' => rewardId($kind), 'needed' => 8]);
            $perItem = campaignOn($me, ['needed' => 20]);
            $perOrder = campaignOn($me, ['give' => 'per_order', 'minimum_order' => 200, 'most_per_order' => 1, 'needed' => 5]);
            foreach ([$full, $perItem, $perOrder] as $id) {
                LoyaltyService::join($c, $id);
            }
            addStickers($c, $me, 8, $full);
            $o = cardOrder($c, $me, readyCards($c)[0], [['Caramel Macchiato', 'iced', 3]], $to, $pay); // ₱495
            same([495 - $off, $off, 'used'], moneyOf($o), $what);
            $given = $to === 'picked_up' ? [$drinks, 1] : [0, 0];
            same([...$given, ['used']], [cardOf($c, $perItem)[0], cardOf($c, $perOrder)[0], cardOf($c, $full)[2]], "$what: before");
            $r = $change($o);
            same(true, $r['ok'], "$what: {$r['message']}");
            same([$itemStays ? $given[0] : 0, $orderStays ? $given[1] : 0], [cardOf($c, $perItem)[0], cardOf($c, $perOrder)[0]], "$what: stickers");
            same([[8, null, [$back ? 'ready' : 'used']], $back ? 'returned' : 'used'], [cardOf($c, $full), moneyOf($o)[2]], "$what: the card");
            $owed = orderRow($o)[0] === 'picked_up' && orderRow($o)[1] === 'voided';
            booksMatch($what, $owed);
            if ($owed) {
                payFor($o, $me); // the right payment gives them again
                same([$drinks, 1, ['used']], [cardOf($c, $perItem)[0], cardOf($c, $perOrder)[0], cardOf($c, $full)[2]], "$what, paid again");
                booksMatch("$what, paid again");
            }
            if ($back) { // it can be used once more
                same('used', moneyOf(cardOrder($c, $me, readyCards($c)[0], [['Caramel Macchiato', 'iced', 3]]))[2], "$what: used again");
            }
            Customers::delete($c, 'customer asked');
            foreach ([$full, $perItem, $perOrder] as $id) {
                Campaigns::stop($id, $me);
            }
        }
    }
    booksMatch('all of them');
    Clock::fix(null);
});

check('A FULL CARD THAT LOSES A STICKER: withdrawn until it is full again, or taken off the next card once used', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession(['most_cards' => 2]);
    $refund = static fn (int $o) => same(true, PaymentService::refund(paymentOf($o), (int) Payments::forOrder($o)['amount_centavos'], 'quality', '', true, aKey(), $me)['ok']);
    $two = [['Café Americano', 'hot', 2]];
    addStickers($ana, $me, 6);
    $o = memberOrder($ana, $me, 'picked_up', $two);
    [$card] = readyCards($ana);
    $held = Codes::claim(Codes::create($ana, rewardId('free_item'), $card)['code'], $me)['id'];
    $refund($o);
    same([[6, 6, ['withdrawn']], []], [cardOf($ana), readyCards($ana)]);
    $r = saleNow($ana, $me, DRINK_AND_MORE, true, ['id' => rewardId('free_item'), 'code' => $held, 'card' => $card]);
    same([null, Campaigns::CARD_GONE], [$r['order'], $r['error']], 'a code typed before that');
    customerSignIn();
    truthy(str_contains($b = html_entity_decode(get('/account/rewards')->body), 'It returns when the card is full again.') && str_contains($b, '<b>6 of 8 stickers</b>, 2 to go'), 'the page says so');
    $o = memberOrder($ana, $me, 'picked_up', $two);
    same([8, 0, ['ready'], [$card]], [...cardOf($ana), readyCards($ana)], 'the same card, not a second one');
    // Used, then the order that filled it is refunded: it stays used.
    $with = cardOrder($ana, $me, $card, DRINK_AND_MORE, 'picked_up', true);
    $refund($o);
    same([6, -2, ['used']], cardOf($ana));
    truthy(str_contains(html_entity_decode(get('/account/rewards')->body), '2 stickers from a refunded order were taken back after a full card was used.'), 'said in words');
    booksMatch('below zero');
    addStickers($ana, $me, 8);
    same([14, 6, ['used']], cardOf($ana), 'the next card needs ten');
    addStickers($ana, $me, 2);
    same([16, null, ['used', 'ready']], cardOf($ana));
    // The order that used the first card is refunded too, while the stickers for it are gone.
    addStickers($ana, $me, -8);
    same([8, 0, ['used', 'withdrawn']], cardOf($ana));
    $refund($with);
    same([8, 0, ['ready', 'withdrawn'], 'returned'], [...cardOf($ana), moneyOf($with)[2]], 'one full card, one reward');
    addStickers($ana, $me, -1);
    $again = cardOf($ana);
    same([7, 7, ['withdrawn', 'withdrawn']], $again);
    booksMatch();
    Clock::fix(null);
});

check('ITEMS TAKEN OFF give no sticker, and the free item gives its card back', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $full] = stickerSession();
    $perOrder = campaignOn($me, ['give' => 'per_order', 'minimum_order' => 200, 'most_per_order' => 1]);
    $perItem = campaignOn($me, ['needed' => 20]);
    LoyaltyService::join($ana, $perOrder);
    LoyaltyService::join($ana, $perItem);
    $now = static fn (): array => [cardOf($ana, $perItem)[0], cardOf($ana, $perOrder)[0]];
    $up = static fn (int $o) => same(true, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    $items = [['Caramel Macchiato', 'iced', 1], ['Café Americano', 'hot', 1], ['Butter Croissant', null, 1]]; // 165 + 110 + 95
    // Not paid: the drink goes, ₱205 is left with a croissant and an Americano
    $o = memberOrder($ana, $me, 'ready', $items, false);
    OrderService::removeItem($o, itemOf($o, 'Caramel Macchiato'), orderVersion($o), 'unavailable', $me);
    payFor($o, $me);
    $up($o);
    same([1, 1], $now(), 'one drink left, ₱205');
    // Paid: the money goes back with the item, so ₱165 is kept
    $o = memberOrder($ana, $me, 'ready', $items);
    foreach (['Café Americano', 'Butter Croissant'] as $name) {
        same(true, PaymentService::refundItem(paymentOf($o), itemOf($o, $name), orderVersion($o), 'unavailable', true, aKey(), $me)['ok'], $name);
    }
    $up($o);
    same([2, 1], $now(), 'below the smallest order');
    booksMatch('items off');
    // The free item of a card, before and after paying
    addStickers($ana, $me, 8 - cardOf($ana, $full)[0], $full);
    foreach ([false, true] as $paid) {
        [$card] = readyCards($ana);
        $o = cardOrder($ana, $me, $card, DRINK_AND_MORE, 'ready', $paid);
        $r = $paid ? PaymentService::refundItem(paymentOf($o), itemOf($o, 'Caramel Macchiato'), orderVersion($o), 'unavailable', false, aKey(), $me) : OrderService::removeItem($o, itemOf($o, 'Caramel Macchiato'), orderVersion($o), 'unavailable', $me);
        truthy($r['ok'] && str_contains($r['message'], 'The reward went back to the customer.'), $r['message']);
        same([[$card], 'returned'], [readyCards($ana), moneyOf($o)[2]], 'the same card again');
        booksMatch($paid ? 'paid' : 'not paid');
    }
    // An order worth ₱0 gives nothing, and cancelling it returns the card.
    $o = cardOrder($ana, $me, $card, [['Caramel Macchiato', 'iced', 1]], 'ready', true);
    same([0, 165, 'used'], moneyOf($o));
    same(true, OrderService::changeStatus($o, 'ready', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']);
    same([$card], readyCards($ana));
    $before = $now();
    cardOrder($ana, $me, $card, [['Caramel Macchiato', 'iced', 1]], 'picked_up', true);
    same($before, $now(), 'nobody paid');
    $s = Summary::forDay(manila('2026-12-01'));
    same(1, $s['free'], 'counted on its own in the summary');
    booksMatch();
    Clock::fix(null);
});

check('THE OWNER\'S CAMPAIGNS: checks what is typed, turns on, extends, stops, and fixes the rules once someone joins', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = rewardSession(0);
    $id = campaignId();
    foreach (['cashier', 'kitchen'] as $role) {
        asRole($me, $role);
        foreach (['', "/$id", "/$id/on", "/$id/stop"] as $p) {
            same(403, staffPost("/admin/loyalty/campaigns$p", ['name' => 'x'])->status, "$role: $p");
        }
        same(403, get('/admin/loyalty/campaigns')->status, $role);
    }
    $team = $_SESSION;
    newVisitor();
    truthy(str_contains(get('/admin/loyalty/campaigns')->headers['Location'] ?? '', '/team/login') && str_contains(staffPost("/admin/loyalty/campaigns/$id/on", [])->headers['Location'] ?? '', '/team/login'), 'signed out');
    same('off', Campaigns::find($id)['state']);
    $_SESSION = $team;
    asRole($me, 'manager');
    $page = static fn (array $q = []): string => html_entity_decode(App::handle(new Request('GET', '/admin/loyalty/campaigns', [], $q))->body);
    truthy(str_contains($page(), 'Eight drinks, one free') && str_contains($page(), 'It runs 30 days from the day you turn it on') && substr_count($page(), '<h1') === 1 && !preg_match('/\s(style|on[a-z]+)="/', $page()), 'the page');
    truthy(str_contains($page(['edit' => (string) $id]), 'value="Eight drinks, one free"'), 'the editor');
    $drinks = (string) Db::pdo()->query("SELECT id FROM categories WHERE slug = 'drinks'")->fetchColumn();
    $good = ['name' => 'Coffee week', 'description' => 'One sticker each time.', 'give' => 'per_order', 'minimum_order' => '150', 'most_per_order' => '', 'groups' => [$drinks], 'needed' => '5', 'most_cards' => '3', 'reward_id' => (string) rewardId('money_off'), 'first_day' => '2026-12-05', 'last_day' => '2026-12-12', 'reward_last_day' => '2026-12-31'];
    foreach ([['name' => ''], ['name' => str_repeat('a', 61)], ['name' => 'EIGHT drinks, one free'], ['description' => str_repeat('a', 201)], ['give' => 'free'], ['minimum_order' => '1.5'], ['give' => 'per_item'], ['give' => 'per_item', 'most_per_order' => '21'], ['groups' => []], ['groups' => ['999']], ['needed' => '1'], ['needed' => '31'], ['most_cards' => '0'], ['reward_id' => ''], ['reward_id' => '999'], ['first_day' => ''], ['last_day' => '2026-12-04'], ['reward_last_day' => '2026-12-11'], ['last_day' => '2026-02-30'], ['first_day' => ['x']], ['needed' => ['5']]] as $bad) {
        same([422, 1], [staffPost('/admin/loyalty/campaigns', $bad + $good)->status, countOf('sticker_campaigns')], (string) json_encode($bad));
    }
    same([303, 422, 2], [staffPost('/admin/loyalty/campaigns', $good)->status, staffPost('/admin/loyalty/campaigns', $good)->status, countOf('sticker_campaigns')], 'added once');
    $new = campaignId();
    same(['off', 'per_order', 150, 5, 3], [($c = Campaigns::find($new))['state'], $c['give'], $c['minimum_order'], $c['needed'], $c['most_cards']], 'starts switched off');
    same(303, staffPost("/admin/loyalty/campaigns/$new", ['needed' => '6'] + $good)->status);
    same(6, Campaigns::find($new)['needed'], 'nobody joined: the rules can change');
    // On, off again while nobody joined, and on
    staffPost("/admin/loyalty/campaigns/$id/on", []);
    same(['running', '2026-12-01', '2026-12-30', '2027-01-29'], [($c = Campaigns::find($id))['state'], $c['first_day'], $c['last_day'], $c['reward_last_day']], 'the approved 30 and 30 days');
    same(422, staffPost("/admin/loyalty/campaigns/$id", ['first_day' => '', 'last_day' => '', 'reward_last_day' => '', 'name' => 'Eight'] + $good)->status, 'running: it needs dates');
    staffPost("/admin/loyalty/campaigns/$id/stop", []);
    same('off', Campaigns::find($id)['state'], 'nobody joined: only switched off');
    staffPost("/admin/loyalty/campaigns/$id/on", []);
    // Joined: the rules and the reward are fixed
    LoyaltyService::join($ana, $id);
    $b = $page(['edit' => (string) $id]);
    truthy(str_contains($b, "the rules can't change") && !str_contains($b, 'name="needed"') && !str_contains($b, 'name="first_day"'), 'the page says so');
    $rules = static fn (): array => array_intersect_key(Campaigns::find($id), array_flip(['first_day', 'give', 'minimum_order', 'most_per_order', 'category_ids', 'needed', 'most_cards', 'reward_id']));
    $was = $rules();
    same(303, staffPost("/admin/loyalty/campaigns/$id", ['name' => 'Eight drinks', 'last_day' => '2027-01-05', 'reward_last_day' => '2027-02-05'] + $good)->status);
    same([$was, 'Eight drinks', '2027-01-05', '2027-02-05'], [$rules(), ($c = Campaigns::find($id))['name'], $c['last_day'], $c['reward_last_day']], 'only the texts and later dates');
    foreach ([['last_day' => '2027-01-04'], ['reward_last_day' => '2027-02-04'], ['last_day' => '2027-02-06']] as $bad) {
        same(422, staffPost("/admin/loyalty/campaigns/$id", $bad + ['name' => 'Eight drinks', 'last_day' => '2027-01-05', 'reward_last_day' => '2027-02-05'])->status, (string) json_encode($bad));
    }
    same(1, Rewards::find(rewardId('free_item'))['is_used'], 'its value can\'t change any more');
    // The page was open before someone joined
    Campaigns::turnOn($new, $me);
    $open = Campaigns::validate(['needed' => '4'] + $good, Campaigns::find($new));
    LoyaltyService::join($ana, $new);
    truthy(!($r = Campaigns::save($open['data'], $new, $me))['ok'] && str_contains($r['message'], 'a customer joined'), $r['message']);
    same(6, Campaigns::find($new)['needed']);
    // Stopped
    staffPost("/admin/loyalty/campaigns/$id/stop", []);
    same('stopped', Campaigns::find($id)['state']);
    staffPost("/admin/loyalty/campaigns/$id", ['name' => 'Eight drinks', 'last_day' => '2027-01-20', 'reward_last_day' => '2027-02-20']);
    same(['2027-01-05', '2027-02-20'], [($c = Campaigns::find($id))['last_day'], $c['reward_last_day']], 'only the reward can last longer');
    truthy(str_contains($page(), 'stopped on 1 December 2026') && str_contains($page(), '1 customer joined'), 'in the list');
    same([404, 422], [staffPost('/admin/loyalty/campaigns/999', $good)->status, staffPost('/admin/loyalty/campaigns/999/on', [])->status]);
    same([1, 3, 3, 1, 1], array_map(static fn ($a) => count(auditRows("campaign.$a")), ['added', 'changed', 'turned_on', 'turned_off', 'stopped']), 'recorded');
    Clock::fix(null);
});

check('CORRECTING STICKERS: with a reason, at most one card, never below zero, once for each form', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession();
    asRole($me, 'manager');
    staffPost('/admin/loyalty/find', ['find' => 'ana@example.test']);
    $page = static fn (): string => html_entity_decode(get('/admin/loyalty/account')->body);
    truthy(str_contains($page(), 'Correct the stickers') && str_contains($page(), '0 of 8 stickers') && substr_count($page(), '<h1') === 1, 'the page');
    $e = Campaigns::cards($ana)[0]['enrollment_id'];
    $form = static fn (array $with = []): array => $with + ['what' => 'stickers', 'customer' => (string) $ana, 'card' => (string) $e, 'do' => 'add', 'points' => '3', 'reason' => 'missing', 'key' => aKey()];
    foreach ([['do' => ''], ['points' => '0'], ['points' => '9'], ['points' => '-1'], ['points' => ''], ['reason' => 'gift'], ['card' => '999'], ['do' => 'remove'], ['key' => 'x']] as $bad) {
        same([422, 0], [staffPost('/admin/loyalty/correct', $form($bad))->status, countOf('sticker_transactions')], (string) json_encode($bad));
    }
    $sent = $form();
    foreach ([1, 2] as $time) {
        same(303, staffPost('/admin/loyalty/correct', $sent)->status, "sent $time times");
    }
    same([[3, 3, []], 0], [cardOf($ana), balanceOf($ana)], 'stickers only, once');
    truthy(str_contains($page(), 'Added by the café: stickers missing from an order'), 'in the history');
    staffPost('/admin/loyalty/correct', $form(['points' => '5']));
    same([8, null, ['ready']], cardOf($ana), 'a full card gives its reward');
    staffPost('/admin/loyalty/correct', $form(['do' => 'remove', 'points' => '1', 'reason' => 'undo']));
    same([7, 7, ['withdrawn']], cardOf($ana));
    same([['campaign', 'stickers', 'reason', 'total'], 3], [array_keys(json_decode(auditRows('stickers.corrected')[0]['details'], true)), count(auditRows('stickers.corrected'))]);
    // Another customer's card, with the form changed
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    same('Choose the campaign.', LoyaltyService::correctStickers($bea, $e, 1, 'apology', aKey(), $me)['message']);
    customerSignIn();
    truthy(str_contains(html_entity_decode(get('/account/rewards')->body), 'Removed by the café: undoing an earlier correction'), 'the customer sees it');
    backToCounter($me);
    asRole($me, 'cashier');
    same([403, 7], [staffPost('/admin/loyalty/correct', $form())->status, cardOf($ana)[0]], 'a cashier');
    booksMatch();
    Clock::fix(null);
});

check('DELETING AN ACCOUNT ends its cards and unused rewards for good, and the notice says so', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $id] = stickerSession(['most_cards' => 3]);
    addStickers($ana, $me, 8);
    addStickers($ana, $me, 8);
    addStickers($ana, $me, 3);
    [$first, $second] = readyCards($ana);
    $open = cardOrder($ana, $me, $first, DRINK_AND_MORE, 'ready', true);
    $later = memberOrder($ana, $me, 'ready', DRINKS_4);
    customerSignIn();
    truthy(str_contains($b = html_entity_decode(get('/account/details')->body), 'You have 3 stickers and 1 unused card reward.'), 'the page says what is lost');
    Mailer::$outbox = [];
    Db::pdo()->exec('UPDATE customers SET last_login_at = NOW() - INTERVAL 730 DAY, created_at = NOW() - INTERVAL 800 DAY');
    same(1, Customers::closeInactive()['notified']);
    truthy(str_contains(Mailer::$outbox[0]['text'], 'Your 3 stickers and 1 unused card reward will be lost too.'), Mailer::$outbox[0]['text']);
    $code = Codes::create($ana, rewardId('free_item'), $second)['code'];
    Customers::delete($ana, 'customer asked');
    same([0, false], [countOf('reward_codes'), Codes::claim($code, $me)['ok']]);
    $cards = static fn (): array => Db::pdo()->query('SELECT status FROM sticker_rewards ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    same([0, ['used', 'closed']], [(int) Db::pdo()->query('SELECT stickers FROM campaign_enrollments')->fetchColumn(), $cards()]);
    OrderService::changeStatus($later, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    same([], stickerRowsOf($later), 'nothing more is given');
    same(true, PaymentService::refund(paymentOf($open), 19000, 'quality', '', true, aKey(), $me)['ok']);
    same(['lost', ['closed', 'closed']], [moneyOf($open)[2], $cards()], 'nor returned');
    $again = pointsCustomer();
    same([[], [$id]], [Campaigns::cards($again), array_column(Campaigns::joinable($again), 'id')], 'a new account starts at zero');
    same(0, (int) Db::pdo()->query("SELECT COUNT(*) FROM sticker_transactions WHERE actor_type = 'customer' AND actor_id IS NOT NULL")->fetchColumn());
    booksMatch();
    Clock::fix(null);
});

check('STICKERS STAY OUT OF THE KITCHEN, and the checks report what does not match', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = stickerSession();
    addStickers($ana, $me, 8);
    $o = cardOrder($ana, $me, readyCards($ana)[0], DRINK_AND_MORE);
    Devices::register('Bar', 'kds', $me);
    foreach (['/kds', '/kds/orders.json'] as $p) {
        $b = get($p)->body;
        truthy(str_contains($b, 'Caramel Macchiato') && !preg_match('/sticker|campaign|points|reward|loyalty|discount|Ana|Free drink/i', $b), "$p has the drink and nothing else");
    }
    $id = campaignOn($me, ['needed' => 20]);
    LoyaltyService::join($ana, $id);
    $done = memberOrder($ana, $me, 'picked_up', DRINKS_4);
    onDay('2026-12-01');
    booksMatch();
    $says = static function (string $sql, string $text): void {
        Db::pdo()->beginTransaction();
        Db::pdo()->exec($sql);
        $all = implode(' | ', [...array_column(Reconciliation::forDay(manila('2026-12-01')), 'text'), ...LoyaltyService::cardMismatches()]);
        Db::pdo()->rollBack();
        truthy(str_contains($all, $text), "$sql should say \"$text\", said: $all");
    };
    $says("DELETE FROM sticker_transactions WHERE order_id = $done", 'It should have given 4 stickers for');
    $says('UPDATE campaign_enrollments SET stickers = stickers + 1', 'but its rows add up to');
    $says("UPDATE sticker_rewards SET status = 'withdrawn'", 'rewards to use are 0, but should be 1.');
    $says("UPDATE reward_redemptions SET status = 'returned' WHERE order_id = $o", 'but on orders there are 0.');
    asRole($me, 'manager');
    Db::pdo()->exec('UPDATE campaign_enrollments SET stickers = 9 LIMIT 1');
    truthy(str_contains(html_entity_decode(get('/admin/loyalty')->body), "Some balances don't match their records."), 'on the points page');
    // The database itself refuses a second live use of one card.
    $card = (int) Db::pdo()->query('SELECT id FROM sticker_rewards')->fetchColumn();
    try {
        Db::pdo()->exec("INSERT INTO reward_redemptions (branch_id, order_id, account_id, reward_id, sticker_reward_id, name, kind, points, amount, discount, created_at) SELECT branch_id, $done, account_id, reward_id, $card, name, kind, 0, amount, discount, NOW() FROM reward_redemptions WHERE order_id = $o");
        truthy(false, 'the same card twice');
    } catch (PDOException $e) {
        same(1062, $e->errorInfo[1]);
    }
    Clock::fix(null);
});

check('STICKERS AT THE SAME MOMENT: one card is never used twice and nothing is given twice, with two processes', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $id] = stickerSession(['needed' => 4, 'most_cards' => 20]);
    $pdo = Db::pdo();
    $free = rewardId('free_item');
    $race = static function (callable $here, array $there) use ($pdo): array {
        $pdo->beginTransaction();
        $here();
        $wait = workElsewhere($there);
        $pdo->commit();
        return $wait();
    };
    $lines = linesOf(DRINK_AND_MORE);
    $shown = array_map([Cart::class, 'shownValue'], array_column(Cart::price($lines)['lines'], null, 'key')) + ['reward' => "$free:0:165"];
    $checkout = ['name' => 'Ana', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 10:30'];
    $place = static fn (string $key, int $card, int $who) => static fn () => same(true, OrderService::place($lines, $checkout, $key, $who, $shown, 'pickup', null, ['id' => $free, 'code' => null, 'card' => $card])['created']);
    $there = static fn (string $key, int $card, array $with = []): array => $with + ['lines' => $lines, 'shown' => $shown, 'key' => $key, 'customer' => $ana, 'reward' => ['id' => $free, 'code' => null, 'card' => $card]];
    $new = static function () use ($ana, $me): int {
        addStickers($ana, $me, 4 - max(0, (int) cardOf($ana)[1]));
        return readyCards($ana)[0];
    };
    // The same full card on two phones, and on a phone and a tablet
    $card = $new();
    $r = $race($place(aKey(), $card, $ana), $there(aKey(), $card));
    same([null, Campaigns::CARD_GONE, 1], [$r['order'], $r['error'], countOf('orders')], 'two phones');
    $card = $new();
    $held = Codes::claim(Codes::create($ana, $free, $card)['code'], $me)['id'];
    $r = $race($place(aKey(), $card, $ana), $there(aKey(), $card, ['counter' => ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => true], 'reward' => ['id' => $free, 'code' => $held, 'card' => $card]]));
    same([null, 2, 0], [$r['order'], countOf('orders'), countOf('payments')], 'neither an order nor a payment for the second: ' . $r['error']);
    // The same form twice
    $key = aKey();
    $card = $new();
    $r = $race($place($key, $card, $ana), $there($key, $card));
    same([false, (int) lastOrder()['id'], 3], [$r['created'], (int) $r['order'], countOf('orders')], 'one order');
    booksMatch('used once');
    // Using a card while the order that filled it is refunded
    $fill = static function () use ($ana, $me): int {
        addStickers($ana, $me, 2 - (int) cardOf($ana)[1]);
        return memberOrder($ana, $me, 'picked_up', [['Café Americano', 'hot', 2]]);
    };
    $o = $fill();
    [$card] = readyCards($ana);
    $back = ['refund' => paymentOf($o), 'amount' => 22000, 'key' => aKey(), 'user' => $me];
    $r = $race($place(aKey(), $card, $ana), $back);
    same([true, -2, 'used'], [$r['ok'], cardOf($ana)[1], moneyOf((int) lastOrder()['id'])[2]], 'used first: the next card starts behind');
    $o = $fill();
    [$card] = readyCards($ana);
    $n = countOf('orders');
    $r = $race(fn () => same(true, PaymentService::refund(paymentOf($o), 22000, 'quality', '', true, aKey(), $me)['ok']), $there(aKey(), $card));
    same([null, Campaigns::CARD_GONE, $n], [$r['order'], $r['error'], countOf('orders')], 'refunded first: refused');
    booksMatch('against a refund');
    // Two orders with the last stickers picked up at once, and one order on two screens
    $was = cardOf($ana)[0];
    $a = memberOrder($ana, $me, 'ready', [['Café Americano', 'hot', 1]]);
    $b = memberOrder($ana, $me, 'ready', [['Café Americano', 'hot', 1]]);
    $pickUp = static fn (int $o) => fn () => same(true, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    $ready = count(readyCards($ana));
    $r = $race($pickUp($a), ['status' => $b, 'from' => 'ready', 'to' => 'picked_up', 'user' => $me]);
    same([true, $was + 2, $ready + 1], [$r['ok'], cardOf($ana)[0], count(readyCards($ana))], 'both count, and the card fills once');
    $a = memberOrder($ana, $me, 'ready', [['Café Americano', 'hot', 1]]);
    $r = $race($pickUp($a), ['status' => $a, 'from' => 'ready', 'to' => 'picked_up', 'user' => $me]);
    same([false, [['collected', 1]]], [$r['ok'], stickerRowsOf($a)], 'one order on two screens');
    // Picked up against a full refund, both ways round
    $a = memberOrder($ana, $me, 'ready', [['Café Americano', 'hot', 1]]);
    $r = $race($pickUp($a), ['refund' => paymentOf($a), 'amount' => 11000, 'key' => aKey(), 'user' => $me]);
    same([true, [['collected', 1], ['taken_back', -1]]], [$r['ok'], stickerRowsOf($a)], 'picked up first');
    $a = memberOrder($ana, $me, 'ready', [['Café Americano', 'hot', 1]]);
    $r = $race(fn () => same(true, PaymentService::refund(paymentOf($a), 11000, 'quality', '', true, aKey(), $me)['ok']), ['status' => $a, 'from' => 'ready', 'to' => 'picked_up', 'user' => $me]);
    same([false, []], [$r['ok'], stickerRowsOf($a)], 'refunded first');
    booksMatch('pickup against a refund');
    // Cancelled on two screens: one card back
    [$card] = readyCards($ana);
    $place(aKey(), $card, $ana)();
    $o = (int) lastOrder()['id'];
    $r = $race(fn () => same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']), ['status' => $o, 'from' => 'new', 'to' => 'cancelled', 'user' => $me]);
    same([false, [$card], 'returned'], [$r['ok'], readyCards($ana), moneyOf($o)[2]]);
    booksMatch('cancelled');
    // Joining on two phones, and while the owner stops or changes the campaign
    $second = campaignOn($me);
    $join = ['join' => $ana, 'campaign' => $second];
    same([true, 1], [$race(fn () => same(true, LoyaltyService::join($ana, $second)['ok']), $join)['ok'], countOf("campaign_enrollments WHERE campaign_id = $second")], 'joined once');
    $third = campaignOn($me);
    $r = $race(fn () => same(true, Campaigns::stop($third, $me)['ok']), ['campaign' => $third] + $join);
    same([false, 0], [$r['ok'], countOf("campaign_enrollments WHERE campaign_id = $third")], 'switched off first');
    // Deleting the account against an order with a card, both ways round
    $n = countOf('orders');
    $r = $race(fn () => Customers::delete($ana, 'customer asked'), $there(aKey(), $card));
    same([null, OrderService::ACCOUNT_GONE, $n], [$r['order'], $r['error'], countOf('orders')], 'deleted first');
    $bea = pointsCustomer('bea@example.test', '0918 000 0000');
    LoyaltyService::join($bea, $id);
    addStickers($bea, $me, 4, $id);
    $cat = pointsCustomer('cat@example.test', '0919 000 0000');
    LoyaltyService::join($cat, $id);
    $a = memberOrder($cat, $me, 'ready', [['Café Americano', 'hot', 1]]);
    $r = $race(fn () => Customers::delete($cat, 'customer asked'), ['status' => $a, 'from' => 'ready', 'to' => 'picked_up', 'user' => $me]);
    same([true, []], [$r['ok'], stickerRowsOf($a)], 'deleted against a pickup: nothing is given');
    [$card] = readyCards($bea);
    $race($place(aKey(), $card, $bea), ['delete' => $bea]);
    same([null, [190, 165, 'used']], [lastOrder()['customer_id'], moneyOf((int) lastOrder()['id'])], 'ordered first: the order keeps its reward');
    booksMatch('deleted');
    Clock::fix(null);
});
