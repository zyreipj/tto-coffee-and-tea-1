<?php
declare(strict_types=1);

// Runs after OrderTest (files run in name order), so it can use that file's helpers
// (pid, checkoutForm, orderCount) without affecting its order numbers.

use Tto\App;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Cafe\Hours;
use Tto\Cafe\Ordering;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;
use Tto\Order\Cart;
use Tto\Order\Pickup;
use Tto\Settings;

function manila(string $at): DateTimeImmutable
{
    return new DateTimeImmutable($at, new DateTimeZone('Asia/Manila'));
}

/** A customer post from its own address, so OrderTest's rate-limit orders don't count. */
function shopperPost(string $path, array $post): \Tto\Http\Response
{
    $post[Csrf::FIELD] = Csrf::token();
    return App::handle(new Request('POST', $path, $post, [], '198.51.100.41'));
}

function shopper(DateTimeImmutable $at): void
{
    Session::reset();
    \Tto\Auth\Auth::reset();
    Clock::fix($at);
}

/** The editor form with the sample hours, plus changes. */
function hoursForm(array $changes = []): array
{
    $f = [];
    foreach (Hours::DAYS as $d => $_) {
        $f['opens'][$d] = '07:00';
        $f['closes'][$d] = '21:00';
        $f['open'][$d] = '1';
    }
    return array_replace_recursive($f, $changes);
}

/** Sign in from this file's own address: AuthTest's failed sign-ins fill the default address's limit. */
function teamSignIn(string $email, string $password): void
{
    newVisitor();
    get('/team/login');
    post('/team/login', ['email' => $email, 'password' => $password], true, '203.0.113.60');
}

/** Monday 10:00 AM to 2:00 PM, Sunday closed, other days the sample hours. */
function shortMondayClosedSunday(): void
{
    $v = Hours::validate(hoursForm(['opens' => [1 => '10:00'], 'closes' => [1 => '14:00'], 'open' => [7 => '0']]));
    Hours::save($v['rows'], 0);
}

check('OWNER can set opening hours for each day; staff and visitors cannot', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'hours-owner@tto.test', 'owner-password-123', 'owner');
    Users::create('Jun', 'hours-staff@tto.test', 'staff-password-123', 'staff');
    teamSignIn('hours-owner@tto.test', 'owner-password-123');
    $page = get('/admin/hours');
    same(200, $page->status);
    same(7, substr_count($page->body, 'type="time" step="900" name="opens['), 'a row for each day');
    truthy(str_contains($page->body, 'value="07:00"') && str_contains($page->body, 'value="21:00"'), 'starts with the sample hours');
    truthy(str_contains($page->body, '>Opening hours</a>'), 'owner has the Opening hours tab');

    $bad = post('/admin/hours', hoursForm(['closes' => [2 => '06:00']]));
    same(422, $bad->status, 'closing before opening is refused');
    truthy(str_contains($bad->body, 'Tuesday closes before it opens'), 'says which day to fix');
    same('21:00', Hours::week()[2]['closes_at'], 'nothing saved');

    // Monday 10 AM to 2 PM, Sunday closed, the rest unchanged.
    $r = post('/admin/hours', hoursForm(['opens' => [1 => '10:00'], 'closes' => [1 => '14:00'], 'open' => [7 => '0']]));
    same(303, $r->status, 'saved');
    $w = Hours::week();
    same(['10:00', '14:00', true], [$w[1]['opens_at'], $w[1]['closes_at'], $w[1]['is_open']], 'Monday');
    same(false, $w[7]['is_open'], 'Sunday closed');
    same(['07:00', '21:00'], [$w[3]['opens_at'], $w[3]['closes_at']], 'Wednesday unchanged');
    $updatedBy = (int) Db::pdo()->query('SELECT updated_by FROM opening_hours WHERE weekday = 1')->fetchColumn();
    truthy($updatedBy > 0, 'records who changed the hours');

    teamSignIn('hours-staff@tto.test', 'staff-password-123');
    $s1 = get('/admin/hours')->status;
    $s2 = post('/admin/hours', hoursForm())->status;
    truthy(!str_contains(get('/staff')->body, '>Opening hours</a>'), 'no Opening hours tab for staff');
    newVisitor();
    $s3 = post('/admin/hours', hoursForm())->status;
    same([403, 403, 303], [$s1, $s2, $s3], 'staff refused, visitor sent to sign in');
    same('10:00', Hours::week()[1]['opens_at'], 'staff and visitor changed nothing');
    echo "          owner saved Mon 10:00-14:00 and Sunday closed -> 303; Tue closing 06:00 -> 422; staff GET/POST /admin/hours -> $s1/$s2; visitor POST -> $s3\n";
});

