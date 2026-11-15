<?php
declare(strict_types=1);

defined('TTO_PUBLIC') || exit;

define('TTO_APP', __DIR__);

// PSR-4 style autoloader: Tto\Foo\Bar -> app/src/Foo/Bar.php
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Tto\\', 4) !== 0) {
        return;
    }
    $file = TTO_APP . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require TTO_APP . '/helpers.php';

\Tto\Config::load();

date_default_timezone_set((string) \Tto\Config::get('APP_TIMEZONE', 'Asia/Manila'));
mb_internal_encoding('UTF-8');

$debug = \Tto\Config::isLocal();
ini_set('display_errors', $debug ? '1' : '0');
error_reporting(E_ALL);

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});
