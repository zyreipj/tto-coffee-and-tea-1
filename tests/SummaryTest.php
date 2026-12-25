<?php
declare(strict_types=1);

// Daily summary and the P4 removal of customer details. Runs after StaffBoardTest (name order) and
// uses its makeOrder()/staffSession(), and manila()/teamSignIn() from PauseAndHoursTest.

use Tto\App;
use Tto\Auth\Users;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Order\Summary;

/** Places an order and backdates it to $at (Manila), then moves it through to $status. */
function sampleOrder(array $lines, string $name, string $at, string $status, int $staffId, string $reason = ''): array
{
    $o = makeOrder($lines, $name, substr($at, 0, 16));
    $id = (int) $o['id'];
    Db::pdo()->prepare('UPDATE orders SET created_at = ? WHERE id = ?')->execute([$at, $id]);
    Db::pdo()->prepare('UPDATE order_status_history SET changed_at = ? WHERE order_id = ?')->execute([$at, $id]);
    $path = ['preparing' => ['new'], 'ready' => ['new', 'preparing'], 'picked_up' => ['new', 'preparing', 'ready'], 'cancelled' => ['new']][$status] ?? [];
    $steps = ['new' => 'preparing', 'preparing' => 'ready', 'ready' => 'picked_up'];
    if ($status === 'picked_up') {
        payFor($id, $staffId);
        Db::pdo()->prepare('UPDATE payments SET paid_at = ? WHERE order_id = ?')->execute([$at, $id]);
    }
    foreach ($path as $from) {
        $to = $status === 'cancelled' ? 'cancelled' : $steps[$from];
        $r = OrderService::changeStatus($id, $from, $to, 'team', $staffId, 'orders_screen', $reason);
        if (!$r['ok']) {
            throw new RuntimeException($r['message']);
        }
    }
    return $o;
}

function ownerSession(): void
{
    Users::create('Mika Santos', 'summary-owner@tto.test', 'owner-password-123', 'owner');
    teamSignIn('summary-owner@tto.test', 'owner-password-123');
}

check('TOTALS MATCH THE STORED ORDERS: order count, sales, average, cancelled and top items for a sample day', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $staff = staffSession();
    sampleOrder([['Caramel Macchiato', 'iced', ['Oat milk'], 2, ''], ['Classic Cinnamon Roll', null, [], 1, '']], 'Ana', '2026-12-01 08:10:00', 'picked_up', $staff); // ₱390 + ₱120 = ₱510
    sampleOrder([['Classic Spanish Latte', 'hot', [], 1, ''], ['Butter Croissant', null, [], 2, '']], 'Ben', '2026-12-01 09:25:00', 'picked_up', $staff);     // ₱145 + ₱190 = ₱335
    sampleOrder([['Butter Croissant', null, [], 1, '']], 'Cai', '2026-12-01 13:40:00', 'picked_up', $staff);                                                 // ₱95
    sampleOrder([['Matcha Latte', 'iced', [], 1, '']], 'Dee', '2026-12-01 15:05:00', 'cancelled', $staff, 'The customer asked to cancel');                   // ₱165, not a sale
    sampleOrder([['Café Americano', 'iced', [], 1, '']], 'Eli', '2026-12-01 20:20:00', 'preparing', $staff);                                                 // ₱110, still open
    sampleOrder([['Butter Croissant', null, [], 5, '']], 'Fay', '2026-11-30 18:00:00', 'picked_up', $staff);                                                 // another day

    $s = Summary::forDay(manila('2026-12-01'));
    same(['sales' => 94000, 'average' => 31300, 'placed' => 4, 'picked_up' => 3, 'cancelled' => 1, 'open' => 1],
        array_intersect_key($s, array_flip(['placed', 'picked_up', 'sales', 'average', 'cancelled', 'open'])), 'figures');
    same([['name' => 'Butter Croissant', 'qty' => 3, 'amount' => 285], ['name' => 'Caramel Macchiato', 'qty' => 2, 'amount' => 390], ['name' => 'Classic Spanish Latte', 'qty' => 1, 'amount' => 145], ['name' => 'Classic Cinnamon Roll', 'qty' => 1, 'amount' => 120]],
        $s['top'], 'top items from paid orders only (no cancelled Matcha, no open Americano)');
    same([['TTO-0004', 'The customer asked to cancel', 165]], array_map(static fn ($c) => [$c['order_number'], $c['cancelled_reason'], (int) $c['total']], $s['cancelled_orders']), 'cancelled listed separately');

    // Cross-check against the stored orders directly.
    $raw = Db::pdo()->query("SELECT SUM(total) FROM orders WHERE status = 'picked_up' AND DATE(created_at) = '2026-12-01'")->fetchColumn();
    same(940, (int) $raw, 'sales equal the stored totals of picked-up orders');

    ownerSession();
    $page = App::handle(new Request('GET', '/admin/summary', [], ['day' => '2026-12-01']));
    same(200, $page->status);
    foreach (['Daily summary', 'Tuesday 1 December 2026', '₱940', '>4</b>', '₱313', '>1</b>', 'Butter Croissant', '<b>3</b> · ₱285', 'TTO-0004', 'The customer asked to cancel', '3 paid, 1 still to be paid (not counted in sales), 1 still open', 'Payments and orders match.', 'not an accounting record'] as $t) {
        truthy(str_contains($page->body, $t), "page shows: $t");
    }
    truthy(!preg_match('/\sstyle\s*=/i', $page->body), 'no inline styles (bar widths are classes)');
    truthy(str_contains($page->body, 'class="w-100 bd0"'), 'the top item fills its bar');
    $other = Summary::forDay(manila('2026-11-30'));
    same([1, 47500], [$other['picked_up'], $other['sales']], 'the previous day has only its own order');
    echo "          1 Dec sample: 3 picked up (₱510 + ₱335 + ₱95) = ₱940 sales, average ₱313; 4 orders (not counting 1 cancelled ₱165); 1 still open (₱110) not in sales; top: Butter Croissant 3 (₱285), Caramel Macchiato 2 (₱390), Classic Spanish Latte 1 (₱145), Classic Cinnamon Roll 1 (₱120); 30 Nov: ₱475\n";
});

