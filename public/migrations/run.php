<?php
/**
 * Applies pending database migrations. Command line only:
 *   php public/migrations/run.php           apply pending migrations
 *   php public/migrations/run.php --status  list applied and pending
 * Back up the database first on staging or production (docs/DATABASE.md).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('TTO_PUBLIC', dirname(__DIR__));
require TTO_PUBLIC . '/app/bootstrap.php';

$migrator = new \Tto\Migrator(\Tto\Db::pdo(), __DIR__);

if (in_array('--status', $argv, true)) {
    $applied = $migrator->applied();
    foreach ($migrator->available() as $name) {
        echo (in_array($name, $applied, true) ? '[applied] ' : '[pending] ') . $name . PHP_EOL;
    }
    exit(0);
}

$done = $migrator->migrate();
echo $done ? 'Applied: ' . implode(', ', $done) . PHP_EOL : 'Nothing to apply.' . PHP_EOL;
