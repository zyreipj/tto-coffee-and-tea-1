<?php
declare(strict_types=1);

// Runs after OrderTest and PauseAndHoursTest (name order), so it uses their helpers:
// pid(), extraId(), manila(), teamSignIn(). Each check starts with a fresh test database.

use Tto\App;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;
use Tto\Order\Cart;
use Tto\Order\OrderService;
use Tto\Settings;

/**
 * Creates an order the way checkout does (priced from the menu, stored by OrderService::place) without
 * leaving the signed-in staff session. @param list<array{0:string,1:?string,2:list<string>,3:int,4:string}> $lines
 */
function makeOrder(array $lines, string $name, string $pickup, string $note = ''): array
{
    Cart::clear();
    foreach ($lines as [$product, $temp, $extras, $qty, $itemNote]) {
        $err = Cart::add(pid($product), $temp, array_map('extraId', $extras), $qty, $itemNote);
        if ($err !== null) {
            throw new RuntimeException($err);
        }
    }
    $r = OrderService::place(Cart::lines(), ['name' => $name, 'phone' => '0917 123 4567', 'note' => $note, 'pickup' => $pickup], bin2hex(random_bytes(16)));
    Cart::clear();
    if ($r['order'] === null) {
        throw new RuntimeException((string) $r['error']);
    }
    return $r['order'];
}

/** Records a GCash payment, so the order can be picked up. */
function payFor(int $orderId, int $userId): void
{
    $r = \Tto\Payment\PaymentService::record($orderId, ['method' => 'gcash', 'cash_given' => null, 'reference' => null, 'confirmed' => true], bin2hex(random_bytes(16)), $userId, null, 'pos');
    if (!$r['ok']) {
        throw new RuntimeException($r['message']);
    }
}

function staffSession(): int
{
    Users::create('Jun', 'board-staff@tto.test', 'staff-password-123', 'staff');
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    Clock::fix(manila('2026-12-01 10:00'));
    return (int) Db::pdo()->query("SELECT id FROM users WHERE email = 'board-staff@tto.test'")->fetchColumn();
}

function staffPost(string $path, array $post): \Tto\Http\Response
{
    $post[Csrf::FIELD] = Csrf::token();
    \Tto\Auth\Auth::reset();
    return App::handle(new Request('POST', $path, $post, [], '203.0.113.60'));
}

function pollBoard(string $since = ''): \Tto\Http\Response
{
    Session::forget('_last_poll'); // tests poll back to back; the one-a-second limit has its own check
    \Tto\Auth\Auth::reset();
    return App::handle(new Request('GET', '/staff/orders.json', [], $since !== '' ? ['since' => $since] : []));
}

function statusOf(int $id): string
{
    $s = Db::pdo()->prepare('SELECT status FROM orders WHERE id = ?');
    $s->execute([$id]);
    return (string) $s->fetchColumn();
}

check('each order on the board shows items, options, extras, note, pickup time, name and phone', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    makeOrder([['Caramel Macchiato', 'iced', ['Oat milk'], 2, 'Less ice'], ['Butter Croissant', null, [], 1, '']], 'Mika Santos', '2026-12-01 10:30', "I'll be in a blue car.");
    $page = App::handle(new Request('GET', '/staff'));
    same(200, $page->status);
    $b = $page->body;
    foreach (['TTO-0001', '2 × Caramel Macchiato', 'Iced, oat milk. Note: “Less ice”', '1 × Butter Croissant', '10:30 AM', 'Mika Santos', 'href="tel:09171234567"', '0917 123 4567', e("I'll be in a blue car."), '₱485 to pay at pickup', 'Start preparing'] as $t) {
        truthy(str_contains($b, $t), "board shows: $t");
    }
    truthy(str_contains($b, 'js/staff.js'), 'the polling script is on the page');
    same(1, substr_count($b, '<html'), 'the board is part of the team page, not a second page inside it');
    truthy(!str_contains($b, 'site-header'), 'no customer header on the staff screen');
    truthy(!preg_match('/\sstyle\s*=/i', $b), 'no inline styles (CSP)');
    same(substr_count($b, '<form'), substr_count($b, 'name="_csrf"'), 'every form has CSRF');
    newVisitor();
    same([303, 303], [get('/staff')->status, get('/staff/orders.json')->status], 'visitors are sent to sign in');
    Clock::fix(null);
});

