<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Customer\Consent;
use Tto\Http\RateLimit;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Mail\Deliveries;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * /stop-emails/{token}, the link in every optional email. It needs no sign-in and never says whose it is. Opening it changes
 * nothing, because mail programs open links by themselves; the button does.
 */
final class StopEmailsController
{
    public static function show(Request $req, array $params): Response
    {
        if (!RateLimit::allow('stop', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        $token = (string) $params['token'];
        $of = Deliveries::stopFor($token);
        $choice = $of === null ? null : Consent::EMAILS[$of['kind']];
        $res = Response::html(View::render('pages/stop-emails', [
            'title' => 'Stop emails', 'active' => '', 'noindex' => true, 'description' => "Stop optional emails from T'TO.",
            'token' => $token, 'choice' => $choice, 'on' => $of !== null && (Consent::of($of['customer'])[$choice] ?? false),
        ]), $of === null ? 404 : 200);
        $res->headers['Cache-Control'] = 'no-store, private';
        $res->headers['Referrer-Policy'] = 'no-referrer'; // the token never leaves in a Referer header
        return $res;
    }

    /** Works at once, also for emails that are waiting. Doing it twice changes nothing. */
    public static function stop(Request $req, array $params): Response
    {
        if (!RateLimit::allow('stop', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        $of = Deliveries::stopFor((string) $params['token']);
        if ($of === null) {
            return self::show($req, $params);
        }
        Consent::set($of['customer'], [Consent::EMAILS[$of['kind']] => false], 'stop_link');
        return Response::redirect(url('/stop-emails/' . $params['token']));
    }
}
