<?php
/**
 * The throwaway café of the browser checks, and its books. Started by run.mjs:
 *   php tests/browser/cafe.php new             an empty café that is open all day, with a team, two customers, and points and stickers on
 *   php tests/browser/cafe.php full            the same with five weeks of sales, and today an order of every kind
 *   php tests/browser/cafe.php hard            the same with a long item name and 25 orders in the kitchen
 *   php tests/browser/cafe.php books TTO-0001  what is saved about an order, after checking that every total agrees
 *   php tests/browser/cafe.php closed          other opening hours, so that the café is closed now
 *   php tests/browser/cafe.php totals          how often each kind of activity was recorded
 *   php tests/browser/cafe.php set KEY VALUE   one setting of the café, like ordering_paused
 *   php tests/browser/cafe.php order NAME      a new online order, placed on another phone
 *   php tests/browser/cafe.php move TTO-0001 new preparing   an order moved on by someone else
 *   php tests/browser/cafe.php change WHAT WHO TO   something the owner changes meanwhile: price, role, team-password, customer-password or tablet
 *   php tests/browser/cafe.php count           how many orders, payments, refunds and points rows there are
 *   php tests/browser/cafe.php routes          every address of the site with what it needs, and the approved table of roles
 * It answers in JSON. "new", "full" and "hard" empty the database first; guard.php refuses the site's own.
 */
declare(strict_types=1);

PHP_SAPI === 'cli' || exit(1);
require __DIR__ . '/guard.php';

use Tto\Auth\PasswordReset;
use Tto\Auth\Users;
use Tto\Clock;
use Tto\Config;
use Tto\Customer\Customers;
use Tto\Customer\EmailLinks;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Loyalty\LoyaltyService;
use Tto\Mail\Deliveries;
use Tto\Mail\Mailer;
use Tto\Migrator;
use Tto\Order\OrderService;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;
use Tto\Payment\Requests;
use Tto\Referral\Referrals;
use Tto\Report\Period;
use Tto\Settings;

// The checks in tests/ have helpers for orders, campaigns and adding up. Load them without running a check.
function check(string $name, callable $fn): void
{
}

function same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function truthy(bool $cond, string $msg): void
{
    $cond || throw new RuntimeException($msg);
}

foreach (glob(dirname(__DIR__) . '/*Test.php') ?: [] as $file) {
    require_once $file;
}
Clock::fix(null); // some files leave these changed
Mailer::$outbox = [];
Config::set('REFERRAL_KEY', TEST_KEY);

const TEAM_PW = 'team-password-123';

/** @return array<string,mixed> */
function newCafe(): array
{
    $pdo = Db::pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    foreach (['sessions', 'mail', 'limits'] as $dir) { // a café from before is gone, and so are its visitors
        array_map('unlink', glob(getenv('BROWSER_WORK') . "/$dir/*") ?: []);
    }
    $ids = [];
    foreach (['owner' => 'Mika Santos', 'manager' => 'Lea Ramos', 'cashier' => 'Jun Dela Cruz', 'kitchen' => 'Tess Bautista'] as $who => $name) {
        $ids[$who] = Users::create($name, "$who@example.test", TEAM_PW, $who === 'owner' ? 'owner' : 'staff');
    }
    $roles = $pdo->query('SELECT code FROM roles')->fetchAll(PDO::FETCH_COLUMN);
    asRole($ids['manager'], 'manager');
    foreach (['cashier' => ['cashier', 'staff'], 'kitchen' => ['kitchen', 'barista', 'staff']] as $who => $wanted) {
        asRole($ids[$who], array_values(array_intersect($wanted, $roles))[0]);
    }
    $pdo->exec("UPDATE opening_hours SET is_open = 1, opens_at = '00:00:00', closes_at = '23:59:00'");
    pointRules($ids['owner']);
    invitationRules($ids['owner']);
    $campaign = campaignId();
    same(true, \Tto\Loyalty\Campaigns::turnOn($campaign, $ids['owner'])['ok']);
    $ana = Customers::create('ana@example.test', ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'marketing' => true], CUSTOMER_PW);
    $ben = Customers::create('ben@example.test', ['name' => 'Ben Cruz', 'phone' => '0918 111 1111', 'marketing' => false], CUSTOMER_PW);
    givePoints($ana, $ids['owner'], 400);
    same(true, LoyaltyService::join($ana, $campaign)['ok']);
    same(true, LoyaltyService::join($ben, $campaign)['ok']);
    return ['team' => $ids, 'ana' => $ana, 'ben' => $ben, 'campaign' => $campaign, 'team_password' => TEAM_PW, 'customer_password' => CUSTOMER_PW, 'today' => date('Y-m-d')];
}

