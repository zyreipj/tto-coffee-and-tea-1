<?php
/**
 * Heavy use (docs/testing/TEST_PLAN.md): many people at once, each in a process of their own, on a throwaway café.
 *   php tests/load.php first   new customers send their first order at the same moment (database error 1467)
 *   php tests/load.php heavy   everything at once: ordering, paying, refunding, preparing, collecting, rewards, invitations, deleting accounts
 *   php tests/load.php rise    the same with more and more people, to find the breaking point
 *   php tests/load.php hour    a normal busy hour through the site's pages: 60 orders, 5 team screens, 30 customers
 *   php tests/load.php again   only adds up what the last run left, with the same DB_TEST_NAME and BROWSER_WORK
 * Options: --workers=16 --seconds=60 --rounds=100 --steps=8,16,32,64 --minutes=60 --orders=60
 * It empties its database first (not with again): DB_TEST_NAME, DB_TEST_PORT, DB_TEST_USER and DB_TEST_PASS say which, as in run.php. It
 * refuses the site's own, and every database on another computer. No mailbox is used: emails are only written down.
 * Afterwards everything is added up. Exit code 1 when a save failed or a total is wrong.
 */
declare(strict_types=1);

PHP_SAPI === 'cli' || exit(1);
$own = getenv('BROWSER_WORK') === false;
if ($own) { // the folder guard.php wants, for emails and counters
    putenv('BROWSER_WORK=' . sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tto-load-' . getmypid());
    is_dir((string) getenv('BROWSER_WORK')) || mkdir((string) getenv('BROWSER_WORK'), 0700);
}
define('WORK', (string) getenv('BROWSER_WORK'));
register_shutdown_function(static function () use ($own): void {
    if ($own && !defined('KEEP_WORK')) {
        array_map(static fn (string $f): bool => is_dir($f) ? array_map('unlink', glob("$f/*") ?: []) !== null && rmdir($f) : unlink($f), glob(WORK . '/*') ?: []);
        rmdir(WORK);
    }
});
require __DIR__ . '/browser/guard.php';

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Users;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Mail\Deliveries;
use Tto\Mail\Mailer;
use Tto\Menu\Menu;
use Tto\Migrator;
use Tto\News\News;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Order\Status;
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

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require_once $file;
}
Clock::fix(null); // some files leave these changed
Mailer::$outbox = [];
\Tto\Config::set('REFERRAL_KEY', TEST_KEY);
ini_set('error_log', WORK . '/errors.log');

// ---- The café ----

/** Empty, open all day, with a team, points, stickers, invitations and emails switched on. @return array<string,mixed> */
function loadCafe(int $customers = 40): array
{
    $pdo = Db::pdo();
    $where = strtolower((string) $pdo->query('SELECT @@hostname')->fetchColumn());
    if ($where !== strtolower((string) gethostname())) { // 127.0.0.1 can also lead to another computer
        fwrite(STDERR, "Refused: this database isn't on this computer, but on $where.\n");
        exit(1);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    foreach (['mail', 'limits'] as $dir) {
        array_map('unlink', glob(WORK . "/$dir/*") ?: []);
    }
    $team = [];
    foreach (['owner', 'manager', 'cashier', 'cashier2', 'kitchen', 'kitchen2'] as $who) {
        $team[$who] = Users::create(ucfirst($who), "$who@example.test", 'team-password-123', $who === 'owner' ? 'owner' : 'staff');
        $who === 'owner' || asRole($team[$who], rtrim($who, '2'));
    }
    $pdo->exec("UPDATE opening_hours SET is_open = 1, opens_at = '00:00:00', closes_at = '23:59:00'");
    truthy(\Tto\Cafe\Ordering::isOrderingOpen(Clock::now()), 'The café takes no online orders between 11:29 PM and midnight. Start later.');
    Settings::set('customer_can_cancel', '1', $team['owner']);
    pointRules($team['owner']);
    invitationRules($team['owner'], ['monthly_limit' => \Tto\Referral\Rules::LIMITS['monthly_limit'][1]]);
    $campaign = campaignOn($team['owner'], ['needed' => 4, 'most_cards' => 10]);
    same(true, Deliveries::switch(true, $team['owner'])['ok']);
    $members = [];
    for ($n = 1; $n <= $customers; $n++) {
        $id = Customers::create("member$n@example.test", ['name' => "Member $n", 'phone' => aPhone($n), 'marketing' => $n % 2 === 0], CUSTOMER_PW);
        same(true, LoyaltyService::join($id, $campaign)['ok']);
        givePoints($id, $team['owner'], 300);
        $members[] = $id;
    }
    $codes = []; // the first six also invite friends
    foreach (array_slice($members, 0, 6) as $id) {
        same(true, sell($id, $team['cashier'], true)['created']);
        same(true, Referrals::makeCode($id)['ok']);
        $codes[] = Referrals::codeOf($id);
    }
    return ['team' => $team, 'members' => $members, 'codes' => $codes, 'campaign' => $campaign, 'run' => bin2hex(random_bytes(4))];
}

/** Someone's own number, so that no invitation is refused for a shared one. */
function aPhone(int $n): string
{
    return sprintf('09%02d %03d %04d', 10 + intdiv($n, 10000000) % 90, intdiv($n, 10000) % 1000, $n % 10000);
}

/** One to three things from the menu. @return array<string,array<string,mixed>> like Cart::lines() */
function things(int $least = 1): array
{
    static $menu = null;
    $menu ??= array_map(static fn (array $i): array => [pid($i[0]), $i[1]], [['Butter Croissant', null], ['Café Americano', 'hot'], ['Caramel Macchiato', 'iced'], ['Matcha Latte', 'iced'], ['Classic Cinnamon Roll', null], ['Honey Citrus Tea', 'hot']]);
    $lines = [];
    foreach ((array) array_rand($menu, random_int($least, 3)) as $k) {
        $lines[sha1("line$k")] = ['product_id' => $menu[$k][0], 'temperature' => $menu[$k][1], 'extra_ids' => [], 'quantity' => random_int(1, 3), 'note' => ''];
    }
    return $lines;
}

/** @return array<string,mixed> */
function sell(?int $customer, int $me, bool $handOver, ?array $reward = null, ?string $key = null): array
{
    return OrderService::place(things(), ['name' => '', 'phone' => '', 'note' => '', 'pickup' => Clock::now()->format('Y-m-d H:i')], $key ?? aKey(), $customer, null, 'pickup', ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => $handOver], $reward);
}

// ---- One person in a process of their own ----

final class Person
{
    /** What this person was told is saved: kind => key => id */
    public array $told = ['order' => [], 'payment' => [], 'refund' => [], 'correction' => []];
    /** @var list<array<string,mixed>> saves that failed */
    public array $failed = [];
    /** @var array<string,list<float>> milliseconds */
    public array $times = [];
    /** @var array<string,int> */
    public array $said = [];
    /** What is being saved right now, for when it fails: kind and key */
    public ?array $now = null;

    /** @param array<string,mixed> $c the café, and which process this is */
    public function __construct(public array $c)
    {
    }

