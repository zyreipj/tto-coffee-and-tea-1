<?php
declare(strict_types=1);

// Security review checks that cover the whole app, route by route.
// Runs after SearchTest (name order); uses newVisitor(), get(), post() (AuthTest) and teamSignIn() (PauseAndHoursTest).

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Db;
use Tto\Http\Request;

/** A concrete path for a route pattern ({id} -> 1, {token} -> 64 hex). */
function samplePath(string $pattern): string
{
    return str_replace(['{id}', '{token}'], ['1', str_repeat('a', 64)], $pattern);
}

check('EVERY FORM AND ACTION (POST) needs a CSRF token, checked on the server', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $posts = array_values(array_filter(App::router()->routes(), static fn ($r) => $r['method'] === 'POST'));
    $codes = [];
    foreach ($posts as $r) {
        newVisitor();
        $res = App::handle(new Request('POST', samplePath($r['pattern']), ['name' => 'x'], [], '203.0.113.90'));
        same(403, $res->status, $r['pattern'] . ' without a token');
        truthy(str_contains($res->body, 'Please try again'), $r['pattern'] . ' shows the "try again" page');
        $codes[] = $r['pattern'];
    }
    truthy(count($posts) >= 16, 'all POST routes checked (' . count($posts) . ')');
    echo '          ' . count($posts) . ' POST routes, each 403 without a CSRF token: ' . implode(' ', $codes) . "\n";
});

check('EVERY TEAM ROUTE checks the role on the server: visitors sign in, cashiers are refused owner and manager pages', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $team = array_values(array_filter(App::router()->routes(), static fn ($r) => $r['permission'] !== null));
    Users::create('Jun', 'sec-staff@tto.test', 'staff-password-123', 'staff');
    $visitor = [];
    $staff = [];
    foreach ($team as $r) {
        $path = samplePath($r['pattern']);
        newVisitor();
        get('/team/login');
        $v = $r['method'] === 'GET' ? get($path) : post($path, ['x' => '1']);
        same(303, $v->status, "visitor $path");
        truthy(str_starts_with($v->headers['Location'] ?? '', '/team/login'), "visitor $path goes to sign in");
        $visitor[] = $path;
        if (!in_array($r['permission'], ['orders.manage', 'pos.use', 'kds.use'], true)) {
            teamSignIn('sec-staff@tto.test', 'staff-password-123');
            $s = $r['method'] === 'GET' ? get($path) : post($path, ['x' => '1']);
            same(403, $s->status, "staff $path");
            $staff[] = $r['method'] . ' ' . $path;
        }
    }
    echo '          ' . count($visitor) . ' team routes send visitors to sign in; ' . count($staff) . " owner and manager routes refuse cashiers (403): " . implode(', ', $staff) . "\n";
});

check('signing out, turning an account off and SETTING A NEW PASSWORD all end existing sessions', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Ana', 'sec-ana@tto.test', 'staff-password-123', 'staff');
    $id = (int) Db::pdo()->query("SELECT id FROM users WHERE email = 'sec-ana@tto.test'")->fetchColumn();

    teamSignIn('sec-ana@tto.test', 'staff-password-123');
    same(200, get('/staff')->status, 'signed in');
    Users::setPassword($id, 'a-brand-new-password-456'); // what the owner does from Team accounts
    Auth::reset();
    same(303, get('/staff')->status, 'the old session is signed out after a new password is set');

    teamSignIn('sec-ana@tto.test', 'a-brand-new-password-456');
    same(200, get('/staff')->status, 'the new password works');
    Users::setActive($id, false);
    Auth::reset();
    same(303, get('/staff')->status, 'turning the account off signs it out');
    Users::setActive($id, true);

    teamSignIn('sec-ana@tto.test', 'a-brand-new-password-456');
    post('/team/logout');
    Auth::reset();
    same(null, Session::get('user_id'), 'signing out ends the session');
    same(303, get('/staff')->status, 'and the team screens need signing in again');
    echo "          new password set -> old session signed out (303); account off -> signed out; sign out -> session cleared\n";
});