/** An online order placed some minutes ago, for a pickup in 20 minutes, moved on through these statuses. */
function openOrder(array $c, array $items, string $name, int $minutesAgo, array $to = [], ?int $customer = null, ?string $pay = null, string $note = '', ?string $reward = null): int
{
    $now = Clock::now();
    Clock::fix($now->modify("-$minutesAgo minutes"));
    $lines = linesOf(array_map(static fn (array $i): array => array_slice($i, 0, 4), $items));
    foreach (array_keys($lines) as $n => $k) {
        $lines[$k]['note'] = $items[$n][4] ?? '';
    }
    $r = OrderService::place($lines, ['name' => $name, 'phone' => '0917 123 4567', 'note' => $note, 'pickup' => $now->modify('+20 minutes')->format('Y-m-d H:i')], aKey(), $customer, null, 'pickup', null, $reward === null ? null : ['id' => rewardId($reward), 'code' => null]);
    truthy($r['order'] !== null, (string) $r['error']);
    $o = (int) $r['order']['id'];
    Db::pdo()->prepare('UPDATE orders SET created_at = ? WHERE id = ?')->execute([PaymentService::now(), $o]);
    Clock::fix(null);
    if ($pay !== null) {
        $p = PaymentService::record($o, $pay === 'gcash' ? GCASH : ['method' => 'cash', 'cash_given' => 1000000, 'reference' => null, 'confirmed' => false], aKey(), $c['team']['cashier'], null, 'pos');
        same(true, $p['ok'], $p['message']);
    }
    $from = 'new';
    foreach ($to as $next) {
        same(true, OrderService::changeStatus($o, $from, $next, 'team', $c['team']['kitchen'], 'orders_screen')['ok'], "$from to $next");
        $from = $next;
    }
    return $o;
}

/** @return array<string,mixed> */
function savedOrder(int $id): array
{
    return Db::pdo()->query("SELECT * FROM orders WHERE id = $id")->fetch();
}

/** The link in the newest email. */
function linkFromMail(): string
{
    preg_match('#https?://\S+?(/\S+)#', (string) end(Mailer::$outbox)['text'], $m);
    return $m[1];
}