    /** Runs one thing and writes down how it went. A refusal with a reason is fine, an error isn't. */
    public function does(string $what, callable $fn): void
    {
        $this->now = null;
        $from = microtime(true);
        try {
            $r = $fn();
        } catch (Throwable $e) {
            $this->failed[] = ['what' => $what, 'code' => $e instanceof PDOException ? (int) ($e->errorInfo[1] ?? 0) : $e::class, 'text' => $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'at' => date('H:i:s'), 'saving' => $this->now, 'before' => self::wasSaved($this->now)];
            $this->database($what);
            $r = 'failed';
        }
        if ($r === null) {
            return; // there was nothing to do
        }
        $this->times[$what][] = (microtime(true) - $from) * 1000;
        $r = "$what: $r";
        $this->said[$r] = ($this->said[$r] ?? 0) + 1;
    }

    /** What the database says right after a failure: which table, and who waited for whom. */
    private function database(string $what): void
    {
        if (count($this->failed) > 3) {
            return;
        }
        try {
            $status = (string) Db::pdo()->query('SHOW ENGINE INNODB STATUS')->fetch(PDO::FETCH_NUM)[2];
            file_put_contents(sprintf('%s/database-%d-%d.txt', WORK, $this->c['n'], count($this->failed)), "$what\n" . (strstr((string) strstr($status, 'LATEST DETECTED DEADLOCK'), "\nTRANSACTIONS\n", true) ?: $status));
        } catch (Throwable) {
            Db::reset(); // the connection itself was lost
        }
    }

    /** Whether anything with this key is in the database. @param ?array{0:string, 1:string} $k */
    public static function wasSaved(?array $k): ?bool
    {
        if ($k === null) {
            return null;
        }
        [$table, $column, $key] = match ($k[0]) {
            'order' => ['orders', 'idempotency_key', $k[1]], 'payment' => ['payments', 'idempotency_key', $k[1]], 'refund' => ['refunds', 'idempotency_key', $k[1]], 'correction' => ['loyalty_transactions', 'source_key', "correction:$k[1]"],
        };
        try {
            $s = Db::pdo()->prepare("SELECT 1 FROM $table WHERE $column = ?");
            $s->execute([$key]);
            return (bool) $s->fetchColumn();
        } catch (Throwable) {
            Db::reset();
            return null;
        }
    }

    /** A key for something new. Now and then the same one as other people use at this moment, like a form sent twice. */
    public function key(string $kind, ?string $same = null): string
    {
        $key = $same !== null ? md5($this->c['run'] . $same) : aKey();
        $this->now = [$kind, $key];
        return $key;
    }

    /** One of the first eight rows, so that several people often take the same one. */
    public function one(string $sql): ?int
    {
        $ids = Db::pdo()->query($sql . ' LIMIT 8')->fetchAll(PDO::FETCH_COLUMN);
        return $ids === [] ? null : (int) $ids[array_rand($ids)];
    }

    public function member(): int
    {
        return (int) $this->c['members'][array_rand($this->c['members'])];
    }

    public function newMember(): int
    {
        static $n = 0;
        $k = $this->c['n'] * 100000 + ++$n + 1000;
        return Customers::create("new{$this->c['run']}-$k@example.test", ['name' => 'New One', 'phone' => aPhone($k), 'marketing' => $k % 3 === 0], CUSTOMER_PW);
    }

    /** @param array<string,mixed> $r from OrderService::place() */
    public function ordered(array $r): string
    {
        if ($r['order'] === null) {
            return 'refused, ' . $r['error'];
        }
        $this->told['order'][$this->now[1]] = (int) $r['order']['id'];
        return $r['created'] ? 'saved' : 'was already saved';
    }

    /** @param array{ok: bool, message: string} $r */
    public function answer(array $r, bool $money = false): string
    {
        if ($r['ok'] && $money && $this->now !== null) {
            $this->told[$this->now[0]][$this->now[1]] = 1;
        }
        // Order numbers, times, items and amounts would make a line of their own for each refusal.
        return $r['ok'] ? 'done' : 'refused, ' . preg_replace(['/TTO-\d+/', '/[\d:,.]+( [AP]M)?(?= |$)/', '/^.*(?= was (already )?(changed|taken))/'], ['an order', '#', 'it'], $r['message']);
    }
}

