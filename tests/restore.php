<?php
/**
 * The whole backup and restore, tried from one database server to another (docs/testing/TEST_PLAN.md):
 *   php tests/restore.php           a month's café, and then all four parts:
 *   php tests/restore.php same      backed up and restored, everything compared, and the restored café is used again
 *   php tests/restore.php busy      five backups while orders come in
 *   php tests/restore.php mistakes  what a restore brings back by mistake, and the last steps that put it right
 *   php tests/restore.php wrong     damaged backups, mistakes in the command, and an upgrade that breaks halfway
 *   php tests/restore.php now       no new café: backs up what is there now, like after tests/load.php heavy, restores it and compares
 * It empties both databases (not the first with "now"): DB_TEST_NAME and DB_TEST_PORT say where the first is, as in run.php, and
 * RESTORE_NAME and RESTORE_PORT the second, with the same user. BROWSER_WORK is a folder outside the project for the backups,
 * which are removed at the end. Parts can run at the same time, each with its own two databases and folder. It refuses the site's own database and other computers. Exit code 1 when something is wrong.
 */
declare(strict_types=1);

PHP_SAPI === 'cli' || exit(1);
require __DIR__ . '/browser/guard.php';
require dirname(__DIR__) . '/scripts/backup.php';

use Tto\App;
use Tto\Auth\Users;
use Tto\Clock;
use Tto\Config;
use Tto\Customer\Consent;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Mail\Deliveries;
use Tto\Mail\Mailer;
use Tto\Menu\Photo;
use Tto\Migrator;
use Tto\Order\Cart;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;
use Tto\Referral\Referrals;
use Tto\Report\Items;
use Tto\Report\Loyalty;
use Tto\Report\Period;
use Tto\Report\PrepTimes;
use Tto\Report\Sales;
use Tto\Settings;

// The checks in tests/ have helpers for orders, campaigns and adding up. Load them without running a check.
function check(string $name, callable $fn): void
{
}

function same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        if (is_array($expected) && is_array($actual) && !array_is_list($expected)) { // of many tables, only the ones that differ
            [$expected, $actual] = [array_udiff_assoc($expected, $actual, static fn (mixed $a, mixed $b): int => $a === $b ? 0 : 1), array_udiff_assoc($actual, $expected, static fn (mixed $a, mixed $b): int => $a === $b ? 0 : 1)];
        }
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . substr(var_export($expected, true), 0, 600) . ', got ' . substr(var_export($actual, true), 0, 600));
    }
}

function truthy(bool $cond, string $msg): void
{
    $cond || throw new RuntimeException($msg);
}

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require_once $file;
}
Clock::fix(null);
Mailer::$outbox = [];
\Tto\Http\RateLimit::$enabled = false;

define('WORK', str_replace('\\', '/', (string) getenv('BROWSER_WORK')));
const BACKUPS = WORK . '/backups';

/** Settings files for both databases, like the one on a server. */
function settingsFiles(): void
{
    $first = ['host' => Config::get('DB_HOST'), 'port' => Config::get('DB_PORT'), 'name' => Config::get('DB_NAME')];
    $second = ['port' => getenv('RESTORE_PORT') ?: $first['port'], 'name' => strtolower(trim(getenv('RESTORE_NAME') ?: $first['name']))] + $first;
    $own = is_file(dirname(__DIR__) . '/.env') ? strtolower(Config::parseEnv((string) file_get_contents(dirname(__DIR__) . '/.env'))['DB_NAME'] ?? '') : '';
    if ($second == $first || in_array($second['name'], ['tto_local', $own], true)) {
        fwrite(STDERR, "Refused: RESTORE_PORT and RESTORE_NAME must name a second throwaway database.\n");
        exit(1);
    }
    foreach (['first' => $first, 'second' => $second] as $which => $db) {
        $all = ['APP_ENV' => 'local', 'APP_URL' => 'http://127.0.0.1', 'SESSION_NAME' => 'tto_browser_check', 'DB_HOST' => $db['host'], 'DB_PORT' => $db['port'], 'DB_NAME' => $db['name'],
            'DB_USER' => Config::get('DB_USER'), 'DB_PASS' => Config::get('DB_PASS'), 'REFERRAL_KEY' => TEST_KEY, 'RATE_LIMIT_DIR' => WORK . '/limits'];
        file_put_contents(settingsOf($which), "<?php\nreturn " . var_export($all, true) . ";\n");
    }
    foreach (['first', 'second'] as $which) {
        on($which);
        same(strtolower((string) gethostname()), strtolower((string) Db::pdo()->query('SELECT @@hostname')->fetchColumn()), 'the database is on this computer');
    }
    same(true, Db::pdo()->query('SELECT @@datadir')->fetchColumn() !== (static function () { on('first'); return Db::pdo()->query('SELECT @@datadir')->fetchColumn(); })() || $second['name'] !== $first['name'], 'two databases');
}