/** @return array<string,mixed> */
function fullCafe(): array
{
    $c = newCafe();
    $me = $c['team']['cashier'];
    $today = Clock::now()->setTime(0, 0);
    $items = [[['Caramel Macchiato', 'iced', 2], ['Butter Croissant', null, 1]], [['Café Americano', 'hot', 1]], [['House Blend', null, 1], ['Classic Cinnamon Roll', null, 2]], [['Matcha Latte', 'iced', 1], ['Blueberry Cheesecake', null, 1]], [['Honey Citrus Tea', 'hot', 3]]];
    for ($d = 36; $d >= 1; $d--) {
        for ($n = 0; $n < 1 + $d % 4; $n++) {
            $o = soldOn($today->modify("-$d days")->format('Y-m-d') . sprintf(' %02d:%02d', 8 + 3 * $n, 5 + $d), $me, $items[($d + $n) % 5], $n % 2 ? 'gcash' : 'cash', $n % 3 !== 1, 'picked_up', $d % 5 === 0 ? $c['ana'] : null);
            if (($d + $n) % 9 === 0) {
                same(true, PaymentService::refund(paymentOf($o), $d % 2 ? (int) Payments::forOrder($o)['amount_centavos'] : 5000, 'quality', '', true, aKey(), $c['team']['manager'])['ok']);
            }
            if (($d + $n) % 14 === 5) {
                same(true, PaymentService::void(paymentOf($o), 'wrong_method', '', false, $c['team']['manager'])['ok']);
                payFor($o, $me);
            }
        }
    }
    Clock::fix(null);
    Settings::set('customer_can_cancel', '1', $c['team']['owner']); // off by default, but the page has a button for it
    $a = [['Caramel Macchiato', 'iced', 1, ['Oat milk']], ['Butter Croissant', null, 2]];
    $o = [
        'new' => openOrder($c, [['Classic Spanish Latte', 'iced', 1, ['Oat milk'], 'Less ice, please'], ['Chocolate Croissant', null, 1]], 'Carla Mendoza', 4, [], null, null, 'I will be in a blue car.'),
        'preparing' => openOrder($c, [['Café Mocha', 'hot', 2], ['Butter Croissant', null, 1], ['Matcha Latte', 'iced', 1]], 'Dan Villanueva', 9, ['preparing']),
        'ready' => openOrder($c, [['Honey Citrus Tea', 'hot', 1]], 'Ella Torres', 16, ['preparing', 'ready']),
        'ready_paid' => openOrder($c, $a, 'Ana Reyes', 18, ['preparing', 'ready'], $c['ana'], 'gcash', '', 'money_off'),
        'picked_up' => openOrder($c, $a, 'Ana Reyes', 50, ['preparing', 'ready'], $c['ana'], 'cash'),
        'cancelled' => openOrder($c, [['Café Americano', 'iced', 1]], 'Fe Garcia', 30),
        'by_customer' => openOrder($c, [['Café Americano', 'iced', 1]], 'Gio Aquino', 12),
        'item_off' => openOrder($c, [['Brown Sugar Latte', 'iced', 1], ['Blueberry Cheesecake', null, 1]], 'Hana Flores', 14, ['preparing'], null, 'cash'),
        'refunded' => openOrder($c, [['Café Americano', 'hot', 1]], 'Ivan Castro', 40, ['preparing', 'ready'], null, 'cash'),
        'asked' => openOrder($c, [['Café Mocha', 'iced', 2]], 'Joy Lim', 22, ['preparing'], null, 'gcash'),
    ];
    same(true, OrderService::changeStatus($o['picked_up'], 'ready', 'picked_up', 'team', $me, 'orders_screen')['ok']);
    same(true, OrderService::changeStatus($o['cancelled'], 'new', 'cancelled', 'team', $me, 'orders_screen', array_values(\Tto\Order\Status::CANCEL_REASONS)[0])['ok']);
    same(true, OrderService::cancelByCustomer(savedOrder($o['by_customer']))['ok']);
    same(true, PaymentService::refundItem(paymentOf($o['item_off']), itemOf($o['item_off'], 'Blueberry Cheesecake'), orderVersion($o['item_off']), 'unavailable', false, aKey(), $c['team']['manager'])['ok']);
    same(true, PaymentService::refund(paymentOf($o['refunded']), (int) Payments::forOrder($o['refunded'])['amount_centavos'], 'quality', '', false, aKey(), $c['team']['manager'])['ok']);
    $asked = Requests::ask(paymentOf($o['asked']), 'refund', 'quality', 5000, 'The second cup was cold.', $me, null);
    same(true, $asked['ok'], $asked['message'] ?? '');
    $counter = OrderService::place(linesOf([['Café Americano', 'hot', 1], ['Butter Croissant', null, 1]]), ['name' => 'Kim', 'phone' => '', 'note' => '', 'pickup' => Clock::now()->format('Y-m-d H:i')], aKey(), null, null, 'pickup', ['user_id' => $me, 'device_id' => null, 'payment' => ['method' => 'cash', 'cash_given' => 50000, 'reference' => null, 'confirmed' => false], 'hand_over' => false]);
    $o['counter'] = (int) $counter['order']['id'];

    foreach (['Classic Cinnamon Roll'] as $sold) {
        \Tto\Menu\Menu::setSoldOut(pid($sold), true);
    }
    $news = [];
    foreach (['Slow Sundays' => 'Every Sunday we open an hour later. Pour-over is ready from 9 AM.', 'New beans from Benguet' => 'Our new beans are here. Ask for a free taste at the counter.'] as $title => $body) {
        $v = \Tto\News\News::validate(['title' => $title, 'body' => $body, 'last_day' => $today->modify('+10 days')->format('Y-m-d')]);
        same([], $v['errors']);
        $news[] = \Tto\News\News::publish($v['data'], aKey(), $c['team']['owner'])['id'];
    }
    \Tto\News\News::end($news[0], $c['team']['owner']);
    same(true, Deliveries::switch(true, $c['team']['owner'])['ok']);
    Devices::register('Old counter tablet', 'pos', $c['team']['owner']);
    Devices::register('Kitchen tablet', 'kds', $c['team']['owner']);

    same(true, Referrals::makeCode($c['ana'])['ok']);
    $code = (string) Referrals::codeOf($c['ana']);
    $links = [];
    foreach (['finish' => ['register', 'new.friend@example.test'], 'reset' => ['reset', 'ben@example.test']] as $k => [$purpose, $email]) {
        EmailLinks::request($purpose, $email, '127.0.0.1');
        $links[$k] = linkFromMail();
    }
    PasswordReset::request('owner@example.test', '127.0.0.1');
    $links['team_reset'] = linkFromMail();
    $stop = bin2hex(random_bytes(16)); // made with the first email, and none is sent here
    Db::pdo()->prepare('UPDATE customers SET stop_code = ? WHERE id = ?')->execute([$stop, $c['ana']]);
    $links['stop'] = '/stop-emails/n' . $stop;
    $links['invite'] = '/invite/' . $code;

    $orders = [];
    foreach ($o as $k => $id) {
        $orders[$k] = ['id' => $id, 'number' => savedOrder($id)['order_number'], 'link' => '/order/' . savedOrder($id)['public_token'], 'payment' => Payments::forOrder($id)['id'] ?? null];
    }
    return $c + ['orders' => $orders, 'links' => $links, 'news' => $news, 'sold_out' => pid('Classic Cinnamon Roll')];
}

