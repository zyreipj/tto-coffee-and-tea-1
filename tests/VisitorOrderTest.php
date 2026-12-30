<?php
declare(strict_types=1);

// DineFlow Phase 4: the order engine and customer ordering. Named to load after the files whose helpers
// it uses: newCustomer(), customerPost(), checkoutForm(), orderCount(), pid(), extraId() (OrderTest),
// makeOrder(), staffSession(), staffPost(), pollBoard(), statusOf() (StaffBoardTest), orderPage(), auditRows().

use Tto\Cafe\Ordering;
use Tto\Clock;
use Tto\Db;
use Tto\Menu\Menu;
use Tto\Order\Cart;
use Tto\Order\OrderService;
use Tto\Order\Status;

function setPrice(string $table, string $name, int $price): void
{
    Db::pdo()->prepare("UPDATE $table SET price = ? WHERE name = ?")->execute([$price, $name]);
}

function lastOrder(): array
{
    return Db::pdo()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 1')->fetch() ?: [];
}

/** Starts order-worker.php; returns a function that waits for its answer. */
function orderElsewhere(array $lines, array $shown, string $key, ?array $counter = null): callable
{
    return workElsewhere(['lines' => $lines, 'shown' => $shown, 'key' => $key, 'counter' => $counter]);
}

/** @param array<string,mixed> $input for order-worker.php */
function workElsewhere(array $input): callable
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/order-worker.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    fwrite($pipes[0], json_encode($input));
    fclose($pipes[0]);
    usleep(900000); // long enough to start and reach the lock
    truthy(proc_get_status($p)['running'], 'the second order waits for the first change to finish');
    return static function () use ($p, $pipes): array {
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        proc_close($p);
        return json_decode($out, true) ?? throw new RuntimeException("worker: $out $err");
    };
}

/** @return array<string,string> */
function shownNow(): array
{
    return array_map([Cart::class, 'shownValue'], array_column(Cart::priced()['lines'], null, 'key'));
}

check('PRICE CHANGES while the order page is open: nothing is ordered until the customer sends again', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Caramel Macchiato'), 'iced', [extraId('Oat milk')], 2, '');
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    $before = orderCount();
    $steps = [
        'up' => [fn () => setPrice('products', 'Butter Croissant', 105), 'Butter Croissant is now ₱105 (was ₱95).', 'The total is now ₱495.'],
        'down' => [fn () => setPrice('products', 'Butter Croissant', 90), 'Butter Croissant is now ₱90 (was ₱105).', 'The total is now ₱480.'],
        'extra' => [fn () => setPrice('extras', 'Oat milk', 35), 'Caramel Macchiato with oat milk is now ₱200 (was ₱195).', 'The total is now ₱490.'],
        'quantity in another tab' => [fn () => Cart::setQuantity(array_key_last(Cart::lines()), 3), 'Butter Croissant: the quantity is now 3 (was 1).', 'The total is now ₱670.'],
        'added in another tab' => [fn () => Cart::add(pid('Chocolate Chip Cookie'), null, [], 1, ''), 'Chocolate Chip Cookie was added to your order.', 'The total is now'],
        'removed in another tab' => [fn () => Cart::setQuantity(array_key_last(Cart::lines()), 0), 'An item was removed from your order.', 'The total is now ₱670.'],
    ];
    foreach ($steps as $what => [$change, $line, $total]) {
        $form = checkoutForm();
        $change();
        $r = customerPost('/order', $form);
        same(422, $r->status, $what);
        foreach (["We haven&#039;t sent your order yet", $line, $total, 'value="Mika Santos"', 'value="0917 123 4567"', 'blue car.</textarea>'] as $t) {
            truthy(str_contains($r->body, $t), "$what: $t");
        }
        same($before, orderCount(), "$what: nothing ordered");
    }
    $form = checkoutForm();
    setPrice('products', 'Butter Croissant', 95);
    $r = customerPost('/order', ['phone' => '0917'] + $form);
    truthy(str_contains($r->body, 'Enter a full mobile number') && str_contains($r->body, 'Butter Croissant is now ₱95 (was ₱90).'), 'a price change is mentioned together with another problem');
    same(303, customerPost('/order', checkoutForm())->status, 'sending again agrees');
    same([$before + 1, 200 * 2 + 95 * 3, 'pickup'], [orderCount(), (int) lastOrder()['total'], lastOrder()['order_type']]);
});

