<?php
declare(strict_types=1);

// The customer's order page. Runs last (name order), so it uses helpers from earlier files:
// makeOrder(), staffSession(), staffPost() (StaffBoardTest), manila() (PauseAndHoursTest).

use Tto\App;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;

function orderPage(string $token): \Tto\Http\Response
{
    return App::handle(new Request('GET', '/order/' . $token));
}

function orderStatus(string $token): \Tto\Http\Response
{
    Session::forget('_last_status_poll'); // back-to-back checks in tests; the limit has its own check
    return App::handle(new Request('GET', '/order/' . $token . '/status.json'));
}

check('ORDER PAGE shows the order and its current status, and updates on its own', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    $o = makeOrder([['Caramel Macchiato', 'iced', ['Oat milk'], 1, 'Less ice, please'], ['Classic Cinnamon Roll', null, [], 1, '']], 'Mika Santos', '2026-12-01 10:30', 'Blue car');
    $t = (string) $o['public_token'];
    $id = (int) $o['id'];
    $page = orderPage($t);
    same(200, $page->status);
    foreach (['Order TTO-0001', "Thanks, Mika! We&#039;ve got your order.", 'Keep this page open; it updates by itself.', '1 × Caramel Macchiato', 'Iced, oat milk. Note: “Less ice, please”', '₱315', 'Pickup today at 10:30 AM', 'Step 1 of 3: received', 'data-status-url="/order/' . $t . '/status.json"'] as $s) {
        truthy(str_contains($page->body, $s), "page shows: $s");
    }
    same('no-store, private', $page->headers['Cache-Control'] ?? '', 'never cached');

    $j = json_decode(orderStatus($t)->body, true);
    same(['status', 'updated_at'], array_keys($j), 'the status check sends only the status and when it changed');
    same('new', $j['status']);

    $seen = [];
    foreach ([['new', 'preparing', "Thanks, Mika! We&#039;re preparing your order.", 'Step 2 of 3: being prepared'],
              ['preparing', 'ready', 'Your order is ready for pickup, Mika.', 'Step 3 of 3: ready for pickup'],
              ['ready', 'picked_up', 'Enjoy, Mika! Your order was picked up.', 'All steps done: picked up']] as [$from, $to, $headline, $steps]) {
        if ($to === 'picked_up') {
            payFor($id, (int) \Tto\Auth\Auth::user()['id']);
        }
        staffPost("/staff/orders/$id/status", ['from_status' => $from, 'to_status' => $to, '_ajax' => '1']);
        $j = json_decode(orderStatus($t)->body, true);
        same($to, $j['status'], "status check after $to");
        $p = orderPage($t)->body;
        truthy(str_contains($p, $headline) && str_contains($p, $steps), "page for $to");
        $seen[] = "$to: " . html_entity_decode($headline, ENT_QUOTES);
    }
    truthy(str_contains(orderPage($t)->body, 'data-final'), 'picked up is final: the page stops checking');

    $c = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana Reyes', '2026-12-01 10:45');
    staffPost('/staff/orders/' . (int) $c['id'] . '/status', ['from_status' => 'new', 'to_status' => 'cancelled', 'reason' => 'unavailable', '_ajax' => '1']);
    $cp = orderPage((string) $c['public_token'])->body;
    truthy(str_contains($cp, 'The café cancelled this order.') && str_contains($cp, 'Reason: An item ran out') && str_contains($cp, 'Total (not charged)') && str_contains($cp, 'data-final'), 'cancelled page with the reason');
    $seen[] = 'cancelled: The café cancelled this order. Reason: An item ran out';

    $js = (string) file_get_contents(TTO_PUBLIC . '/assets/js/site.js');
    truthy(str_contains($js, 'var STATUS_MS = 10000') && str_contains($js, 'document.hidden') && str_contains($js, "hasAttribute('data-final')"), 'site.js checks every 10 s, only while visible, and stops at a final status');

    App::handle(new Request('GET', '/order/' . $t . '/status.json'));
    $quick = App::handle(new Request('GET', '/order/' . $t . '/status.json'));
    same(429, $quick->status, 'more than one check a second is refused (P7)');
    echo '          new: Thanks, Mika! We\'ve got your order.; ' . implode('; ', $seen) . "; status.json keys: status, updated_at\n";
    Clock::fix(null);
});

