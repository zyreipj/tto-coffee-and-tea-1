<?php
/** Serves the site for the browser checks, on PHP's own test server. Started by run.mjs. Like scripts/local-server.php, with guard.php's settings. */
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$public = realpath(__DIR__ . '/../../public');
if (preg_match('#^/(app|migrations)(/|$)#', $path) || preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
$file = realpath($public . $path);
if ($file !== false && str_starts_with($file, $public) && is_file($file) && !str_ends_with($file, '.php')) {
    return false; // the test server sends the file itself
}
require __DIR__ . '/guard.php';
\Tto\App::run();
return true;