check('WHAT THE BROWSER SAYS IT SHOWED can never lower a price; other order types are refused', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Butter Croissant'), null, [], 2, '');
    $key = array_key_first(Cart::lines());
    $before = orderCount();
    foreach (['low price' => [$key => '2x1'], 'nonsense' => [$key => '1; DROP'], 'nested' => [$key => ['2x95']], 'other line' => ['x' => '2x95'], 'empty' => [], 'text' => 'all'] as $what => $shown) {
        same(422, customerPost('/order', ['shown' => $shown] + checkoutForm())->status, $what);
    }
    $none = checkoutForm();
    unset($none['shown']);
    same(422, customerPost('/order', $none)->status, 'missing');
    $r = customerPost('/order', checkoutForm(['order_type' => 'delivery']));
    truthy($r->status === 422 && str_contains($r->body, 'We only take orders for pickup.'), 'delivery refused');
    same($before, orderCount(), 'nothing ordered');
    same(303, customerPost('/order', checkoutForm(['order_type' => 'pickup']))->status);
    same(190, (int) lastOrder()['total']);
});

check('AT THE SAME MOMENT: a menu change lands before the order, which is refused, or after it', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Caramel Macchiato'), 'iced', [extraId('Oat milk')], 1, '');
    [$lines, $shown] = [Cart::lines(), shownNow()];
    $id = pid('Caramel Macchiato');
    // The change is made but not finished when the order arrives.
    $first = [
        'reprice' => [fn () => setPrice('products', 'Caramel Macchiato', 175), 'Caramel Macchiato with oat milk is now ₱205 (was ₱195).'],
        'sold out' => [fn () => Menu::setSoldOut($id, true), 'Caramel Macchiato is sold out now.'],
        'hidden group' => [fn () => Db::pdo()->exec("UPDATE categories SET is_active = 0 WHERE id = (SELECT category_id FROM products WHERE id = $id)"), 'no longer on the menu'],
        'extra hidden' => [fn () => Db::pdo()->exec('UPDATE extras SET is_active = 0 WHERE id = ' . extraId('Oat milk')), 'no longer available'],
    ];
    foreach ($first as $what => [$change, $says]) {
        Db::pdo()->beginTransaction();
        $change();
        $answer = orderElsewhere($lines, $shown, bin2hex(random_bytes(16)));
        Db::pdo()->commit();
        $r = $answer();
        same([null, false], [$r['order'], $r['created']], $what);
        truthy(str_contains($r['error'] . implode(' ', $r['changes']), $says), "$what: " . json_encode($r));
        // Put back for the next one.
        setPrice('products', 'Caramel Macchiato', 165);
        Menu::setSoldOut($id, false);
        Db::pdo()->exec('UPDATE categories SET is_active = 1');
        Db::pdo()->exec('UPDATE extras SET is_active = 1');
    }
    same(0, orderCount(), 'no order slipped in');

    // The order is being saved: each menu change has to wait, and the order keeps its price.
    $a = Db::pdo();
    Db::reset();
    $b = Db::pdo();
    $a->beginTransaction();
    (new ReflectionProperty(Db::class, 'pdo'))->setValue(null, $a);
    $r = OrderService::place($lines, ['name' => 'Ana', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 08:30'], str_repeat('a', 32), null, $shown);
    same(true, $r['created']);
    $b->exec('SET innodb_lock_wait_timeout = 0');
    foreach (["SELECT name FROM products WHERE id = $id FOR UPDATE", "UPDATE products SET price = 1 WHERE id = $id", 'UPDATE categories SET is_active = 0', 'UPDATE extras SET price = 0'] as $sql) {
        try {
            $b->query($sql);
            throw new RuntimeException("didn't wait: $sql");
        } catch (PDOException $e) {
            same(1205, (int) $e->errorInfo[1], 'waits for the order');
        }
    }
    // The same form sent twice at the same moment.
    $answer = orderElsewhere($lines, $shown, str_repeat('a', 32));
    $a->commit();
    same([(int) $r['order']['id'], false], [(int) $answer()['order'], false], 'the second submit gets the first order');
    same([1, 195], [orderCount(), (int) lastOrder()['total']]);
    Menu::setSoldOut($id, true);
    same(null, OrderService::place($lines, ['name' => 'Ana', 'phone' => 'x', 'note' => '', 'pickup' => '2026-12-01 08:30'], str_repeat('b', 32))['order'], 'and the next order is refused');
});

check('PAUSED OR CLOSED is checked again while the order is saved', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    $c = ['name' => 'Ana', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 08:30'];
    Ordering::setPaused(true, 1);
    same([null, Ordering::PAUSED_MESSAGE], array_slice(array_values(array_intersect_key(OrderService::place(Cart::lines(), $c, str_repeat('c', 32)), ['order' => 1, 'error' => 1])), 0, 2));
    Ordering::setPaused(false, 1);
    Clock::fix(new DateTimeImmutable('2026-12-01 20:30', new DateTimeZone('Asia/Manila')));
    same(null, OrderService::place(Cart::lines(), $c, str_repeat('c', 32))['order'], 'after the last order time');
    same(0, orderCount());
});

check('LOST ANSWER: the order page of someone who never saw the answer points to the order that was saved', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    truthy(!str_contains(get('/order')->body, 'was sent at'), 'nothing sent yet');
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    $form = checkoutForm();
    same(303, customerPost('/order', $form)->status);
    $o = lastOrder();
    $page = get('/order')->body; // the Back button: the cart is empty, because the order was saved
    truthy(str_contains($page, "Your order {$o['order_number']} was sent at") && str_contains($page, '/order/' . $o['public_token']), 'it says so, with the link');
    $before = orderCount();
    truthy(str_contains(customerPost('/order', $form)->headers['Location'], $o['public_token']), 'the same form again: the same order');
    same($before, orderCount());
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    truthy(!str_contains(get('/order')->body, 'was sent at'), 'not in the way of a new order');
    Cart::clear();
    $now = Clock::now();
    Clock::fix($now->modify('+31 minutes'));
    truthy(!str_contains(get('/order')->body, 'was sent at'), 'only for half an hour');
    Clock::fix($now);
    newCustomer();
    truthy(!str_contains(get('/order')->body, 'was sent at'), 'not for another visitor');
});

