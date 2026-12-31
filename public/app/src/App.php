<?php
declare(strict_types=1);

namespace Tto;

use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Http\Router;
use Tto\Http\Security;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

final class App
{
    public static function router(): Router
    {
        $router = new Router();
        (require TTO_APP . '/routes.php')($router);
        return $router;
    }

    /**
     * Handle one request and return the response (no output); used by run() and by tests.
     * Every POST must carry the session's CSRF token, and team routes need a
     * signed-in team member with the route's permission, and for POS and kitchen a registered device.
     * All of it is checked here, before any handler.
     */
    public static function handle(Request|string $req, string $uri = '/'): Response
    {
        if (is_string($req)) {
            $req = new Request($req, Router::pathFromUri($uri));
        }
        try {
            $match = self::router()->match($req->method, $req->path);
            if ($match['status'] === 'method_not_allowed') {
                $res = Response::text('Method not allowed', 405);
                $res->headers['Allow'] = implode(', ', $match['allowed'] ?? []);
                return $res;
            }
            if ($match['status'] !== 'found') {
                return self::notFound();
            }
            if ($req->method === 'POST' && !Csrf::valid($req->post)) {
                return self::expiredForm();
            }
            $permission = $match['permission'] ?? null;
            if ($permission !== null) {
                if (!Auth::check()) {
                    if ($req->method === 'POST' && ($req->post['_ajax'] ?? '') !== '1') {
                        Session::flash('You were signed out, so nothing was saved. Sign in, then do it again.', 'error');
                    }
                    return Response::redirect(url('/team/login') . '?next=' . rawurlencode($req->method === 'GET' ? $req->path : '/staff'));
                }
                if (!Auth::can($permission)) {
                    return self::forbidden();
                }
                if (($match['device'] ?? null) !== null && \Tto\Devices\Devices::current($match['device']) === null) {
                    return \Tto\Devices\DeviceController::needsDevice($match['device']);
                }
            }
            if (($match['customer'] ?? false) && \Tto\Customer\CustomerAuth::user() === null) {
                return Response::redirect(url('/account/login') . ($req->method === 'GET' ? '?next=' . rawurlencode($req->path) : ''));
            }
            $res = ($match['handler'])($req, $match['params'] ?? []);
            return $res instanceof Response ? $res : Response::html((string) $res);
        } catch (\Throwable $e) {
            // The database repeats what was typed, like an email address. That stays out of the log.
            $said = preg_replace("/(Duplicate entry|value:?) '.*' for /sU", '$1 (left out) for ', $e->getMessage()) ?? '';
            error_log('[tto] ' . $e::class . ': ' . $said . ' in ' . $e->getFile() . ':' . $e->getLine());
            return self::serverError($e);
        }
    }

    public static function run(): void
    {
        $req = Request::fromGlobals();
        $res = self::handle($req);
        http_response_code($res->status);
        header_remove('X-Powered-By'); // don't advertise the PHP version
        $headers = Security::headers() + $res->headers;
        // A page may only tighten the referrer policy (the password reset page sends none).
        if (($res->headers['Referrer-Policy'] ?? '') === 'no-referrer') {
            $headers['Referrer-Policy'] = 'no-referrer';
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $headers['Cache-Control'] = 'no-store';
        }
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($req->method !== 'HEAD') {
            echo $res->body;
        }
    }

    public static function notFound(): Response
    {
        return Response::html(View::render('pages/404', ['title' => 'Page not found', 'active' => '', 'noindex' => true, 'description' => "This page isn't on the T'TO Coffee and Tea website."]), 404);
    }

    public static function forbidden(): Response
    {
        return Response::html(View::render('team/forbidden', ['title' => 'No access'], 'layouts/app'), 403);
    }

    private static function expiredForm(): Response
    {
        return Response::html(View::render('pages/expired', ['title' => 'Please try again', 'active' => '', 'noindex' => true]), 403);
    }

    private static function serverError(\Throwable $e): Response
    {
        try {
            $detail = Config::isLocal() ? $e::class . ': ' . $e->getMessage() : null;
            return Response::html(View::render('pages/500', ['title' => 'Something went wrong', 'active' => '', 'detail' => $detail, 'noindex' => true]), 500);
        } catch (\Throwable) {
            return Response::text('Something went wrong on our side. Please try again in a moment.', 500);
        }
    }
}
