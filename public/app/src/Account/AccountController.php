<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Customer\Consent;
use Tto\Customer\CustomerAuth;
use Tto\Customer\Customers;
use Tto\Customer\EmailLinks;
use Tto\Db;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rules;
use Tto\Message\Messages;
use Tto\Message\Reminders;
use Tto\Order\OrderService;
use Tto\Referral\Referrals;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The customer area. Routes marked for customers are checked in App before they get here. */
final class AccountController
{
    private const INVALID = "That email and password don't match an account. Check them and try again.";
    private const LOCKED = 'Too many tries. Wait 15 minutes, then try again.';

    public static function home(Request $req): Response
    {
        $c = CustomerAuth::user();
        if ($c !== null) {
            Reminders::make((int) $c['id']);
        }
        return self::page('home', 'Your account', ['customer' => $c, 'orders' => $c ? Customers::orders((int) $c['id']) : [], 'unread' => $c ? Messages::unread((int) $c['id']) : 0,
            'points' => $c ? LoyaltyService::balance((int) $c['id']) : null, 'cards' => $c ? Campaigns::cards((int) $c['id']) : [], 'joinable' => $c ? Campaigns::joinable((int) $c['id']) : [], 'collecting' => $c !== null && Rules::current()['is_on'] === 1,
            'invitation' => $c ? Referrals::waitingFor((int) $c['id']) : null, 'inviting' => $c !== null && Referrals::isOpen()]);
    }

    public static function loginForm(Request $req): Response
    {
        if (CustomerAuth::user() !== null) {
            return Response::redirect(url('/account'));
        }
        return self::page('login', 'Sign in', ['email' => '', 'error' => '', 'next' => self::safeNext($req->query['next'] ?? '')]);
    }

    public static function login(Request $req): Response
    {
        $email = $req->input('email');
        $next = self::safeNext($req->input('next'));
        $r = CustomerAuth::attempt($email, self::password($req, 'password'), $req->ip);
        if (!$r['ok']) {
            $locked = $r['locked'] ?? false;
            return self::page('login', 'Sign in', ['email' => $email, 'error' => $locked ? self::LOCKED : self::INVALID, 'next' => $next], $locked ? 429 : 422);
        }
        Reminders::make((int) CustomerAuth::user()['id']);
        return Response::redirect(url($next !== '' ? $next : '/account'));
    }

    public static function logout(Request $req): Response
    {
        CustomerAuth::signOut();
        Session::flash("You're signed out.");
        return Response::redirect(url('/account/login'));
    }

    public static function registerForm(Request $req): Response
    {
        return CustomerAuth::user() !== null ? Response::redirect(url('/account')) : self::emailPage('register');
    }

    public static function register(Request $req): Response
    {
        return self::sendLink($req, 'register');
    }

    public static function forgotForm(Request $req): Response
    {
        return self::emailPage('reset');
    }

    public static function forgot(Request $req): Response
    {
        return self::sendLink($req, 'reset');
    }

    public static function finishForm(Request $req, array $params): Response
    {
        return self::finishPage((string) $params['token']);
    }