/** @return array<string,mixed> */
function hardCafe(): array
{
    $c = newCafe();
    $long = 'Slow-Brewed Double Chocolate Strawberry Matcha Frappuccino-Style Cream Cooler with Burnt Marshmallow'; // up to 100 characters are allowed
    Db::pdo()->prepare("UPDATE products SET name = ? WHERE name = 'Café Mocha'")->execute([$long]);
    $c['long'] = $long;
    $items = [[[$c['long'], 'iced', 2, ['Oat milk'], 'Less ice, extra hot chocolate on the side, and please write Happy Birthday Lola Remedios on the cup if there is time']], [['Café Americano', 'hot', 1], ['Butter Croissant', null, 3]], [['Matcha Latte', 'iced', 1], ['Classic Spanish Latte', 'hot', 2], ['Blueberry Cheesecake', null, 1], ['Honey Citrus Tea', 'hot', 1]]];
    for ($n = 0; $n < 25; $n++) {
        openOrder($c, $items[$n % 3], ['Maria Consolacion Evangelista-Villaflor de los Santos', 'Leo Tan', 'Nina Uy'][$n % 3], 2 + $n, [[], ['preparing'], ['preparing', 'ready']][$n % 9 < 5 ? 0 : ($n % 9 < 7 ? 1 : 2)], null, $n % 4 === 0 ? 'cash' : null, $n % 5 === 0 ? 'Please call when it is ready, the doorbell of our office on the second floor does not work.' : '');
    }
    return $c;
}

/** @return list<array{0:string, 1:int}> how often each kind of activity was recorded */
function records(): array
{
    return Db::pdo()->query('SELECT action, COUNT(*) FROM audit_logs GROUP BY action ORDER BY action')->fetchAll(PDO::FETCH_NUM);
}

/** Everything saved about an order. Stops when any total of today doesn't agree. @return array<string,mixed> */
function books(string $number): array
{
    $pdo = Db::pdo();
    $today = Period::ofDay(Clock::now());
    same([], LoyaltyService::mismatches(), 'balances and rows');
    same([], LoyaltyService::cardMismatches(), 'sticker cards and rows');
    same([], array_column(Reconciliation::forPeriod($today), 'text'), 'the matching check');
    $sales = addsUp($today, 'today');
    $s = $pdo->prepare('SELECT * FROM orders WHERE order_number = ?');
    $s->execute([$number]);
    $o = $s->fetch();
    truthy($o !== false, "no order $number");
    $id = (int) $o['id'];
    $all = static fn (string $sql): array => $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
    $customer = $o['customer_id'] === null ? null : (int) $o['customer_id'];
    return [
        'status' => $o['status'], 'channel' => $o['channel'], 'total' => (int) $o['total'], 'discount' => (int) $o['discount'], 'payment_status' => $o['payment_status'], 'customer' => $customer,
        'items' => $all("SELECT product_name, quantity, line_total, prep_status FROM order_items WHERE order_id = $id ORDER BY id"),
        'payments' => $all("SELECT p.method, p.amount_centavos, p.cash_given_centavos, p.change_centavos, p.status, u.name FROM payments p JOIN users u ON u.id = p.taken_by WHERE p.order_id = $id ORDER BY p.id"),
        'refunds' => $all("SELECT r.amount_centavos, r.reason FROM refunds r JOIN payments p ON p.id = r.payment_id WHERE p.order_id = $id ORDER BY r.id"),
        'history' => $all("SELECT to_status, actor_type, source FROM order_status_history WHERE order_id = $id ORDER BY id"),
        'points' => pointRows($id), 'stickers' => stickerRowsOf($id),
        'balance' => $customer === null ? null : balanceOf($customer),
        'reward' => LoyaltyService::rewardOn($id)['status'] ?? null,
        'message' => $customer === null ? null : lineOf($id),
        'records' => records(),
        'day' => array_intersect_key($sales, array_flip(['gross', 'discounts', 'sales', 'refunds', 'net', 'paid', 'free'])),
    ];
}

