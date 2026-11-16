<?php
declare(strict_types=1);

namespace Tto\Team;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Team sign-in, the order screen shell and team accounts (owner only). */
final class TeamController
{
    public static function loginForm(Request $req): Response
    {
        if (Auth::check()) {
            return Response::redirect(url('/staff'));
        }
        return Response::html(self::loginPage('', '', $req->query['next'] ?? ''));
    }

    public static function login(Request $req): Response
    {
        $email = $req->input('email');
        $password = (string) ($req->post['password'] ?? '');
        $next = self::safeNext($req->input('next'));

        if ($email === '' || $password === '') {
            return Response::html(self::loginPage($email, 'Enter your email and password.', $next), 422);
        }
        $r = Auth::attempt($email, $password, $req->ip);
        if (!$r['ok']) {
            $msg = ($r['error'] ?? '') === 'locked'
                ? 'Too many tries. For your security, sign-in is paused for this account. Try again in ' . $r['locked_minutes'] . ' minute' . ($r['locked_minutes'] === 1 ? '' : 's') . '.'
                : "That email and password don't match an active team account. Check them and try again.";
            return Response::html(self::loginPage($email, $msg, $next), ($r['error'] ?? '') === 'locked' ? 429 : 422);
        }
        return Response::redirect($next !== '' ? $next : url('/staff'));
    }

    public static function logout(Request $req): Response
    {
        Auth::logout();
        Session::flash("You're signed out.");
        return Response::redirect(url('/team/login'));
    }

    public static function orders(Request $req): Response
    {
        return Response::html(View::render('team/orders', [
            'title' => 'Orders',
            'tab' => 'orders',
            'ordering' => \Tto\Cafe\Ordering::state(\Tto\Clock::now()),
            'flash' => Session::takeFlash(),
        ], 'layouts/app'));
    }

    public static function team(Request $req, array $errors = [], array $old = [], int $status = 200): Response
    {
        return Response::html(View::render('team/team', [
            'title' => 'Team',
            'tab' => 'team',
            'users' => Users::all(),
            'errors' => $errors,
            'old' => $old,
            'flash' => Session::takeFlash(),
            'me' => Auth::user(),
        ], 'layouts/app'), $status);
    }

    public static function create(Request $req): Response
    {
        $old = ['name' => $req->input('name'), 'email' => $req->input('email')];
        $password = (string) ($req->post['password'] ?? '');
        // Owners add staff accounts (approved scope); the owner account itself is created at setup.
        $errors = Users::validate($old['name'], $old['email'], $password, 'staff');
        if ($errors) {
            return self::team($req, $errors, $old, 422);
        }
        Users::create($old['name'], $old['email'], $password, 'staff');
        Session::flash('Added ' . $old['name'] . '. Share the password with them in person.');
        return Response::redirect(url('/admin/team'));
    }

    public static function setActive(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $u = Users::find($id);
        $me = Auth::user();
        if ($u === null || $u['role'] !== 'staff' || $me === null || (int) $me['id'] === $id) {
            Session::flash('Only staff accounts can be turned off or on.', 'error');
            return Response::redirect(url('/admin/team'));
        }
        $active = $req->input('active') === '1';
        Users::setActive($id, $active);
        Session::flash(($active ? 'Turned on ' : 'Turned off ') . $u['name'] . '.');
        return Response::redirect(url('/admin/team'));
    }

    public static function setPassword(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $u = Users::find($id);
        if ($u === null || $u['role'] !== 'staff') {
            Session::flash('You can set new passwords for staff accounts.', 'error');
            return Response::redirect(url('/admin/team'));
        }
        $password = (string) ($req->post['password'] ?? '');
        if ($p = Users::passwordProblem($password)) {
            Session::flash('New password for ' . $u['name'] . ' not saved: ' . lcfirst($p), 'error');
            return Response::redirect(url('/admin/team'));
        }
        Users::setPassword($id, $password);
        Session::flash('Saved a new password for ' . $u['name'] . '.');
        return Response::redirect(url('/admin/team'));
    }

    private static function loginPage(string $email, string $error, string $next): string
    {
        return View::render('team/login', [
            'title' => 'Team sign in',
            'email' => $email,
            'error' => $error,
            'next' => self::safeNext($next),
            'flash' => Session::takeFlash(),
        ], 'layouts/app');
    }

    /** Only local team paths are allowed as a return address (no open redirects). */
    private static function safeNext(string $next): string
    {
        return preg_match('#^/(staff|admin)(/[A-Za-z0-9/_-]*)?$#', $next) ? $next : '';
    }
}