check('ORDERS ARE REFUSED OUTSIDE OPENING HOURS, checked on the server', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    // Each check starts with a fresh database (sample hours). 30 Nov 2026 is a Monday.
    shortMondayClosedSunday();
    $before = orderCount();
    shopper(manila('2026-11-30 09:30'));
    $menu = App::handle(new Request('GET', '/menu'))->body;
    truthy(str_contains($menu, 'Online ordering is closed right now. We open again at 10:00 AM.'), 'menu says when ordering opens');
    truthy(str_contains($menu, 'Our menu') && str_contains($menu, 'Caramel Macchiato'), 'menu still visible');
    truthy(!str_contains($menu, 'data-ajax-add') && str_contains($menu, 'disabled aria-label="Add Butter Croissant: online ordering is closed"'), 'Add buttons turned off');
    truthy(str_contains($menu, 'Closed, opens 10:00 AM'), 'header chip uses the owner\'s hours');
    $add = shopperPost('/cart/add', ['product_id' => (string) pid('Butter Croissant'), '_ajax' => '1']);
    same(422, $add->status, 'adding while closed is refused on the server');
    Cart::add(pid('Butter Croissant'), null, [], 1, ''); // as if added before closing
    $order = App::handle(new Request('GET', '/order'))->body;
    truthy(!str_contains($order, 'data-checkout'), 'no checkout form');
    $r1 = shopperPost('/order', checkoutForm(['pickup' => '2026-11-30 10:00']));
    same(422, $r1->status, 'a forged order before opening is refused');

    Clock::fix(manila('2026-11-30 13:40')); // after the last online order (1:30 PM)
    $r2 = shopperPost('/order', checkoutForm(['pickup' => '2026-11-30 14:00']));
    same(422, $r2->status, 'refused in the last 30 minutes');
    truthy(str_contains($r2->body, 'Online orders stop 30 minutes before closing. You can still order at the counter until 2:00 PM.'), 'explains the last half hour');

    Clock::fix(manila('2026-12-06 12:00')); // Sunday, closed all day
    $r3 = shopperPost('/order', checkoutForm(['pickup' => '2026-12-06 12:30']));
    same(422, $r3->status, 'refused on a closed day');
    truthy(str_contains($r3->body, 'We open again tomorrow at 10:00 AM.'), 'next opening is Monday');
    $sat = Ordering::state(manila('2026-12-05 22:00'));
    same(['Closed, opens Mon 10:00 AM', true], [$sat['chip'], str_contains($sat['message'], 'We open again on Monday at 10:00 AM.')], 'Saturday night skips the closed Sunday');
    same($before, orderCount(), 'no order was created');

    Clock::fix(manila('2026-11-30 10:05'));
    $slots = Pickup::slots(Clock::now());
    same(['2026-11-30 10:30', '2026-11-30 14:00'], [$slots[0]['value'], end($slots)['value']], 'pickup times only within the hours');
    $ok = shopperPost('/order', checkoutForm(['pickup' => '2026-11-30 10:30']));
    same(303, $ok->status, 'inside the hours the order goes through');
    same($before + 1, orderCount());
    Clock::fix(null);
    echo "          Mon 9:30 AM (opens 10) add -> {$add->status}, POST /order -> {$r1->status}; 1:40 PM (closes 2) -> {$r2->status}; Sunday (closed) -> {$r3->status}; Mon 10:05 AM -> {$ok->status}, pickup 10:30 AM to 2:00 PM\n";
});

