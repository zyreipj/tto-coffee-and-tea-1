<?php
/**
 * Phase 10, Part F: scripts/backup.php (docs/BACKUP.md) with one database, which is emptied between the backup and the restore.
 * tests/restore.php does the same from one server to another, with a whole month and orders coming in.
 */
declare(strict_types=1);

use Tto\Auth\Users;
use Tto\Clock;
use Tto\Config;
use Tto\Customer\Consent;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Mail\Deliveries;
use Tto\Mail\Mailer;
use Tto\Referral\Referrals;
use Tto\Settings;

require_once dirname(__DIR__) . '/scripts/backup.php';

/** A folder for backups, and a settings file for the test database. @return array{0:string, 1:string, 2:callable(): void} the third removes them */
function backupPlace(): array
{
    $dir = str_replace('\\', '/', sys_get_temp_dir()) . '/tto-backup-' . bin2hex(random_bytes(6));
    mkdir($dir);
    mkdir("$dir/site-photos"); // not the site's own folder: other shares of the suite use it at the same moment
    Backup::$photos = "$dir/site-photos";
    $all = ['REFERRAL_KEY' => TEST_KEY];
    foreach (['HOST', 'PORT', 'NAME', 'USER', 'PASS'] as $k) {
        $all["DB_$k"] = (string) Config::get("DB_$k");
    }
    file_put_contents("$dir/site.php", '<?php return ' . var_export($all, true) . ';');
    Config::set('REFERRAL_KEY', TEST_KEY);
    return [$dir, "$dir/site.php", static function () use ($dir): void {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir((string) $f) : unlink((string) $f);
        }
        rmdir($dir);
        Backup::$photos = TTO_PUBLIC . '/uploads/menu';
    }];
}

/** What it says when it refuses. */
function backupRefuses(callable $fn): string
{
    try {
        $fn();
    } catch (BackupProblem $e) {
        return $e->getMessage();
    }
    throw new RuntimeException('expected a refusal');
}

check('BACKUP: complete or nothing, outside the website, and every kind of damage is noticed before anything changes', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    safeCafe();
    [$dir, $settings, $done] = backupPlace();
    $photo = "$dir/site-photos/" . bin2hex(random_bytes(12)) . '.jpg';
    file_put_contents($photo, 'a photo');
    try {
        $saved = savedNow();
        foreach ([TTO_PUBLIC, TTO_PUBLIC . '/uploads/menu', dirname(TTO_PUBLIC) . '/docs'] as $inside) {
            truthy(str_contains(backupRefuses(static fn () => Backup::make($inside, $settings)), 'outside the website'), $inside);
        }
        mkdir("$dir/public_html");
        truthy(str_contains(backupRefuses(static fn () => Backup::make("$dir/public_html", $settings)), 'outside the website'), 'a website folder on a server');
        $pass = Config::get('DB_PASS');
        Config::set('DB_PASS', 'wrong');
        backupRefuses(static fn () => Backup::make($dir, $settings));
        Config::set('DB_PASS', (string) $pass);
        same([], glob("$dir/tto-*"), 'half a backup isn\'t kept');

        $b = Backup::make($dir, $settings);
        same($saved, savedNow(), 'making one changes nothing');
        $files = array_keys(Backup::check($b)['files']);
        truthy(in_array('photos/' . basename($photo), $files, true) && in_array('settings.php', $files, true) && in_array('database.sql', $files, true), 'the database, the photos and the settings');
        foreach (['database.sql', 'settings.php', 'photos/' . basename($photo), 'contents.json'] as $f) {
            $was = (string) file_get_contents("$b/$f");
            foreach (['cut' => substr($was, 0, intdiv(strlen($was), 2)), 'changed' => $f === 'contents.json' ? str_replace('database.sql', 'database.sqk', $was) : substr($was, 0, -1) . chr(ord($was[-1]) ^ 1), 'gone' => null] as $how => $now) {
                $now === null ? unlink("$b/$f") : file_put_contents("$b/$f", $now);
                truthy((bool) preg_match('/damaged|isn\'t a finished backup/', backupRefuses(static fn () => Backup::load($b))), "$f $how");
                file_put_contents("$b/$f", $was);
            }
        }
        truthy(str_contains(backupRefuses(static fn () => Backup::load($b)), "isn't empty"), 'a good backup never replaces a café');
        same($saved, savedNow(), 'nothing changed');
        emptyTestDatabase();
        Config::set('REFERRAL_KEY', strrev(TEST_KEY));
        truthy(str_contains(backupRefuses(static fn () => Backup::load($b)), 'another REFERRAL_KEY'), 'the key belongs to the backup');
        same([], Db::pdo()->query('SHOW TABLES')->fetchAll(), 'still empty');
    } finally {
        $done();
        newsEnds();
        Config::set('REFERRAL_KEY', TEST_KEY);
    }
});

