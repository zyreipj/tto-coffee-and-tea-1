<?php
/**
 * Router for PHP's built-in server (local development only; the server uses public/.htaccess):
 *   php -S 127.0.0.1:8080 -t public scripts/local-server.php
 * Mirrors .htaccess: blocks app/ and migrations/, serves real files, sends everything else to index.php.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$public = realpath(__DIR__ . '/../public');

if (preg_match('#^/(app|migrations)(/|$)#', $path) || preg_match('#(^|/)\.#', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
$file = realpath($public . $path);
if ($file !== false && str_starts_with($file, $public) && is_file($file) && !str_ends_with($file, '.php')) {
    return false; // let the built-in server send the static file
}
require $public . '/index.php';
return true;
