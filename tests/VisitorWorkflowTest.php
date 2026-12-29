<?php
declare(strict_types=1);

// DineFlow Phase 6: preparing items in the kitchen. Named to load last, after the files whose helpers it uses:
// staffSession(), staffPost(), makeOrder(), payFor(), pollBoard(), statusOf() (StaffBoardTest), posSession(), posAdd(),
// payForm(), countOf() (VisitorPosTest), onlineOrder() (VisitorSalesTest), workElsewhere(), lastOrder() (VisitorOrderTest),
// aKey(), asRole(), orderRow() (VisitorVoidTest), auditRows() (TeamAccessTest), get(), newVisitor() (AuthTest).

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Migrator;
use Tto\Ops\Kitchen;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Order\Orders;
use Tto\Order\Preparation;
use Tto\Order\Summary;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Settings;

/** A signed-in cashier on a registered POS and kitchen device. @return int the cashier's id */
function kitchenSession(): int
{
    $id = posSession();
    Devices::register('Bar', 'kds', $id);
    return $id;
}

/** An online order of a latte, an americano and a croissant. @return array{0:int, 1:list<int>} its id and item ids */
function threeItems(string $name = 'Zenaida Quizon'): array
{
    $o = makeOrder([['Matcha Latte', 'iced', ['Oat milk'], 2, 'less ice'], ['Café Americano', 'hot', [], 1, ''], ['Butter Croissant', null, [], 1, '']], $name, '2026-12-01 10:30', 'Please pack separately');
    return [(int) $o['id'], array_map('intval', array_column(Orders::items((int) $o['id']), 'id'))];
}

/** @return list<?string> */
function itemStatuses(int $orderId): array
{
    return array_column(Orders::items($orderId), 'prep_status');
}

function itemVersion(int $itemId): int
{
    return (int) Db::pdo()->query("SELECT prep_version FROM order_items WHERE id = $itemId")->fetchColumn();
}

function orderVersion(int $orderId): int
{
    return (int) Db::pdo()->query("SELECT prep_version FROM orders WHERE id = $orderId")->fetchColumn();
}

/** One tap in the kitchen, on a screen that is up to date. */
function tap(int $itemId, string $to, array $with = []): \Tto\Http\Response
{
    return staffPost("/kds/items/$itemId/status", $with + ['to_status' => $to, 'version' => (string) itemVersion($itemId), '_ajax' => '1']);
}

function tapAll(int $orderId, string $to, array $with = []): \Tto\Http\Response
{
    return staffPost("/kds/orders/$orderId/status", $with + ['to_status' => $to, 'version' => (string) orderVersion($orderId), '_ajax' => '1']);
}

function pollKitchen(string $since = '', string $show = 'open'): \Tto\Http\Response
{
    Session::forget('_last_kds_poll');
    Auth::reset();
    return App::handle(new Request('GET', '/kds/orders.json', [], ['show' => $show] + ($since !== '' ? ['since' => $since] : [])));
}

function messageOf(\Tto\Http\Response $r): string
{
    return (string) (json_decode($r->body, true)['message'] ?? '');
}

