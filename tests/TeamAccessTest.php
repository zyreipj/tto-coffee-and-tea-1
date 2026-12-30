<?php
declare(strict_types=1);

// DineFlow Phase 2, Part A: roles, devices, activity records, and upgrading and undoing the database.
// Uses teamSignIn() (PauseAndHoursTest), samplePath() (SecurityTest), get(), post(), newVisitor() (AuthTest).

use Tto\App;
use Tto\Audit\Audit;
use Tto\Auth\Auth;
use Tto\Auth\Roles;
use Tto\Auth\Users;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Migrator;

/** The approved tables (docs/phases/PHASE-2.md, PHASE-5.md), written out so a change to the seed fails here. */
const ROLE_TABLE = [
    'owner' => ['pos.use', 'kds.use', 'orders.manage', 'menu.manage', 'hours.manage', 'reports.view', 'devices.manage', 'team.manage', 'cafe.manage', 'payments.view', 'payments.void', 'payments.refund', 'loyalty.manage', 'loyalty.adjust', 'activity.view', 'reports.export', 'news.manage'],
    'manager' => ['pos.use', 'kds.use', 'orders.manage', 'menu.manage', 'hours.manage', 'reports.view', 'devices.manage', 'payments.view', 'payments.void', 'payments.refund', 'loyalty.manage', 'loyalty.adjust'],
    'cashier' => ['pos.use', 'kds.use', 'orders.manage'],
    'kitchen' => ['kds.use'],
];

/** An owner (id 1) and one person per other role; password for everyone is "role-password-123". */
function teamFixture(): void
{
    foreach (array_keys(ROLE_TABLE) as $role) {
        Users::create(ucfirst($role), "$role@tto.test", 'role-password-123', $role);
    }
}

/** @return list<array<string,mixed>> */
function auditRows(string $action): array
{
    $s = Db::pdo()->prepare('SELECT * FROM audit_logs WHERE action = ? ORDER BY id');
    $s->execute([$action]);
    return $s->fetchAll();
}

check('ROLES: every protected route against every role, allowed and refused, as in the approved table', function () {
    $routes = array_values(array_filter(App::router()->routes(), static fn ($r) => $r['permission'] !== null));
    $n = ['allowed' => 0, 'refused' => 0];
    foreach (ROLE_TABLE as $role => $can) {
        if (!useTestDatabase()) {
            return 'skip';
        }
        teamFixture();
        teamSignIn("$role@tto.test", 'role-password-123');
        Devices::register('Counter', 'pos', 1);
        Devices::register('Bar', 'kds', 1);
        foreach ($routes as $r) {
            $path = samplePath($r['pattern']);
            $res = $r['method'] === 'GET' ? get($path) : post($path, ['x' => '1']);
            $refused = $res->status === 403 && str_contains($res->body, "Your role can't open this page");
            $allowed = in_array($r['permission'], $can, true);
            same(!$allowed, $refused, "$role {$r['method']} $path ({$r['permission']})");
            truthy($res->status !== 500, "$role {$r['method']} $path must not fail");
            $n[$allowed ? 'allowed' : 'refused']++;
        }
    }
    echo '          ' . count($routes) . " protected routes x 4 roles: {$n['allowed']} allowed, {$n['refused']} refused\n";
});

check('ROLES: a change applies on the next request, and the menu shows only what the role can open', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    teamSignIn('cashier@tto.test', 'role-password-123');
    same(403, get('/admin/menu')->status);
    Roles::change(3, 'manager');
    same(200, get('/admin/menu')->status, 'promoted while signed in');
    $b = get('/admin')->body;
    truthy(str_contains($b, 'href="/admin/devices"') && !str_contains($b, 'href="/admin/team"'), 'a manager sees Devices but not Team');
    Roles::change(3, 'kitchen');
    same(403, get('/staff')->status, 'moved to kitchen while signed in');
    Db::pdo()->exec('DELETE FROM user_roles WHERE user_id = 3');
    same(403, get('/kds')->status, 'no role: nothing is allowed');
    newVisitor();
    get('/team/login');
    same('/kds', post('/team/login', ['email' => 'kitchen@tto.test', 'password' => 'role-password-123'])->headers['Location'], 'kitchen staff land on their screen');
});

check('SIGNED OUT meanwhile: a form that was still open says that nothing was saved', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    Users::setPassword((int) Auth::user()['id'], 'changed-on-another-tablet-1');
    $r = post('/staff/ordering', ['paused' => '1']);
    truthy($r->status === 303 && str_contains($r->headers['Location'], '/team/login'), 'asked to sign in');
    $page = get('/team/login')->body;
    truthy(str_contains($page, 'notice error') && str_contains($page, 'You were signed out, so nothing was saved.'), 'and told that nothing was saved');
    truthy(!str_contains(get('/team/login')->body, 'nothing was saved'), 'once');
    get('/staff');
    truthy(!str_contains(get('/team/login')->body, 'nothing was saved'), 'not after only looking');
});

