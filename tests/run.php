<?php
/**
 * T'TO test runner (no dependencies):  php tests/run.php
 * Database tests use the DB_TEST_NAME database (default tto_test) with the .env user, and are
 * skipped when the database isn't reachable.
 */
declare(strict_types=1);

define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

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

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    echo basename($file, '.php') . "\n";
    require $file;
}

echo "\n$passed passed, " . count($failed) . ' failed, ' . count($skipped) . " skipped\n";
exit($failed ? 1 : 0);