/** Something the owner or the person themselves changes on another device. @return array<string,mixed> */
function changeMeanwhile(string $what, string $who, string $to): array
{
    $pdo = Db::pdo();
    $done = match ($what) {
        'price' => (static function () use ($pdo, $who, $to): bool { $s = $pdo->prepare('UPDATE products SET price = ? WHERE name = ?'); $s->execute([(int) $to, $who]); return $s->rowCount() === 1; })(),
        'role' => (static function () use ($who, $to): bool { \Tto\Auth\Roles::change((int) Users::findByEmailWithHash($who)['id'], $to); return true; })(),
        'team-password' => (static function () use ($who, $to): bool { Users::setPassword((int) Users::findByEmailWithHash($who)['id'], $to); return true; })(),
        'customer-password' => (static function () use ($who, $to): bool { Customers::setPassword((int) Customers::findByEmail($who)['id'], $to); return true; })(),
        'tablet' => Devices::revoke((int) array_column(array_filter(Devices::all(), static fn (array $d): bool => $d['revoked_at'] === null), 'id', 'name')[$who], 1),
        default => false,
    };
    truthy($done, "$what of $who wasn't changed");
    return [$what => $to];
}

try {
    $answer = match ($argv[1] ?? '') {
        'new' => newCafe(),
        'full' => fullCafe(),
        'hard' => hardCafe(),
        'books' => books((string) ($argv[2] ?? '')),
        'closed' => (static function (): array {
            [$from, $to] = (int) date('G') < 12 ? ['14:00:00', '20:00:00'] : ['06:00:00', '08:00:00'];
            Db::pdo()->exec("UPDATE opening_hours SET opens_at = '$from', closes_at = '$to'");
            return ['open' => "$from to $to"];
        })(),
        'totals' => ['records' => records()],
        'set' => (static function (string $k, string $v): array { Settings::set($k, $v, 1); return [$k => $v]; })((string) $argv[2], (string) $argv[3]),
        'order' => (static function (string $name): array {
            $o = savedOrder(openOrder([], [['Café Americano', 'hot', 1], ['Butter Croissant', null, 1]], $name, 0));
            return ['id' => (int) $o['id'], 'number' => $o['order_number'], 'link' => '/order/' . $o['public_token']];
        })((string) $argv[2]),
        'move' => (static function (string $number, string $from, string $to): array {
            $o = \Tto\Payment\Payments::orderNumber($number);
            $s = Db::pdo()->prepare('SELECT id FROM orders WHERE order_number = ?');
            $s->execute([$o]);
            $r = OrderService::changeStatus((int) $s->fetchColumn(), $from, $to, 'team', 1, 'orders_screen', $to === 'cancelled' ? 'The machine broke' : '');
            same(true, $r['ok'], $r['message']);
            return $r;
        })((string) $argv[2], (string) $argv[3], (string) $argv[4]),
        'change' => changeMeanwhile((string) $argv[2], (string) $argv[3], (string) ($argv[4] ?? '')),
        'routes' => ['routes' => \Tto\App::router()->routes(), 'roles' => ROLE_TABLE],
        'count' => array_map(static fn (string $t): int => (int) Db::pdo()->query("SELECT COUNT(*) FROM $t")->fetchColumn(), ['orders' => 'orders', 'payments' => 'payments', 'refunds' => 'refunds', 'points' => 'loyalty_transactions', 'steps' => 'order_status_history']),
        default => throw new RuntimeException('Say what to do: new, full, hard, books, closed, totals, set, order, move, change, count or routes.'),
    };
    Mailer::$outbox = []; // links for the pages are in the answer
    echo json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
} catch (Throwable $e) {
    $lines = array_column(array_filter($e->getTrace(), static fn (array $t): bool => ($t['file'] ?? '') === __FILE__), 'line');
    fwrite(STDERR, $e->getMessage() . ' (' . basename($e->getFile()) . ' line ' . $e->getLine() . ', from cafe.php line ' . implode(', ', $lines) . ")\n");
    exit(1);
}
