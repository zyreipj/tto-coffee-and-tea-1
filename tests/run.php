<?php
/**
 * T'TO test runner (no dependencies):  php tests/run.php
 * Database tests use the DB_TEST_NAME database (default tto_test) with the .env user, and are
 * skipped when the database isn't reachable.
 */
declare(strict_types=1);

define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

// Many test requests share one address and come faster than any person; the limit's own test turns it on.
\Tto\Http\RateLimit::$enabled = false;

$passed = 0;
$failed = [];
$skipped = [];

function check(string $name, callable $fn): void
{
    global $passed, $failed, $skipped;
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
    return $ready = true;
}

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    echo basename($file, '.php') . "\n";
    require $file;
}

echo "\n$passed passed, " . count($failed) . ' failed, ' . count($skipped) . " skipped\n";
exit($failed ? 1 : 0);
