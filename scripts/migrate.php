<?php
/**
 * Applies pending database migrations (public/migrations/NNNN_name.sql). Command line only:
 *   php scripts/migrate.php           apply pending migrations
 *   php scripts/migrate.php --status  list applied and pending
 *   --settings=FILE                   another database than the site's own, like a restored one (docs/BACKUP.md)
 * Back up the café first: php scripts/backup.php make FOLDER (docs/BACKUP.md).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

$settings = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--settings=')) {
        $settings = substr($a, 11);
    } elseif ($a !== '--status') { // a typing mistake must not upgrade the site's own database
        fwrite(STDERR, "$a isn't something this script knows. Nothing was changed.\n");
        exit(1);
    }
}
if ($settings !== null) {
    if (!is_file($settings)) {
        fwrite(STDERR, "There is no settings file $settings. Nothing was changed.\n");
        exit(1);
    }
    str_ends_with($settings, '.php') ? \Tto\Config::load($settings) : \Tto\Config::load('', $settings);
}

$migrator = new \Tto\Migrator(\Tto\Db::pdo(), TTO_PUBLIC . '/migrations');

if (in_array('--status', $argv, true)) {
    $applied = $migrator->applied();
    foreach ($migrator->available() as $name) {
        echo (in_array($name, $applied, true) ? '[applied] ' : '[pending] ') . $name . PHP_EOL;
    }
    exit(0);
}

try {
    $done = $migrator->migrate();
} catch (PDOException $e) {
    $at = $migrator->pending()[0] ?? '';
    fwrite(STDERR, "The upgrade stopped halfway in $at:\n" . $e->getMessage() . "\nThe database can be half upgraded. Close the site and go back to the backup from before the upgrade (docs/BACKUP.md).\n");
    exit(1);
}
echo $done ? 'Applied: ' . implode(', ', $done) . PHP_EOL : 'Nothing to apply.' . PHP_EOL;
