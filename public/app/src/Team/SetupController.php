<?php
declare(strict_types=1);

namespace Tto\Team;

use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Config;
use Tto\Db;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Migrator;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * One-time setup for servers without a command line (Owner decision, 15 Nov 2026).
 * The page exists only while config.php holds a SETUP_KEY of at least 32 characters; otherwise it's
 * a 404. With the right key it applies pending migrations and, if there's no owner account yet,
 * creates it with a password the owner types. Remove SETUP_KEY afterwards.
 */
final class SetupController
{
    public const MIN_KEY = 32;
    private const MAX_TRIES = 5; // wrong keys per session before the page stops answering

    public static function enabled(): bool
    {
        return strlen((string) Config::get('SETUP_KEY', '')) >= self::MIN_KEY;
    }

    public static function form(Request $req): Response
    {
        if (!self::enabled()) {
            return \Tto\App::notFound();
        }
        return self::page();
    }

    public static function run(Request $req): Response
    {
        if (!self::enabled()) {
            return \Tto\App::notFound();
        }
        $tries = (int) Session::get('_setup_tries', 0);
        if ($tries >= self::MAX_TRIES) {
            return self::page(['key' => 'Too many wrong keys. Close the browser, check config.php and try again later.'], [], 429);
        }
        if (!hash_equals((string) Config::get('SETUP_KEY'), $req->input('setup_key'))) {
            Session::put('_setup_tries', $tries + 1);
            usleep(500000);
            return self::page(['key' => "That setup key doesn't match the one in config.php."], [], 403);
        }
        Session::forget('_setup_tries');

        $applied = (new Migrator(Db::pdo(), TTO_PUBLIC . '/migrations'))->migrate();

        $result = ['applied' => $applied, 'owner' => null];
        if (!self::ownerExists()) {
            $name = $req->input('name');
            $email = $req->input('email');
            $password = (string) ($req->post['password'] ?? '');
            $errors = Users::validate($name, $email, $password, 'owner');
            if ($errors) {
                return self::page($errors, $result + ['old' => ['name' => $name, 'email' => $email]], 422);
            }
            Users::create($name, $email, $password, 'owner');
            $result['owner'] = Users::normaliseEmail($email);
        }
        return self::page([], $result + ['done' => true]);
    }

    public static function ownerExists(): bool
    {
        try {
            return (bool) Db::pdo()->query("SELECT 1 FROM users WHERE role = 'owner' LIMIT 1")->fetchColumn();
        } catch (\PDOException) {
            return false; // table not created yet
        }
    }

    /** @param array<string,string> $errors @param array<string,mixed> $result */
    private static function page(array $errors = [], array $result = [], int $status = 200): Response
    {
        $pending = [];
        try {
            $pending = (new Migrator(Db::pdo(), TTO_PUBLIC . '/migrations'))->pending();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }
        return Response::html(View::render('team/setup', [
            'title' => 'Set up the team area',
            'errors' => $errors,
            'result' => $result,
            'pending' => $pending,
            'dbOk' => $dbOk,
            'ownerExists' => $dbOk && self::ownerExists(),
        ], 'layouts/app'), $status);
    }
}