check("ROLES: the owner's role can't be given away or changed, and only the owner can change roles", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    teamSignIn('owner@tto.test', 'role-password-123');
    post('/admin/team/3/role', ['role' => 'owner']);
    same('cashier', Roles::of(3)['code'], "can't make a second owner");
    post('/admin/team/1/role', ['role' => 'kitchen']);
    same('owner', Roles::of(1)['code'], "can't demote the owner");
    same(422, post('/admin/team', ['name' => 'Eve', 'email' => 'eve@tto.test', 'password' => 'role-password-123', 'role' => 'owner'])->status);
    same(303, post('/admin/team', ['name' => 'Bea', 'email' => 'bea@tto.test', 'password' => 'role-password-123', 'role' => 'kitchen'])->status);
    same('kitchen', Roles::of(5)['code']);
    teamSignIn('manager@tto.test', 'role-password-123');
    same(403, post('/admin/team/2/role', ['role' => 'cashier'])->status, 'a manager is refused');
});

check('DEVICES: unregistered, wrong-type, forged and revoked devices are refused; signing in is still needed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    $blocked = static fn (string $p): bool => ($r = get($p))->status === 403 && str_contains($r->body, "isn't registered");
    teamSignIn('cashier@tto.test', 'role-password-123');
    truthy($blocked('/pos'), 'not registered');
    truthy(!str_contains(get('/pos')->body, 'action="/admin/devices"'), 'a cashier gets no register form');
    same(403, post('/admin/devices', ['name' => 'Mine', 'type' => 'pos'])->status, 'and cannot post one');

    teamSignIn('manager@tto.test', 'role-password-123');
    same('/pos', post('/admin/devices', ['name' => 'Counter tablet', 'type' => 'pos', 'open' => '1'])->headers['Location']);
    $jar = Devices::$testCookies;
    teamSignIn('cashier@tto.test', 'role-password-123');
    same(200, get('/pos')->status, 'registered');
    truthy($blocked('/kds'), 'a POS device is not a kitchen device');
    same(200, get('/staff')->status, 'online orders need no device');

    $token = (string) reset($jar);
    $row = Db::pdo()->query('SELECT * FROM devices')->fetch();
    same(hash('sha256', $token), $row['token_hash'], 'only a hash is stored');
    foreach (['1', (string) $row['token_hash'], str_repeat('0', 64), ''] as $forged) {
        Devices::$testCookies = array_fill_keys(array_keys($jar), $forged);
        truthy($blocked('/pos'), 'forged value refused');
    }
    Devices::$testCookies = $jar;
    newVisitor();
    same(303, get('/pos')->status, 'a registered device still needs a signed-in person');

    teamSignIn('owner@tto.test', 'role-password-123');
    post('/admin/devices/1/revoke');
    truthy($blocked('/pos'), 'revoked: refused on the next request');
    same(1, count(auditRows('device.revoked')));
    post('/admin/devices/1/revoke');
    same(1, count(auditRows('device.revoked')), 'revoking twice records once');
    same(422, post('/admin/devices', ['name' => '', 'type' => 'fridge'])->status);
});

check('RECORDS: each sensitive change writes one record with who and what, and nothing secret', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    teamSignIn('owner@tto.test', 'role-password-123');
    Db::pdo()->exec('DELETE FROM audit_logs');
    $new = 'fresh-password-789';
    $croissant = Db::pdo()->query("SELECT * FROM products WHERE name = 'Butter Croissant'")->fetch();
    $form = ['name' => $croissant['name'], 'description' => $croissant['description'], 'category_id' => $croissant['category_id'], 'is_active' => '1'];
    post('/admin/team/3/active', ['active' => '0']);
    post('/admin/team/3/active', ['active' => '1']);
    post('/admin/team/3/role', ['role' => 'kitchen']);
    post('/admin/team/3/role', ['role' => 'kitchen']); // no change, no record
    post('/admin/team/3/password', ['password' => $new]);
    post('/admin/devices', ['name' => 'Bar', 'type' => 'kds']);
    post('/admin/menu/' . $croissant['id'], $form + ['price' => (string) ($croissant['price'] + 5)]);
    post('/admin/menu/' . $croissant['id'], $form + ['price' => (string) ($croissant['price'] + 5)]); // same price, no record
    post('/staff/ordering', ['paused' => '1']);
    post('/staff/ordering', ['paused' => '0']);
    post('/admin/hours', hoursForm(['opens' => [1 => '10:00']]));
    $rows = Db::pdo()->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll();
    same(['account.turned_off', 'account.turned_on', 'account.role_changed', 'account.new_password', 'device.registered', 'product.price_changed', 'ordering.paused', 'ordering.resumed', 'hours.changed'], array_column($rows, 'action'));
    foreach ($rows as $r) {
        same(['team', 1], [$r['actor_type'], (int) $r['actor_id']], $r['action']);
    }
    same(['name' => 'Butter Croissant', 'from' => (int) $croissant['price'], 'to' => $croissant['price'] + 5], json_decode($rows[5]['details'], true));
    same(['from' => ['1' => '07:00-21:00'], 'to' => ['1' => '10:00-21:00']], array_map(static fn ($d) => array_combine(array_map('strval', array_keys($d)), $d), json_decode($rows[8]['details'], true)));
    $all = json_encode($rows);
    foreach ([$new, '$2y$', '@tto.test', (string) reset(Devices::$testCookies)] as $never) {
        truthy(!str_contains($all, $never), 'no secret or email in the records');
    }
    $threw = false;
    try {
        Audit::record('x', null, null, ['new_password' => 'x']);
    } catch (LogicException) {
        $threw = true;
    }
    truthy($threw, 'a secret-looking field is refused');
});