/** @return list<string> */
function historyOf(int $orderId): array
{
    return Db::pdo()->query("SELECT to_status FROM order_status_history WHERE order_id = $orderId ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
}

check('ORDER STATUS FOLLOWS ITS ITEMS: every mix of item statuses', function () {
    $all = ['queued', 'preparing', 'ready', 'cancelled'];
    foreach ($all as $a) {
        foreach ($all as $b) {
            foreach ($all as $c) {
                $active = array_diff([$a, $b, $c], ['cancelled']);
                $want = $active === [] ? null : (array_diff($active, ['queued']) === [] ? 'new' : (array_diff($active, ['ready']) === [] ? 'ready' : 'preparing'));
                same($want, Preparation::orderStatus([$a, $b, $c]), "$a, $b, $c");
            }
        }
    }
    same(['ready' => 1, 'total' => 2], Preparation::progress([['prep_status' => 'ready'], ['prep_status' => 'cancelled'], ['prep_status' => 'queued']]));
    same([null, '1 of 2 ready'], [Preparation::progressText([['prep_status' => 'queued']]), Preparation::progressText([['prep_status' => 'ready'], ['prep_status' => 'queued']])]);
});

check('KITCHEN FLOW: items one by one; the order, the orders screen, the POS and the customer follow', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    [$o, [$latte, $americano, $croissant]] = threeItems();
    $token = (string) lastOrder()['public_token'];
    same(['queued', 'queued', 'queued'], itemStatuses($o));
    same(409, tap($latte, 'ready')->status, 'an item is started first');
    foreach (['cancelled', 'picked_up', ''] as $bad) {
        same(409, tap($latte, $bad)->status, "not \"$bad\"");
    }
    same([[], 'new'], [Db::pdo()->query('SELECT * FROM order_item_events')->fetchAll(), statusOf($o)], 'refused: nothing saved');

    $r = tap($latte, 'preparing');
    same([200, 'TTO-0001 is being prepared.', 'preparing'], [$r->status, messageOf($r), statusOf($o)]);
    $d = json_decode($r->body, true);
    truthy(str_contains($d['html'], '0 of 3 ready') && $d['cursor'] === Kitchen::cursor(), 'the answer brings the new tickets');
    tap($americano, 'preparing');
    same('TTO-0001: 1 of 3 ready.', messageOf(tap($latte, 'ready')));
    tap($americano, 'ready');
    same(['preparing', ['ready', 'ready', 'queued']], [statusOf($o), itemStatuses($o)], 'not ready while one item is left');
    $staff = json_decode(pollBoard()->body, true)['html'];
    truthy(str_contains($staff, '2 of 3 ready') && str_contains($staff, 'Mark all ready (1 not finished)'), 'orders screen');
    truthy(str_contains(get('/pos/orders')->body, '2 of 3 ready'), 'POS');
    truthy(str_contains(get("/order/$token")->body, 'Step 2 of 3'), 'customer: being prepared');
    same(false, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok'], 'and not handed over');
    tap($croissant, 'preparing');
    same('TTO-0001 is ready for pickup.', messageOf(tap($croissant, 'ready')));
    truthy(str_contains(get("/order/$token")->body, 'Your order is ready for pickup'), 'customer: ready');

    // Undo, until it is picked up.
    same([200, 'preparing'], [tap($latte, 'preparing')->status, statusOf($o)], 'undone');
    truthy(str_contains(get("/order/$token")->body, 'Step 2 of 3'), 'customer: back to being prepared');
    same(1, count(auditRows('order.item_ready_undone')));
    tap($latte, 'ready');
    payFor($o, $me);
    same(true, OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    same([409, 'picked_up'], [tap($latte, 'preparing')->status, statusOf($o)], 'too late to undo');
    same(['new', 'preparing', 'ready', 'preparing', 'ready', 'picked_up'], historyOf($o), 'one history row per change of the order');
    same(5, count(auditRows('order.status_changed')));
    $ev = Db::pdo()->query("SELECT from_status, to_status, actor_type, actor_id, device_id IS NOT NULL AS device, source FROM order_item_events WHERE order_item_id = $latte ORDER BY id")->fetchAll();
    same(['queued>preparing', 'preparing>ready', 'ready>preparing', 'preparing>ready'], array_map(static fn ($e) => $e['from_status'] . '>' . $e['to_status'], $ev), 'every item change is kept');
    same(['team', $me, 1, 'kitchen'], [$ev[0]['actor_type'], (int) $ev[0]['actor_id'], (int) $ev[0]['device'], $ev[0]['source']], 'with who and where');
    truthy(str_contains(get('/kds')->body, 'No orders here.'), 'gone from the open orders');
    $done = json_decode(pollKitchen('', 'done')->body, true)['html'];
    truthy(!str_contains($done, 'data-kds-form'), 'finished orders are view only');
    Clock::fix(null);
});

check('OLD SCREENS are refused and told why; the same tap twice is harmless', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    kitchenSession();
    [$o, [$latte, $americano]] = threeItems();
    tap($latte, 'preparing');
    $r = tap($latte, 'preparing', ['version' => '0']);
    same([200, 'TTO-0001 is up to date.'], [$r->status, messageOf($r)], 'the same tap again');
    same([200, 1], [tap($americano, 'preparing', ['version' => '0'])->status, itemVersion($americano)], 'another item is not affected');
    tap($latte, 'ready');
    tap($latte, 'preparing'); // undone: the same status as before, but a newer version
    $r = tap($latte, 'ready', ['version' => '1']);
    same([409, 'Matcha Latte in TTO-0001 was already changed to "Preparing" on another screen.'], [$r->status, messageOf($r)]);
    same(409, tap($latte, 'ready', ['version' => ''])->status, 'no version');
    $was = orderVersion($o);
    tap($americano, 'ready');
    $r = tapAll($o, 'ready', ['version' => (string) $was]);
    same([409, 'TTO-0001 changed on another screen. Check its items, then try again.', 'preparing'], [$r->status, messageOf($r), statusOf($o)], 'an old "All ready"');
    $r = staffPost("/staff/orders/$o/status", ['from_status' => 'preparing', 'to_status' => 'ready', 'version' => (string) $was, '_ajax' => '1']);
    same([409, 'preparing'], [$r->status, statusOf($o)], 'and an old orders screen');
    preg_match('/name="version" value="(\d+)"/', get('/staff')->body, $m);
    same((string) orderVersion($o), $m[1] ?? null, 'the orders screen sends what it saw');
    same(200, staffPost("/staff/orders/$o/status", ['from_status' => 'preparing', 'to_status' => 'ready', 'version' => $m[1], '_ajax' => '1'])->status);
    same([['ready', 'ready', 'ready'], 'ready'], [itemStatuses($o), statusOf($o)], 'its button finishes every item');
    [$o2] = threeItems('Ben');
    same(409, tapAll($o2, 'ready')->status, 'an order is started first');
    same([200, 200, 200], [tapAll($o2, 'preparing')->status, tapAll($o2, 'ready')->status, tapAll($o2, 'ready')->status]);
    same([['new', 'preparing', 'ready'], 'ready'], [historyOf($o2), statusOf($o2)]);
    same(409, tapAll($o2, 'cancelled')->status);
    same(409, tapAll($o2, 'picked_up')->status, 'the kitchen never hands over');
    Clock::fix(null);
});

check('AT THE SAME MOMENT: one clear result, and never an unfinished item in a ready order', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    $by = new Actor('team', $me, 'kitchen');
    $pdo = Db::pdo();
    /** Runs $mine and, before it is saved, starts $other in a second process. */
    $race = static function (callable $mine, array $other) use ($pdo, $me): array {
        $pdo->beginTransaction();
        $a = $mine();
        $wait = workElsewhere($other + ['user' => $me]);
        $pdo->commit();
        return [$a, $wait()];
    };
    [$o, [$a, $b, $c]] = threeItems();
    // The same item on two screens.
    [$x, $y] = $race(static fn () => OrderService::changeItem($a, 0, 'preparing', $by), ['item' => $a, 'version' => 0, 'to' => 'preparing']);
    same([true, true, 1, 2], [$x['ok'], $y['ok'], itemVersion($a), count(historyOf($o))], 'started once');
    // The last two items finished together.
    OrderService::changeItem($b, 0, 'preparing', $by);
    OrderService::changeItem($c, 0, 'preparing', $by);
    OrderService::changeItem($a, 1, 'ready', $by);
    [$x, $y] = $race(static fn () => OrderService::changeItem($b, 1, 'ready', $by), ['item' => $c, 'version' => 1, 'to' => 'ready']);
    same([true, 'preparing', true, 'ready'], [$x['ok'], $x['status'], $y['ok'], $y['status']], 'the second one makes the order ready');
    same(['new', 'preparing', 'ready'], historyOf($o), 'once');
    // An undo against "picked up".
    payFor($o, $me);
    [$x, $y] = $race(static fn () => OrderService::changeItem($a, itemVersion($a), 'preparing', $by), ['status' => $o, 'from' => 'ready', 'to' => 'picked_up']);
    same([true, false, 'preparing'], [$x['ok'], $y['ok'], statusOf($o)], 'undone first: not handed over');
    OrderService::changeItem($a, itemVersion($a), 'ready', $by);
    [$x, $y] = $race(static fn () => OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen'), ['item' => $a, 'version' => itemVersion($a), 'to' => 'preparing']);
    same([true, false, 'picked_up', ['ready', 'ready', 'ready']], [$x['ok'], $y['ok'], statusOf($o), itemStatuses($o)], 'handed over first: no undo');
    // "All ready" against one item.
    [$o, [$a]] = threeItems('Ben');
    OrderService::changeAllItems($o, null, 'preparing', null, $by);
    [$x, $y] = $race(static fn () => OrderService::changeItem($a, 1, 'ready', $by), ['all' => $o, 'version' => orderVersion($o), 'to' => 'ready']);
    same([true, false, 'preparing'], [$x['ok'], $y['ok'], statusOf($o)], '"All ready" saw an older order');
    // A tap against a cancellation, and against a full refund.
    [$x, $y] = $race(static fn () => OrderService::changeStatus($o, 'preparing', 'cancelled', 'team', $me, 'orders_screen', 'An item ran out'), ['item' => $a, 'version' => 2, 'to' => 'preparing']);
    same([true, false, 'TTO-0002 was cancelled. Stop making it.'], [$x['ok'], $y['ok'], $y['message']]);
    same([['cancelled', 'cancelled', 'cancelled'], 'cancelled'], [itemStatuses($o), statusOf($o)]);
    [$o, [$a, $b, $c]] = threeItems('Cy');
    payFor($o, $me);
    OrderService::changeAllItems($o, null, 'preparing', null, $by);
    OrderService::changeItem($a, 1, 'ready', $by);
    OrderService::changeItem($b, 1, 'ready', $by);
    $p = (int) Payments::forOrder($o)['id'];
    [$x, $y] = $race(static fn () => OrderService::changeItem($c, 1, 'ready', $by), ['refund' => $p, 'amount' => (int) lastOrder()['total'] * 100, 'key' => aKey()]);
    same([true, true, ['cancelled', 'refunded']], [$x['ok'], $y['ok'], array_slice(orderRow($o), 0, 2)], 'ready first, then refunded and cancelled');
    same(['cancelled', 'cancelled', 'cancelled'], itemStatuses($o));
    Clock::fix(null);
});

check('CANCELLED, VOIDED AND REFUNDED while being made: the kitchen is told to stop, without money or names', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    $html = static fn (): string => json_decode(pollKitchen()->body, true)['html'];
    [$o] = threeItems();
    OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Zenaida called');
    $b = $html();
    truthy(str_contains($b, "TTO-0001 cancelled. Don't make it.") && str_contains($b, '2 × Matcha Latte') && !str_contains($b, 'Zenaida'), 'not started');
    same(['cancelled', 'cancelled', 'cancelled'], itemStatuses($o));
    same('orders_screen', Db::pdo()->query('SELECT DISTINCT source FROM order_item_events')->fetchColumn());
    $pay = static function (int $o) use ($me): int {
        payFor($o, $me);
        return (int) Payments::forOrder($o)['id'];
    };
    [$o] = threeItems();
    tapAll($o, 'preparing');
    $p = $pay($o);
    PaymentService::refund($p, 5000, 'quality', '', true, aKey(), $me);
    same(['preparing', ['preparing', 'preparing', 'preparing']], [statusOf($o), itemStatuses($o)], 'a partial refund changes nothing here');
    PaymentService::refund($p, (int) lastOrder()['total'] * 100 - 5000, 'other', 'typed words', true, aKey(), $me);
    $b = $html();
    truthy(str_contains($b, 'TTO-0002 cancelled. Stop making it.') && !preg_match('/refund|₱|typed words/i', $b), 'a full refund');
    [$o] = threeItems();
    tapAll($o, 'preparing');
    PaymentService::void($pay($o), 'wrong_method', '', false, $me);
    same('preparing', statusOf($o), 'a void that keeps the order');
    PaymentService::void($pay($o), 'wrong_order', '', true, $me);
    truthy(str_contains($html(), 'TTO-0003 cancelled. Stop making it.'), 'a void that cancels it');
    Db::pdo()->exec('UPDATE order_status_history SET changed_at = NOW() - INTERVAL 16 MINUTE');
    truthy(!str_contains($html(), 'TTO-000'), 'after 15 minutes the notes are gone');
    // Handed over, then voided and cancelled: nothing for the kitchen, and the items were made.
    [$o] = threeItems();
    $p = $pay($o);
    tapAll($o, 'preparing');
    tapAll($o, 'ready');
    OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $me, 'orders_screen');
    PaymentService::void($p, 'wrong_order', '', true, $me);
    same(['cancelled', ['ready', 'ready', 'ready']], [statusOf($o), itemStatuses($o)]);
    truthy(!str_contains($html(), 'TTO-0004'), 'not shown');
    // The customer cancels online.
    Settings::set('customer_can_cancel', '1', null);
    threeItems();
    same(true, OrderService::cancelByCustomer(Orders::findByToken((string) lastOrder()['public_token']))['ok']);
    same(['customer', null, 'website'], Db::pdo()->query('SELECT actor_type, actor_id, source FROM order_item_events ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_NUM));
    Clock::fix(null);
});

check('COUNTER ORDERS reach the kitchen; handed over at once, they never look unfinished', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    kitchenSession();
    $before = json_decode(pollKitchen()->body, true)['cursor'];
    posAdd('Butter Croissant');
    posAdd('Matcha Latte', 'hot');
    staffPost('/pos/pay', payForm(['name' => 'Beatriz', 'note' => 'blue cup']));
    $d = json_decode(pollKitchen($before)->body, true);
    truthy($d['changed'] && str_contains($d['html'], 'Counter') && str_contains($d['html'], 'blue cup'), 'in the next check');
    posAdd('Butter Croissant');
    staffPost('/pos/pay', payForm(['hand_over' => '1']));
    $o = (int) lastOrder()['id'];
    same(['picked_up', ['ready'], ['new', 'picked_up']], [statusOf($o), itemStatuses($o), historyOf($o)]);
    same(['ready', 'pos', 1], Db::pdo()->query("SELECT to_status, source, device_id IS NOT NULL FROM order_item_events WHERE order_id = $o")->fetch(PDO::FETCH_NUM));
    truthy(!str_contains(json_decode(pollKitchen()->body, true)['html'], 'TTO-0002'), 'no work to do');
    truthy(str_contains(json_decode(pollKitchen('', 'done')->body, true)['html'], 'TTO-0002'), 'listed as finished');
    Clock::fix(null);
});