check('the summary uses the MANILA DAY: midnight to midnight in Asia/Manila', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $staff = staffSession();
    sampleOrder([['Butter Croissant', null, [], 1, '']], 'Late', '2026-11-30 23:59:59', 'picked_up', $staff);   // 30 Nov
    sampleOrder([['Butter Croissant', null, [], 1, '']], 'Early', '2026-12-01 00:00:00', 'picked_up', $staff);  // 1 Dec
    sampleOrder([['Butter Croissant', null, [], 1, '']], 'Morning', '2026-12-01 07:30:00', 'picked_up', $staff); // 1 Dec in Manila, still 30 Nov in UTC
    sampleOrder([['Butter Croissant', null, [], 1, '']], 'Night', '2026-12-01 23:59:59', 'picked_up', $staff);  // 1 Dec
    sampleOrder([['Butter Croissant', null, [], 1, '']], 'Next', '2026-12-02 00:00:00', 'picked_up', $staff);   // 2 Dec
    same([1, 3, 1], [Summary::forDay(manila('2026-11-30'))['picked_up'], Summary::forDay(manila('2026-12-01'))['picked_up'], Summary::forDay(manila('2026-12-02'))['picked_up']], '30 Nov / 1 Dec / 2 Dec');

    $utc = new DateTimeZone('UTC');
    same('2026-12-02', Summary::day(null, new DateTimeImmutable('2026-12-01 17:00', $utc))->format('Y-m-d'), '"today" is the Manila day (5 PM UTC is 1 AM next day in Manila)');
    same('2026-12-01', Summary::day(null, new DateTimeImmutable('2026-12-01 15:59', $utc))->format('Y-m-d'), '11:59 PM Manila is still that day');
    same('+08:00', (string) Db::pdo()->query('SELECT @@session.time_zone')->fetchColumn(), 'stored times are Manila time');

    Clock::fix(manila('2026-12-01 10:00'));
    ownerSession();
    $future = App::handle(new Request('GET', '/admin/summary', [], ['day' => '2026-12-05']))->body;
    truthy(str_contains($future, 'That date isn&#039;t available, so today is shown.') && str_contains($future, 'Today, Tuesday 1 December 2026'), 'a future or invalid date falls back to today');
    truthy(str_contains(App::handle(new Request('GET', '/admin/summary', [], ['day' => '2026-02-30']))->body, 'That date isn&#039;t available'), 'an impossible date too');
    echo "          11:59:59 PM 30 Nov -> 30 Nov; 12:00:00 AM, 7:30 AM and 11:59:59 PM 1 Dec -> 1 Dec (3); 12:00:00 AM 2 Dec -> 2 Dec; 'today' at 17:00 UTC = 2 Dec\n";
    Clock::fix(null);
});

