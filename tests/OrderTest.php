<?php
declare(strict_types=1);

use Tto\App;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;
use Tto\Order\Cart;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Order\Pickup;

/** A fixed café time: Tuesday 1 Dec 2026, 8:02 AM Manila. */
function cafeMorning(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-12-01 08:02:00', new DateTimeZone('Asia/Manila'));
}

function customerPost(string $path, array $post): \Tto\Http\Response
{
    $post[Csrf::FIELD] = Csrf::token();
    return App::handle(new Request('POST', $path, $post, [], '198.51.100.20'));
}

function newCustomer(): void
{
    Session::reset();
    \Tto\Auth\Auth::reset();
    Clock::fix(cafeMorning());
}

function pid(string $name): int
{
    $s = Db::pdo()->prepare('SELECT id FROM products WHERE name = ?');
    $s->execute([$name]);
    return (int) $s->fetchColumn();
}

function extraId(string $name): int
{
    $s = Db::pdo()->prepare('SELECT id FROM extras WHERE name = ?');
    $s->execute([$name]);
    return (int) $s->fetchColumn();
}

function checkoutForm(array $over = []): array
{
    App::handle(new Request('GET', '/order')); // renders the form and its one-time key
    $shown = [];
    foreach (Cart::priced()['lines'] as $l) {
        $shown[$l['key']] = Cart::shownValue($l); // what the page has just shown
    }
    return $over + ['shown' => $shown, 'checkout_key' => (string) Session::get('_checkout_key'), 'name' => 'Mika Santos', 'phone' => '0917 123 4567', 'pickup' => '2026-12-01 08:30', 'note' => "I'll be in a blue car."];
}

function orderCount(): int
{
    return (int) Db::pdo()->query('SELECT COUNT(*) FROM orders')->fetchColumn();
}

check('pickup times: 15-minute steps from now + 15 min, until closing; none outside ordering hours', function () {
    $tz = new DateTimeZone('Asia/Manila');
    $s = Pickup::slots(new DateTimeImmutable('2026-12-01 08:02', $tz));
    same(['2026-12-01 08:30', 'Today, 8:30 AM (earliest)'], [$s[0]['value'], $s[0]['label']]);
    same('2026-12-01 21:00', end($s)['value'], 'last slot at closing');
    same('2026-12-01 08:15', Pickup::slots(new DateTimeImmutable('2026-12-01 08:00', $tz))[0]['value'], 'exactly on the quarter');
    same([], Pickup::slots(new DateTimeImmutable('2026-12-01 20:30', $tz)), 'ordering stops 30 minutes before closing');
    same([], Pickup::slots(new DateTimeImmutable('2026-12-01 06:59', $tz)), 'not before opening');
    truthy(count(Pickup::slots(new DateTimeImmutable('2026-12-01 20:29', $tz))) >= 1, 'last order at 8:29 PM still gets a slot');
});

check('phone numbers: Philippine mobiles accepted in common formats, others refused', function () {
    same('0917 123 4567', Orders::normalisePhone('0917 123 4567'));
    same('0917 123 4567', Orders::normalisePhone('+63 917-123-4567'));
    same('0917 123 4567', Orders::normalisePhone('639171234567'));
    same(null, Orders::normalisePhone('0917'));
    same(null, Orders::normalisePhone('02 8123 4567'));
});