check('RESTORE: everything is back, and the last steps undo what a restore brings back by mistake', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    $pdo = Db::pdo();
    $stops = Customers::create('stops@example.test', ['name' => 'Stella Uy', 'phone' => '', 'marketing' => true], CUSTOMER_PW);
    wants($stops, ['news_by_email', 'news_in_account']);
    $leaves = Customers::create('leaves@example.test', ['name' => 'Leo Tan', 'phone' => '', 'marketing' => true], CUSTOMER_PW);
    $news = publishNews($c['me'], ['title' => 'Late opening']);
    same(true, \Tto\News\News::email($news, $c['me'])['ok']);
    $waiting = Deliveries::ofNews($news)['waiting'];
    truthy($waiting >= 2, 'emails are waiting');
    $temp = Users::create('Temp Reyes', 'temp@tto.test', 'role-password-123', 'staff');
    $tablet = (int) $pdo->query("SELECT id FROM devices WHERE name = 'Bar'")->fetchColumn();
    [$dir, $settings, $done] = backupPlace();
    $photo = "$dir/site-photos/" . bin2hex(random_bytes(12)) . '.jpg';
    file_put_contents($photo, 'a photo');
    try {
        $saved = savedNow();
        $b = Backup::make($dir, $settings);
        unlink($photo);

        // The day goes on after the backup.
        Mailer::$outbox = [];
        same($waiting, Deliveries::sendNews($news)['sent']);
        Customers::delete($leaves, 'customer asked');
        Consent::set($stops, ['news_by_email' => false], 'messages_page');
        Users::setActive($temp, false);
        Devices::revoke($tablet, $c['me']);
        $last = memberOrder(null, $c['me'], 'new', [['Butter Croissant', null, 1]], false);
        $since = Backup::since();

        emptyTestDatabase();
        same(true, Backup::load($b)['ready']);
        same($saved, savedNow(), 'every table is as it was');
        same('a photo', file_get_contents($photo), 'and the photo');
        $said = implode("\n", Backup::after($since));
        Mailer::$outbox = [];
        same(true, Deliveries::switch(true, $c['me'])['ok'], 'they had been switched off');
        same([0, []], [Deliveries::sendNews($news)['sent'], Mailer::$outbox], 'nobody gets an email twice');
        same(null, Customers::find($leaves), 'the deleted account is gone again');
        same([], savedWhere(['leaves@example.test', 'Leo Tan']), 'in every table');
        same([false, true], [Consent::of($stops)['news_by_email'], Consent::of($stops)['news_in_account']], 'stopped again, and only that');
        same(0, (int) Users::find($temp)['is_active'], 'no access for who left');
        same(1, (int) $pdo->query("SELECT COUNT(*) FROM devices WHERE id = $tablet AND revoked_at IS NOT NULL")->fetchColumn(), 'nor for the tablet');
        truthy(str_contains($said, "$waiting waiting ones") && str_contains($said, '1 deleted customer account') && str_contains($said, '1 order is only'), $said);
        $now = savedNow();
        Backup::after($since);
        Deliveries::switch(false, $c['me']);
        same(array_diff_key($now, array_flip(['settings', 'audit_logs'])), array_diff_key(savedNow(), array_flip(['settings', 'audit_logs'])), 'a second time changes nothing more');
        $new = Customers::create('new@example.test', ['name' => 'New', 'phone' => '', 'marketing' => false], CUSTOMER_PW);
        truthy($new > $leaves, 'no account number twice');
        $next = memberOrder(null, $c['me'], 'new', [['Butter Croissant', null, 1]], false);
        same($last + 1, $next, 'no order number twice');
        truthy(str_contains(backupRefuses(static fn () => Backup::after($since)), 'already took orders'), 'not once the site is open');

        emptyTestDatabase();
        Backup::load($b);
        $newest = (int) $pdo->query('SELECT MAX(id) FROM orders')->fetchColumn();
        foreach ([1, 2] as $_) { // twice doesn't leave out twice as many
            truthy(str_contains(implode("\n", Backup::after(null)), "The old database wasn't read"), 'says what is left to do by hand');
        }
        same($newest + 1 + Backup::AHEAD, memberOrder(null, $c['me'], 'new', [['Butter Croissant', null, 1]], false), 'without the old database, a safe distance');
        same('0', Settings::get('optional_emails'));
    } finally {
        $done();
        newsEnds();
    }
});