check('NEW ORDERS APPEAR ON THEIR OWN: the board polls every 5 seconds and gets only what changed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    $first = json_decode(pollBoard()->body, true);
    same(true, $first['changed'], 'first poll sends the board');
    $quiet = json_decode(pollBoard($first['cursor'])->body, true);
    same(['changed' => false, 'cursor' => $first['cursor']], $quiet, 'nothing new: a tiny reply without the board');

    $o = makeOrder([['Café Americano', 'iced', ['Extra shot'], 2, '']], 'Jun', '2026-12-01 10:15');
    $t0 = microtime(true);
    $next = json_decode(pollBoard($first['cursor'])->body, true);
    $ms = (int) round((microtime(true) - $t0) * 1000);
    same(true, $next['changed'], 'a new order changes the board');
    same([['id' => (int) $o['id'], 'status' => 'new', 'number' => 'TTO-0001', 'name' => 'Jun', 'pickup' => '10:15 AM', 'counter' => false]], $next['orders'], 'the reply lists it');
    truthy(str_contains($next['html'], 'TTO-0001') && str_contains($next['html'], 'Iced, extra shot'), 'with the card to show');
    truthy(!str_contains($next['html'], '<html') && !str_contains($next['html'], 'site-header'), 'just the board, no page layout');

    \Tto\Auth\Auth::reset();
    App::handle(new Request('GET', '/staff/orders.json'));
    $tooSoon = App::handle(new Request('GET', '/staff/orders.json'));
    same(429, $tooSoon->status, 'more than one poll a second is refused (P7)');
    same('1', $tooSoon->headers['Retry-After'] ?? '', 'says when to try again');

    $js = (string) file_get_contents(TTO_PUBLIC . '/assets/js/staff.js');
    truthy(str_contains($js, 'var POLL_MS = 5000;') && str_contains($js, 'document.hidden'), 'script polls every 5 s and stops while the tab is hidden');
    truthy(str_contains($js, "'just-in'") && str_contains($js, 'Just in') && str_contains($js, 'beep()'), 'visible "Just in" cue and the optional sound');
    echo "          poll with no change -> changed:false; new order TTO-0001 -> in the next poll ({$ms} ms on the server); worst case about 5 s after it's placed; 2 polls in 1 s -> 429\n";
    Clock::fix(null);
});