check('KITCHEN SCREEN: polling, filters, and nothing about the customer or money, in any view', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    [$o, [$latte]] = threeItems();
    payFor($o, $me);
    [$o2] = threeItems('Quirino Uy');
    OrderService::changeStatus($o2, 'new', 'cancelled', 'team', $me, 'orders_screen', 'The customer asked to cancel') ;
    $first = json_decode(pollKitchen()->body, true);
    same(['changed' => false, 'cursor' => $first['cursor'], 'time' => '10:00 AM'], json_decode(pollKitchen($first['cursor'])->body, true), 'nothing new: a small answer');
    foreach (array_keys(Kitchen::VIEWS) as $show) {
        foreach ([App::handle(new Request('GET', '/kds', [], ['show' => $show]))->body, pollKitchen('', $show)->body] as $b) {
            truthy(!preg_match('/Zenaida|Quizon|Quirino|0917|₱|asked to cancel|GCash|Paid/', withoutCodes($b)), "$show shows nothing it shouldn't");
            truthy(!preg_match('/\s(style|on[a-z]+)=/', $b), "$show: nothing the CSP would block");
        }
    }
    $has = static fn (string $show): bool => str_contains(json_decode(pollKitchen('', $show)->body, true)['html'], 'data-order="' . $o . '"');
    same([true, true, false, false, false, true], array_map($has, ['open', 'new', 'preparing', 'ready', 'done', 'made-up']));
    tap($latte, 'preparing');
    same([false, true], array_map($has, ['new', 'preparing']));
    truthy(json_decode(pollKitchen($first['cursor'])->body, true)['changed'], 'a tap changes the marker');
    // Without JavaScript the same buttons are normal forms.
    $r = staffPost("/kds/items/$latte/status", ['to_status' => 'ready', 'version' => '1', 'show' => 'preparing']);
    same([303, '/kds?show=preparing'], [$r->status, $r->headers['Location']]);
    truthy(str_contains(get('/kds')->body, '1 of 3 ready.'), 'with a message');
    Session::put('_last_kds_poll', microtime(true));
    same(429, App::handle(new Request('GET', '/kds/orders.json'))->status, 'more than one check a second');
    Clock::fix(null);
});

