<?php
declare(strict_types=1);

use Tto\App;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Config;
use Tto\Db;
use Tto\Http\Request;

function setupPost(array $post): \Tto\Http\Response
{
    $post[Csrf::FIELD] = Csrf::token();
    return App::handle(new Request('POST', '/team/setup', $post));
}

function emptyTestDatabase(): void
{
    $pdo = Db::pdo();
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', (string) $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
}

check('setup page is a 404 unless config.php has a SETUP_KEY of 32+ characters', function () {
    Config::set('SETUP_KEY', '');
    same(404, App::handle('GET', '/team/setup')->status);
    Config::set('SETUP_KEY', 'too-short');
    same(404, App::handle('GET', '/team/setup')->status);
    Session::reset();
    same(404, setupPost(['setup_key' => 'too-short'])->status, 'POST too');
    Config::set('SETUP_KEY', str_repeat('k', 32));
    same(200, App::handle('GET', '/team/setup')->status);
    Config::set('SETUP_KEY', '');
});

check('setup with the right key migrates an empty database and creates the first owner; then refuses a second owner', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    emptyTestDatabase();
    $key = bin2hex(random_bytes(20));
    Config::set('SETUP_KEY', $key);
    Session::reset();
    $res = setupPost(['setup_key' => 'wrong-' . $key, 'name' => 'Mika', 'email' => 'mika@tto.test', 'password' => 'a-long-password-1']);
    same(403, $res->status, 'wrong key');
    same([], Db::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), 'nothing ran with a wrong key');

    $res = setupPost(['setup_key' => $key, 'name' => 'Mika Santos', 'email' => 'mika@tto.test', 'password' => 'short']);
    same(422, $res->status, 'weak password refused');
    truthy(str_contains($res->body, 'Use at least 12 characters'), 'password error shown');
    same(0, (int) Db::pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn(), 'no owner yet (but tables now exist)');

    $res = setupPost(['setup_key' => $key, 'name' => 'Mika Santos', 'email' => 'mika@tto.test', 'password' => 'a-long-password-1']);
    same(200, $res->status);
    truthy(str_contains($res->body, 'Owner account created for mika@tto.test'), 'confirms owner');
    truthy(str_contains($res->body, 'remove SETUP_KEY'), 'tells to remove the key');
    $u = Users::findByEmailWithHash('mika@tto.test');
    same('owner', $u['role']);
    truthy(password_verify('a-long-password-1', $u['password_hash']), 'hashed');

    // Running it again only migrates; it never creates or changes an owner.
    $res = setupPost(['setup_key' => $key, 'name' => 'Intruder', 'email' => 'x@tto.test', 'password' => 'another-long-pass']);
    same(200, $res->status);
    truthy(str_contains($res->body, 'already up to date'), 'nothing to migrate');
    same(null, Users::findByEmailWithHash('x@tto.test'), 'no second owner');
    same(1, (int) Db::pdo()->query("SELECT COUNT(*) FROM users WHERE role='owner'")->fetchColumn());
    Config::set('SETUP_KEY', '');
    same(404, App::handle('GET', '/team/setup')->status, 'dead again once the key is removed');
});

check('setup stops answering after 5 wrong keys in a session', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Config::set('SETUP_KEY', bin2hex(random_bytes(20)));
    Session::reset();
    for ($i = 0; $i < 5; $i++) {
        same(403, setupPost(['setup_key' => 'nope-' . $i])->status);
    }
    same(429, setupPost(['setup_key' => (string) Config::get('SETUP_KEY')])->status, 'even the right key waits');
    Config::set('SETUP_KEY', '');
});
