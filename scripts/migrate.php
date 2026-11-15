<?php
/**
 * Applies pending database migrations (public/migrations/NNNN_name.sql). Command line only:
 *   php scripts/migrate.php           apply pending migrations
 *   php scripts/migrate.php --status  list applied and pending
 * Back up the database first on staging or production (docs/DATABASE.md).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

$migrator = new \Tto\Migrator(\Tto\Db::pdo(), TTO_PUBLIC . '/migrations');

if (in_array('--status', $argv, true)) {
    $applied = $migrator->applied();
    foreach ($migrator->available() as $name) {
        echo (in_array($name, $applied, true) ? '[applied] ' : '[pending] ') . $name . PHP_EOL;
    }
    exit(0);
}

$done = $migrator->migrate();
echo $done ? 'Applied: ' . implode(', ', $done) . PHP_EOL : 'Nothing to apply.' . PHP_EOL;