check('CHANGE MARKER: two changes saved in the opposite order are both noticed, on every team screen', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    kitchenSession();
    [$o, [$a]] = threeItems();
    [$o2] = threeItems('Ben');
    $pdo = Db::pdo();
    // A second connection takes the lower history number, but saves after the first.
    $slow = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', \Tto\Config::get('DB_HOST', '127.0.0.1'), (int) \Tto\Config::get('DB_PORT', '3306'), \Tto\Config::get('DB_NAME')), (string) \Tto\Config::get('DB_USER'), (string) \Tto\Config::get('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $slow->beginTransaction();
    $slow->exec("INSERT INTO order_status_history (order_id, from_status, to_status) VALUES ($o2, 'new', 'preparing')");
    $slow->exec("UPDATE orders SET status = 'preparing', prep_version = prep_version + 1 WHERE id = $o2");
    tap($a, 'preparing');
    [$k, $s] = [Kitchen::cursor(), \Tto\Staff\Board::cursor()];
    $slow->commit();
    truthy($k !== Kitchen::cursor(), 'kitchen');
    truthy($s !== \Tto\Staff\Board::cursor(), 'orders screen and POS');
    Clock::fix(null);
});

check('WAITING TIMES: labels just before and after each limit, around midnight, and their settings', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $t = Preparation::times();
    same(['kitchen_waiting_minutes' => 10, 'kitchen_late_minutes' => 15, 'kitchen_due_soon_minutes' => 10], $t);
    $label = static fn (string $channel, string $now, string $status = 'new'): ?string => Preparation::wait(['status' => $status, 'channel' => $channel, 'created_at' => '2026-12-01 23:50:00', 'pickup_at' => '2026-12-02 00:15:00'], manila($now), $t)[1] ?? null;
    same([null, 'Waiting long', 'Waiting long', 'Late'], array_map(static fn ($n) => $label('pos', $n), ['2026-12-01 23:59:59', '2026-12-02 00:00:00', '2026-12-02 00:04:59', '2026-12-02 00:05:00']));
    same([null, 'Due soon', 'Due soon', 'Late'], array_map(static fn ($n) => $label('website', $n, 'preparing'), ['2026-12-02 00:04:59', '2026-12-02 00:05:00', '2026-12-02 00:15:00', '2026-12-02 00:15:01']));
    same(null, $label('pos', '2026-12-02 03:00:00', 'ready'), 'a ready order is not waiting for the kitchen');
    $me = kitchenSession();
    asRole($me, 'manager');
    $save = static fn (array $with) => staffPost('/admin/hours', hoursForm() + $with);
    foreach ([['kitchen_waiting_minutes' => '0'], ['kitchen_waiting_minutes' => '1.5'], ['kitchen_due_soon_minutes' => '121'], ['kitchen_waiting_minutes' => '15']] as $bad) {
        same(422, $save($bad)->status, (string) json_encode($bad));
    }
    same($t, Preparation::times());
    same(303, $save(['kitchen_waiting_minutes' => '5', 'kitchen_late_minutes' => '8', 'kitchen_due_soon_minutes' => '10'])->status);
    same([5, 8, 10], array_values(Preparation::times()));
    same('{"from":{"kitchen_waiting_minutes":10,"kitchen_late_minutes":15},"to":{"kitchen_waiting_minutes":5,"kitchen_late_minutes":8}}', auditRows('kitchen.times_changed')[0]['details']);
    same([303, 1], [$save([])->status, count(auditRows('kitchen.times_changed'))], 'unchanged: no record');
    truthy(str_contains(get('/admin/hours')->body, 'name="kitchen_late_minutes" inputmode="numeric" maxlength="3" value="8"'), 'shown');
    Clock::fix(null);
});

