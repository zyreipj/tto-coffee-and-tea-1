<?php
declare(strict_types=1);

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Config;
use Tto\Db;
use Tto\Http\Request;

// Test accounts exist only in the throwaway tto_test database and are generated per run.
$ownerPw = 'owner-' . bin2hex(random_bytes(8));
$staffPw = 'staff-' . bin2hex(random_bytes(8));

/** Sign out completely and start a new visitor session. */
function newVisitor(): void
{
    Session::reset();
    Auth::reset();
}

/** @param array<string,mixed> $post */
function post(string $path, array $post = [], bool $withCsrf = true, string $ip = '203.0.113.7'): \Tto\Http\Response
{
    if ($withCsrf) {
        $post[Csrf::FIELD] = Csrf::token();
    }
    Auth::reset();
    return App::handle(new Request('POST', $path, $post, [], $ip));
}

function get(string $path): \Tto\Http\Response
{
    Auth::reset();
    return App::handle(new Request('GET', $path));
}

function signIn(string $email, string $password): \Tto\Http\Response
{
    newVisitor();
    get('/team/login'); // visitor gets a CSRF token from the form
    return post('/team/login', ['email' => $email, 'password' => $password]);
}

function userCount(): int
{
    return (int) Db::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

check('every /admin and /staff route needs a permission; POS and kitchen routes also need their device', function () {
    $routes = App::router()->routes();
    $admin = array_filter($routes, fn ($r) => str_starts_with($r['pattern'], '/admin'));
    $staff = array_filter($routes, fn ($r) => str_starts_with($r['pattern'], '/staff'));
    truthy(count($admin) >= 4 && count($staff) >= 1, 'expected team routes');
    foreach ($admin as $r) {
        truthy(!in_array($r['permission'], [null, 'orders.manage', 'pos.use', 'kds.use'], true), $r['method'] . ' ' . $r['pattern']);
        same(str_starts_with($r['pattern'], '/admin/team'), $r['permission'] === 'team.manage', $r['pattern']);
    }
    foreach ($staff as $r) {
        same('orders.manage', $r['permission'], $r['method'] . ' ' . $r['pattern']);
    }
    foreach ($routes as $r) {
        foreach (['pos', 'kds'] as $type) {
            if (preg_match("#^/$type(/|$)#", $r['pattern'])) {
                same([$type . '.use', $type], [$r['permission'], $r['device']], $r['pattern']);
            }
        }
    }
});

check('session cookie is Secure, HttpOnly and SameSite=Lax outside local development', function () {
    $orig = Config::get('APP_ENV');
    Config::set('APP_ENV', 'staging');
    $p = Session::cookieParams();
    same(true, $p['secure']);
    same(true, $p['httponly']);
    same('Lax', $p['samesite']);
    Config::set('APP_ENV', 'local');
    same(false, Session::cookieParams()['secure'], 'local http dev cannot use Secure');
    same(true, Session::cookieParams()['httponly']);
    Config::load(); // back to the real settings (also when there's no .env, as on a fresh clone)
    same($orig, Config::get('APP_ENV'));
});

check('a POST without the CSRF token is refused before any handler runs', function () use ($ownerPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    newVisitor();
    $res = post('/team/login', ['email' => 'owner@tto.test', 'password' => $ownerPw], false);
    same(403, $res->status);
    same(null, Session::get('user_id'), 'not signed in');
    truthy(str_contains($res->body, 'Please try that again'), 'expired-form page');
    $res = post('/team/login', ['email' => 'owner@tto.test', 'password' => $ownerPw, Csrf::FIELD => str_repeat('a', 64)], false);
    same(403, $res->status, 'a wrong token is refused too');
});

check('the login form and every team form carry a CSRF field', function () use ($ownerPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    Users::create('Jun', 'jun@tto.test', 'jun-password-123', 'staff');
    newVisitor();
    $login = get('/team/login')->body;
    same(1, substr_count($login, 'name="_csrf"'));
    signIn('owner@tto.test', $ownerPw);
    $team = get('/admin/team')->body;
    $forms = substr_count($team, '<form');
    truthy($forms >= 4, 'team page should have sign-out, add and per-staff forms');
    same($forms, substr_count($team, 'name="_csrf"'), 'every form has a CSRF field');
});

check('owner and staff can sign in; customers need no account', function () use ($ownerPw, $staffPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    Users::create('Jun', 'jun@tto.test', $staffPw, 'staff');
    $res = signIn('OWNER@tto.test ', $ownerPw);
    same(303, $res->status);
    same('/staff', $res->headers['Location']);
    same('owner', Auth::user()['role']);
    same(200, get('/staff')->status);
    $res = signIn('jun@tto.test', $staffPw);
    same(303, $res->status);
    same('staff', Auth::user()['role']);
    same(200, get('/staff')->status);
    newVisitor();
    same(200, get('/')->status, 'public pages work without any account');
    $res = get('/staff');
    same(303, $res->status, 'team pages send visitors to sign in');
    same('/team/login?next=%2Fstaff', $res->headers['Location']);
});

check('passwords are stored only as hashes', function () use ($ownerPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    $row = Users::findByEmailWithHash('owner@tto.test');
    truthy($row['password_hash'] !== $ownerPw && !str_contains($row['password_hash'], $ownerPw), 'not plain text');
    truthy(password_verify($ownerPw, $row['password_hash']), 'verifies');
    same('2y', explode('$', $row['password_hash'])[1], 'bcrypt (PASSWORD_DEFAULT)');
});

check('STAFF IS REFUSED owner-only actions by direct POST (not just a hidden button)', function () use ($ownerPw, $staffPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    $staffId = Users::create('Jun', 'jun@tto.test', $staffPw, 'staff');
    $otherId = Users::create('Ana', 'ana@tto.test', 'ana-password-123', 'staff');
    signIn('jun@tto.test', $staffPw);
    $before = userCount();

    $r1 = post('/admin/team', ['name' => 'Intruder', 'email' => 'x@tto.test', 'password' => 'long-enough-pass']);
    $r2 = post("/admin/team/$otherId/active", ['active' => '0']);
    $r3 = post("/admin/team/$otherId/password", ['password' => 'taken-over-12345']);
    $r4 = get('/admin/team');
    foreach ([$r1, $r2, $r3, $r4] as $i => $r) {
        same(403, $r->status, 'request ' . ($i + 1));
    }
    same($before, userCount(), 'no account was added');
    same(1, (int) Users::find($otherId)['is_active'], 'Ana was not turned off');
    truthy(password_verify('ana-password-123', Users::findByEmailWithHash('ana@tto.test')['password_hash']), "Ana's password unchanged");
    echo "          staff POST /admin/team -> {$r1->status}; POST /admin/team/$otherId/active -> {$r2->status}; POST /admin/team/$otherId/password -> {$r3->status}; GET /admin/team -> {$r4->status}\n";
});

check('owner can add, turn off and turn on staff, and set a staff password', function () use ($ownerPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $ownerId = Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    signIn('owner@tto.test', $ownerPw);
    $res = post('/admin/team', ['name' => 'Leo', 'email' => 'leo@tto.test', 'password' => 'leo-password-123']);
    same(303, $res->status);
    $leo = Users::findByEmailWithHash('leo@tto.test');
    same('staff', $leo['role'], 'owners add staff, never another owner');
    $res = post('/admin/team', ['name' => '', 'email' => 'bad', 'password' => 'short']);
    same(422, $res->status);
    foreach (['Enter a name', 'Enter an email address', 'Use at least 12 characters'] as $msg) {
        truthy(str_contains($res->body, $msg), "missing error: $msg");
    }
    same(303, post('/admin/team/' . $leo['id'] . '/password', ['password' => 'new-leo-pass-456'])->status);
    truthy(password_verify('new-leo-pass-456', Users::findByEmailWithHash('leo@tto.test')['password_hash']), 'new password saved');
    post('/admin/team/' . $leo['id'] . '/active', ['active' => '0']);
    same(0, (int) Users::find((int) $leo['id'])['is_active']);
    post('/admin/team/' . $ownerId . '/active', ['active' => '0']);
    same(1, (int) Users::find($ownerId)['is_active'], 'the owner cannot be turned off here');
    post('/admin/team/' . $leo['id'] . '/active', ['active' => '1']);
    same(1, (int) Users::find((int) $leo['id'])['is_active']);
});

check('a turned-off staff member cannot sign in and is signed out at once', function () use ($staffPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $id = Users::create('Jun', 'jun@tto.test', $staffPw, 'staff');
    signIn('jun@tto.test', $staffPw);
    same(200, get('/staff')->status);
    Users::setActive($id, false);
    same(303, get('/staff')->status, 'existing session stops working');
    $res = signIn('jun@tto.test', $staffPw);
    same(422, $res->status);
    same(null, Session::get('user_id'));
});

check('repeated wrong passwords are slowed down: after 5, even the right password waits', function () use ($ownerPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    for ($i = 1; $i <= 5; $i++) {
        $res = signIn('owner@tto.test', 'wrong-password-' . $i);
        same(422, $res->status, "try $i");
        truthy(str_contains($res->body, 'match an active team account'), 'generic message, no hint which part was wrong');
    }
    $res = signIn('owner@tto.test', $ownerPw);
    same(429, $res->status, 'locked');
    truthy(str_contains($res->body, 'Try again in 15 minutes') || str_contains($res->body, 'Try again in 14 minutes'), 'says when to try again');
    same(null, Session::get('user_id'));
    // An unknown email is answered the same way as a wrong password.
    $res = signIn('nobody@tto.test', 'whatever-password');
    same(422, $res->status);
    // Once the window has passed, the right password works again.
    Db::pdo()->exec('UPDATE login_attempts SET attempted_at = attempted_at - INTERVAL 16 MINUTE');
    same(303, signIn('owner@tto.test', $ownerPw)->status);
});

check('signing out needs POST with CSRF; the next address after sign-in stays on this site', function () use ($ownerPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    signIn('owner@tto.test', $ownerPw);
    same(405, get('/team/logout')->status);
    same(303, post('/team/logout')->status);
    same(null, Session::get('user_id'));
    newVisitor();
    get('/team/login');
    $res = post('/team/login', ['email' => 'owner@tto.test', 'password' => $ownerPw, 'next' => 'https://evil.example/']);
    same('/staff', $res->headers['Location'], 'outside address ignored');
    newVisitor();
    get('/team/login');
    $res = post('/team/login', ['email' => 'owner@tto.test', 'password' => $ownerPw, 'next' => '/admin/team']);
    same('/admin/team', $res->headers['Location']);
});

check('team pages render for the right roles without inline styles', function () use ($ownerPw, $staffPw) {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika Santos', 'owner@tto.test', $ownerPw, 'owner');
    Users::create('Jun', 'jun@tto.test', $staffPw, 'staff');
    signIn('owner@tto.test', $ownerPw);
    $team = get('/admin/team')->body;
    truthy(str_contains($team, 'href="/admin/team"') && str_contains($team, 'Add a staff member'), 'owner sees Team');
    truthy(!preg_match('/\sstyle\s*=/i', $team), 'no inline styles');
    signIn('jun@tto.test', $staffPw);
    $orders = get('/staff')->body;
    truthy(!str_contains($orders, 'href="/admin/team"'), 'staff do not see the Team tab');
    truthy(str_contains($orders, 'Jun (cashier)'), 'shows who is signed in');
    truthy(!preg_match('/\sstyle\s*=/i', $orders), 'no inline styles');
    truthy(!preg_match('/\sstyle\s*=/i', get('/team/login')->body), 'no inline styles on login');
});
