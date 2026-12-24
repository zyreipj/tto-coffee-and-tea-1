<?php
declare(strict_types=1);

namespace Tto\Team;

use Tto\Auth\Auth;
use Tto\Auth\PasswordReset;
use Tto\Auth\Roles;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Team sign-in, the owner's password reset, the order screen shell and team accounts (owner only). */
final class TeamController
{
    public static function loginForm(Request $req): Response
    {
        if (Auth::check()) {
            return Response::redirect(url(Auth::home()));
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
        return Response::redirect($next !== '' ? $next : url(Auth::home()));
    }

    public static function logout(Request $req): Response
    {
        Auth::logout();
        Session::flash("You're signed out.");
        return Response::redirect(url('/team/login'));
    }

    /** "Forgot your password?" (change request, 19 Nov 2026): the owner gets a reset link by email. */
    public static function forgotForm(Request $req): Response
    {
        return self::forgotPage('', false);
    }

    public static function forgot(Request $req): Response
    {
        $email = $req->input('email');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::forgotPage($email, false, 'Enter your email address, like name@example.com.', 422);
        }
        PasswordReset::request($email, $req->ip);
        // The same reply for every address, so the form doesn't reveal who has an account.
        return self::forgotPage($email, true);
    }

    public static function resetForm(Request $req, array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        return self::resetPage($token, PasswordReset::userFor($token) !== null);
    }

    public static function reset(Request $req, array $params): Response
    {
        $token = (string) ($params['token'] ?? '');
        if (PasswordReset::userFor($token) === null) {
            return self::resetPage($token, false, '', 410);
        }
        $password = (string) ($req->post['password'] ?? '');
        $confirm = (string) ($req->post['password_confirm'] ?? '');
        $problem = Users::passwordProblem($password) ?? ($password !== $confirm ? "The two passwords don't match. Type the same password in both boxes." : null);
        if ($problem !== null) {
            return self::resetPage($token, true, $problem, 422);
        }
        if (!PasswordReset::complete($token, $password)) {
            return self::resetPage($token, false, '', 410);
        }
        Auth::logout();
        Session::flash('Your new password is saved. Sign in with it.');
        return Response::redirect(url('/team/login'));
    }

    private static function forgotPage(string $email, bool $sent, string $error = '', int $status = 200): Response
    {
        return Response::html(View::render('team/forgot', [
            'title' => 'Forgot your password?',
            'email' => $email,
            'sent' => $sent,
            'error' => $error,
            'minutes' => PasswordReset::VALID_MINUTES,
        ], 'layouts/app'), $status);
    }

    private static function resetPage(string $token, bool $valid, string $error = '', int $status = 200): Response
    {
        $res = Response::html(View::render('team/reset', [
            'title' => 'Choose a new password',
            'token' => $valid ? $token : '',
            'valid' => $valid,
            'error' => $error,
            'min' => Users::MIN_PASSWORD,
        ], 'layouts/app'), $valid || $status !== 200 ? $status : 410);
        $res->headers['Cache-Control'] = 'no-store';
        $res->headers['Referrer-Policy'] = 'no-referrer'; // the link's token never leaves in a Referer header
        return $res;
    }

    public static function team(Request $req, array $errors = [], array $old = [], int $status = 200): Response
    {
        return Response::html(View::render('team/team', [
            'title' => 'Team',
            'tab' => 'team',
            'users' => Users::all(),
            'roles' => Roles::assignable(),
            'errors' => $errors,
            'old' => $old,
            'flash' => Session::takeFlash(),
            'me' => Auth::user(),
        ], 'layouts/app'), $status);
    }

    public static function create(Request $req): Response
    {
        $role = $req->input('role', 'cashier');
        $old = ['name' => $req->input('name'), 'email' => $req->input('email'), 'role' => $role];
        $password = (string) ($req->post['password'] ?? '');
        // The owner account itself is created at setup; every other role can be given here.
        $errors = Users::validate($old['name'], $old['email'], $password, isset(Roles::assignable()[$role]) ? $role : '');
        if ($errors) {
            return self::team($req, $errors, $old, 422);
        }
        Users::create($old['name'], $old['email'], $password, $role);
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

    public static function setRole(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $u = Users::find($id);
        $role = Roles::assignable()[$req->input('role')] ?? null;
        if ($u === null || $u['role'] !== 'staff' || $role === null) {
            Session::flash('Choose a role for a staff account.', 'error');
            return Response::redirect(url('/admin/team'));
        }
        Roles::change($id, (string) $role['code']);
        Session::flash($u['name'] . ' now has the ' . $role['name'] . ' role.');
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
        return preg_match('#^/(staff|admin|pos|kds)(/[A-Za-z0-9/_-]*)?$#', $next) ? $next : '';
    }
}