check('STATUS FLOW: new, preparing, ready, picked up, or cancelled with a reason; every change recorded with time and staff member', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $staffId = staffSession();
    $o = makeOrder([['Matcha Latte', 'iced', [], 1, '']], 'Leo', '2026-12-01 10:30');
    $id = (int) $o['id'];
    $path = "/staff/orders/$id/status";

    $skip = staffPost($path, ['from_status' => 'new', 'to_status' => 'ready', '_ajax' => '1']);
    same([409, 'new'], [$skip->status, statusOf($id)], 'skipping a step is refused');
    $steps = [];
    foreach ([['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']] as [$from, $to]) {
        if ($to === 'picked_up') {
            payFor($id, $staffId);
        }
        $r = staffPost($path, ['from_status' => $from, 'to_status' => $to, '_ajax' => '1']);
        same(200, $r->status, "$from -> $to");
        same($to, statusOf($id));
        $steps[] = json_decode($r->body, true)['message'];
    }
    same(['TTO-0001 is being prepared.', 'TTO-0001 is ready for pickup.', 'TTO-0001 is picked up.'], $steps);
    $back = staffPost($path, ['from_status' => 'picked_up', 'to_status' => 'new', '_ajax' => '1']);
    same([409, 'picked_up'], [$back->status, statusOf($id)], 'no going back after pickup');

    $h = Db::pdo()->prepare('SELECT from_status, to_status, changed_by, changed_at FROM order_status_history WHERE order_id = ? ORDER BY id');
    $h->execute([$id]);
    $rows = $h->fetchAll();
    same([[null, 'new'], ['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']], array_map(static fn ($r) => [$r['from_status'], $r['to_status']], $rows), 'history of every change');
    same([$staffId, $staffId, $staffId], array_map(static fn ($r) => (int) $r['changed_by'], array_slice($rows, 1)), 'each change records the staff member');
    truthy(array_reduce($rows, static fn ($ok, $r) => $ok && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $r['changed_at']), true), 'and the time');

    // A second screen still showing "new" can't move it again.
    $o2 = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana', '2026-12-01 10:45');
    $p2 = '/staff/orders/' . (int) $o2['id'] . '/status';
    staffPost($p2, ['from_status' => 'new', 'to_status' => 'preparing', '_ajax' => '1']);
    $stale = staffPost($p2, ['from_status' => 'new', 'to_status' => 'preparing', '_ajax' => '1']);
    same(409, $stale->status, 'a stale screen is refused');
    truthy(str_contains($stale->body, 'already changed to \"Being prepared\" on another screen'), 'and told why');

    $noReason = staffPost($p2, ['from_status' => 'preparing', 'to_status' => 'cancelled', '_ajax' => '1']);
    same([409, 'preparing'], [$noReason->status, statusOf((int) $o2['id'])], 'cancelling needs a reason');
    $emptyOther = staffPost($p2, ['from_status' => 'preparing', 'to_status' => 'cancelled', 'reason' => 'other', 'reason_other' => ' ', '_ajax' => '1']);
    same(409, $emptyOther->status, '"Other" needs the reason written');
    $c = staffPost($p2, ['from_status' => 'preparing', 'to_status' => 'cancelled', 'reason' => 'unavailable']);
    same(303, $c->status, 'cancel (without JavaScript: back to the board)');
    $row = Db::pdo()->query('SELECT status, cancelled_reason FROM orders WHERE id = ' . (int) $o2['id'])->fetch();
    same(['cancelled', 'An item ran out'], [$row['status'], $row['cancelled_reason']], 'cancelled with the reason');
    $hr = Db::pdo()->query('SELECT reason, changed_by FROM order_status_history WHERE order_id = ' . (int) $o2['id'] . ' ORDER BY id DESC LIMIT 1')->fetch();
    same(['An item ran out', $staffId], [$hr['reason'], (int) $hr['changed_by']], 'reason and staff member in the history');

    $board = App::handle(new Request('GET', '/staff'))->body;
    truthy(!str_contains($board, 'data-order="' . $id . '"') && !str_contains($board, 'data-order="' . (int) $o2['id'] . '"'), 'picked-up and cancelled orders leave the board');
    truthy(str_contains($board, 'TTO-0002 is cancelled.'), 'the no-JavaScript flash confirms it');

    $o3 = makeOrder([['Butter Croissant', null, [], 1, '']], 'Bea', '2026-12-01 11:00');
    newVisitor();
    get('/team/login');
    $v = post('/staff/orders/' . (int) $o3['id'] . '/status', ['from_status' => 'new', 'to_status' => 'preparing']);
    same([303, 'new'], [$v->status, statusOf((int) $o3['id'])], 'visitors cannot change orders');
    echo "          new->ready (skip) -> 409; new->preparing->ready->picked_up -> 200 each; picked_up->new -> 409; stale second screen -> 409; cancel without reason -> 409; cancel 'An item ran out' -> 303; history: 4 rows for TTO-0001, each change by staff #$staffId with time\n";
    Clock::fix(null);
});

check('staff can mark items sold out and pause ordering from the order screen', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    $id = pid('Blueberry Cheesecake');
    $r = staffPost("/staff/products/$id/sold-out", ['sold_out' => '1', '_ajax' => '1']);
    same([200, 'Blueberry Cheesecake is marked sold out for today.'], [$r->status, json_decode($r->body, true)['message']]);
    same(1, (int) Db::pdo()->query("SELECT is_sold_out FROM products WHERE id = $id")->fetchColumn(), 'saved');
    $b = App::handle(new Request('GET', '/staff'))->body;
    truthy(str_contains($b, 'Sold out items (1)') && str_contains($b, 'aria-label="Blueberry Cheesecake available"'), 'the board lists it as sold out');
    truthy(str_contains(App::handle(new Request('GET', '/menu'))->body, 'Sold out today'), 'customers see it sold out');
    staffPost("/staff/products/$id/sold-out", ['sold_out' => '0']);
    same(0, (int) Db::pdo()->query("SELECT is_sold_out FROM products WHERE id = $id")->fetchColumn(), 'and back');

    Db::pdo()->exec("UPDATE products SET is_active = 0 WHERE id = $id");
    same(404, staffPost("/staff/products/$id/sold-out", ['sold_out' => '1', '_ajax' => '1'])->status, 'hidden items are not offered');

    $p = staffPost('/staff/ordering', ['paused' => '1', '_ajax' => '1']);
    same([200, '1'], [$p->status, Settings::get('ordering_paused')], 'pause from the board');
    truthy(str_contains(App::handle(new Request('GET', '/staff'))->body, 'role="switch" aria-checked="false"'), 'switch shows paused');
    staffPost('/staff/ordering', ['paused' => '0', '_ajax' => '1']);
    same('0', Settings::get('ordering_paused'), 'resume');
    Clock::fix(null);
});