check('NO SECRETS IN THE REPOSITORY: config and .env are ignored, only examples with blank values are tracked', function () {
    $root = dirname(__DIR__);
    $files = @shell_exec('git -C ' . escapeshellarg($root) . ' ls-files 2>&1');
    if (!is_string($files) || !str_contains($files, 'public/index.php')) {
        return 'skip'; // git not available to PHP here
    }
    $tracked = explode("\n", trim($files));
    $bad = array_values(array_filter($tracked, static fn ($f) => preg_match('#(^|/)(\.env|config\.php|.*\.pem|.*\.key|id_rsa)$#', $f)));
    same([], $bad, 'no .env, config.php or key files tracked');
    $ignore = (string) file_get_contents($root . '/.gitignore');
    foreach (['.env', '/config.php', 'private/'] as $rule) {
        truthy(str_contains($ignore, $rule), ".gitignore has $rule");
    }
    $env = (string) file_get_contents($root . '/.env.example');
    $cfg = (string) file_get_contents($root . '/scripts/config.example.php');
    truthy((bool) preg_match('/^DB_PASS=$/m', $env), '.env.example has a blank DB_PASS');
    truthy(str_contains($cfg, "'DB_PASS' => '',") && str_contains($cfg, "'SETUP_KEY' => '',"), 'config.example.php has blank DB_PASS and SETUP_KEY');
    echo '          ' . count($tracked) . " tracked files: no .env, config.php or key files; .gitignore covers .env, /config.php and private/; examples have blank DB_PASS and SETUP_KEY\n";
});

check('RATE LIMITS on public routes: cart and the order status check allow 10 a second per visitor address, with or without a session', function () {
    if (!useTestDatabase()) {
        return 'skip'; // the requests let through read the database
    }
    \Tto\Http\RateLimit::$enabled = true;
    try {
        $ip = '2001:db8::' . bin2hex(random_bytes(4)); // a fresh address each run
        $other = '2001:db8::' . bin2hex(random_bytes(4));
        $token = str_repeat('0', 64);
        $start = time();
        while (time() === $start) {
            usleep(5000); // start at the beginning of a second, so all requests fall in the same one
        }
        $codes = [];
        for ($i = 1; $i <= 11; $i++) {
            $codes[] = App::handle(new Request('GET', '/order/' . $token . '/status.json', [], [], $ip))->status;
        }
        same(array_fill(0, 10, 404), array_slice($codes, 0, 10), 'the first 10 status checks in a second go through (made-up link: 404)');
        $limited = App::handle(new Request('GET', '/order/' . $token . '/status.json', [], [], $ip));
        same(429, $codes[10], 'the 11th is refused');
        same(429, $limited->status, 'and so is the next');
        same('1', $limited->headers['Retry-After'] ?? '', 'with Retry-After: 1');
        same(404, App::handle(new Request('GET', '/order/' . $token . '/status.json', [], [], $other))->status, 'another visitor is not affected');

        $tok = \Tto\Auth\Csrf::token();
        $cart = [];
        for ($i = 1; $i <= 11; $i++) {
            $path = $i % 2 ? '/cart/add' : '/cart/update';
            $cart[] = App::handle(new Request('POST', $path, [\Tto\Auth\Csrf::FIELD => $tok, 'product_id' => '1', 'key' => 'x', 'quantity' => '1', '_ajax' => '1'], [], $ip))->status;
        }
        truthy(!in_array(429, array_slice($cart, 0, 10), true), 'the first 10 cart requests go through');
        same(429, $cart[10], 'the 11th cart request is refused (add and update share the limit)');
        sleep(1);
        truthy(App::handle(new Request('GET', '/order/' . $token . '/status.json', [], [], $ip))->status !== 429, 'a second later it works again');
        echo '          status check: ' . implode(',', $codes) . '; cart: ' . implode(',', $cart) . "; other address 404; after 1 s allowed again\n";
    } finally {
        \Tto\Http\RateLimit::$enabled = false;
    }
});