    public static function finish(Request $req, array $params): Response
    {
        $token = (string) $params['token'];
        $email = EmailLinks::emailFor('register', $token);
        if ($email === null) {
            return self::finishPage($token);
        }
        $v = Customers::validateProfile($req->post);
        $errors = $v['errors'] + self::newPasswordErrors($req);
        if ($v['data']['marketing'] && $req->input('wording') !== Consent::version('registering')) {
            $errors['marketing'] = 'The words next to this box changed while the page was open. Tick it again if you want this.';
            $v['data']['marketing'] = false;
        }
        $code = mb_substr($req->input('code'), 0, 200);
        if ($errors) {
            return self::finishPage($token, $errors, $v['data'] + ['code' => $code, 'tried' => $req->input('tried')], 422);
        }
        $inviter = null;
        if ($code !== '' && Referrals::isOpen()) {
            $found = Referrals::find($code, $req->ip);
            $inviter = $found['account'];
            if ($inviter === null && !$found['locked'] && $code !== $req->input('tried')) { // said once, because a code can't be added later; it never stops anyone
                return self::finishPage($token, ['code' => "That code doesn't work. Check it, or type your password and create your account without an invitation. A code can't be added later."], $v['data'] + ['code' => $code, 'tried' => $code], 422);
            }
        }
        $invited = false;
        try {
            $id = OrderService::retryOnce(static function () use ($token, $email, $v, $req, $inviter, &$invited): ?int {
                return Db::tx(static function (\PDO $pdo) use ($token, $email, $v, $req, $inviter, &$invited): ?int {
                    if (!EmailLinks::claim('register', $token)) {
                        return null;
                    }
                    $id = Customers::create($email, $v['data'], self::password($req, 'password'));
                    $invited = $inviter !== null && Referrals::register($pdo, $id, $inviter);
                    return $id;
                });
            });
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            $id = null; // the address got an account in the meantime
        }
        if ($id === null) {
            return self::finishPage($token);
        }
        CustomerAuth::signIn($id);
        Session::flash('Welcome! Your account is ready' . ($invited ? ', and your invitation is saved.' : ($code !== '' ? ', but without an invitation: the code couldn\'t be used.' : '.')));
        return Response::redirect(url('/account'));
    }

    public static function resetForm(Request $req, array $params): Response
    {
        return self::resetPage((string) $params['token']);
    }

    public static function reset(Request $req, array $params): Response
    {
        $token = (string) $params['token'];
        $email = EmailLinks::emailFor('reset', $token);
        $c = $email !== null ? Customers::findByEmail($email) : null;
        if ($c === null) {
            return self::resetPage($token);
        }
        $errors = self::newPasswordErrors($req);
        if ($errors) {
            return self::resetPage($token, $errors, 422);
        }
        $done = Db::tx(static function (\PDO $pdo) use ($token, $c, $req): bool {
            if (!EmailLinks::claim('reset', $token)) {
                return false;
            }
            Customers::setPassword((int) $c['id'], self::password($req, 'password'));
            $pdo->prepare("DELETE FROM customer_attempts WHERE kind = 'sign_in' AND email = ?")->execute([$c['email']]);
            return true;
        });
        if (!$done) {
            return self::resetPage($token);
        }
        CustomerAuth::signOut();
        Session::flash('Your new password is saved. Sign in with it.');
        return Response::redirect(url('/account/login'));
    }

    /** @param array<string,string> $errors @param array<string,mixed> $old */
    public static function details(Request $req, array $errors = [], array $old = [], int $status = 200): Response
    {
        $c = CustomerAuth::user();
        $old += ['name' => $c['name'], 'phone_raw' => (string) $c['phone']];
        return self::page('details', 'Your details', ['customer' => $c, 'errors' => $errors, 'old' => $old, 'points' => LoyaltyService::balance((int) $c['id'])['balance'], 'lost' => Campaigns::lostWith((int) $c['id']), 'wasInvited' => Referrals::wasRewarded((int) $c['id'])], $status);
    }

    public static function saveDetails(Request $req): Response
    {
        $v = Customers::validateProfile($req->post);
        if ($v['errors']) {
            return self::details($req, $v['errors'], $v['data'], 422);
        }
        Customers::updateProfile((int) CustomerAuth::user()['id'], $v['data']);
        Session::flash('Your details are saved.');
        return Response::redirect(url('/account/details'));
    }

    public static function changePassword(Request $req): Response
    {
        $errors = self::newPasswordErrors($req);
        if (!$errors && !CustomerAuth::confirmPassword(self::password($req, 'current'), $req->ip)) {
            $errors['current'] = "That isn't your current password. After 5 wrong tries, wait 15 minutes.";
        }
        if ($errors) {
            return self::details($req, $errors, [], 422);
        }
        $id = (int) CustomerAuth::user()['id'];
        Customers::setPassword($id, self::password($req, 'password'));
        CustomerAuth::signIn($id); // this browser stays signed in; every other one is signed out
        Session::flash("Your new password is saved. You're signed out everywhere else.");
        return Response::redirect(url('/account/details'));
    }