check('ONLY THE OWNER can see the daily summary', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    $staffGet = App::handle(new Request('GET', '/admin/summary'))->status;
    truthy(!str_contains(App::handle(new Request('GET', '/staff'))->body, '>Daily summary</a>'), 'no Daily summary tab for staff');
    newVisitor();
    $visitorGet = get('/admin/summary')->status;
    ownerSession();
    $ownerGet = App::handle(new Request('GET', '/admin/summary'));
    truthy(str_contains($ownerGet->body, '>Daily summary</a>'), 'owner has the tab');
    same([403, 303, 200], [$staffGet, $visitorGet, $ownerGet->status], 'staff 403, visitor to sign in, owner 200');
    echo "          staff GET /admin/summary -> $staffGet; visitor -> $visitorGet (sign in); owner -> {$ownerGet->status}\n";
    Clock::fix(null);
});

check('P4: customer name, phone and notes are removed 30 days after pickup or cancellation, when a team member signs in', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $staff = staffSession();
    $old = sampleOrder([['Caramel Macchiato', 'iced', ['Oat milk'], 1, 'Less ice']], 'Olga Reyes', '2026-10-01 09:00:00', 'picked_up', $staff);
    $oldCancel = sampleOrder([['Butter Croissant', null, [], 1, '']], 'Cora Diaz', '2026-10-01 10:00:00', 'cancelled', $staff, 'An item ran out');
    $recent = sampleOrder([['Butter Croissant', null, [], 1, '']], 'Rita Cruz', '2026-10-01 11:00:00', 'picked_up', $staff);
    $open = sampleOrder([['Matcha Latte', 'iced', [], 1, '']], 'Opal Tan', '2026-10-01 12:00:00', 'preparing', $staff);
    $back = static function (array $o, int $days): void {
        Db::pdo()->prepare('UPDATE order_status_history SET changed_at = NOW() - INTERVAL ? DAY WHERE order_id = ?')->execute([$days, (int) $o['id']]);
    };
    $back($old, 31);
    $back($oldCancel, 31);
    $back($recent, 29);
    $back($open, 40); // still open: kept until it's picked up or cancelled
    Db::pdo()->prepare("UPDATE orders SET note = 'Blue car' WHERE id = ?")->execute([(int) $old['id']]);
    $before = Summary::forDay(manila('2026-10-01'));

    teamSignIn('board-staff@tto.test', 'staff-password-123'); // the cleanup runs here
    $row = static fn (array $o) => Db::pdo()->query('SELECT customer_name, customer_phone, note, personal_data_removed_at IS NOT NULL AS removed FROM orders WHERE id = ' . (int) $o['id'])->fetch();
    same(['Removed', 'Removed', '', 1], array_values(array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $row($old))), 'picked up 31 days ago: removed');
    same(['Removed', 'Removed', '', 1], array_values(array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $row($oldCancel))), 'cancelled 31 days ago: removed');
    same('', (string) Db::pdo()->query('SELECT note FROM order_items WHERE order_id = ' . (int) $old['id'])->fetchColumn(), 'item notes removed too');
    same('Rita Cruz', $row($recent)['customer_name'], 'picked up 29 days ago: kept');
    same('Opal Tan', $row($open)['customer_name'], 'still open: kept');
    same($before, Summary::forDay(manila('2026-10-01')), 'order numbers, items and totals stay: the summary is unchanged');
    same(0, Orders::removeOldCustomerDetails(), 'running again changes nothing');
    echo "          after a staff sign-in: picked up 31 days ago -> name/phone 'Removed', notes cleared; cancelled 31 days ago -> removed; picked up 29 days ago and still-open orders -> kept; summary unchanged\n";
    Clock::fix(null);
});
