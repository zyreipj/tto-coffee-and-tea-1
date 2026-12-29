<?php
/**
 * For the browser checks only (docs/testing/TEST_PLAN.md): the site's own code with the settings of a throwaway café.
 * DB_TEST_NAME, DB_TEST_PORT, DB_TEST_USER and DB_TEST_PASS say where, as in tests/run.php. It stops when that is the
 * site's own database or another computer. Nothing else of .env is used, so there is no mailbox, and emails become
 * files in BROWSER_WORK/mail.
 */
declare(strict_types=1);

use Tto\Config;
use Tto\Mail\Mailer;

define('TTO_PUBLIC', dirname(__DIR__, 2) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

(static function (): void {
    $name = strtolower(trim(getenv('DB_TEST_NAME') ?: 'tto_test'));
    $host = strtolower(trim(getenv('DB_TEST_HOST') ?: '127.0.0.1'));
    $work = (string) getenv('BROWSER_WORK');
    $stop = match (true) {
        in_array($name, ['tto_local', strtolower((string) Config::get('DB_NAME', 'tto_local'))], true) => "$name is the site's own database. The browser checks empty their database, so give them another one.",
        !in_array($host, ['127.0.0.1', 'localhost', '::1'], true) => "$host isn't this computer.",
        !is_dir($work) => 'BROWSER_WORK must be a folder for the session, email and picture files.',
        default => null,
    };
    if ($stop !== null) {
        PHP_SAPI === 'cli' ? fwrite(STDERR, "Refused: $stop\n") : print("Refused: $stop");
        exit(1);
    }
    $login = [getenv('DB_TEST_PORT') ?: Config::get('DB_PORT', '3306'), getenv('DB_TEST_USER') ?: Config::get('DB_USER', ''), getenv('DB_TEST_PASS') !== false ? getenv('DB_TEST_PASS') : Config::get('DB_PASS', '')];
    Config::load('', $work . '/no-such-file'); // forgets everything that .env said
    foreach ([
        'APP_ENV' => 'local', 'APP_URL' => getenv('BROWSER_SITE') ?: 'http://127.0.0.1', 'SESSION_NAME' => 'tto_browser_check',
        'DB_HOST' => $host, 'DB_PORT' => $login[0], 'DB_USER' => $login[1], 'DB_PASS' => $login[2], 'DB_NAME' => $name,
        'REFERRAL_KEY' => 'only-for-the-tests-0123456789abcdef', 'RATE_LIMIT_DIR' => $work . '/limits',
    ] as $k => $v) {
        Config::set($k, (string) $v);
    }
    foreach (['mail', 'sessions', 'limits'] as $dir) {
        is_dir("$work/$dir") || mkdir("$work/$dir", 0700);
    }
    ini_set('session.save_path', "$work/sessions");
    Mailer::$outbox = [];
    register_shutdown_function(static function () use ($work): void {
        foreach (Mailer::$outbox ?? [] as $m) {
            file_put_contents(sprintf('%s/mail/%.6f-%s.txt', $work, microtime(true), bin2hex(random_bytes(3))), "To: {$m['to']}\nSubject: {$m['subject']}\n\n{$m['text']}");
        }
    });
})();