check('KITCHEN ACCESS: only with kds.use and a registered kitchen device', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    [$o, [$a]] = threeItems();
    asRole($me, 'kitchen');
    same(200, tap($a, 'preparing')->status, 'the kitchen role can');
    same(403, staffPost("/staff/orders/$o/status", ['from_status' => 'preparing', 'to_status' => 'ready'])->status, 'but not on the orders screen');
    Devices::revoke((int) Devices::current('kds')['id'], $me);
    same([403, 403, 403], [tap($a, 'ready')->status, tapAll($o, 'ready')->status, pollKitchen()->status], 'revoked');
    newVisitor();
    same([303, 303], [get('/kds')->status, get('/kds/orders.json')->status], 'signed out');
    same('preparing', statusOf($o));
    Clock::fix(null);
});

check('ITEM STATUS UPGRADE: open orders match, finished ones stay empty, undo and upgrade again', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    $pdo = Db::pdo();
    $ids = [];
    foreach (['new', 'preparing', 'ready', 'picked_up'] as $status) {
        [$o] = threeItems($status);
        payFor($o, $me);
        $ids[$status] = $o;
        foreach (array_slice(['new', 'preparing', 'ready', 'picked_up'], 0, array_search($status, ['new', 'preparing', 'ready', 'picked_up'], true) + 1) as $i => $to) {
            $i === 0 || OrderService::changeStatus($o, ['new', 'preparing', 'ready'][$i - 1], $to, 'team', $me, 'orders_screen');
        }
    }
    $sum = Summary::forDay(manila('2026-12-01'));
    $undo = static function () use ($pdo): void {
        foreach (array_reverse(array_filter(glob(dirname(TTO_PUBLIC) . '/scripts/undo/00*.sql'), static fn (string $f): bool => basename($f) >= '0022')) as $f) { // newest first
            foreach (Migrator::split((string) file_get_contents($f)) as $sql) {
                $pdo->exec($sql);
            }
        }
    };
    $undo();
    same([], $pdo->query("SHOW COLUMNS FROM order_items LIKE 'prep%'")->fetchAll(), 'removed');
    $pdo->exec("UPDATE orders SET status = 'ready' WHERE id = {$ids['new']}"); // the earlier code goes on
    (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    same([['ready', 'ready', 'ready'], ['preparing', 'preparing', 'preparing'], ['ready', 'ready', 'ready'], [null, null, null]], array_map('itemStatuses', array_values($ids)));
    same($sum, Summary::forDay(manila('2026-12-01')), 'the daily summary is the same');
    same(200, get('/kds')->status);
    same(200, App::handle(new Request('GET', '/kds', [], ['show' => 'done']))->status, 'finished orders without item statuses');
    Clock::fix(null);
});