/** Everything people do, how often, and how. @return array<string, array{0:int, 1:callable(Person): ?string}> */
function actions(): array
{
    $team = static fn (Person $p, string $who): int => $p->c['team'][$who . (random_int(0, 1) ? '2' : '')];
    $place = static function (Person $p, ?int $customer, ?array $reward = null, ?string $same = null): string {
        $phone = $customer === null ? aPhone(9000000 + random_int(0, 99999)) : (string) (Customers::find($customer)['phone'] ?? '0917 123 4567');
        return $p->ordered(OrderService::place(things($reward === null ? 1 : 2), ['name' => 'Someone', 'phone' => $phone, 'note' => 'Less ice', 'pickup' => Clock::now()->modify('+30 minutes')->format('Y-m-d H:i')], $p->key('order', $same), $customer, null, 'pickup', null, $reward));
    };
    $paid = "SELECT p.id FROM payments p JOIN orders o ON o.id = p.live_order_id WHERE p.amount_centavos > 0 AND o.payment_status IN ('paid', 'partially_refunded')";
    return [
        'order as a guest' => [10, static fn (Person $p): string => $place($p, null)],
        'order as a member' => [12, static fn (Person $p): string => $place($p, $p->member())],
        'first order' => [6, static fn (Person $p): string => $place($p, $p->newMember())],
        'order sent twice' => [4, static fn (Person $p): string => $place($p, $p->c['members'][(int) (microtime(true) * 2) % count($p->c['members'])], null, 'order' . (int) (microtime(true) * 2))],
        'order with points' => [6, static fn (Person $p): string => $place($p, $p->member(), ['id' => rewardId(random_int(0, 1) ? 'money_off' : 'free_item'), 'code' => null])],
        'order with a full card' => [6, static function (Person $p) use ($place): ?string {
            $s = Db::pdo()->query("SELECT a.customer_id, w.id FROM sticker_rewards w JOIN campaign_enrollments e ON e.id = w.enrollment_id JOIN loyalty_accounts a ON a.id = e.account_id WHERE w.status = 'ready' AND a.customer_id IS NOT NULL ORDER BY w.id LIMIT 3")->fetchAll(PDO::FETCH_NUM);
            if ($s === []) {
                return null;
            }
            [$customer, $card] = array_map('intval', $s[array_rand($s)]);
            $reward = Campaigns::cardReward($card, $customer);
            return $place($p, $customer, ['id' => (int) ($reward['id'] ?? rewardId('free_item')), 'code' => null, 'card' => $card]);
        }],
        'counter sale' => [10, static function (Person $p) use ($team): string {
            return $p->ordered(sell(random_int(0, 2) ? $p->member() : null, $team($p, 'cashier'), (bool) random_int(0, 1), null, $p->key('order')));
        }],
        'counter sale with a code' => [5, static function (Person $p) use ($team): string {
            $me = $team($p, 'cashier');
            $open = Codes::create($p->member(), rewardId('money_off'));
            $code = $open['ok'] ? Codes::claim($open['code'], $me) : $open;
            return $code['ok'] ? $p->ordered(sell($code['customer']['id'], $me, true, ['id' => $code['reward_id'], 'code' => $code['id'], 'card' => $code['card']], $p->key('order'))) : $p->answer($code);
        }],
        'pay' => [16, static function (Person $p) use ($team): ?string {
            $o = $p->one("SELECT id FROM orders WHERE payment_status IN ('unpaid', 'voided') AND status <> 'cancelled' ORDER BY id");
            if ($o === null) {
                return null;
            }
            $free = (int) Db::pdo()->query("SELECT total FROM orders WHERE id = $o")->fetchColumn() === 0;
            $pay = $free ? NOTHING_TO_PAY : (random_int(0, 1) ? GCASH : ['method' => 'cash', 'cash_given' => 1000000, 'reference' => null, 'confirmed' => false]);
            return $p->answer(PaymentService::record($o, $pay, $p->key('payment', random_int(0, 1) ? "pay$o" . (int) microtime(true) : null), $team($p, 'cashier'), null, 'pos', (bool) random_int(0, 1)), true);
        }],
        'prepare' => [30, static function (Person $p) use ($team): ?string {
            $by = new Actor('team', $team($p, 'kitchen'), 'kitchen');
            $o = $p->one("SELECT id FROM orders WHERE status IN ('new', 'preparing') ORDER BY id");
            if ($o === null) {
                return null;
            }
            if (random_int(0, 1)) {
                $s = Db::pdo()->query("SELECT status, prep_version FROM orders WHERE id = $o")->fetch();
                return $p->answer(OrderService::changeAllItems($o, null, $s['status'] === 'new' ? 'preparing' : 'ready', (int) $s['prep_version'], $by));
            }
            $i = Db::pdo()->query("SELECT id, prep_status, prep_version FROM order_items WHERE order_id = $o AND prep_status IN ('queued', 'preparing') ORDER BY id LIMIT 1")->fetch();
            return $i === false ? null : $p->answer(OrderService::changeItem((int) $i['id'], (int) $i['prep_version'], $i['prep_status'] === 'queued' ? 'preparing' : 'ready', $by));
        }],
        'collect' => [14, static function (Person $p) use ($team): ?string {
            $o = $p->one("SELECT id FROM orders WHERE status = 'ready' AND payment_status IN ('paid', 'partially_refunded') ORDER BY id");
            return $o === null ? null : $p->answer(OrderService::changeStatus($o, 'ready', 'picked_up', 'team', $team($p, 'cashier'), 'orders_screen'));
        }],
        'cancel' => [3, static function (Person $p) use ($team): ?string {
            $o = $p->one("SELECT id FROM orders WHERE status IN ('new', 'preparing') ORDER BY id DESC");
            if ($o === null) {
                return null;
            }
            $order = Db::pdo()->query("SELECT * FROM orders WHERE id = $o")->fetch();
            return $p->answer(random_int(0, 1) ? OrderService::cancelByCustomer($order) : OrderService::changeStatus($o, (string) $order['status'], 'cancelled', 'team', $team($p, 'cashier'), 'orders_screen', array_values(Status::CANCEL_REASONS)[0]));
        }],
        'refund' => [8, static function (Person $p) use ($paid): ?string {
            $id = $p->one($paid . ' ORDER BY p.id DESC');
            if ($id === null) {
                return null;
            }
            $left = (int) Db::pdo()->query("SELECT p.amount_centavos - (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id) FROM payments p WHERE p.id = $id")->fetchColumn();
            return $p->answer(PaymentService::refund($id, random_int(0, 1) ? $left : 3000, 'quality', '', true, $p->key('refund', random_int(0, 1) ? "refund$id" . (int) microtime(true) : null), $p->c['team']['manager']), true);
        }],
        'refund an item' => [4, static function (Person $p) use ($paid): ?string {
            $id = $p->one($paid . " AND o.status IN ('new', 'preparing', 'ready') ORDER BY p.id DESC");
            if ($id === null) {
                return null;
            }
            $i = Db::pdo()->query("SELECT i.id, o.prep_version FROM payments p JOIN orders o ON o.id = p.order_id JOIN order_items i ON i.order_id = o.id WHERE p.id = $id AND i.prep_status <> 'cancelled' ORDER BY i.id LIMIT 1")->fetch(PDO::FETCH_NUM);
            $r = $i === false ? null : PaymentService::refundItem($id, (int) $i[0], (int) $i[1], 'unavailable', true, $p->key('refund'), $p->c['team']['manager']);
            return $r === null ? null : $p->answer($r, str_contains($r['message'], 'refund')); // a free item gives no money back
        }],
        'void' => [3, static function (Person $p) use ($paid): ?string {
            $id = $p->one($paid . ' ORDER BY p.id DESC');
            return $id === null ? null : $p->answer(PaymentService::void($id, 'wrong_order', '', (bool) random_int(0, 1), $p->c['team']['manager']));
        }],
        'correct the method' => [2, static function (Person $p) use ($paid): ?string {
            $id = $p->one($paid . ' ORDER BY p.id DESC');
            $s = $id === null ? null : Db::pdo()->query("SELECT method, taken_by FROM payments WHERE id = $id")->fetch();
            return $s === null ? null : $p->answer(PaymentService::correctMethod($id, $s['method'] === 'cash' ? 'gcash' : 'cash', true, (int) $s['taken_by'], null));
        }],
        'ask for a refund' => [2, static function (Person $p) use ($paid, $team): ?string {
            $id = $p->one($paid . ' ORDER BY p.id DESC');
            return $id === null ? null : $p->answer(Requests::ask($id, 'refund', 'quality', 1000, '', $team($p, 'cashier'), null));
        }],
        'invite a friend' => [5, static function (Person $p) use ($team): string {
            $inviter = Referrals::find($p->c['codes'][array_rand($p->c['codes'])], '203.0.113.' . random_int(1, 250))['account'];
            if ($inviter === null) {
                return 'refused, the account that invited was deleted';
            }
            $friend = OrderService::retryOnce(static fn (): int => Db::tx(static function (PDO $pdo) use ($p, $inviter): int { // as AccountController does it
                $friend = $p->newMember();
                Referrals::register($pdo, $friend, $inviter);
                return $friend;
            }));
            return $p->ordered(sell($friend, $team($p, 'cashier'), true, null, $p->key('order')));
        }],
        'delete an account' => [3, static function (Person $p): ?string {
            $id = $p->one('SELECT id FROM customers WHERE id > ' . max($p->c['members']) . ' ORDER BY id DESC');
            if ($id === null) {
                return null;
            }
            Customers::delete($id, 'customer asked');
            return 'done';
        }],
        'correct points' => [3, static function (Person $p): string {
            $same = random_int(0, 1) ? (int) (microtime(true) * 2) : null; // the same form is always about the same customer
            $who = $same === null ? $p->member() : $p->c['members'][$same % count($p->c['members'])];
            return $p->answer(LoyaltyService::correct($who, random_int(0, 2) ? 60 : -40, 'apology', $p->key('correction', $same === null ? null : "points$same"), $p->c['team']['manager']), true);
        }],
        'news by email' => [2, static function (Person $p): string { // several people publish, list and send the same news
            $n = News::publish(['title' => 'News ' . intdiv(time(), 5), 'body' => 'Our new beans are here.', 'last_day' => Clock::now()->modify('+5 days')->format('Y-m-d')], md5($p->c['run'] . intdiv(time(), 5)), $p->c['team']['owner'])['id'];
            News::email($n, $p->c['team']['owner']);
            return Deliveries::sendNews($n)['problem'] ?? 'done';
        }],
        'sold out' => [1, static function (Person $p): string {
            Menu::setSoldOut(pid('Honey Citrus Tea'), (bool) random_int(0, 1));
            return 'done';
        }],
        'look at the screens' => [6, static function (Person $p): string {
            \Tto\Staff\Board::active();
            \Tto\Ops\Kitchen::open();
            LoyaltyService::balance($p->member());
            \Tto\Report\Sales::forPeriod(Period::ofDay(Clock::now()));
            return 'done';
        }],
        'team signs in' => [1, static function (Person $p): string { // it also tidies up
            $_SESSION = [];
            Auth::reset();
            return Auth::attempt('manager@example.test', 'team-password-123', '127.0.0.' . random_int(2, 250))['ok'] ? 'done' : 'refused';
        }],
    ];
}