check('SENT TWICE by the browser itself: the same tap adds an item once, the next tap adds one more', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newCustomer();
    $add = static fn (string $tap, string $item = 'Butter Croissant', array $more = []) => customerPost('/cart/add', ['product_id' => (string) pid($item), '_ajax' => '1', 'once' => $tap] + $more);
    $one = str_repeat('a1', 8);
    same(200, $add($one)->status);
    same(200, $add($one)->status, 'answered like the first');
    same(1, Cart::count(), 'once in the order');
    $add(str_repeat('b2', 8));
    same(2, Cart::count(), 'another tap is another one');
    $wrong = str_repeat('c3', 8);
    same(422, $add($wrong, 'Matcha Latte', ['temperature' => 'warm'])->status);
    same(422, $add($wrong, 'Matcha Latte', ['temperature' => 'warm'])->status, 'a refusal stays a refusal');
    $add('');
    $add('not a number');
    same(4, Cart::count(), 'without a number, as before');
    Cart::clear();
});

check('EVERY STATUS CHANGE, allowed or refused: one history row and one activity record, or neither', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $staff = staffSession();
    $id = (int) makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana Reyes', '2026-12-01 10:30')['id'];
    $pdo = Db::pdo();
    $first = $pdo->query("SELECT from_status, to_status, changed_by, actor_type, source FROM order_status_history WHERE order_id = $id")->fetch();
    same(['from_status' => null, 'to_status' => 'new', 'changed_by' => null, 'actor_type' => 'customer', 'source' => 'website'], $first, 'placed by the customer');
    $count = static fn (): array => [(int) $pdo->query('SELECT COUNT(*) FROM order_status_history')->fetchColumn(), count(auditRows('order.status_changed'))];
    $allowed = ['new>preparing', 'new>cancelled', 'preparing>ready', 'preparing>cancelled', 'ready>picked_up', 'ready>cancelled'];
    $all = array_keys(Status::LABELS);
    foreach ($all as $from) {
        foreach ([...$all, 'accepted', ''] as $to) {
            $pay = $to === 'picked_up' ? 'paid' : 'unpaid'; // picking up needs a payment, cancelling needs none
            $pdo->exec("UPDATE orders SET status = '$from', payment_status = '$pay', cancelled_reason = NULL WHERE id = $id");
            $pdo->exec("UPDATE order_items SET prep_status = '" . (['new' => 'queued', 'picked_up' => 'ready'][$from] ?? $from) . "' WHERE order_id = $id");
            [$h, $a] = $count();
            $ok = in_array("$from>$to", $allowed, true);
            $r = OrderService::changeStatus($id, $from, $to, 'team', $staff, 'orders_screen', 'Ana Reyes called');
            same([$ok, $ok ? $to : $from], [$r['ok'], statusOf($id)], "$from>$to");
            same([$h + (int) $ok, $a + (int) $ok], $count(), "$from>$to recorded");
        }
    }
    $pdo->exec("UPDATE orders SET status = 'ready' WHERE id = $id");
    $was = $count();
    $stale = OrderService::changeStatus($id, 'new', 'preparing', 'team', $staff, 'orders_screen');
    same([false, 'ready'], [$stale['ok'], $stale['status']], 'an old screen');
    same($was, $count(), 'and nothing recorded');

    $rows = $pdo->query("SELECT actor_type, actor_id, subject_type, subject_id, details FROM audit_logs WHERE action = 'order.status_changed' ORDER BY id")->fetchAll();
    same(['team', $staff, 'order', $id], [$rows[0]['actor_type'], (int) $rows[0]['actor_id'], $rows[0]['subject_type'], (int) $rows[0]['subject_id']]);
    $all = implode(' ', array_column($rows, 'details'));
    truthy(str_contains($all, '"reason":"other"') && str_contains($all, '"number":"TTO-0001"'), 'a typed reason is only "other"');
    truthy(!str_contains($all, 'Ana') && !str_contains($all, '0917'), 'no customer details');
});