    public static function delete(Request $req): Response
    {
        if (!CustomerAuth::confirmPassword(self::password($req, 'delete_password'), $req->ip)) {
            return self::details($req, ['delete_password' => "That isn't your password. Your account wasn't deleted. After 5 wrong tries, wait 15 minutes."], [], 422);
        }
        Customers::delete((int) CustomerAuth::user()['id'], 'customer asked');
        CustomerAuth::signOut();
        Session::flash('Your account and details are deleted.');
        return Response::redirect(url('/account'));
    }

    public static function privacy(Request $req): Response
    {
        return Response::html(View::render('pages/privacy', ['title' => 'Privacy', 'active' => '', 'noindex' => true, 'description' => "How T'TO Coffee and Tea uses your details."]));
    }

    private static function sendLink(Request $req, string $purpose): Response
    {
        $email = $req->input('email');
        $code = $purpose === 'register' ? Referrals::clean($req->input('code')) : null; // from an invitation; checked when the account is made
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            return self::emailPage($purpose, $email, false, 'Enter your email address, like name@example.com.', 422, $code);
        }
        EmailLinks::request($purpose, $email, $req->ip, $code);
        return self::emailPage($purpose, $email, true); // the same reply for every address
    }

    private static function emailPage(string $purpose, string $email = '', bool $sent = false, string $error = '', int $status = 200, ?string $code = null): Response
    {
        return self::page('email', $purpose === 'register' ? 'Create your account' : 'Forgot your password?', ['purpose' => $purpose, 'email' => $email, 'sent' => $sent, 'error' => $error, 'code' => $code], $status);
    }

    /** @param array<string,string> $errors @param array<string,mixed> $old */
    private static function finishPage(string $token, array $errors = [], array $old = [], int $status = 200): Response
    {
        $email = EmailLinks::emailFor('register', $token);
        return self::linkPage('finish', 'Finish your account', ['token' => $token, 'email' => $email, 'errors' => $errors, 'old' => $old + ['code' => (string) EmailLinks::codeFor($token), 'tried' => ''], 'inviting' => Referrals::isOpen()], $email === null ? 410 : $status);
    }

    /** @param array<string,string> $errors */
    private static function resetPage(string $token, array $errors = [], int $status = 200): Response
    {
        $valid = EmailLinks::emailFor('reset', $token) !== null;
        return self::linkPage('reset', 'Choose a new password', ['token' => $token, 'valid' => $valid, 'errors' => $errors], $valid ? $status : 410);
    }

    /** @param array<string,mixed> $data */
    private static function linkPage(string $view, string $title, array $data, int $status): Response
    {
        $res = self::page($view, $title, $data, $status);
        $res->headers['Referrer-Policy'] = 'no-referrer'; // the link's token never leaves in a Referer header
        return $res;
    }

    /** @param array<string,mixed> $data */
    private static function page(string $view, string $title, array $data, int $status = 200): Response
    {
        $res = Response::html(View::render('account/' . $view, $data + [
            'title' => $title,
            'active' => 'account',
            'noindex' => true,
            'description' => "Your T'TO account: orders and details.",
            'flash' => Session::exists() ? Session::takeFlash() : null,
        ]), $status);
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }

    /** @return array<string,string> */
    private static function newPasswordErrors(Request $req): array
    {
        $p = Users::passwordProblem(self::password($req, 'password'));
        return $p !== null ? ['password' => $p] : [];
    }

    private static function password(Request $req, string $key): string
    {
        return is_string($req->post[$key] ?? null) ? $req->post[$key] : '';
    }

    /** Only these return addresses (no open redirects). */
    private static function safeNext(string $next): string
    {
        return in_array($next, ['/order', '/account/details', '/account/rewards', '/account/messages', '/account/invite'], true) ? $next : '';
    }
}