// ---- A normal busy hour, through the site's pages ----

/** Someone's browser: its own session, device and address. The site starts afresh for each request, as on a server. */
final class Browser
{
    public const TOO_LATE = 'send an order: the chosen pickup time had passed';
    private array $session = [];
    private array $device = [];
    /** The last page it was given */
    public string $last = '';

    public function __construct(private Person $p, private string $address)
    {
    }

    /** Every answer above 399 is written down as a failure. @param array<string,mixed> $data */
    public function ask(string $what, string $method, string $path, array $data = []): Response
    {
        $_SESSION = $this->session;
        Devices::$testCookies = $this->device;
        Auth::reset();
        Db::reset();
        $query = [];
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
        if ($method === 'POST') {
            $data += [\Tto\Auth\Csrf::FIELD => \Tto\Auth\Csrf::token()];
        }
        $from = microtime(true);
        $r = App::handle(new Request($method, (string) parse_url($path, PHP_URL_PATH), $data, $query, $this->address));
        $this->p->times[$what][] = (microtime(true) - $from) * 1000;
        $this->session = $_SESSION;
        $this->device = Devices::$testCookies;
        $this->last = $r->body;
        $said = "$what: $r->status";
        $this->p->said[$said] = ($this->p->said[$said] ?? 0) + 1;
        if ($r->status >= 400) {
            preg_match_all('~class="err-msg"[^>]*>(.*?)</span>~s', $r->body, $why); // the reasons first
            $this->p->failed[] = ['what' => $what, 'code' => $r->status, 'text' => $path . ' ' . strip_tags(implode(' ', $why[1])) . ' ' . mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($r->body)) ?? ''), 0, 300), 'at' => date('H:i:s'), 'saving' => null, 'before' => null];
        }
        return $r;
    }

    /** Sends a form that must be accepted: the site then leads to another page. @param array<string,mixed> $data @return string that page */
    public function send(string $what, string $path, array $data): string
    {
        $r = $this->ask($what, 'POST', $path, $data);
        $to = (string) ($r->headers['Location'] ?? '');
        if ($r->status < 400 && $to === '') {
            $this->p->failed[] = ['what' => $what, 'code' => $r->status, 'text' => "$path wasn't accepted", 'at' => date('H:i:s'), 'saving' => null, 'before' => null];
        }
        return $to;
    }

    /**
     * The earliest pickup time was there when the page opened, but a quarter of an hour ended while the form was filled in.
     * That is the café's rule (at least 15 minutes ahead) and not an error, so it is counted apart. Any other refusal stays a failure.
     */
    public function tooLate(string $time): bool
    {
        $f = end($this->p->failed);
        if ($time === '' || !$f || $f['what'] !== 'send an order' || $f['code'] !== 422 || !str_contains($this->last, 'Choose a pickup time from the list.') || \Tto\Order\Pickup::isOffered($time, Clock::now())) {
            return false;
        }
        array_pop($this->p->failed);
        $this->p->said[self::TOO_LATE] = ($this->p->said[self::TOO_LATE] ?? 0) + 1;
        return true;
    }

    public function signIn(string $path, string $email, string $password): void
    {
        $this->ask('sign in: page', 'GET', $path);
        $this->send('sign in', $path, ['email' => $email, 'password' => $password]);
    }

    public function register(string $type, int $me): void
    {
        $_SESSION = $this->session;
        Devices::$testCookies = $this->device;
        Auth::reset();
        Devices::register("Tablet $type", $type, $me);
        $this->device = Devices::$testCookies;
    }
}

/** What a form on the page would send, without what people choose themselves. @return array<string,mixed>|null null when it isn't there */
function formOn(string $page, string $action, string $with = ''): ?array
{
    preg_match_all('~<form[^>]*action="([^"]*)"[^>]*>(.*?)</form>~s', $page, $forms, PREG_SET_ORDER);
    foreach ($forms as [, $to, $inside]) {
        if ($to !== $action || $with !== '' && !str_contains($inside, $with)) {
            continue;
        }
        preg_match_all('~<input type="hidden" name="([^"]+)" value="([^"]*)"~', $inside, $f, PREG_SET_ORDER);
        $q = implode('&', array_map(static fn (array $i): string => rawurlencode(html_entity_decode($i[1])) . '=' . rawurlencode(html_entity_decode($i[2])), $f));
        parse_str(str_replace(['%5B', '%5D'], ['[', ']'], $q), $data);
        return $data;
    }
    return null;
}

/** Orders in a certain state for so many seconds, shared out over two tablets. @return list<int> */
function waitingFor(string $where, float $seconds, ?int $tablet = null): array
{
    return array_map('intval', Db::pdo()->query("SELECT o.id FROM orders o WHERE $where" . ($tablet === null ? '' : " AND o.id % 2 = $tablet") . ' AND (SELECT MAX(h.changed_at) FROM order_status_history h WHERE h.order_id = o.id) <= NOW() - INTERVAL ' . (int) round($seconds) . ' SECOND ORDER BY o.id')->fetchAll(PDO::FETCH_COLUMN));
}