check('the order link uses an unguessable token; a changed or guessed link shows nothing', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    $a = makeOrder([['Matcha Latte', 'iced', [], 1, '']], 'Leo Cruz', '2026-12-01 10:30');
    $b = makeOrder([['Butter Croissant', null, [], 1, '']], 'Bea Lim', '2026-12-01 10:45');
    $t = (string) $a['public_token'];
    truthy((bool) preg_match('/^[0-9a-f]{64}$/', $t), 'token is 64 hex characters (32 random bytes)');
    truthy($t !== (string) $b['public_token'], 'each order has its own token');
    $changed = substr($t, 0, -1) . ($t[63] === 'a' ? 'b' : 'a');
    $results = [
        'changed last character' => [orderPage($changed)->status, orderStatus($changed)->status],
        'order number' => [orderPage('TTO-0001')->status, orderStatus('TTO-0001')->status],
        'order id' => [orderPage((string) $a['id'])->status, orderStatus((string) $a['id'])->status],
        'all zeros' => [orderPage(str_repeat('0', 64))->status, orderStatus(str_repeat('0', 64))->status],
        'too short' => [orderPage(substr($t, 0, 32))->status, orderStatus(substr($t, 0, 32))->status],
    ];
    foreach ($results as $what => $codes) {
        same([404, 404], $codes, $what);
    }
    $page404 = orderPage($changed)->body;
    truthy(!str_contains($page404, 'Leo') && !str_contains($page404, 'Bea') && !str_contains($page404, 'TTO-000'), 'the refusal reveals no order');
    truthy(str_contains(orderPage($t)->body, 'Leo') && !str_contains(orderPage($t)->body, 'Bea'), 'a link shows only its own order');
    echo '          ' . implode('; ', array_map(static fn ($k, $v) => "$k -> page {$v[0]}, status.json {$v[1]}", array_keys($results), $results)) . "\n";
    Clock::fix(null);
});

check('NO EXTRA PERSONAL DATA on the order page or in the status check', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    $o = makeOrder([['Café Americano', 'hot', [], 1, '']], 'Mika Santos', '2026-12-01 10:30', 'I am at Unit 5, blue car');
    staffPost('/staff/orders/' . (int) $o['id'] . '/status', ['from_status' => 'new', 'to_status' => 'preparing', '_ajax' => '1']);
    $t = (string) $o['public_token'];
    $page = orderPage($t)->body;
    $json = orderStatus($t)->body;
    foreach (['Santos' => 'surname', '0917' => 'phone number', '123 4567' => 'phone number', 'Unit 5' => 'order note for the café', 'Jun' => 'staff member'] as $needle => $what) {
        truthy(!str_contains(withoutCodes($page), $needle), "page has no $what");
        truthy(!str_contains(withoutCodes($json), $needle), "status check has no $what");
    }
    truthy(str_contains($page, 'Mika'), 'first name only');
    same(['status' => 'preparing'], array_intersect_key(json_decode($json, true), ['status' => 1]), 'status check: status and time only');

    // After the 30-day removal (P4) the page still works, without a name.
    Db::pdo()->prepare("UPDATE orders SET customer_name = 'Removed', customer_phone = 'Removed', note = '', personal_data_removed_at = NOW() WHERE id = ?")->execute([(int) $o['id']]);
    $after = orderPage($t)->body;
    truthy(str_contains($after, 'We&#039;re preparing your order.') && !str_contains($after, 'Removed'), 'no name once details are removed');
    echo "          page: first name 'Mika' only; no surname, phone, café note or staff name; status.json: {\"status\":\"preparing\",\"updated_at\":\"...\"}\n";
    Clock::fix(null);
});