check('ITEM TAKEN OFF, NOT PAID: the total goes down, the rest goes on, and every page says so', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    [$o, [$latte, $americano, $croissant]] = threeItems();
    $total = (int) lastOrder()['total'];
    $token = (string) lastOrder()['public_token'];
    $price = (int) Orders::items($o)[2]['line_total'];
    $off = static fn (int $item, array $with = []) => staffPost("/staff/orders/$o/remove-item", $with + ['item' => (string) $item, 'reason' => 'unavailable', 'version' => (string) orderVersion($o), '_ajax' => '1']);
    truthy(str_contains(get('/staff')->body, "/staff/orders/$o/remove-item"), 'offered on the orders screen');
    foreach (['no reason' => ['reason' => ''], 'a typed reason' => ['reason' => 'Zenaida called'], 'no item' => ['item' => '0'], 'an old screen' => ['version' => '9']] as $what => $with) {
        same(409, $off($croissant, $with)->status, $what);
    }
    same([$total, 0], [(int) lastOrder()['total'], count(auditRows('order.item_removed'))], 'refused: nothing saved');
    $before = Orders::statusUpdatedAt($o);
    Db::pdo()->exec("UPDATE order_status_history SET changed_at = NOW() - INTERVAL 1 MINUTE WHERE order_id = $o");
    $was = json_decode(pollKitchen()->body, true)['cursor'];
    $r = $off($croissant);
    same([200, 'Butter Croissant is taken off. The new total is ' . peso($total - $price) . '.'], [$r->status, messageOf($r)]);
    same([$total - $price, 'new', ['queued', 'queued', 'cancelled']], [(int) lastOrder()['total'], statusOf($o), itemStatuses($o)]);
    same(['unavailable', 'team', $me, 'orders_screen'], array_values(Db::pdo()->query("SELECT reason, actor_type, actor_id, source FROM order_item_events WHERE order_item_id = $croissant")->fetch()), 'reason and person are kept');
    $a = json_decode(auditRows('order.item_removed')[0]['details'], true);
    same([$total, $total - $price, '1 × Butter Croissant'], [$a['total_from'], $a['total_to'], $a['item']]);
    same(409, $off($croissant)->status, 'only once');
    $k = json_decode(pollKitchen($was)->body, true);
    truthy($k['changed'] && str_contains($k['html'], "Taken off. Don't make it."), 'kitchen');
    same(409, tap($croissant, 'preparing')->status, 'and it cannot be started');
    $c = get("/order/$token")->body;
    truthy(str_contains($c, 'Not available') && str_contains($c, peso($total - $price)) && !str_contains($c, peso($total)), 'customer page');
    truthy(Orders::statusUpdatedAt($o) >= $before, 'which refreshes by itself');
    truthy(str_contains(get('/staff')->body, '(taken off)') && str_contains(get("/pos/orders/$o")->body, 'Taken off'), 'orders screen and POS');
    // The rest is ready, so the order is.
    tapAll($o, 'preparing');
    tap($latte, 'ready');
    same([200, 'ready'], [$off($americano)->status, statusOf($o)], 'the last unfinished item taken off');
    same('This is the only item left. Cancel the order instead.', messageOf($off($latte)));
    // Paying: an old total is refused, then the slip, summary and check agree.
    $now = (int) lastOrder()['total'];
    $old = staffPost("/pos/orders/$o/pay", ['key' => aKey(), 'total' => (string) $total, 'method' => 'cash', 'cash_given' => '1000']);
    truthy($old->status === 422 && str_contains($old->body, 'changed to ' . peso($now)) && countOf('payments') === 0, 'the cashier saw the old total');
    same(303, staffPost("/pos/orders/$o/pay", ['key' => aKey(), 'total' => (string) $now, 'method' => 'cash', 'cash_given' => '1000', 'pick_up' => '1'])->status);
    truthy(!str_contains(get("/pos/orders/$o/receipt")->body, 'Croissant'), 'not on the slip');
    $s = Summary::forDay(manila('2026-12-01'));
    same([$now * 100, ['Matcha Latte']], [$s['sales'], array_column($s['top'], 'name')]);
    same([], \Tto\Payment\Reconciliation::forDay(manila('2026-12-01')));
    same(409, $off($latte)->status, 'not after pickup');
    Clock::fix(null);
});