/** One person during the hour. It gives the seconds until this person does something again. @param array<string,mixed> $c @return Generator<int,float> */
function someone(Person $p, array $c, string $who, int $n): Generator
{
    $b = new Browser($p, ($who === 'customer' ? '198.51.100.' : '203.0.113.') . ($n + 1));
    $slow = $c['minutes'] / 60; // a shorter hour: people do everything faster, the screens ask as often as always
    $busy = static fn (): bool => microtime(true) < $c['stop'];
    $sales = $c['sales'][$who . $n] ?? []; // the moments, as seconds from the start
    $due = static function () use (&$sales, $c): bool {
        return $sales !== [] && microtime(true) >= $c['start'] + $sales[0] && array_shift($sales) !== null;
    };
    $email = ['pos' => ['cashier', 'cashier2'], 'kitchen' => ['kitchen', 'kitchen2'], 'orders' => ['manager'], 'manager' => ['manager']][$who][$n] ?? '';
    $me = $c['team'][$email] ?? 0;
    $post = static function (string $what, string $path, array $data, string $kind, string $key) use ($p, $b): string {
        $to = $b->send($what, $path, $data);
        $to === '' || $p->told[$kind][$key] = basename($to);
        return $to;
    };
    $all = things(1);
    if ($who === 'customer') {
        $page = '/order/' . $c['earlier'][$n]; // open from the first moment
        $member = $n % 2 === 0 ? $c['members'][$n] : null;
        yield $n * 0.3;
        if ($member !== null) {
            $b->signIn('/account/login', 'member' . ($n + 1) . '@example.test', CUSTOMER_PW);
        }
        $b->ask('order page', 'GET', $page);
        while ($busy()) {
            if ($due()) {
                $reward = $member !== null && $n % 3 === 0;
                if ($reward) {
                    $b->ask('rewards page', 'GET', '/account/rewards');
                    $b->send('use a reward', '/account/rewards/use', ['id' => (string) rewardId('money_off')]);
                }
                $b->ask('menu', 'GET', '/menu');
                foreach ($reward ? [['product_id' => pid('Caramel Macchiato'), 'temperature' => 'iced', 'quantity' => 2]] : things(1) as $l) {
                    yield 8 * $slow;
                    $b->ask('add to the order', 'POST', '/cart/add', ['product_id' => (string) $l['product_id'], 'temperature' => (string) $l['temperature'], 'quantity' => (string) $l['quantity'], '_ajax' => '1']);
                }
                $form = $b->ask('checkout page', 'GET', '/order')->body;
                yield 30 * $slow;
                preg_match('~<select id="tm".*?<option value="([^"]+)"~s', $form, $time);
                $data = formOn($form, '/order') ?? [];
                $mine = ['name' => "Customer $n", 'phone' => aPhone($n + 1), 'note' => ''];
                $to = $post('send an order', '/order', $data + $mine + ['pickup' => $time[1] ?? ''], 'order', $data['checkout_key'] ?? '');
                if ($to === '' && $b->tooLate($time[1] ?? '')) { // the page shows new times: choose one and send it again, once
                    $form = $b->last;
                    yield 10 * $slow;
                    preg_match('~<select id="tm".*?<option value="([^"]+)"~s', $form, $time);
                    $data = formOn($form, '/order') ?? [];
                    $to = $post('send an order', '/order', $data + $mine + ['pickup' => $time[1] ?? ''], 'order', $data['checkout_key'] ?? '');
                }
                $page = $to ?: $page;
                $b->ask('order page', 'GET', $page);
            }
            yield 10;
            $b->ask('order page asks', 'GET', "$page/status.json");
        }
        return;
    }
    $b->signIn('/team/login', "$email@example.test", 'team-password-123');
    if ($who === 'manager') {
        for ($k = 0; $busy(); $k++) {
            $b->ask('overview and reports', 'GET', ['/admin', '/admin/reports', '/admin/payments', '/admin/reports/items', '/admin/reports/preparation', '/admin/summary'][$k % 6]);
            yield 20 * $slow;
            $id = $k % 4 === 3 ? $p->one("SELECT p.id FROM payments p JOIN orders o ON o.id = p.live_order_id WHERE o.status = 'picked_up' AND o.payment_status = 'paid' AND p.amount_centavos > 0 ORDER BY p.id DESC") : null;
            if ($id !== null) {
                $data = formOn($b->ask('payment page', 'GET', "/admin/payments/$id")->body, "/admin/payments/$id/refund") ?? [];
                $post('refund', "/admin/payments/$id/refund", ['amount' => '20', 'reason' => 'quality', 'sent' => '1'] + $data, 'refund', $data['key'] ?? '');
            }
            yield 160 * $slow;
        }
        return;
    }
    if ($who !== 'orders') {
        $b->register($who === 'pos' ? 'pos' : 'kds', $me);
    }
    [$start, $ask] = ['pos' => ['/pos', '/pos/orders.json?since='], 'kitchen' => ['/kds', '/kds/orders.json?show=open&since='], 'orders' => ['/staff', '/staff/orders.json?since=']][$who];
    $b->ask("$who screen", 'GET', $start);
    $since = '';
    $page = '';
    while ($busy()) {
        yield 5;
        $news = json_decode($b->ask("$who screen asks", 'GET', $ask . $since)->body, true) ?: [];
        $since = $news['cursor'] ?? '';
        $page = $news['html'] ?? $page;
        if ($who === 'kitchen') {
            foreach (['new' => 25, 'preparing' => 150] as $status => $after) {
                foreach (waitingFor("o.status = '$status'", $after * $slow, $n) as $id) {
                    // Every tap answers with the tickets as they are now. With one item there is no button for the whole order.
                    while (preg_match("~<article [^>]*data-order=\"$id\".*?</article>~s", $page, $t)) {
                        $to = $status === 'new' ? 'preparing' : 'ready';
                        $at = "/kds/orders/$id/status";
                        if (($data = formOn($t[0], $at)) === null && preg_match("~action=\"(/kds/items/\d+/status)\"[^>]*>(?:(?!</form>).)*value=\"$to\"~s", $t[0], $i)) {
                            $data = formOn($t[0], $at = $i[1]);
                        }
                        if ($data === null || $data['to_status'] !== $to) {
                            break;
                        }
                        $page = json_decode($b->ask("kitchen: $to", 'POST', $at, $data + ['_ajax' => '1'])->body, true)['html'] ?? '';
                        yield 1.5;
                    }
                }
            }
        } elseif ($who === 'orders') {
            foreach (waitingFor("o.status = 'ready' AND o.payment_status IN ('paid', 'partially_refunded')", 60 * $slow) as $id) {
                $data = formOn($page, "/staff/orders/$id/status", 'value="picked_up"');
                $data === null || $b->ask('hand over', 'POST', "/staff/orders/$id/status", $data + ['_ajax' => '1']);
                yield 1.5;
            }
        } else {
            if ($due()) {
                $b->ask('pos screen', 'GET', '/pos');
                foreach (things(1) as $l) {
                    $b->ask('pos: add', 'POST', '/pos/cart/add', ['product_id' => (string) $l['product_id'], 'temperature' => (string) $l['temperature'], 'quantity' => (string) $l['quantity']]);
                    yield 4 * $slow;
                }
                $data = formOn($b->ask('pos: pay page', 'GET', '/pos/pay')->body, '/pos/pay') ?? [];
                yield 15 * $slow;
                $to = $post('pos: sell', '/pos/pay', ['name' => '', 'note' => ''] + (random_int(0, 1) ? ['method' => 'cash', 'cash_given' => '5000'] : ['method' => 'gcash', 'confirmed' => '1']) + $data, 'order', $data['key'] ?? '');
                $to === '' || $b->ask('pos: order page', 'GET', $to);
                $to === '' || $b->ask('pos: slip', 'GET', "$to/receipt");
            }
            foreach (waitingFor("o.status = 'ready' AND o.payment_status = 'unpaid'", 60 * $slow, $n) as $id) { // someone comes for an online order
                $data = formOn($b->ask('pos: order page', 'GET', "/pos/orders/$id")->body, "/pos/orders/$id/pay") ?? [];
                $free = ($data['total'] ?? '') === '0';
                $post('pos: pay and hand over', "/pos/orders/$id/pay", $data + ($free ? [] : ['method' => 'cash', 'cash_given' => '5000']) + ['pick_up' => '1'], 'payment', $data['key'] ?? '');
                yield 2 * $slow;
            }
        }
    }
}