check('CART TOTALS with hot/iced and extras are calculated on the server from the approved prices', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    same(null, Cart::add(pid('Caramel Macchiato'), 'iced', [extraId('Oat milk')], 2, 'Less ice, please'));
    same(null, Cart::add(pid('Classic Spanish Latte'), 'hot', [extraId('Oat milk'), extraId('Extra shot')], 1, ''));
    same(null, Cart::add(pid('Classic Cinnamon Roll'), null, [], 1, ''));
    same(null, Cart::add(pid('Vanilla Cold Brew'), null, [], 1, ''), 'single option picked automatically');
    $p = Cart::priced();
    $lines = array_map(fn ($l) => [$l['name'], $l['temperature'], $l['unit_price'], $l['quantity'], $l['line_total']], $p['lines']);
    same([
        ['Caramel Macchiato', 'iced', 195, 2, 390],      // 165 + oat milk 30
        ['Classic Spanish Latte', 'hot', 215, 1, 215],   // 145 + 30 + extra shot 40
        ['Classic Cinnamon Roll', null, 120, 1, 120],
        ['Vanilla Cold Brew', 'iced', 160, 1, 160],
    ], $lines);
    same(885, $p['total']);
    // Same choices add up on one line.
    Cart::add(pid('Classic Cinnamon Roll'), null, [], 2, '');
    same(3, Cart::priced()['lines'][2]['quantity']);
    echo "          Caramel Macchiato iced + oat milk ×2 = ₱390; Spanish Latte hot + oat milk + extra shot = ₱215; Cinnamon Roll = ₱120; Cold Brew (iced only) = ₱160; total ₱885\n";
});

check('choices the menu does not allow are refused (hot cold brew, extras on pastries, hidden items)', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    truthy(str_contains((string) Cart::add(pid('Vanilla Cold Brew'), 'hot', [], 1, ''), 'Choose Iced'), 'cold brew hot');
    truthy(str_contains((string) Cart::add(pid('Chocolate Cream Frappe'), 'iced', [], 1, ''), 'Choose Blended'), 'frappe iced');
    truthy(str_contains((string) Cart::add(pid('Butter Croissant'), null, [extraId('Extra shot')], 1, ''), "isn't available"), 'extra on a pastry');
    truthy(str_contains((string) Cart::add(pid('Caramel Macchiato'), null, [], 1, ''), 'Choose Hot or Iced'), 'temperature required');
    Db::pdo()->exec("UPDATE products SET is_active = 0 WHERE name = 'House Blend'");
    truthy(str_contains((string) Cart::add(pid('House Blend'), null, [], 1, ''), "isn't on the menu"), 'hidden item');
    truthy(str_contains((string) Cart::add(999999, null, [], 1, ''), "isn't on the menu"), 'unknown item');
    same([], Cart::lines(), 'nothing was added');
    Cart::add(pid('Butter Croissant'), null, [], 500, '');
    same(Cart::MAX_QTY, Cart::lines()[array_key_first(Cart::lines())]['quantity'], 'quantity capped at 20');
});

check('SOLD-OUT items cannot be added, and an item sold out after adding blocks checkout', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    \Tto\Menu\Menu::setSoldOut(pid('Blueberry Cheesecake'), true);
    $r = customerPost('/cart/add', ['product_id' => (string) pid('Blueberry Cheesecake')]);
    same(422, $r->status);
    truthy(str_contains($r->body, 'Blueberry Cheesecake is sold out today'), 'clear message');
    same([], Cart::lines());
    Cart::add(pid('Almond Danish'), null, [], 1, '');
    \Tto\Menu\Menu::setSoldOut(pid('Almond Danish'), true);
    $before = orderCount();
    $r = customerPost('/order', checkoutForm());
    same(422, $r->status);
    truthy(str_contains($r->body, 'Almond Danish is sold out now'), 'checkout explains');
    same($before, orderCount(), 'no order created');
    echo "          add sold-out Blueberry Cheesecake -> 422; checkout with Almond Danish sold out after adding -> 422, no order\n";
});