check('ITEM TAKEN OFF, PAID: only with its refund, by a manager, in one step', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    posAdd('Matcha Latte', 'hot');
    posAdd('Butter Croissant', null, [], 2); // ₱190
    staffPost('/pos/pay', payForm());
    $o = (int) lastOrder()['id'];
    $total = (int) lastOrder()['total'];
    [$latte, $croissant] = array_map('intval', array_column(Orders::items($o), 'id'));
    $p = (int) Payments::forOrder($o)['id'];
    $r = staffPost("/staff/orders/$o/remove-item", ['item' => (string) $croissant, 'reason' => 'unavailable', 'version' => '0', '_ajax' => '1']);
    truthy($r->status === 409 && str_contains(messageOf($r), 'is paid'), 'not on the orders screen');
    $post = static fn (array $with = []) => staffPost("/admin/payments/$p/remove-item", $with + ['form' => 'remove', 'item' => (string) $croissant, 'reason' => 'unavailable', 'version' => (string) orderVersion($o), 'key' => aKey()]);
    same(403, $post()->status, 'a cashier cannot');
    asRole($me, 'manager');
    truthy(str_contains(get("/admin/payments/$p")->body, 'Take one item off'), 'offered');
    foreach (['no reason' => ['reason' => 'quality'], 'no item' => ['item' => '99'], 'an old page' => ['version' => '7'], 'no key' => ['key' => '']] as $what => $with) {
        same(422, $post($with)->status, $what);
    }
    same([0, ['queued', 'queued']], [countOf('refunds'), itemStatuses($o)], 'refused: nothing saved');
    $key = aKey();
    same([303, 303], [$post(['key' => $key])->status, $post(['key' => $key])->status], 'the same form twice');
    same([[$croissant, 19000, 'unavailable']], Db::pdo()->query('SELECT order_item_id, amount_centavos, reason FROM refunds')->fetchAll(PDO::FETCH_NUM), 'one refund, of its price');
    same([['new', 'partially_refunded', null], ['queued', 'cancelled'], $total], [orderRow($o), itemStatuses($o), (int) lastOrder()['total']], 'the order goes on');
    truthy(str_contains(get("/admin/payments/$p")->body, 'Butter Croissant, item not available'), 'in the payment history');
    truthy(str_contains(get("/pos/orders/$o/receipt")->body, 'Butter Croissant'), 'the slip still shows what was paid, and the refund');
    $c = get('/order/' . lastOrder()['public_token'])->body;
    truthy(str_contains($c, 'Not available, refunded') && str_contains($c, 'Part of this payment was given back.'), 'customer page');
    same(422, $post(['item' => (string) $latte])->status, 'the last item stays');
    tapAll($o, 'preparing');
    tap($latte, 'preparing');
    tap($latte, 'ready');
    same('ready', statusOf($o));
    $s = Summary::forDay(manila('2026-12-01'));
    same([$total * 100, 19000], [$s['sales'], $s['refunds']]);
    same([], \Tto\Payment\Reconciliation::forDay(manila('2026-12-01')));

    // Too much was refunded before: the item's price can't be given back, so nothing happens.
    [$o, [$a]] = threeItems();
    payFor($o, $me);
    $p = (int) Payments::forOrder($o)['id'];
    PaymentService::refund($p, (int) lastOrder()['total'] * 100 - 5000, 'quality', '', true, aKey(), $me);
    $r = PaymentService::refundItem($p, $a, orderVersion($o), 'unavailable', true, aKey(), $me);
    same([false, 'queued'], [$r['ok'], itemStatuses($o)[0]], $r['message']);
    [$o, [$a]] = threeItems();
    payFor($o, $me);
    same(false, PaymentService::refundItem((int) Payments::forOrder($o)['id'], $a, orderVersion($o), 'unavailable', false, aKey(), $me)['ok'], 'GCash is sent back first');
    Clock::fix(null);
});