check('ORDER HISTORY: earlier rows are filled in, and rows the earlier code writes still work', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $run = static function (string $file) use ($pdo): void {
        foreach (\Tto\Migrator::split((string) file_get_contents($file)) as $sql) {
            $pdo->exec($sql);
        }
    };
    $staff = staffSession();
    $o = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana', '2026-12-01 10:30');
    OrderService::changeStatus((int) $o['id'], 'new', 'preparing', 'team', $staff, 'orders_screen');
    $rows = static fn (): array => $pdo->query('SELECT to_status, changed_by, actor_type, source, changed_at FROM order_status_history ORDER BY id')->fetchAll();
    $was = $rows();
    $undo = dirname(TTO_PUBLIC) . '/scripts/undo/';
    $run($undo . '0017_add_order_rules.sql');
    $run($undo . '0016_extend_order_history.sql');
    (new \Tto\Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    same($was, $rows(), 'who and where are worked out again, times unchanged');
    $pdo->exec('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by) VALUES (' . (int) $o['id'] . ", 'preparing', 'ready', $staff)");
    $pdo->exec("UPDATE orders SET status = 'ready' WHERE id = " . (int) $o['id']);
    same(200, orderPage((string) $o['public_token'])->status);
    same(200, pollBoard()->status);
    Clock::fix(null);
});