check('a TAMPERED price from the browser is ignored: the order uses the database prices', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    $r = customerPost('/cart/add', ['product_id' => (string) pid('Caramel Macchiato'), 'temperature' => 'iced', 'extras' => [(string) extraId('Oat milk')], 'quantity' => '1', 'price' => '1', 'unit_price' => '1', 'total' => '1']);
    same(303, $r->status);
    $form = checkoutForm(['total' => '1', 'price' => '1', 'line_total' => '1']);
    $r = customerPost('/order', $form);
    same(303, $r->status);
    $o = Db::pdo()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 1')->fetch();
    same(195, (int) $o['total'], 'order total from the database');
    $item = Db::pdo()->query('SELECT * FROM order_items WHERE order_id = ' . (int) $o['id'])->fetch();
    same([165 + 30, 195], [(int) $item['unit_price'], (int) $item['line_total']]);
    echo "          posted price=1 unit_price=1 total=1 -> stored total ₱195 (₱165 + oat milk ₱30)\n";
});

check('a DOUBLE SUBMIT creates only one order and both land on the same order page', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Classic Spanish Latte'), 'hot', [], 1, '');
    $form = checkoutForm();
    $before = orderCount();
    $a = customerPost('/order', $form);
    // The second click carries the same form (same key), even though the cart is now empty.
    $b = customerPost('/order', $form);
    same([303, 303], [$a->status, $b->status]);
    same($a->headers['Location'], $b->headers['Location'], 'same order page');
    same($before + 1, orderCount(), 'exactly one order');
    // Even a race inside OrderService::place with the same key returns the existing order.
    $o = Orders::findByKey($form['checkout_key']);
    $again = OrderService::place([], ['name' => 'x', 'phone' => 'x', 'note' => '', 'pickup' => '2026-12-01 09:00'], $form['checkout_key']);
    same([false, (int) $o['id']], [$again['created'], (int) $again['order']['id']]);
    echo "          two POST /order with one form -> both 303 to {$a->headers['Location']}; orders +1\n";
});

check('the customer gets an ORDER NUMBER and a private link to the order page; a guessed link is refused', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Caramel Macchiato'), 'iced', [extraId('Oat milk')], 1, 'Less ice, please');
    Cart::add(pid('Classic Cinnamon Roll'), null, [], 1, '');
    $r = customerPost('/order', checkoutForm());
    same(303, $r->status);
    truthy((bool) preg_match('#^/order/([0-9a-f]{64})$#', $r->headers['Location'], $m), 'unguessable 64-hex link');
    $page = App::handle(new Request('GET', $r->headers['Location']));
    same(200, $page->status);
    $o = Db::pdo()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 1')->fetch();
    truthy((bool) preg_match('/^TTO-\d{4,}$/', $o['order_number']), 'number like TTO-0001');
    foreach (['Order ' . $o['order_number'], "Thanks, Mika! We&#039;ve got your order.", '8:30 AM', '1 × Caramel Macchiato', 'Iced, oat milk. Note: “Less ice, please”', '₱315', 'To pay at pickup'] as $t) {
        truthy(str_contains($page->body, $t), "order page shows: $t");
    }
    truthy(!str_contains(withoutCodes($page->body), '0917') && !str_contains($page->body, 'Santos'), 'no phone or surname on the page');
    same([], Cart::lines(), 'cart emptied after ordering');
    same('new', $o['status']);
    same('0917 123 4567', $o['customer_phone']);
    same(1, (int) Db::pdo()->query('SELECT COUNT(*) FROM order_status_history WHERE order_id = ' . (int) $o['id'])->fetchColumn(), 'history starts');
    $other = substr_replace($m[1], $m[1][0] === 'a' ? 'b' : 'a', 0, 1);
    same(404, App::handle(new Request('GET', '/order/' . $other))->status, 'changed link refused');
    same(404, App::handle(new Request('GET', '/order/' . $o['order_number']))->status, 'order number alone is not a link');
    echo "          order {$o['order_number']} -> {$r->headers['Location']}; changed token -> 404; /order/{$o['order_number']} -> 404\n";
});

