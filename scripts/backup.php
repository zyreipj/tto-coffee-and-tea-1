<?php
/**
 * Backs up the café and puts a backup back. Command line only. All steps, in order: docs/BACKUP.md.
 *   php scripts/backup.php make FOLDER [--settings=FILE]                          a new backup in FOLDER, while the café is open
 *   php scripts/backup.php check BACKUP                                           is every file still there and unchanged?
 *   php scripts/backup.php restore BACKUP --settings=FILE --old=FILE              into the EMPTY database that --settings names
 *   php scripts/backup.php after --settings=FILE --old=FILE                       only the last steps of restore, for a database that was loaded in another way
 * --settings  the settings of the site (config.php or .env); without it make takes the site's own
 * --old       the settings of the database from before, to see what happened after the backup. It is only read. When it can't be read any more: --without-old
 * A backup has the database, the menu photos and the settings with REFERRAL_KEY, so it holds personal details and passwords:
 * keep it private. Nothing is ever replaced: a restore goes into a new database, and the site changes over when its settings do.
 */
declare(strict_types=1);

use Tto\Audit\Audit;
use Tto\Auth\Users;
use Tto\Config;
use Tto\Customer\Consent;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Migrator;
use Tto\Settings;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
defined('TTO_PUBLIC') || define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require_once TTO_PUBLIC . '/app/bootstrap.php';

/** What stops a backup or a restore, in words for the person who runs it. */
final class BackupProblem extends RuntimeException
{
}

final class Backup
{
    /** Their numbers are seen outside the database, or looked up in the old one, so none may be given out twice. */
    private const COUNTED = ['orders', 'customers', 'users', 'devices'];
    /** How many numbers are left out when the old database can't say how far it got. */
    public const AHEAD = 1000;
    /** Tests only: another folder of menu photos. */
    public static string $photos = TTO_PUBLIC . '/uploads/menu';

    /** The settings file that the site itself uses. */
    public static function ownSettings(): string
    {
        $server = Config::defaultServerFile();
        return is_file($server) ? $server : dirname(TTO_PUBLIC) . '/.env';
    }

    /** From now on, the database and settings of this file. */
    public static function open(string $settings): void
    {
        is_file($settings) || throw new BackupProblem("There is no settings file $settings.");
        str_ends_with($settings, '.php') ? Config::load($settings) : Config::load('', $settings);
        Db::reset();
        try {
            Db::pdo();
        } catch (Throwable) { // the database's own words can hold its user name
            throw new BackupProblem("The database of $settings doesn't answer. Check its DB_ settings.");
        }
    }