/** Lets the people of one process take turns. @param array<string,mixed> $c */
function turns(Person $p, array $c): void
{
    $all = [];
    foreach ($c['who'] as [$who, $n]) {
        $all[] = [$c['start'], someone($p, $c, $who, $n), false];
    }
    while ($all !== []) {
        usort($all, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        usleep((int) max(0, ($all[0][0] - microtime(true)) * 1000000));
        try {
            $all[0][2] ? $all[0][1]->next() : $all[0][1]->rewind(); // up to the next wait
            $all[0][2] = true;
            $all[0][1]->valid() ? $all[0][0] = microtime(true) + $all[0][1]->current() : array_shift($all);
        } catch (Throwable $e) {
            $p->failed[] = ['what' => 'the busy hour', 'code' => $e::class, 'text' => $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'at' => date('H:i:s'), 'saving' => null, 'before' => null];
            array_shift($all);
        }
    }
}

/** What a worker process does. @param array<string,mixed> $c */
function work(array $c): void
{
    $p = new Person($c);
    $begin = static function () use ($c): void {
        Db::pdo()->query('SELECT 1');
        things();
        usleep((int) max(0, ($c['start'] - microtime(true)) * 1000000));
    };
    if ($c['do'] === 'first') {
        $cup = things();
        $begin();
        for ($r = 0; $r < $c['rounds']; $r++) {
            $id = $c['before'][$r] ?? $p->newMember(); // $before: customers from before, who have no points account yet
            file_put_contents(WORK . "/round-$r-{$c['n']}", '');
            for ($until = microtime(true) + 20; count(glob(WORK . "/round-$r-*")) < $c['workers'] && microtime(true) < $until;) {
                usleep(200); // until everyone is there
            }
            $p->does('first order', static fn (): string => $p->ordered(OrderService::place($cup, ['name' => 'New One', 'phone' => aPhone($id), 'note' => '', 'pickup' => Clock::now()->modify('+30 minutes')->format('Y-m-d H:i')], $p->key('order'), $id)));
        }
    } elseif ($c['do'] === 'hour') {
        $begin();
        turns($p, $c);
    } else {
        $all = actions();
        $begin();
        while (microtime(true) < $c['stop']) {
            $n = random_int(1, array_sum(array_column($all, 0)));
            foreach ($all as $what => [$often, $fn]) {
                if (($n -= $often) <= 0) {
                    $p->does($what, static fn (): ?string => $fn($p));
                    break;
                }
            }
        }
    }
    file_put_contents(WORK . "/person-{$c['n']}.json", json_encode(['told' => $p->told, 'failed' => $p->failed, 'times' => $p->times, 'said' => $p->said], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

// ---- Everybody at once ----

/** Starts the processes, waits for them and puts their answers together. @param list<array<string,mixed>> $people @return array<string,mixed> */
function together(array $people): array
{
    array_map('unlink', glob(WORK . '/person-*.json') ?: []);
    $all = [];
    foreach ($people as $n => $c) {
        $p = proc_open([PHP_BINARY, '-d', 'opcache.enable_cli=1', __FILE__, 'worker'], [['pipe', 'r'], ['file', WORK . "/out-$n.log", 'w'], ['file', WORK . "/out-$n.log", 'a']], $pipes, null, getenv());
        fwrite($pipes[0], json_encode($c + ['n' => $n], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $all[$n] = $p;
    }
    return answers(array_map(proc_close(...), $all));
}

/** What the processes wrote down, put together. @param array<int,int> $codes the exit code of each @return array<string,mixed> */
function answers(array $codes): array
{
    $sum = ['told' => [], 'failed' => [], 'times' => [], 'said' => []];
    foreach ($codes as $n => $code) {
        $r = json_decode((string) @file_get_contents(WORK . "/person-$n.json"), true);
        if (!is_array($r)) {
            $sum['failed'][] = ['what' => 'the process itself', 'code' => "exit $code", 'text' => trim(substr((string) file_get_contents(WORK . "/out-$n.log"), 0, 500)), 'at' => date('H:i:s'), 'saving' => null, 'before' => null];
            continue;
        }
        foreach ($r['told'] as $kind => $keys) {
            foreach ($keys as $key => $id) {
                $sum['told'][$kind][$key][$id] = 1; // a key must always lead to the same order
            }
        }
        array_push($sum['failed'], ...$r['failed']);
        foreach ($r['times'] as $what => $ms) {
            $sum['times'][$what] = [...$sum['times'][$what] ?? [], ...$ms];
        }
        foreach ($r['said'] as $what => $times) {
            $sum['said'][$what] = ($sum['said'][$what] ?? 0) + $times;
        }
    }
    return $sum;
}

/** @param array<string,mixed> $c @return array<string,mixed> */
function everybody(array $c, int $workers, int $seconds): array
{
    $start = microtime(true) + 2 + $workers * 0.12; // when all have started
    return together(array_fill(0, $workers, $c + ['do' => 'heavy', 'start' => $start, 'stop' => $start + $seconds]));
}

// ---- Adding up ----

/**
 * Everything that must be true after any use, however busy it was. @param array<string,mixed> $sum from together()
 * @return array{wrong: list<string>, checked: int}
 */
function addUp(array $sum): array
{
    $pdo = Db::pdo();
    $wrong = [];
    $checked = 0;
    $none = static function (string $what, string $sql) use ($pdo, &$wrong, &$checked): void { // the query looks for what must not be there
        $checked++;
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_NUM);
        $rows === [] || $wrong[] = $what . ': ' . count($rows) . ', like ' . json_encode($rows[0]);
    };
    $empty = static function (string $what, array $list) use (&$wrong, &$checked): void {
        $checked++;
        $list === [] || $wrong[] = $what . ': ' . count($list) . ', like ' . json_encode(array_values($list)[0], JSON_UNESCAPED_UNICODE);
    };
    // Orders and payments
    $none('Orders with two payments that count', "SELECT order_id, COUNT(*) FROM payments WHERE status = 'paid' GROUP BY order_id HAVING COUNT(*) > 1");
    $none('Orders handed over without one payment', "SELECT o.id FROM orders o LEFT JOIN payments p ON p.order_id = o.id AND p.status = 'paid' WHERE o.status = 'picked_up' GROUP BY o.id HAVING COUNT(p.id) <> 1");
    $none('Payments that differ from their order', "SELECT p.id FROM payments p JOIN orders o ON o.id = p.order_id WHERE p.status = 'paid' AND p.amount_centavos <> o.total * 100");
    $none('Refunds above their payment', 'SELECT p.id, p.amount_centavos, SUM(r.amount_centavos) FROM payments p JOIN refunds r ON r.payment_id = p.id GROUP BY p.id, p.amount_centavos HAVING SUM(r.amount_centavos) > p.amount_centavos');
    $none('Refunds of a payment that was voided', "SELECT r.id FROM refunds r JOIN payments p ON p.id = r.payment_id WHERE p.status = 'voided'");
    $none('Orders without items, number or history', 'SELECT o.id FROM orders o WHERE o.order_number IS NULL OR NOT EXISTS (SELECT 1 FROM order_items i WHERE i.order_id = o.id) OR NOT EXISTS (SELECT 1 FROM order_status_history h WHERE h.order_id = o.id AND h.from_status IS NULL)');
    $none('Orders whose last step differs from their status', 'SELECT o.id, o.status FROM orders o WHERE o.status <> (SELECT h.to_status FROM order_status_history h WHERE h.order_id = o.id ORDER BY h.id DESC LIMIT 1)');
    $none('Orders with the same first step twice', 'SELECT order_id FROM order_status_history WHERE from_status IS NULL GROUP BY order_id HAVING COUNT(*) > 1');
    $none('Payments without their record', "SELECT p.id FROM payments p WHERE (SELECT COUNT(*) FROM payment_events e WHERE e.payment_id = p.id AND e.event = 'paid') <> 1 OR (SELECT COUNT(*) FROM audit_logs a WHERE a.action = 'payment.recorded' AND a.subject_id = p.id) <> 1");
    // Points, rewards, cards and invitations
    $empty('Points balances that differ from their rows', LoyaltyService::mismatches());
    $empty('Sticker cards that differ from their rows', LoyaltyService::cardMismatches());
    $none('Rewards used with points that were not there', "SELECT * FROM (SELECT t.id, t.kind, SUM(t.points) OVER (PARTITION BY t.account_id ORDER BY t.id) AS after FROM loyalty_transactions t) x WHERE x.kind = 'used' AND x.after < 0");
    $none('Orders with two rewards', 'SELECT order_id FROM reward_redemptions GROUP BY order_id HAVING COUNT(*) > 1');
    $none('Full cards used twice', "SELECT sticker_reward_id FROM reward_redemptions WHERE status = 'used' AND sticker_reward_id IS NOT NULL GROUP BY sticker_reward_id HAVING COUNT(*) > 1");
    $none('Rewards whose points were not taken once', "SELECT d.id FROM reward_redemptions d WHERE d.sticker_reward_id IS NULL AND (SELECT COALESCE(SUM(t.points), 0) FROM loyalty_transactions t WHERE t.source_key = CONCAT('used:', d.id)) <> -d.points");
    $none('Friends invited twice', 'SELECT friend_account_id FROM referrals GROUP BY friend_account_id HAVING COUNT(*) > 1');
    $none('Invitations whose points differ from their rows', "SELECT r.id FROM referrals r JOIN loyalty_accounts f ON f.id = r.friend_account_id WHERE f.customer_id IS NOT NULL
        AND (SELECT COALESCE(SUM(t.points), 0) FROM loyalty_transactions t WHERE t.source_key LIKE CONCAT('friend:', r.id, ':%')) <> IF(r.state = 'counted', r.friend_points, 0)");
    $none('Points on an account that was closed', 'SELECT id, balance FROM loyalty_accounts WHERE customer_id IS NULL AND balance <> 0');
    // Messages and emails
    $none('Messages that are there twice', 'SELECT customer_id, event_key FROM notifications GROUP BY customer_id, event_key HAVING COUNT(*) > 1');
    $none('Orders with two messages', 'SELECT order_id FROM notifications WHERE order_id IS NOT NULL GROUP BY order_id HAVING COUNT(*) > 1');
    $none('Emails that are listed twice', 'SELECT customer_id, event_key FROM email_deliveries WHERE customer_id IS NOT NULL GROUP BY customer_id, event_key HAVING COUNT(*) > 1');
    $mail = array_count_values(array_map(static fn (string $f): string => implode(' | ', array_slice(explode("\n", (string) file_get_contents($f)), 0, 2)), glob(WORK . '/mail/*') ?: []));
    $empty('Emails that went out twice', array_keys(array_filter($mail, static fn (int $n): bool => $n > 1)));
    $sent = (int) $pdo->query("SELECT COUNT(*) FROM email_deliveries WHERE state = 'sent'")->fetchColumn();
    $empty('Emails marked as sent and emails that went out', $sent === array_sum($mail) ? [] : [[$sent, array_sum($mail)]]);
    // What people were told
    foreach (['order' => ['orders', 'idempotency_key', ''], 'payment' => ['payments', 'idempotency_key', ''], 'refund' => ['refunds', 'idempotency_key', ''], 'correction' => ['loyalty_transactions', 'source_key', 'correction:']] as $kind => [$table, $column, $prefix]) {
        $saved = array_count_values($pdo->query("SELECT $column FROM $table")->fetchAll(PDO::FETCH_COLUMN));
        $told = $sum['told'][$kind] ?? [];
        $empty("Told that it is saved, but it isn't there once ($kind)", array_filter(array_keys($told), static fn (string|int $k): bool => ($saved[$prefix . $k] ?? 0) !== 1));
        $empty("The same form gave two answers ($kind)", array_filter($told, static fn (array $ids): bool => count($ids) > 1));
    }
    $empty('Failed, but something was saved', array_filter($sum['failed'], static fn (array $f): bool => $f['before'] === true && !isset($sum['told'][$f['saving'][0]][$f['saving'][1]])));
    // Tidying up at sign-in may be put off to the next sign-in (Auth::attempt()): that is said, but isn't wrong.
    $log = array_filter(is_file(WORK . '/errors.log') ? (array) file(WORK . '/errors.log', FILE_IGNORE_NEW_LINES) : [], static fn (string $l): bool => str_contains($l, '[tto]') || str_contains($l, 'PHP '));
    $later = array_filter($log, static fn (string $l): bool => str_contains($l, 'customer details cleanup failed') && str_contains($l, ' 1213 '));
    $later === [] || print('  Tidying up at sign-in was put off ' . count($later) . " times\n");
    $empty("Lines in the site's error log", array_diff_key($log, $later));
    // The site's own check, and every way of adding up a day
    $days = Period::fromQuery(['from' => Clock::now()->modify('-1 day')->format('Y-m-d'), 'to' => Clock::now()->format('Y-m-d')], Clock::now()); // also when it passed midnight
    foreach ([
        "The site's own matching check" => static fn () => $empty("The site's own matching check", array_map(static fn (array $r): string => $r['number'] . ': ' . $r['text'], Reconciliation::forPeriod($days))),
        'The reports' => static function () use ($days, &$checked): void {
            $checked++;
            addsUp($days, 'the reports');
        },
        'The loyalty report' => static function () use ($days, &$checked): void {
            $checked++;
            loyaltyAddsUp($days, 'the loyalty report');
        },
    ] as $what => $fn) {
        try {
            $fn();
        } catch (Throwable $e) { // one that stops doesn't hide the others
            $wrong[] = "$what: " . $e->getMessage();
        }
    }
    return ['wrong' => $wrong, 'checked' => $checked];
}

/** What nobody managed to do even once: then this run says nothing about it. @param array<string,mixed> $sum @return list<string> */
function neverDone(array $sum): array
{
    $good = static fn (string $what): int => ($sum['said']["$what: done"] ?? 0) + ($sum['said']["$what: saved"] ?? 0);
    return array_values(array_map(static fn (string $what): string => "Never worked, so not tested: $what", array_filter(array_keys(actions()), static fn (string $what): bool => $good($what) === 0)));
}

/** Orders that were handed over before their payment was voided are paid again, as the POS asks for. @return int how many */
function payWhatIsOwed(int $me): int
{
    $owed = Db::pdo()->query("SELECT id, total FROM orders WHERE status = 'picked_up' AND payment_status = 'voided'")->fetchAll(PDO::FETCH_NUM);
    foreach ($owed as [$id, $total]) {
        $r = PaymentService::record((int) $id, (int) $total === 0 ? NOTHING_TO_PAY : GCASH, aKey(), $me, null, 'pos');
        same(true, $r['ok'], $r['message']);
    }
    return count($owed);
}

/** The middle one, 95 of 100, and the slowest, in milliseconds. @param list<float> $ms @return array{0:float, 1:float, 2:float} */
function speeds(array $ms): array
{
    sort($ms);
    return $ms === [] ? [0.0, 0.0, 0.0] : [$ms[intdiv(count($ms), 2)], $ms[(int) ceil(count($ms) * 0.95) - 1], end($ms)];
}

function deadlocks(): int
{
    return (int) (Db::pdo()->query("SHOW GLOBAL STATUS LIKE 'Innodb_deadlocks'")->fetch(PDO::FETCH_NUM)[1] ?? 0);
}

/** Says how it went. @param array<string,mixed> $sum @param array{wrong: list<string>, checked: int}|null $books @return bool whether all is well */
function report(array $sum, ?array $books, bool $long = true): bool
{
    if ($long) {
        printf("%-28s %7s %9s %9s %9s\n", '', 'times', 'middle ms', '95 of 100', 'slowest');
        ksort($sum['times']);
        foreach ($sum['times'] as $what => $ms) {
            vprintf("%-28s %7d %9.0f %9.0f %9.0f\n", [str_pad($what, 28 + strlen($what) - mb_strlen($what)), count($ms), ...speeds($ms)]);
        }
        arsort($sum['said']);
        file_put_contents(WORK . '/said.txt', implode("\n", array_map(static fn (string $k, int $n): string => sprintf('%6d %s', $n, $k), array_keys($sum['said']), $sum['said'])));
    }
    $kinds = [];
    foreach ($sum['failed'] as $f) {
        $k = $f['code'] . ' in "' . $f['what'] . '": ' . $f['text'] . ($f['before'] === true ? ' BUT IT WAS SAVED' : '');
        $kinds[$k] = ($kinds[$k] ?? 0) + 1;
    }
    foreach ($kinds as $k => $n) {
        echo "  FAILED $n times: $k\n";
    }
    foreach ($books['wrong'] ?? [] as $w) {
        echo "  WRONG  $w\n";
    }
    if ($books !== null) {
        echo '  Added up: ' . $books['checked'] . ' checks, ' . count($books['wrong']) . " wrong\n";
    }
    $fine = $sum['failed'] === [] && ($books['wrong'] ?? []) === [];
    if (!$fine && !defined('KEEP_WORK')) {
        define('KEEP_WORK', true);
        echo '  Details are kept in ' . WORK . "\n";
    }
    return $fine;
}

// ---- Start ----

$do = $argv[1] ?? '';
if ($do === 'worker') {
    work(json_decode((string) stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR));
    exit;
}
$o = ['workers' => 16, 'seconds' => 60, 'rounds' => 100, 'steps' => '8,16,32,64', 'minutes' => 60, 'orders' => 60];
foreach (array_slice($argv, 2) as $a) {
    if (!preg_match('/^--([a-z-]+)=([\d,]+)$/', $a, $m) || !isset($o[$m[1]])) {
        fwrite(STDERR, "Unknown option: $a\n");
        exit(1);
    }
    $o[$m[1]] = $m[1] === 'steps' ? $m[2] : (int) $m[2];
}
$ok = true;
switch ($do) {
    case 'first':
        $c = loadCafe(1);
        $n = $o['workers'];
        foreach (['new customers' => false, 'customers from before, without a points account' => true] as $who => $old) {
            $before = array_fill(0, $n, []);
            if ($old) {
                $s = Db::pdo()->prepare('INSERT INTO customers (name, email, phone, password_hash) VALUES (?, ?, ?, ?)');
                for ($i = 0; $i < $n * $o['rounds']; $i++) {
                    $s->execute(['Old One', "old$i@example.test", aPhone(5000000 + $i), 'x']);
                    $before[$i % $n][] = (int) Db::pdo()->lastInsertId();
                }
            }
            $was = deadlocks();
            $start = microtime(true) + 2 + $n * 0.12;
            $sum = together(array_map(static fn (array $ids): array => $c + ['do' => 'first', 'start' => $start, 'rounds' => $o['rounds'], 'workers' => $n, 'before' => $ids], $before));
            array_map('unlink', glob(WORK . '/round-*') ?: []);
            echo ucfirst($who) . ": $n at the same moment, {$o['rounds']} times\n";
            $ok = report($sum, addUp($sum)) && $ok;
            echo '  First orders saved: ' . count($sum['told']['order'] ?? []) . ' of ' . $n * $o['rounds'] . '. The database stopped ' . (deadlocks() - $was) . " that were in each other's way.\n\n";
        }
        break;
    case 'heavy':
    case 'rise':
        $steps = $do === 'heavy' ? [$o['workers']] : array_map('intval', explode(',', $o['steps']));
        foreach ($steps as $workers) {
            $c = loadCafe();
            $was = deadlocks();
            $sum = everybody($c, $workers, $o['seconds']);
            $stopped = deadlocks() - $was;
            $owed = payWhatIsOwed($c['team']['cashier']);
            $all = array_merge(...array_values($sum['times']));
            $orders = countOf('orders');
            printf("%d people for %d seconds: %d things done, %d orders (%d an hour), %d payments, %d refunds, %d emails. Middle %.0f, 95 of 100 within %.0f, slowest %.0f ms. %d deadlocks, %d failed, %d paid again at the end.\n",
                $workers, $o['seconds'], count($all), $orders, $orders * 3600 / $o['seconds'], countOf('payments'), countOf('refunds'), count(glob(WORK . '/mail/*') ?: []), ...[...speeds($all), $stopped, count($sum['failed']), $owed]);
            $books = addUp($sum);
            array_push($books['wrong'], ...neverDone($sum));
            $ok = report($sum, $books, $do === 'heavy') && $ok;
        }
        break;
    case 'hour':
        $c = loadCafe(30);
        $seconds = $o['minutes'] * 60;
        for ($n = 0; $n < 30; $n++) { // everyone has an order page open from the start
            $r = OrderService::place(things(), ['name' => 'Earlier', 'phone' => aPhone($n + 1), 'note' => '', 'pickup' => Clock::now()->modify('+30 minutes')->format('Y-m-d H:i')], aKey(), null);
            $c['earlier'][$n] = (string) $r['order']['public_token'];
        }
        $before = countOf('orders');
        $early = countOf("orders WHERE channel = 'website' AND customer_id IS NULL");
        $online = intdiv($o['orders'] * 2, 3);
        for ($k = 0; $k < $o['orders']; $k++) { // two of three online, at any moment until the last tenth
            $c['sales'][$k < $online ? 'customer' . $k % 30 : 'pos' . $k % 2][] = random_int(20, (int) ($seconds * 0.9));
        }
        $c['sales'] = array_map(static function (array $at): array {
            sort($at);
            return $at;
        }, $c['sales']);
        $people = array_merge([[['pos', 0]], [['pos', 1]], [['kitchen', 0]], [['kitchen', 1]], [['orders', 0]], [['manager', 0]]], array_map(static fn (array $ns): array => array_map(static fn (int $n): array => ['customer', $n], $ns), array_chunk(range(0, 29), 10)));
        $start = microtime(true) + 4;
        $was = deadlocks();
        // The last orders still have to be made and handed over, so the screens stay on a little longer.
        $sum = together(array_map(static fn (array $who): array => $c + ['do' => 'hour', 'who' => $who, 'minutes' => $o['minutes'], 'start' => $start, 'stop' => $start + $seconds + max(45, $seconds * 0.05)], $people));
        $books = addUp($sum);
        $new = countOf('orders') - $before;
        $new === $o['orders'] || $books['wrong'][] = "Orders: {$o['orders']} were planned, $new are there";
        $left = countOf("orders WHERE status <> 'picked_up'");
        $left === 0 || $books['wrong'][] = "Orders that weren't handed over: $left";
        $all = array_merge(...array_values($sum['times']));
        printf("%d minutes, 5 team screens, a manager and 30 customers: %d orders (and %d from before), %d payments, %d refunds, %d requests. Middle %.0f, 95 of 100 within %.0f, slowest %.0f ms. %d deadlocks, %d failed, %d had to choose a later pickup time.\n",
            $o['minutes'], $new, $early, countOf('payments'), countOf('refunds'), count($all), ...[...speeds($all), deadlocks() - $was, count($sum['failed']), $sum['said'][Browser::TOO_LATE] ?? 0]);
        $ok = report($sum, $books);
        break;
    case 'again':
        $sum = answers(array_fill(0, count(glob(WORK . '/person-*.json') ?: []), 0));
        $ok = report($sum, addUp($sum), false);
        break;
    default:
        fwrite(STDERR, "Say what to do: first, heavy, rise, hour or again.\n");
        $ok = false;
}
exit($ok ? 0 : 1);