check('RECORDS: a lockout is recorded once; a change that fails to record is not saved', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    newVisitor();
    get('/team/login');
    for ($i = 0; $i < 7; $i++) {
        post('/team/login', ['email' => 'cashier@tto.test', 'password' => 'wrong']);
    }
    $r = auditRows('signin.locked');
    same([1, 'system', 3], [count($r), $r[0]['actor_type'], (int) $r[0]['subject_id']]);
    Db::pdo()->exec('RENAME TABLE audit_logs TO audit_logs_away');
    try {
        Users::setActive(3, false);
    } catch (PDOException) {
    }
    Db::pdo()->exec('RENAME TABLE audit_logs_away TO audit_logs');
    same(1, (int) Users::find(3)['is_active'], 'rolled back');
});

check('DATABASE: an existing café upgrades, every undo script works, and it can be upgraded again', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $wipe = static function () use ($pdo): void {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $pdo->exec("DROP TABLE `$t`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    };
    $schema = static function () use ($pdo): array {
        $out = [];
        foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $out[$t] = preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1]);
        }
        return $out;
    };
    $wipe();
    $dir = sys_get_temp_dir() . '/tto-mig-' . bin2hex(random_bytes(6));
    mkdir($dir);
    $files = array_map('basename', glob(TTO_PUBLIC . '/migrations/0*.sql'));
    $new = [];
    foreach ($files as $f) {
        if ($f < '0008') {
            copy(TTO_PUBLIC . "/migrations/$f", "$dir/$f");
        } else {
            $new[] = $f;
        }
    }
    try {
        (new Migrator($pdo, $dir))->migrate();
    } finally {
        array_map('unlink', glob("$dir/*.sql"));
        rmdir($dir);
    }
    // What the café has today, written the way the earlier code writes it.
    $pdo->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('Mika', 'm@tto.test', 'h1', 'owner'), ('Jun', 'j@tto.test', 'h2', 'staff')");
    $oldOrder = "INSERT INTO orders (public_token, customer_name, customer_phone, note, pickup_at, total, idempotency_key) VALUES ('%s', 'Ana', '0917', '', '2026-12-01 09:00:00', 145, '%s')";
    $pdo->exec(sprintf($oldOrder, str_repeat('a', 64), str_repeat('a', 32)));
    $before = $schema();
    $data = static fn (): array => [$pdo->query('SELECT id, name, email, password_hash, role, is_active FROM users ORDER BY id')->fetchAll(), $pdo->query('SELECT id, public_token, customer_name, total FROM orders ORDER BY id')->fetchAll(), $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()];
    $rows = $data();

    $up = static fn (): array => (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    same($new, $up(), 'applied');
    same($rows, $data(), 'existing data unchanged');
    same(['owner', 'cashier'], [Roles::of(1)['code'], Roles::of(2)['code']], 'owner stays Owner, staff become Cashier');
    same(1, (int) $pdo->query('SELECT COUNT(*) FROM orders WHERE branch_id IS NOT NULL')->fetchColumn(), 'orders belong to the branch');
    $pdo->exec(sprintf($oldOrder, str_repeat('b', 64), str_repeat('b', 32))); // the earlier code still works on it
    $rows = $data();
    foreach (array_reverse($new) as $f) {
        $undo = dirname(TTO_PUBLIC) . "/scripts/undo/$f";
        truthy(is_file($undo), "undo script for $f");
        foreach (Migrator::split((string) file_get_contents($undo)) as $sql) {
            $pdo->exec($sql);
        }
    }
    same($before, $schema(), 'undone: every table as it was');
    same($rows, $data(), 'and the data is still there');
    same($new, $up(), 'upgraded again');
    echo '          upgraded, undone and upgraded again: ' . implode(', ', $new) . "\n";
});