check('CANCELLING ONLINE: off at first; then only while new, only with the link, and the team is told', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $staff = staffSession();
    $o = makeOrder([['Butter Croissant', null, [], 1, '']], 'Ana Reyes', '2026-12-01 10:30');
    [$id, $t] = [(int) $o['id'], (string) $o['public_token']];
    $path = "/order/$t/cancel";
    same('0', \Tto\Settings::get('customer_can_cancel'), 'starts off');
    truthy(!str_contains(orderPage($t)->body, '/cancel"') && str_contains(get('/order-policy')->body, 'Not decided yet.'), 'no button while off');
    same([303, 'new'], [customerPost($path, [])->status, statusOf($id)], 'refused while off');
    truthy(str_contains(orderPage($t)->body, 'be cancelled on the website. Please call the café.'), 'and says so');
    truthy(!str_contains(orderPage($t)->body, 'role="alert"'), 'once');

    \Tto\Settings::set('customer_can_cancel', '1', null);
    truthy(str_contains(orderPage($t)->body, 'action="' . $path . '"') && str_contains(orderPage($t)->body, 'Yes, cancel my order'), 'button and confirmation');
    truthy(str_contains(get('/order-policy')->body, 'until the café starts preparing it'), 'the draft policy follows');
    same([403, 'new'], [post($path, [], false)->status, statusOf($id)], 'needs the form token');
    same(404, customerPost('/order/' . str_repeat('0', 64) . '/cancel', [])->status, 'a guessed link');
    same(404, customerPost("/order/{$o['order_number']}/cancel", [])->status, 'an order number');
    same('new', statusOf($id), 'opening the address does nothing');

    $cursor = json_decode(pollBoard()->body, true)['cursor'];
    same([303, 'cancelled'], [customerPost($path, [])->status, statusOf($id)], 'cancelled');
    $page = orderPage($t)->body;
    truthy(str_contains($page, 'You cancelled this order.') && !str_contains($page, 'Reason:') && !str_contains($page, '/cancel"') && str_contains($page, 'data-final'), 'the page says so');
    $j = json_decode(pollBoard($cursor)->body, true);
    same([true, ['TTO-0001', 'Ana Reyes']], [$j['changed'], array_slice(array_values($j['cancelled'][0]), 1)], 'the orders screen is told');
    truthy(str_contains($j['html'], 'was cancelled by the customer at') && str_contains($j['html'], 'Don&#039;t make it') || str_contains($j['html'], "Don't make it"), 'and shows it');
    $late = OrderService::changeStatus($id, 'new', 'preparing', 'team', $staff, 'orders_screen');
    same([false, 'cancelled'], [$late['ok'], statusOf($id)], '"Start preparing" just after it is refused');
    $h = Db::pdo()->query("SELECT changed_by, actor_type, source FROM order_status_history WHERE order_id = $id ORDER BY id DESC LIMIT 1")->fetch();
    same(['changed_by' => null, 'actor_type' => 'customer', 'source' => 'website'], $h);
    $a = auditRows('order.status_changed');
    same([1, 'customer', null], [count($a), $a[0]['actor_type'], $a[0]['actor_id']], 'one record, by a guest');
    customerPost($path, []);
    same(1, count(auditRows('order.status_changed')), 'twice is once');
    Db::pdo()->exec("UPDATE order_status_history SET changed_at = NOW() - INTERVAL 16 MINUTE WHERE order_id = $id");
    same([], json_decode(pollBoard()->body, true)['cancelled'], 'the notice goes away after 15 minutes');

    foreach (['preparing', 'ready', 'picked_up'] as $status) {
        $n = makeOrder([['Butter Croissant', null, [], 1, '']], 'Bea', '2026-12-01 10:30');
        $seen = orderPage((string) $n['public_token'])->body;
        Db::pdo()->exec("UPDATE orders SET status = '$status' WHERE id = " . (int) $n['id']); // the café was first
        customerPost("/order/{$n['public_token']}/cancel", []);
        same($status, statusOf((int) $n['id']), "not once it is $status");
        truthy(str_contains($seen, 'Yes, cancel my order') && str_contains(orderPage((string) $n['public_token'])->body, 'has already started on your order'), 'told to call');
        truthy(!str_contains(orderPage((string) $n['public_token'])->body, 'Yes, cancel my order'), 'no button any more');
    }
    Clock::fix(null);
});

check('THE CANCEL SWITCH: only the owner changes it, on Café details, and it is recorded', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    ownerSession();
    $form = ['cafe_address' => 'Sample St., Brgy. Sample, Santa Rosa, Laguna', 'cafe_phone' => '(sample) 0000 000 0000', 'cafe_details_are_samples' => '1'];
    truthy(str_contains(get('/admin/cafe')->body, 'name="customer_can_cancel" value="1" aria-describedby="cancel-hint">'), 'off');
    foreach (['1' => true, '' => false] as $value => $on) {
        same(303, post('/admin/cafe', $form + ['customer_can_cancel' => (string) $value])->status);
        same($on, OrderService::customersCanCancel());
        $rows = auditRows('cafe.details_changed');
        same($on, json_decode((string) end($rows)['details'], true)['customer_can_cancel'], 'recorded');
    }
    staffSession();
    same([403, false], [post('/admin/cafe', $form + ['customer_can_cancel' => '1'])->status, OrderService::customersCanCancel()], 'a cashier is refused');
    Clock::fix(null);
});
