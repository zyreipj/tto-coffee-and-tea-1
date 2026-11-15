<?php
/**
 * Creates a team account from the command line (used for the owner's first account; the owner
 * adds staff in the Team screen). The password is read from standard input, never from arguments:
 *   php scripts/create-user.php --name="Mika Santos" --email=owner@example.com --role=owner < password.txt
 * or interactively (typed text is visible in some terminals; prefer a file you delete afterwards).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

$opts = getopt('', ['name:', 'email:', 'role:']);
$name = trim((string) ($opts['name'] ?? ''));
$email = trim((string) ($opts['email'] ?? ''));
$role = (string) ($opts['role'] ?? 'staff');

if (stream_isatty(STDIN)) {
    fwrite(STDERR, 'Password (at least ' . \Tto\Auth\Users::MIN_PASSWORD . " characters): ");
}
$password = rtrim((string) fgets(STDIN), "\r\n");
// Windows PowerShell 5 adds a byte-order mark when piping text in; it isn't part of the password.
if (str_starts_with($password, "\xEF\xBB\xBF")) {
    $password = substr($password, 3);
}

$errors = \Tto\Auth\Users::validate($name, $email, $password, $role);
if ($errors) {
    foreach ($errors as $field => $msg) {
        fwrite(STDERR, "$field: $msg\n");
    }
    exit(1);
}
$id = \Tto\Auth\Users::create($name, $email, $password, $role);
echo "Created $role account #$id for " . \Tto\Auth\Users::normaliseEmail($email) . PHP_EOL;