function settingsOf(string $which): string
{
    return WORK . "/$which.php";
}

/** From now on, this one. */
function on(string $which): void
{
    Backup::open(settingsOf($which));
    \Tto\Auth\Auth::reset();
}

function emptied(): void
{
    $pdo = Db::pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec("DROP TABLE `$t`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

/** Every row of every table, as one number for each. @return array<string,string> */
function everything(): array
{
    $out = [];
    foreach (Db::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $rows = array_map('serialize', Db::pdo()->query("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_NUM));
        sort($rows);
        $out[$t] = count($rows) . ' ' . sha1(implode("\n", $rows));
    }
    return $out;
}

/** @return array<string,string> how each table is made, with its next number */
function structure(): array
{
    $out = [];
    foreach (Db::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $out[$t] = (string) Db::pdo()->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    }
    return $out;
}

/** Every report, and what the matching check says. @return array<string,mixed> */
function reports(): array
{
    [$from, $to] = Db::pdo()->query('SELECT DATE(MIN(created_at)), DATE(MAX(created_at)) FROM orders')->fetch(PDO::FETCH_NUM);
    $p = between($from, $to);
    addsUp($p, 'sales');
    loyaltyAddsUp($p, 'loyalty');
    same([], LoyaltyService::mismatches(), 'points');
    same([], LoyaltyService::cardMismatches(), 'sticker cards');
    $check = array_column(Reconciliation::forPeriod($p), 'text');
    same([], array_values(array_diff($check, ['Picked up, but no payment is recorded.'])), 'the matching check');
    return ['from' => $from, 'to' => $to, 'sales' => Sales::forPeriod($p), 'items' => Items::forPeriod($p), 'times' => PrepTimes::forPeriod($p), 'loyalty' => Loyalty::forPeriod($p), 'check' => $check];
}

/** Runs one of the scripts as a person would. @return array{0:int, 1:string} exit code and everything it said */
function run(string $script, string ...$with): array
{
    $p = started($script, ...$with);
    return finished($p);
}

/** @return array{0:resource, 1:resource} */
function started(string $script, string ...$with): array
{
    $out = tmpfile();
    $p = proc_open([PHP_BINARY, dirname(__DIR__) . "/scripts/$script.php", ...$with], [['pipe', 'r'], $out, $out], $pipes);
    fclose($pipes[0]);
    return [$p, $out];
}

/** @param array{0:resource, 1:resource} $p @return array{0:int, 1:string} */
function finished(array $p): array
{
    while (($s = proc_get_status($p[0]))['running']) {
        usleep(5000);
    }
    rewind($p[1]);
    return [$s['exitcode'], trim((string) stream_get_contents($p[1]))];
}

/** Where "make" says the backup is. */
function madeIn(array $r): string
{
    truthy($r[0] === 0 && preg_match('/^Made and checked: (.+)$/m', $r[1], $m) === 1, "make: $r[1]");
    return trim($m[1]);
}

function sale(?int $customer, array $items, bool $handOver = true, ?array $reward = null): int
{
    $r = OrderService::place(linesOf($items), ['name' => '', 'phone' => '', 'note' => '', 'pickup' => Clock::now()->format('Y-m-d H:i')], aKey(), $customer, null, 'pickup', ['user_id' => 3, 'device_id' => null, 'payment' => GCASH, 'hand_over' => $handOver], $reward);
    truthy($r['order'] !== null, (string) $r['error']);
    return (int) $r['order']['id'];
}

function cleared(string $dir): void
{
    foreach (glob("$dir/{,.}*", GLOB_BRACE) ?: [] as $f) {
        if (!in_array(basename($f), ['.', '..'], true)) {
            is_dir($f) ? cleared($f) : unlink($f);
        }
    }
    is_dir($dir) && rmdir($dir);
}

/** The month of cafe.php (sales, refunds, voids, an order of every kind) with everything else a table can hold. @return array<string,mixed> */
function monthCafe(): array
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/browser/cafe.php', 'full'], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $c = json_decode((string) stream_get_contents($pipes[1]), true);
    same(0, proc_close($p), 'the month was made');
    [$owner, $me] = [$c['team']['owner'], $c['team']['cashier']];
    $code = basename($c['links']['invite']);
    $c['friend'] = friendWith($code, 'friend@example.test', '0918 222 2222', 'Fia Santos');
    sale($c['friend'], DRINKS_4);
    same('counted', invitationOf($c['friend'])['state'], 'the friend and Ana got their points');
    $c['gone'] = friendWith($code, 'gone@example.test', '0918 333 3333', 'Gil Ramos');
    sale($c['gone'], DRINKS_4);
    Customers::delete($c['gone'], 'customer asked');
    for ($n = 0; $n < 3; $n++) { // more than one full card, one of them used
        sale($c['ana'], DRINKS_4);
    }
    $card = readyCards($c['ana'])[0];
    $r = OrderService::place(linesOf(DRINKS_4), ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => Clock::now()->modify('+20 minutes')->format('Y-m-d H:i')], aKey(), $c['ana'], null, 'pickup', null, ['id' => Campaigns::cardReward($card, $c['ana'])['id'], 'code' => null, 'card' => $card]);
    truthy($r['order'] !== null, (string) $r['error']);
    openCode($c['ana']);
    $pdo = Db::pdo();
    $pdo->exec("INSERT INTO login_attempts (email, ip, succeeded) VALUES ('someone@example.test', '203.0.113.5', 0)");
    $pdo->exec("INSERT INTO order_attempts (ip) VALUES ('203.0.113.5')");
    foreach (['leaves', 'stops'] as $n => $who) { // two who change something after the backup
        $c[$who] = Customers::create("$who@example.test", ['name' => ucfirst($who) . ' Cruz', 'phone' => "0918 444 000$n", 'marketing' => true], CUSTOMER_PW);
        wants($c[$who], ['points_messages', 'news_in_account', 'news_by_email', 'reminder_emails']);
        sale($c[$who], DRINKS_4);
    }
    $c['waiting'] = publishNews($owner, ['title' => 'Late opening on Sunday', 'last_day' => Clock::now()->modify('+9 days')->format('Y-m-d')]);
    $sent = \Tto\News\News::email($c['waiting'], $owner);
    same(true, $sent['ok'], $sent['message'] ?? '');
    same(3, Deliveries::ofNews($c['waiting'])['waiting'], 'emails are waiting');
    $c['temp'] = Users::create('Temp Reyes', 'temp@example.test', 'team-password-123', 'staff');
    asRole($c['temp'], 'cashier');
    Devices::register('Counter', 'pos', $owner);
    $img = imagecreatetruecolor(600, 400);
    imagefill($img, 0, 0, imagecolorallocate($img, 120, 80, 40));
    imagejpeg($img, WORK . '/photo.jpg');
    $photo = Photo::store(['name' => 'photo.jpg', 'type' => 'image/jpeg', 'tmp_name' => WORK . '/photo.jpg', 'error' => UPLOAD_ERR_OK, 'size' => filesize(WORK . '/photo.jpg')], false);
    $c['photo'] = (string) ($photo['path'] ?? '');
    $c['hash'] = hash_file('sha256', TTO_PUBLIC . '/' . $c['photo']);
    $pdo->prepare("UPDATE products SET photo_path = ? WHERE name = 'Café Mocha'")->execute([$c['photo']]);
    return $c;
}

$wrong = 0;
$cafe = [];

function step(string $name, callable $fn): void
{
    global $wrong;
    $from = microtime(true);
    try {
        $more = $fn();
        printf("  ok      %s (%.1f s)%s\n", $name, microtime(true) - $from, is_string($more) ? "\n          $more" : '');
    } catch (Throwable $e) {
        $wrong++;
        echo "  WRONG   $name\n          " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    }
}

/** Backs up the first, loads it in the second, and compares the two. Nothing may be happening in the first. */
function samePlace(): string
{
    on('first');
    $before = everything();
    $from = microtime(true);
    $b = madeIn(run('backup', 'make', BACKUPS, '--settings=' . settingsOf('first')));
    $made = microtime(true) - $from;
    $mb = filesize("$b/database.sql") / 1048576;
    [$rows, $how, $reports] = [everything(), structure(), reports()];
    same($before, $rows, 'making a backup changes nothing');
    on('second');
    emptied();
    $from = microtime(true);
    Backup::load($b);
    $loaded = microtime(true) - $from;
    same($rows, everything(), 'every row of every table');
    same($how, structure(), 'every table is made the same way, with the same next number');
    same($reports, reports(), 'every report');
    return sprintf('%d tables, %d rows, %d orders, reports of %s to %s; %.1f MB, made in %.1f s, loaded and compared in %.1f s', count($rows), array_sum(array_map('intval', $rows)), (int) $rows['orders'], $reports['from'], $reports['to'], $mb, $made, $loaded);
}

$running = fopen(sys_get_temp_dir() . '/tto-restore.lock', 'c'); // shared by the parts that run now
flock($running, LOCK_SH);
settingsFiles();
cleared(BACKUPS);
mkdir(BACKUPS);

$part = $argv[1] ?? 'all';
if (!in_array($part, ['all', 'same', 'busy', 'mistakes', 'wrong', 'now'], true)) {
    fwrite(STDERR, "There is no part $part.\n");
    exit(1);
}
$does = static fn (string $p): bool => $part === 'all' || $part === $p;
if ($part === 'now') {
    step('what is there now is the same after a restore', static fn (): string => samePlace());
    goto finish;
}

echo "The café\n";
step('a month with something in every table', static function () use (&$cafe): string {
    on('first');
    $cafe = monthCafe();
    $empty = array_keys(array_filter(everything(), static fn (string $v): bool => str_starts_with($v, '0 ')));
    same([], $empty, 'tables without a row');
    return count(everything()) . ' tables';
});
if ($wrong) {
    goto finish;
}
$backup = null;

if ($does('same')) {
    echo "Backup and restore\n";
    step('restored on the other server, everything is the same', static fn (): string => samePlace());

    echo "The restored café is used again\n";
    step('a backup of it', static function () use (&$backup): void {
        on('first');
        $backup = madeIn(run('backup', 'make', BACKUPS, '--settings=' . settingsOf('first')));
    });

    step('signing in with the old passwords and tablet, then an order is placed, paid and collected', static function () use (&$cafe, &$backup): string {
        on('second');
        emptied();
        $r = run('backup', 'restore', $backup, '--settings=' . settingsOf('second'), '--old=' . settingsOf('first'));
        same(0, $r[0], $r[1]);
        $cookies = Devices::$testCookies; // the tablet was registered before the backup
        newVisitor();
        $r = accountPost('/account/login', ['email' => 'ana@example.test', 'password' => CUSTOMER_PW]);
        same(303, $r->status, 'Ana signs in');
        $points = balanceOf($cafe['ana']);
        Cart::add(pid('Caramel Macchiato'), 'iced', [], 1, '');
        get('/order');
        $lines = Cart::priced()['lines'];
        $r = post('/order', ['shown' => array_combine(array_column($lines, 'key'), array_map([Cart::class, 'shownValue'], $lines)), 'checkout_key' => (string) \Tto\Auth\Session::get('_checkout_key'), 'name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'pickup' => \Tto\Order\Pickup::slots(Clock::now())[1]['value'], 'note' => '']);
        same(303, $r->status, 'the order is placed');
        $o = \Tto\Order\Orders::findByToken(basename($r->headers['Location']));
        $id = (int) $o['id'];
        newVisitor();
        Devices::$testCookies = $cookies;
        same(303, post('/team/login', ['email' => 'cashier@example.test', 'password' => $cafe['team_password']])->status, 'the cashier signs in');
        same(200, get('/pos')->status, 'the tablet still works');
        foreach ([['new', 'preparing'], ['preparing', 'ready']] as [$a, $b]) {
            same(true, OrderService::changeStatus($id, $a, $b, 'team', $cafe['team']['kitchen'], 'orders_screen')['ok']);
        }
        $r = staffPost("/pos/orders/$id/pay", ['key' => aKey(), 'total' => (string) $o['total'], 'method' => 'cash', 'cash_given' => '1000', 'hand_over' => '1']);
        truthy(in_array($r->status, [200, 303], true), 'paid');
        if (statusOf($id) !== 'picked_up') {
            same(true, OrderService::changeStatus($id, 'ready', 'picked_up', 'team', $cafe['team']['cashier'], 'orders_screen')['ok'], 'collected');
        }
        same(['picked_up', 'paid'], array_values(Db::pdo()->query("SELECT status, payment_status FROM orders WHERE id = $id")->fetch()));
        truthy(balanceOf($cafe['ana']) > $points, 'Ana got her points');
        newVisitor();
        same(303, post('/team/login', ['email' => 'owner@example.test', 'password' => $cafe['team_password']])->status, 'the owner signs in');
        foreach (['/admin', '/admin/reports', '/admin/activity', '/admin/news', '/admin/team', '/admin/menu'] as $page) {
            same(200, get($page)->status, $page);
        }
        truthy(str_contains(get('/admin/activity')->body, 'emails off'), 'the activity page shows the last steps');
        reports();
        return "{$o['order_number']}: placed, prepared, paid, collected, points given; the reports and the matching check agree";
    });
}

if ($does('busy')) {
    echo "While orders come in\n";
    step('five backups while orders come in: each is the café exactly as it was at one moment', static function (): string {
        $during = [];
        for ($n = 0; $n < 5; $n++) {
            on('first');
            $moments = [everything()];
            $p = started('backup', 'make', BACKUPS, '--settings=' . settingsOf('first'));
            for ($i = 0; proc_get_status($p[0])['running']; $i++) { // each of these is saved in one go
                match ($i % 4) {
                    0 => $GLOBALS['last'] = sale(null, [['Butter Croissant', null, 1 + $i % 3]], false),
                    1 => PaymentService::refund(paymentOf($GLOBALS['last']), 1000, 'quality', '', false, aKey(), 2),
                    2 => OrderService::changeStatus($GLOBALS['last'], 'new', 'preparing', 'team', 4, 'kitchen'),
                    3 => sale(1, [['Café Americano', 'hot', 2]]),
                };
                $moments[] = everything();
            }
            $b = madeIn(finished($p));
            on('second');
            emptied();
            Backup::load($b);
            $at = array_search(everything(), $moments, true);
            truthy($at !== false, 'backup ' . ($n + 1) . ' is no moment of the ' . count($moments));
            reports();
            $during[] = "$at of " . (count($moments) - 1);
            cleared($b);
            sleep(1); // backups are named after the second
        }
        truthy(array_filter($during, static fn (string $d): bool => (int) $d > 0 && (int) $d < (int) substr($d, strpos($d, 'of ') + 3)) !== [], 'orders came in both before and after the moment');
        return 'changes saved before the moment, of all during the backup: ' . implode(', ', $during);
    });
}

if ($does('mistakes')) {
    echo "What a restore brings back by mistake\n";
    $numbers = [];
    step('the backup, and then a day goes on: deleted, sent, stopped, sent home, and more orders', static function () use (&$cafe, &$backup, &$numbers): string {
        on('first');
        $backup = madeIn(run('backup', 'make', BACKUPS, '--settings=' . settingsOf('first')));
        Mailer::$outbox = [];
        $r = Deliveries::sendNews($cafe['waiting']);
        same([3, 0], [$r['sent'], $r['left']], 'the waiting emails went out');
        Customers::delete($cafe['leaves'], 'customer asked');
        Consent::set($cafe['stops'], ['news_by_email' => false, 'reminder_emails' => false], 'messages_page');
        Users::setActive($cafe['temp'], false);
        $old = (int) Db::pdo()->query("SELECT id FROM devices WHERE name = 'Old counter tablet'")->fetchColumn();
        same(true, Devices::revoke($old, 1));
        Users::setPassword($cafe['team']['kitchen'], 'another-password-456');
        for ($n = 0; $n < 4; $n++) {
            $numbers[] = sprintf('TTO-%04d', sale(null, [['Butter Croissant', null, 1]]));
        }
        Photo::deleteUploaded($cafe['photo']);
        truthy(!is_file(TTO_PUBLIC . '/' . $cafe['photo']), 'the photo is gone too');
        return 'given out after the backup: ' . implode(', ', $numbers);
    });

    step('without the last steps they really are back: the mistake that the steps are for', static function () use (&$cafe, &$backup, &$numbers): string {
        on('second');
        emptied();
        Backup::load($backup);
        truthy(Customers::find($cafe['leaves']) !== null, 'the deleted customer is back');
        Mailer::$outbox = [];
        same(3, Deliveries::sendNews($cafe['waiting'])['sent'], 'the same three emails go out again');
        truthy(in_array(sprintf('TTO-%04d', sale(null, [['Butter Croissant', null, 1]])), $numbers, true), 'a number is given out twice');
        return 'one account back, 3 emails sent twice, one order number given out twice';
    });

    step('restore with the old database at hand puts all of it right', static function () use (&$cafe, &$backup, &$numbers): string {
        on('first');
        $old = everything();
        on('second');
        emptied();
        Photo::deleteUploaded($cafe['photo']);
        $r = run('backup', 'restore', $backup, '--settings=' . settingsOf('second'), '--old=' . settingsOf('first'));
        same(0, $r[0], $r[1]);
        foreach (['Emails are off, and 3 waiting ones', '1 deleted customer account was', '1 customer who had stopped', '1 team member and 1 tablet.', '1 team member has the password', '4 orders are only in the old'] as $said) {
            truthy(str_contains($r[1], $said), "it says \"$said\": $r[1]");
        }
        same(null, Customers::find($cafe['leaves']), 'the account is gone again');
        foreach (['Leaves Cruz', 'leaves@example.test', '0918 444 0000'] as $mine) { // looked for in the whole database
            same([], savedWhere([$mine]), "$mine is nowhere");
        }
        same([false, false, true], [Consent::of($cafe['stops'])['news_by_email'], Consent::of($cafe['stops'])['reminder_emails'], Consent::of($cafe['stops'])['news_in_account']], 'what was stopped, and only that');
        same(0, (int) Users::find($cafe['temp'])['is_active'], 'the team member has no access');
        same(1, (int) Db::pdo()->query("SELECT COUNT(*) FROM devices WHERE name = 'Old counter tablet' AND revoked_at IS NOT NULL")->fetchColumn(), 'nor the tablet');
        same('0', Settings::get('optional_emails'), 'emails are off');
        Mailer::$outbox = [];
        same(0, Deliveries::sendNews($cafe['waiting'])['sent'], 'nothing goes out');
        same(true, Deliveries::switch(true, 1)['ok']);
        same(0, Deliveries::sendNews($cafe['waiting'])['sent'], 'also not when emails are on again');
        same([], Mailer::$outbox, 'no email at all');
        Deliveries::switch(false, 1);
        truthy(is_file(TTO_PUBLIC . '/' . $cafe['photo']) && is_file(TTO_PUBLIC . '/uploads/menu/thumb/' . basename($cafe['photo'])), 'the photo is back');
        reports();
        $now = everything();
        $r = run('backup', 'after', '--settings=' . settingsOf('second'), '--old=' . settingsOf('first'));
        same(0, $r[0], $r[1]);
        same($now, everything(), 'the last steps a second time change nothing');
        $n = sprintf('TTO-%04d', sale(null, [['Butter Croissant', null, 1]]));
        truthy($n > max($numbers), "the next order is $n");
        on('first');
        same($old, everything(), 'the old database was only read');
        return "the next order is $n, after " . max($numbers);
    });

    step('an account made after a restore is never taken for a deleted one', static function () use (&$cafe, &$backup): void {
        on('second');
        emptied();
        $restore = ['restore', $backup, '--settings=' . settingsOf('second'), '--old=' . settingsOf('first')];
        $r = run('backup', ...$restore);
        same(0, $r[0], $r[1]);
        $new = Customers::create('new@example.test', ['name' => 'New Customer', 'phone' => '', 'marketing' => false], CUSTOMER_PW);
        $after = ['after', ...array_slice($restore, 2)];
        $r = run('backup', ...$after);
        same(0, $r[0], $r[1]);
        truthy(Customers::find($new) !== null, 'still there');
        sale(null, [['Butter Croissant', null, 1]]);
        $now = everything();
        $r = run('backup', ...$after);
        truthy($r[0] === 1 && str_contains($r[1], 'already took orders'), "once the site took an order, the last steps are refused: $r[1]");
        same($now, everything(), 'and nothing was changed');
    });

    step('restore when the old database is lost', static function () use (&$backup, &$numbers): string {
        on('second');
        emptied();
        $r = run('backup', 'restore', $backup, '--settings=' . settingsOf('second'), '--without-old');
        same(0, $r[0], $r[1]);
        truthy(str_contains($r[1], "The old database wasn't read"), $r[1]);
        $n = sprintf('TTO-%04d', sale(null, [['Butter Croissant', null, 1]]));
        truthy($n > max($numbers), 'no number twice');
        same('0', Settings::get('optional_emails'), 'emails are off');
        return "the next order is $n";
    });
}

if ($does('wrong')) {
    echo "When things go wrong\n";
    step('a backup of it', static function () use (&$backup): void {
        on('first');
        $backup = madeIn(run('backup', 'make', BACKUPS, '--settings=' . settingsOf('first')));
    });

    step('a damaged backup is noticed before anything is changed', static function () use (&$backup): string {
        on('second');
        emptied();
        $copy = BACKUPS . '/damaged';
        $photo = array_values(array_filter(array_keys(Backup::check($backup)['files']), static fn (string $f): bool => str_starts_with($f, 'photos/')))[0];
        $middle = static function (string $f): void {
            $h = fopen($f, 'r+b');
            fseek($h, intdiv(filesize($f), 2));
            $c = fread($h, 1);
            fseek($h, -1, SEEK_CUR);
            fwrite($h, chr(ord($c) ^ 1));
            fclose($h);
        };
        $cut = static function (string $f, int $to): void {
            $h = fopen($f, 'r+b');
            ftruncate($h, $to);
            fclose($h);
        };
        $damage = [
            'one letter of the database changed' => static fn () => $middle("$copy/database.sql"),
            'the database cut in half' => static fn () => $cut("$copy/database.sql", intdiv(filesize("$copy/database.sql"), 2)),
            'the last 100 letters missing' => static fn () => $cut("$copy/database.sql", filesize("$copy/database.sql") - 100),
            'the database empty' => static fn () => $cut("$copy/database.sql", 0),
            'no database' => static fn () => unlink("$copy/database.sql"),
            'a changed photo' => static fn () => $middle("$copy/$photo"),
            'a missing photo' => static fn () => unlink("$copy/$photo"),
            'no settings' => static fn () => unlink("$copy/settings.php"),
            'no list of contents' => static fn () => unlink("$copy/contents.json"),
            'half a list of contents' => static fn () => $cut("$copy/contents.json", 200),
        ];
        foreach ($damage as $what => $do) {
            cleared($copy);
            mkdir("$copy/photos/thumb", 0700, true);
            foreach ([...array_keys(Backup::check($backup)['files']), 'contents.json'] as $f) {
                copy("$backup/$f", "$copy/$f");
            }
            same(0, run('backup', 'check', $copy)[0], 'the copy itself is good');
            $do();
            foreach ([['check', $copy], ['restore', $copy, '--settings=' . settingsOf('second'), '--old=' . settingsOf('first')]] as $with) {
                $r = run('backup', ...$with);
                truthy($r[0] === 1 && preg_match('/damaged|isn\'t a finished backup/', $r[1]) === 1, "$what, $with[0]: $r[1]");
            }
            same([], Db::pdo()->query('SHOW TABLES')->fetchAll(), "$what: the new database is still empty");
        }
        cleared($copy);
        return count($damage) . ' kinds of damage, each refused by "check" and by "restore"';
    });

    step('a mistake in the command changes nothing', static function () use (&$backup): string {
        on('first');
        $before = everything();
        $other = WORK . '/other-key.php';
        file_put_contents($other, str_replace(TEST_KEY, strrev(TEST_KEY), (string) file_get_contents(settingsOf('second'))));
        $second = '--settings=' . settingsOf('second');
        $first = settingsOf('first');
        foreach ([
            "isn't empty" => ['restore', $backup, "--settings=$first", '--without-old'],
            'the same database' => ['restore', $backup, "--settings=$first", "--old=$first"],
            'another REFERRAL_KEY' => ['restore', $backup, "--settings=$other", "--old=$first"],
            'Say --settings=FILE' => ['restore', $backup, $second],
            "isn't something this script knows" => ['restore', $backup, $second, '--force'],
            'outside the website and the project' => ['make', dirname(__DIR__), "--settings=$first"],
            'There is no folder' => ['make', WORK . '/nowhere', "--settings=$first"],
        ] as $said => $with) {
            $r = run('backup', ...$with);
            truthy($r[0] === 1 && str_contains($r[1], $said), implode(' ', $with) . ": $r[1]");
        }
        $r = run('migrate', '--statsu');
        truthy($r[0] === 1 && str_contains($r[1], 'Nothing was changed'), "migrate: $r[1]");
        unlink($other);
        same($before, everything());
        return '8 mistakes, each refused with a reason';
    });

    step('an upgrade that breaks halfway, and going back to the backup', static function () use (&$cafe): string {
        on('first');
        $backup = madeIn(run('backup', 'make', BACKUPS, '--settings=' . settingsOf('first')));
        [$rows, $how, $reports] = [everything(), structure(), reports()];
        $dir = WORK . '/upgrades';
        cleared($dir);
        mkdir($dir);
        foreach (glob(TTO_PUBLIC . '/migrations/*.sql') as $f) {
            copy($f, "$dir/" . basename($f));
        }
        // Three changes. The second can't work, and the first can't be taken back by itself.
        file_put_contents("$dir/9999_breaks.sql", "ALTER TABLE orders DROP COLUMN channel;\n\nUPDATE orders SET no_such_column = 1;\n\nCREATE TABLE never_made (id INT);\n");
        $upgrade = new Migrator(Db::pdo(), $dir);
        $stopped = [];
        foreach ([1, 2] as $_) { // trying again doesn't help either
            try {
                $upgrade->migrate();
            } catch (PDOException $e) {
                $stopped[] = $e->getMessage();
            }
        }
        same(2, count($stopped), 'both tries stop');
        truthy(!in_array('9999_breaks.sql', $upgrade->applied(), true), 'it isn\'t marked as done');
        truthy($how !== structure(), 'the database is half upgraded');
        $broken = false;
        try {
            sale(null, [['Butter Croissant', null, 1]]);
        } catch (Throwable) {
            $broken = true;
        }
        truthy($broken, 'and the café can\'t sell');
        on('second');
        emptied();
        $r = run('backup', 'restore', $backup, '--settings=' . settingsOf('second'), '--old=' . settingsOf('first'));
        same(0, $r[0], $r[1]);
        $back = everything();
        foreach (['settings', 'email_deliveries', 'audit_logs'] as $t) { // emails are switched off by the last steps
            unset($back[$t], $rows[$t]);
        }
        same($rows, $back, 'every row from before the upgrade');
        same(array_map(static fn (string $s): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $s), $how), array_map(static fn (string $s): string => (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', $s), structure()), 'every table as before');
        same($reports, reports(), 'every report');
        sale(null, [['Butter Croissant', null, 1]]);
        cleared($dir);
        return 'the café sells again, with everything from before the upgrade';
    });

    step('no settings file: the site is closed, and says nothing about itself', static function (): string {
        Config::load('', WORK . '/no-such-file');
        Db::reset();
        \Tto\Auth\Session::reset();
        foreach (['/', '/menu', '/order', '/team/login'] as $path) {
            $r = App::handle(new Request('GET', $path));
            truthy(!preg_match('/DB_|SQLSTATE|\.php/', $r->body), "$path gives nothing away");
            $seen[] = "$path $r->status";
        }
        return implode(', ', $seen);
    });
}

finish:
Photo::deleteUploaded($cafe['photo'] ?? null);
flock($running, LOCK_UN);
if (isset($cafe['hash']) && flock($running, LOCK_EX | LOCK_NB)) { // the last part takes along the same picture of the others, which its restores put back
    foreach (glob(TTO_PUBLIC . '/uploads/menu/*.jpg') ?: [] as $f) {
        hash_file('sha256', $f) === $cafe['hash'] && Photo::deleteUploaded('uploads/menu/' . basename($f));
    }
}
cleared(BACKUPS);
array_map('unlink', array_filter([settingsOf('first'), settingsOf('second'), WORK . '/photo.jpg'], 'is_file'));
echo $wrong ? "$wrong wrong\n" : "Nothing wrong\n";
exit($wrong ? 1 : 0);