    /** @param string $settings the file that the settings in use came from @return string where the backup is */
    public static function make(string $folder, string $settings): string
    {
        $folder = realpath($folder) ?: throw new BackupProblem("There is no folder $folder.");
        for ($up = $folder; $up !== dirname($up); $up = dirname($up)) {
            if ($up === realpath(TTO_PUBLIC) || basename($up) === 'public_html' || file_exists("$up/.git")) {
                throw new BackupProblem("A backup holds personal details and passwords. Choose a folder outside the website and the project, not $folder.");
            }
        }
        $loose = Db::pdo()->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'")->fetchAll(PDO::FETCH_COLUMN);
        $loose === [] || throw new BackupProblem('These tables can change while they are copied: ' . implode(', ', $loose) . '.');
        umask(0077);
        $name = 'tto-' . date('Ymd-His');
        $part = "$folder/$name.unfinished";
        @mkdir($part) || throw new BackupProblem("Nothing can be written in $folder.");
        try {
            self::photos($part); // before and after the database, so every photo it names is there, also when the owner changes one meanwhile
            self::dump("$part/database.sql");
            self::photos($part);
            copy($settings, $part . '/settings.' . (str_ends_with($settings, '.php') ? 'php' : 'env'));
            $files = [];
            foreach (self::filesIn($part) as $f) {
                $files[$f] = ['bytes' => filesize("$part/$f"), 'sha256' => hash_file('sha256', "$part/$f")];
            }
            file_put_contents("$part/contents.json", json_encode(['made' => date('Y-m-d H:i:s'), 'upgrade' => self::upgrade(), 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            self::check($part);
            rename($part, "$folder/$name") || throw new BackupProblem("$part couldn't get its final name.");
        } catch (Throwable $e) {
            self::remove($part); // half a backup is no backup, and it holds personal details
            throw $e;
        }
        return str_replace('\\', '/', "$folder/$name");
    }

    /** Stops when anything is missing, changed or unfinished. @return array{made:string, upgrade:string, files:array<string,array{bytes:int, sha256:string}>} */
    public static function check(string $backup): array
    {
        $list = is_file("$backup/contents.json") ? json_decode((string) file_get_contents("$backup/contents.json"), true) : null;
        $bad = [];
        if (!is_array($list) || !isset($list['made'], $list['upgrade'], $list['files']['database.sql']) || !is_array($list['files']) || array_intersect(['settings.php', 'settings.env'], array_keys($list['files'])) === []) {
            throw new BackupProblem("$backup isn't a finished backup: its list of contents is missing or damaged. Use another backup.");
        }
        foreach ($list['files'] as $f => $was) {
            $bad[] = match (true) {
                !preg_match('#^(database\.sql|settings\.(php|env)|photos/(thumb/)?[\w.-]+)$#D', (string) $f) || str_contains((string) $f, '..') => "$f doesn't belong in a backup",
                !is_file("$backup/$f") => "$f is missing",
                filesize("$backup/$f") !== ($was['bytes'] ?? null) => "$f has another size",
                !hash_equals((string) ($was['sha256'] ?? ''), (string) hash_file('sha256', "$backup/$f")) => "$f was changed",
                default => null,
            };
        }
        $bad = array_filter($bad);
        $bad === [] || throw new BackupProblem('This backup is damaged: ' . implode('; ', $bad) . '. Nothing was changed. Use another backup.');
        return $list;
    }

    /**
     * Loads a backup into the empty database in use, and puts missing photos back. Everything is checked before the first change.
     * @return array{made:string, upgrade:string, ready:bool} ready: the site's files belong to this backup, so after() can follow
     */
    public static function load(string $backup): array
    {
        $list = self::check($backup);
        if (Db::pdo()->query('SHOW TABLES')->fetchAll() !== []) {
            throw new BackupProblem('The new database isn\'t empty. A backup only goes into an empty one, so nothing is ever replaced.');
        }
        $saved = isset($list['files']['settings.php']) ? (static fn (): array => require "$backup/settings.php")() : Config::parseEnv((string) file_get_contents("$backup/settings.env"));
        if (($saved['REFERRAL_KEY'] ?? '') !== (string) Config::get('REFERRAL_KEY', '')) {
            throw new BackupProblem('The new settings have another REFERRAL_KEY than the backup. Copy it from the settings in the backup, or friends who were invited before can be rewarded again.');
        }
        try {
            self::run('mariadb', [(string) Config::get('DB_NAME')], "$backup/database.sql", null);
        } catch (BackupProblem $e) {
            throw new BackupProblem($e->getMessage() . "\nThe new database is only half full, so don't use it. Empty it before you try again. The old one wasn't touched.");
        }
        $again = tempnam(sys_get_temp_dir(), 'tto');
        try { // what was loaded is written out again and compared, table by table
            self::dump($again);
            [$was, $is] = [self::rows("$backup/database.sql"), self::rows($again)];
        } finally {
            unlink($again);
        }
        $other = array_keys(array_diff_assoc($was, $is) + array_diff_assoc($is, $was));
        $other === [] || throw new BackupProblem('Loaded, but not the same as the backup: ' . implode(', ', $other) . '. Don\'t use this database.');
        foreach (array_keys($list['files']) as $f) {
            $to = self::$photos . substr($f, 6);
            if (str_starts_with($f, 'photos/') && !(is_file($to) && hash_file('sha256', $to) === $list['files'][$f]['sha256'])) {
                is_dir(dirname($to)) || mkdir(dirname($to), 0755, true);
                copy("$backup/$f", $to);
                chmod($to, 0644);
            }
        }
        return ['made' => $list['made'], 'upgrade' => $list['upgrade'], 'ready' => self::sameVersion()];
    }

    /** Reads in the database in use what happened after a backup and mustn't be undone by it. @return array<string,mixed> */
    public static function since(): array
    {
        $all = static fn (string $sql, int $how = PDO::FETCH_ASSOC): array => Db::pdo()->query($sql)->fetchAll($how);
        try {
            return [
                'next' => $all("SELECT TABLE_NAME, AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('" . implode("', '", self::COUNTED) . "')", PDO::FETCH_KEY_PAIR),
                'orders' => $all('SELECT id, public_token FROM orders', PDO::FETCH_KEY_PAIR),
                'deleted' => $all("SELECT subject_id, details FROM audit_logs WHERE action = 'customer.deleted'", PDO::FETCH_KEY_PAIR),
                'choices' => $all('SELECT * FROM customers', PDO::FETCH_UNIQUE),
                'team_off' => $all('SELECT id FROM users WHERE is_active = 0', PDO::FETCH_COLUMN),
                'tablets_off' => $all('SELECT id, revoked_by FROM devices WHERE revoked_at IS NOT NULL', PDO::FETCH_KEY_PAIR),
                'passwords' => $all('SELECT id, password_hash FROM users', PDO::FETCH_KEY_PAIR),
            ];
        } catch (PDOException) {
            throw new BackupProblem('The old database can\'t be read completely. Use --without-old, and do the steps for that in docs/BACKUP.md.');
        }
    }

    /**
     * The last steps, in the restored database: what a restore brings back by mistake. Doing them twice changes nothing more.
     * @param array<string,mixed>|null $since from since(), or null when the old database is gone @return list<string> what was done
     */
    public static function after(?array $since): array
    {
        $pdo = Db::pdo();
        $said = [];
        self::sameVersion() || throw new BackupProblem("The database and the site's files are from different upgrades. Do that first, with scripts/migrate.php or with the files of that time.");
        $newest = $pdo->query('SELECT id, public_token FROM orders ORDER BY id DESC LIMIT 1')->fetch();
        if ($since !== null && $newest !== false && ($since['orders'][$newest['id']] ?? '') !== $newest['public_token']) {
            throw new BackupProblem('Nothing was changed. The old database doesn\'t have this one\'s newest order. Either it isn\'t the one that the backup came from, or the restored site already took orders. The last steps are only for before it opens.');
        }

        // Emails first: whatever goes wrong below, none is sent twice.
        if (Settings::get('optional_emails', '0') === '1') {
            Settings::set('optional_emails', '0', null);
            Audit::recordAs('system', null, 'news.emails_switched', null, null, ['is_on' => 0]);
        }
        $listed = $pdo->exec("UPDATE email_deliveries SET state = IF(state = 'waiting', 'dropped', 'unknown') WHERE state IN ('waiting', 'sending')");
        $said[] = "Emails are off, and $listed waiting " . ($listed === 1 ? 'one was' : 'ones were') . ' taken off the list.';

        foreach (self::COUNTED as $table) {
            $next = (int) $pdo->query("SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$table'")->fetchColumn();
            if ($since === null) { // counted from the rows, so a second time doesn't leave out more
                $next = max($next, (int) $pdo->query("SELECT COALESCE(MAX(id), 0) FROM $table")->fetchColumn() + 1 + self::AHEAD);
            }
            $next = max($next, (int) ($since['next'][$table] ?? 0));
            $pdo->exec("ALTER TABLE $table AUTO_INCREMENT = $next");
            $table === 'orders' && $said[] = 'The next order is ' . sprintf('TTO-%04d', $next) . '.';
        }
        if ($since === null) {
            return [...$said, 'The old database wasn\'t read. Deleted accounts, stopped emails, and team members and tablets without access can be back: see docs/BACKUP.md.'];
        }

        $here = $pdo->query('SELECT * FROM customers')->fetchAll(PDO::FETCH_UNIQUE);
        $again = array_intersect_key($since['deleted'], $here);
        foreach ($again as $id => $details) {
            Customers::delete((int) $id, (json_decode((string) $details, true)['reason'] ?? '') === 'inactive' ? 'inactive' : 'customer asked');
        }
        $said[] = count($again) . ' deleted customer ' . (count($again) === 1 ? 'account was' : 'accounts were') . ' deleted again.';

        $stopped = 0;
        foreach (array_intersect_key($since['choices'], array_diff_key($here, $again)) as $id => $then) {
            $off = array_filter(Consent::CHOICES, static fn (string $field): bool => (int) ($then[$field] ?? 1) === 0);
            $stopped += Consent::set((int) $id, array_map(static fn (): bool => false, $off), 'messages_page') === [] ? 0 : 1;
        }
        $said[] = "$stopped " . ($stopped === 1 ? 'customer' : 'customers') . ' who had stopped messages or emails stopped them again.';

        $off = 0;
        foreach (array_intersect($since['team_off'], $pdo->query('SELECT id FROM users WHERE is_active = 1')->fetchAll(PDO::FETCH_COLUMN)) as $id) {
            Users::setActive((int) $id, false);
            $off++;
        }
        $tablets = 0;
        foreach (array_intersect_key($since['tablets_off'], array_flip($pdo->query('SELECT id FROM devices WHERE revoked_at IS NULL')->fetchAll(PDO::FETCH_COLUMN))) as $id => $by) {
            $tablets += Devices::revoke((int) $id, (int) $by) ? 1 : 0;
        }
        $said[] = "Access taken away again: $off team " . ($off === 1 ? 'member' : 'members') . " and $tablets " . ($tablets === 1 ? 'tablet' : 'tablets') . '.';
        $changed = count(array_diff_assoc(array_intersect_key($pdo->query('SELECT id, password_hash FROM users')->fetchAll(PDO::FETCH_KEY_PAIR), $since['passwords']), $since['passwords']));
        $said[] = "$changed team " . ($changed === 1 ? 'member has' : 'members have') . ' the password from before the backup again.';
        $lost = count(array_diff_key($since['orders'], $pdo->query('SELECT id, 1 FROM orders')->fetchAll(PDO::FETCH_KEY_PAIR)));
        $said[] = "$lost " . ($lost === 1 ? 'order is' : 'orders are') . ' only in the old database. Keep it until they are checked.';
        return $said;
    }

    /** Whether the database in use has exactly the upgrades that the site's files know. */
    private static function sameVersion(): bool
    {
        $m = new Migrator(Db::pdo(), TTO_PUBLIC . '/migrations');
        return $m->applied() === $m->available();
    }

    private static function upgrade(): string
    {
        return (string) Db::pdo()->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn();
    }

    private static function photos(string $part): void
    {
        foreach (self::filesIn(self::$photos) as $photo) {
            $to = "$part/photos/$photo";
            is_dir(dirname($to)) || mkdir(dirname($to), 0700, true);
            if (!is_file($to) && !@copy(self::$photos . "/$photo", $to) && is_file(self::$photos . "/$photo")) { // one that is gone by now was just replaced
                throw new BackupProblem("The photo $photo can't be copied.");
            }
        }
    }

    /** The database in use, as it is at one moment. Nobody has to wait for it. */
    private static function dump(string $to): void
    {
        self::run('mariadb-dump', ['--single-transaction', '--quick', '--skip-lock-tables', '--order-by-primary', '--hex-blob', '--default-character-set=utf8mb4', (string) Config::get('DB_NAME')], null, $to);
        $f = fopen($to, 'rb');
        fseek($f, -min(200, filesize($to)), SEEK_END);
        str_contains((string) stream_get_contents($f), '-- Dump completed') || throw new BackupProblem('The copy of the database isn\'t complete.');
        fclose($f);
    }

    /** Runs a program of MariaDB for the database in use. The password doesn't show in the list of running programs. @param list<string> $with */
    private static function run(string $program, array $with, ?string $from, ?string $to): void
    {
        $older = ['mariadb' => 'mysql', 'mariadb-dump' => 'mysqldump'][$program];
        $folders = [...explode(PATH_SEPARATOR, (string) getenv('PATH')), ...array_reverse(glob('C:/Program Files/MariaDB*/bin') ?: [])];
        foreach ($folders as $dir) {
            foreach ([$program, "$program.exe", $older] as $name) {
                if (is_file("$dir/$name")) {
                    $found = "$dir/$name";
                    break 2;
                }
            }
        }
        isset($found) || throw new BackupProblem("$program isn't installed here.");
        $errors = tmpfile();
        $p = proc_open([$found, '--no-defaults', '--host=' . Config::get('DB_HOST', '127.0.0.1'), '--port=' . Config::get('DB_PORT', '3306'), '--user=' . Config::get('DB_USER'), ...$with],
            [$from === null ? ['pipe', 'r'] : ['file', $from, 'rb'], $to === null ? ['pipe', 'w'] : ['file', $to, 'wb'], $errors], $pipes, null, ['MYSQL_PWD' => (string) Config::get('DB_PASS', '')] + getenv());
        is_resource($p) || throw new BackupProblem("$program doesn't start.");
        array_map('fclose', $pipes);
        if (proc_close($p) !== 0) {
            rewind($errors);
            throw new BackupProblem("$program stopped: " . trim((string) stream_get_contents($errors)));
        }
    }

    /** Each table of a copy with one number for its rows. @return array<string,string> */
    private static function rows(string $dump): array
    {
        $table = '';
        $sums = [];
        foreach (new SplFileObject($dump) as $line) {
            if (preg_match('/^CREATE TABLE `(\w+)`/', (string) $line, $m)) {
                $table = '';
                $sums[$m[1]] = hash_init('sha256');
            } elseif (preg_match('/^INSERT INTO `(\w+)`/', (string) $line, $m)) {
                $table = $m[1];
            } elseif (preg_match('#^(--|/\*|UNLOCK|set )#', (string) $line)) {
                $table = '';
            }
            $table === '' || hash_update($sums[$table], (string) $line);
        }
        return array_map('hash_final', $sums);
    }

    /** @return list<string> with the folders below it, without hidden files */
    private static function filesIn(string $dir): array
    {
        $out = [];
        foreach (is_dir($dir) ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) : [] as $f) {
            $name = str_replace('\\', '/', substr((string) $f, strlen($dir) + 1));
            basename($name)[0] === '.' || $out[] = $name;
        }
        sort($out);
        return $out;
    }

    private static function remove(string $dir): void
    {
        foreach (self::filesIn($dir) as $f) {
            unlink("$dir/$f");
        }
        foreach (["$dir/photos/thumb", "$dir/photos", $dir] as $d) {
            is_dir($d) && rmdir($d);
        }
    }
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) !== __FILE__) {
    return; // a check uses the parts above
}

$with = ['settings' => null, 'old' => null, 'without-old' => null];
$words = [];
try {
    foreach (array_slice($argv, 1) as $a) {
        if (!str_starts_with($a, '--')) {
            $words[] = $a;
            continue;
        }
        [$k, $v] = explode('=', substr($a, 2), 2) + [1 => ''];
        array_key_exists($k, $with) && ($v !== '') === ($k !== 'without-old') || throw new BackupProblem("$a isn't something this script knows. See the top of scripts/backup.php.");
        $with[$k] = $v;
    }
    $what = $words[0] ?? '';
    if (count($words) !== (['make' => 2, 'check' => 2, 'restore' => 2, 'after' => 1][$what] ?? 0)) {
        throw new BackupProblem('Say what to do: make FOLDER, check BACKUP, restore BACKUP or after. See docs/BACKUP.md.');
    }
    if ($what === 'make') {
        $settings = $with['settings'] ?? Backup::ownSettings();
        Backup::open($settings);
        $made = Backup::make($words[1], $settings);
        $list = Backup::check($made);
        echo "Made and checked: $made\n" . (count($list['files']) - 2) . ' photo files, ' . number_format(array_sum(array_column($list['files'], 'bytes')) / 1048576, 1) . " MB. It holds personal details and passwords, so keep it private.\n";
        exit(0);
    }
    if ($what === 'check') {
        $list = Backup::check($words[1]);
        echo "This backup is complete. Made {$list['made']}, after upgrade {$list['upgrade']}.\n";
        exit(0);
    }
    $with['settings'] !== null && ($with['old'] === null) !== ($with['without-old'] === null) || throw new BackupProblem('Say --settings=FILE for the new database, and --old=FILE for the one from before (or --without-old).');
    $since = null;
    if ($with['old'] !== null) {
        Backup::open($with['old']);
        $old = [Config::get('DB_HOST'), Config::get('DB_PORT'), Config::get('DB_NAME')];
        $since = Backup::since();
    }
    Backup::open($with['settings']);
    if (isset($old) && $old === [Config::get('DB_HOST'), Config::get('DB_PORT'), Config::get('DB_NAME')]) {
        throw new BackupProblem('--settings and --old name the same database. The backup needs a new, empty one.');
    }
    if ($what === 'restore') {
        $list = Backup::load($words[1]);
        echo "Loaded, and the same as the backup of {$list['made']}.\n";
        if (!$list['ready']) {
            echo "NOT READY YET. This backup is from upgrade {$list['upgrade']}, and the site's files are from another one. Use the files of that time, or run\nphp scripts/migrate.php \"--settings={$with['settings']}\"\nThen run \"after\" with the same two settings files. Don't open the site before that.\n";
            exit(2);
        }
    }
    echo implode("\n", Backup::after($since)) . "\n";
} catch (BackupProblem $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} catch (Throwable $e) { // something nobody thought of, like a full disk
    fwrite(STDERR, 'It stopped, so don\'t count on the result: ' . $e->getMessage() . "\n");
    exit(1);
}