check('ITEM TAKEN OFF at the same moment as a payment or a tap; undo keeps the records', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $me = kitchenSession();
    $pdo = Db::pdo();
    [$o, [$a, $b, $c]] = threeItems();
    $total = (int) lastOrder()['total'];
    $gcash = ['method' => 'gcash', 'cash_given' => null, 'reference' => null, 'confirmed' => true];
    $pdo->beginTransaction();
    same(true, OrderService::removeItem($o, $c, 0, 'unavailable', $me)['ok']);
    $wait = workElsewhere(['pay' => $o, 'payment' => $gcash, 'key' => aKey(), 'user' => $me, 'shown_total' => $total]);
    $pdo->commit();
    same([false, 0], [$wait()['ok'], countOf('payments')], 'taken off first: the old total is not taken');
    $pdo->beginTransaction();
    same(true, PaymentService::record($o, $gcash, aKey(), $me, null, 'pos')['ok']);
    $wait = workElsewhere(['remove' => $o, 'item_id' => $b, 'version' => orderVersion($o), 'user' => $me]);
    $pdo->commit();
    same([false, ['queued', 'queued', 'cancelled']], [$wait()['ok'], itemStatuses($o)], 'paid first: only with a refund');
    $pdo->beginTransaction();
    OrderService::changeItem($a, 0, 'preparing', new Actor('team', $me, 'kitchen'));
    $wait = workElsewhere(['remove' => $o, 'item_id' => $a, 'version' => 1, 'user' => $me]);
    $pdo->commit();
    same([false, 'preparing'], [$wait()['ok'], itemStatuses($o)[0]], 'started meanwhile');
    $was = $pdo->query('SELECT * FROM order_item_events')->fetchAll();
    foreach (['0023_add_item_removal', '0022_add_item_preparation'] as $f) {
        foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$f.sql")) as $sql) {
            $pdo->exec($sql);
        }
    }
    (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    same($was, $pdo->query('SELECT * FROM order_item_events')->fetchAll(), 'who took it off, and why, survives undo and upgrade');
    same('cancelled', itemStatuses($o)[2]);
    Clock::fix(null);
});