check('STAFF can pause and resume ordering with one switch; checkout is refused while paused', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Jun', 'hours-staff@tto.test', 'staff-password-123', 'staff');
    Clock::fix(manila('2026-12-01 10:00')); // Tuesday, open (sample hours)
    teamSignIn('hours-staff@tto.test', 'staff-password-123');
    $screen = get('/staff')->body;
    truthy(str_contains($screen, 'role="switch" aria-checked="true"') && str_contains($screen, 'Taking online orders'), 'switch shows ordering on');
    $p = post('/staff/ordering', ['paused' => '1']);
    same(303, $p->status, 'one press pauses');
    same('1', Settings::get('ordering_paused'), 'saved');
    $by = (int) Db::pdo()->query("SELECT updated_by FROM settings WHERE name = 'ordering_paused'")->fetchColumn();
    truthy($by > 0, 'records who paused');
    truthy(str_contains(get('/staff')->body, 'aria-checked="false"'), 'switch shows paused');

    $before = orderCount();
    shopper(manila('2026-12-01 10:00'));
    $menu = App::handle(new Request('GET', '/menu'))->body;
    truthy(str_contains($menu, e(Ordering::PAUSED_MESSAGE)) && str_contains($menu, 'Ordering paused'), 'menu shows the paused message and chip');
    truthy(!str_contains($menu, 'data-ajax-add') && str_contains($menu, 'Caramel Macchiato'), 'menu visible, Add off');
    $add = shopperPost('/cart/add', ['product_id' => (string) pid('Butter Croissant'), '_ajax' => '1']);
    same(422, $add->status, 'adding while paused is refused');
    Cart::add(pid('Butter Croissant'), null, [], 1, ''); // added just before the pause
    $page = App::handle(new Request('GET', '/order'))->body;
    truthy(str_contains($page, 'notice paused') && !str_contains($page, 'data-checkout'), 'order page: paused notice, no checkout');
    $r = shopperPost('/order', checkoutForm(['pickup' => '2026-12-01 10:30']));
    same(422, $r->status, 'checkout refused on the server while paused');
    same($before, orderCount(), 'no order');

    newVisitor();
    $v = post('/staff/ordering', ['paused' => '0']);
    same(['1', 303], [Settings::get('ordering_paused'), $v->status], 'a visitor cannot resume ordering');

    teamSignIn('hours-staff@tto.test', 'staff-password-123');
    post('/staff/ordering', ['paused' => '0']);
    same('0', Settings::get('ordering_paused'), 'one press resumes');
    shopper(manila('2026-12-01 10:00'));
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    $ok = shopperPost('/order', checkoutForm(['pickup' => '2026-12-01 10:30']));
    same(303, $ok->status, 'orders go through again');
    Clock::fix(null);
    echo "          staff POST /staff/ordering paused=1 -> {$p->status}; add -> {$add->status}; POST /order -> {$r->status} (no order); visitor resume -> {$v->status} (still paused); staff resumes; POST /order -> {$ok->status}\n";
});

check('TIMES USE THE MANILA TIME ZONE, whatever time zone the clock is given in', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $utc = new DateTimeZone('UTC');
    $a = Ordering::state(new DateTimeImmutable('2026-12-01 00:30', $utc)); // 8:30 AM Manila
    $b = Ordering::state(new DateTimeImmutable('2026-11-30 22:59', $utc)); // 6:59 AM Manila
    $c = Ordering::state(new DateTimeImmutable('2026-12-01 12:31', $utc)); // 8:31 PM Manila
    same([true, false, false], [$a['accepting'], $b['accepting'], $c['accepting']], '8:30 AM open, 6:59 AM closed, 8:31 PM past last order');
    same('Closed, opens 7:00 AM', $b['chip']);
    $slots = Pickup::slots(new DateTimeImmutable('2026-12-01 00:30', $utc));
    same(['2026-12-01 08:45', 'Today, 8:45 AM (earliest)'], [$slots[0]['value'], $slots[0]['label']], 'pickup times in Manila time');
    same('+08:00', (string) Db::pdo()->query('SELECT @@session.time_zone')->fetchColumn(), 'database session in Manila time');
    echo "          00:30 UTC = 8:30 AM Manila: open, first pickup 8:45 AM; 22:59 UTC = 6:59 AM Manila: closed; 12:31 UTC = 8:31 PM Manila: online orders stopped\n";
    Clock::fix(null);
});