check('RESTORE with the right REFERRAL_KEY: a friend who was rewarded and left is still known, with another key not', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $ben = friendWith($code);
    orderOf($ben, $me, 200);
    same('counted', invitationOf($ben)['state']);
    Customers::delete($ben, 'customer asked');
    [$dir, $settings, $done] = backupPlace();
    try {
        $b = Backup::make($dir, $settings);
        foreach ([TEST_KEY => 'refused', strrev(TEST_KEY) => 'counted'] as $key => $state) {
            emptyTestDatabase();
            Config::set('REFERRAL_KEY', TEST_KEY);
            Backup::load($b);
            Config::set('REFERRAL_KEY', (string) $key);
            $again = friendWith($code, 'ben@example.test', '0918 999 9999');
            orderOf($again, $me, 200);
            same($state, invitationOf($again)['state'], $key === TEST_KEY ? 'the same key' : 'another key: rewarded twice, so load() refuses it');
        }
    } finally {
        $done();
        Config::set('REFERRAL_KEY', TEST_KEY);
        dayEnds();
    }
});

check('BACKUP COMMANDS: a mistake is refused with a reason, and an upgrade script never takes a mistake for "go"', function () {
    $run = static function (string $script, string ...$with): array {
        $p = proc_open([PHP_BINARY, dirname(__DIR__) . "/scripts/$script.php", ...$with], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        $said = (string) stream_get_contents($pipes[1]);
        return [proc_close($p), $said];
    };
    foreach ([
        ['backup'], ['backup', 'make'], ['backup', 'delete', 'x'], ['backup', 'make', 'a', 'b'], ['backup', 'restore', 'x'], ['backup', 'check', 'x', '--force'],
        ['backup', 'restore', 'x', '--settings=a'], ['backup', 'restore', 'x', '--settings=a', '--old=b', '--without-old'], ['backup', 'after', '--without-old'], ['backup', 'check', __DIR__ . '/none'],
        ['migrate', '--statsu'], ['migrate', 'status'], ['migrate', '--settings=' . __DIR__ . '/none.php'],
    ] as $command) {
        [$code, $said] = $run(...$command);
        truthy($code === 1 && trim($said) !== '' && !str_contains($said, 'Stack trace') && !str_contains($said, 'Warning'), implode(' ', $command) . " gave $code: $said");
    }
    if (!useTestDatabase()) {
        return 'skip';
    }
    [, $settings, $done] = backupPlace();
    try {
        emptyTestDatabase();
        Db::pdo()->exec('CREATE TABLE orders (id VARCHAR(5))'); // so that 0005 stops after its first change
        [$code, $said] = $run('migrate', "--settings=$settings");
        truthy($code === 1 && str_contains($said, 'stopped halfway in 0005_create_orders.sql') && str_contains($said, 'go back to the backup'), "$code: $said");
        same('0004_seed_menu.sql', Db::pdo()->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn(), 'not marked as done');
        emptyTestDatabase();
        [$code, $said] = $run('migrate', "--settings=$settings");
        truthy($code === 0 && str_starts_with($said, 'Applied: 0001'), "$code: $said");
        same([1, true], [$run('backup', 'make', dirname($settings) . '/nowhere', "--settings=$settings")[0], $run('backup', 'make', dirname($settings), "--settings=$settings")[0] === 0], 'and a new, empty café can be backed up');
    } finally {
        $done();
    }
});
