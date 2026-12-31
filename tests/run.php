<?php
/**
 * T'TO test runner (no dependencies):  php tests/run.php
 * Database tests use the DB_TEST_NAME database (default tto_test) with the .env user, and are
 * skipped when the database isn't reachable.
 *
 * To run parts at the same time, give each its own database: TEST_ONLY=OrderTest,MenuTest runs the
 * checks of those files only, TEST_PART=2/3 runs the second of three shares of them, and DB_TEST_NAME, DB_TEST_PORT, DB_TEST_USER and DB_TEST_PASS say where.
 */
declare(strict_types=1);

define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

// The database is emptied for almost every check, so never let it be the site's own.
if (in_array(strtolower(trim(getenv('DB_TEST_NAME') ?: 'tto_test')), ['tto_local', strtolower((string) \Tto\Config::get('DB_NAME', 'tto_local'))], true)) {
    echo "Refused: DB_TEST_NAME is the site's own database. Checks need an empty one, like tto_test.\n";
    exit(1);
}

// Many test requests share one address and come faster than any person; the limit's own test turns it on.
\Tto\Http\RateLimit::$enabled = false;

$passed = 0;
$failed = [];
$skipped = [];
$only = array_filter(explode(',', (string) getenv('TEST_ONLY')));
[$part, $parts] = array_map('intval', explode('/', getenv('TEST_PART') ?: '1/1'));
$found = 0;

function check(string $name, callable $fn): void
{
    global $passed, $failed, $skipped, $only, $file, $part, $parts, $found;
    if ($only !== [] && !in_array(basename($file, '.php'), $only, true)) {
        return; // another part runs it; the file is still loaded because later files use its helpers
    }
    if ($found++ % $parts !== $part - 1) {
        return; // another share
    }
    try {
        $r = $fn();
        if ($r === 'skip') {
            $skipped[] = $name;
            echo "  - skip  $name\n";
            return;
        }
        $passed++;
        echo "  ok      $name\n";
    } catch (Throwable $e) {
        $failed[] = $name;
        echo "  FAIL    $name\n          " . $e->getMessage() . "\n";
    }
}

function same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function truthy(bool $cond, string $msg): void
{
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}

/**
 * A page without its codes: form keys, order links, screen markers and file version numbers (?v=).
 * They change by themselves and can contain any short number, so look for "0917" or "400" only in what this returns.
 * Codes have 20, 24, 32, 40 or 64 characters, or 12 with a letter (Consent::version), so a phone number is never one.
 */
function withoutCodes(string $page): string
{
    return (string) preg_replace('/(?<![0-9A-Za-z])n?(?:[0-9a-f]{64}|[0-9a-f]{40}|[0-9a-f]{32}|[0-9a-f]{24}|[0-9a-f]{20}|(?=\d*[a-f])[0-9a-f]{12})(?![0-9A-Za-z])|\?v=\K\d+/', '', $page);
}

/** Applies DB_TEST_PORT, DB_TEST_USER and DB_TEST_PASS when they're set. */
function testDatabaseServer(): void
{
    foreach (['PORT', 'USER', 'PASS'] as $k) {
        if (getenv('DB_TEST_' . $k) !== false) {
            \Tto\Config::set('DB_' . $k, (string) getenv('DB_TEST_' . $k));
        }
    }
}

/**
 * Points the app at the empty test database (DB_TEST_NAME, default tto_test) and rebuilds it from
 * the migrations. Returns false when it isn't reachable, so database tests can skip.
 */
function useTestDatabase(): bool
{
    static $ready = null;
    if ($ready === false) {
        return false;
    }
    if (!\Tto\Config::has('DB_USER')) {
        return $ready = false;
    }
    \Tto\Config::set('DB_NAME', getenv('DB_TEST_NAME') ?: 'tto_test');
    testDatabaseServer();
    \Tto\Db::reset();
    try {
        $pdo = \Tto\Db::pdo();
    } catch (\PDOException) {
        return $ready = false;
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    (new \Tto\Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    \Tto\Auth\Session::reset();
    \Tto\Auth\Auth::reset();
    \Tto\Devices\Devices::$testCookies = [];
    return $ready = true;
}

// By name, because later files use helpers from earlier ones; the points checks use all of them, the reward checks also theirs, then the sticker and message checks, then the reports, the invitation checks use all of them, and the news, security and backup checks also theirs.
$files = glob(__DIR__ . '/*Test.php') ?: [];
$last = static fn (string $f): int => (int) array_search(basename($f, '.php'), ['', 'VisitorPointsTest', 'VisitorRewardTest', 'VisitorStickerTest', 'VisitorMessageTest', 'VisitorReportTest', 'VisitorReportItemsTest', 'VisitorActivityTest', 'VisitorExportTest', 'VisitorReportLoyaltyTest', 'VisitorReferralTest', 'VisitorNewsTest', 'VisitorSecurityTest', 'VisitorBackupTest'], true);
usort($files, static fn (string $a, string $b): int => [$last($a), $a] <=> [$last($b), $b]);
foreach ($files as $file) {
    echo basename($file, '.php') . "\n";
    require $file;
}

echo "\n$passed passed, " . count($failed) . ' failed, ' . count($skipped) . " skipped\n";
exit($failed ? 1 : 0);