check('checkout validation: name, phone and pickup time; nothing ordered until fixed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Café Americano'), 'iced', [], 1, '');
    $before = orderCount();
    $r = customerPost('/order', checkoutForm(['name' => '', 'phone' => '0917', 'pickup' => '2026-12-01 23:00']));
    same(422, $r->status);
    foreach (['Enter your name', 'Enter a full mobile number, like 0917 123 4567', 'Choose a pickup time from the list'] as $t) {
        truthy(str_contains($r->body, $t), "error: $t");
    }
    truthy(str_contains($r->body, 'aria-invalid="true"'), 'fields marked invalid');
    same($before, orderCount());
    $r = customerPost('/order', ['checkout_key' => 'nope'] + checkoutForm());
    same(422, $r->status, 'bad key');
    Session::reset();
    Clock::fix(cafeMorning());
    $r = customerPost('/order', checkoutForm());
    same(422, $r->status, 'empty cart');
    truthy(str_contains($r->body, 'Your order is empty'), 'empty cart message');
});

check('ordering closed: no pickup times and no checkout form outside ordering hours', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Café Americano'), 'iced', [], 1, '');
    Clock::fix(new DateTimeImmutable('2026-12-01 21:10', new DateTimeZone('Asia/Manila')));
    $page = App::handle(new Request('GET', '/order'));
    truthy(str_contains($page->body, 'Online ordering is closed right now. We open again tomorrow at 7:00 AM.'), 'approved closed message, saying when it reopens');
    truthy(!str_contains($page->body, 'data-checkout'), 'no checkout form');
    $r = customerPost('/order', checkoutForm(['pickup' => '2026-12-01 21:30']));
    same(422, $r->status, 'server refuses too');
});

check('order rate limit: a 6th order from one address within 10 minutes waits', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    for ($i = 1; $i <= 6; $i++) {
        newCustomer();
        Cart::add(pid('Chocolate Chip Cookie'), null, [], 1, '');
        $r = customerPost('/order', checkoutForm());
        same($i <= 5 ? 303 : 429, $r->status, "order $i");
    }
});

check('menu Add buttons: options items open their own page, simple items post to the cart', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    $menu = App::handle(new Request('GET', '/menu'))->body;
    truthy(str_contains($menu, 'href="/menu/' . pid('Caramel Macchiato') . '-caramel-macchiato"'), 'drink with options links to options');
    truthy(str_contains($menu, 'name="product_id" value="' . pid('Butter Croissant') . '"'), 'pastry adds directly');
    $r = customerPost('/cart/add', ['product_id' => (string) pid('Butter Croissant'), '_ajax' => '1']);
    same(200, $r->status);
    same(['ok' => true, 'count' => 1, 'total' => 95], json_decode($r->body, true));
    $old = App::handle(new Request('GET', '/order', [], ['item' => (string) pid('Caramel Macchiato')]));
    same('/menu/' . pid('Caramel Macchiato') . '-caramel-macchiato', $old->headers['Location'] ?? '', 'older links lead to the item page');
    $opt = App::handle(new Request('GET', $old->headers['Location']))->body;
    foreach (['name="temperature" value="hot"', 'name="temperature" value="iced"', 'Oat milk +₱30', 'Extra shot +₱40', 'Add to order, ₱165'] as $t) {
        truthy(str_contains($opt, $t), "options page: $t");
    }
    truthy(!preg_match('/\sstyle\s*=/i', $opt), 'no inline styles');
    same(substr_count($opt, '<form'), substr_count($opt, 'name="_csrf"'), 'every form has CSRF');
    Clock::fix(null);
});

check('the local test clock (APP_FAKE_NOW) is ignored on staging and production', function () {
    Clock::fix(null);
    \Tto\Config::set('APP_FAKE_NOW', '2026-12-01 08:02');
    \Tto\Config::set('APP_ENV', 'local');
    same('2026-12-01 08:02', Clock::now()->format('Y-m-d H:i'), 'local uses it');
    foreach (['staging', 'production'] as $env) {
        \Tto\Config::set('APP_ENV', $env);
        truthy(Clock::now()->format('Y-m-d H:i') !== '2026-12-01 08:02', "$env ignores it");
    }
    \Tto\Config::load();
});
