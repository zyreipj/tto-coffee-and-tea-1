<?php
declare(strict_types=1);

namespace Tto\Referral;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Customer\CustomerAuth;
use Tto\Http\RateLimit;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Rules as PointRules;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Share the Good: the link a friend opens, the page of the customer who invites, and the rules (loyalty.manage). */
final class ReferralController
{
    /** GET /invite/{code}: the offer, with the form to register. It never says who invites. */
    public static function offer(Request $req, array $params): Response
    {
        $typed = (string) $params['code'];
        $state = 'open';
        $status = 200;
        $code = Referrals::clean($typed);
        if (($c = CustomerAuth::user()) !== null) {
            $state = $code !== null && $code === Referrals::codeOf((int) $c['id']) ? 'own' : 'member'; // the code isn't looked up, so this says nothing about it
        } elseif (!Referrals::isOpen()) {
            $state = 'closed';
        } else {
            $r = Referrals::find($typed, $req->ip);
            if ($r['account'] === null) {
                [$state, $status] = $r['locked'] ? ['locked', 429] : ['unknown', 404];
            }
        }
        return self::page('pages/invite', ['title' => 'An invitation', 'active' => '', 'description' => "A friend invites you to T'TO Coffee and Tea.", 'state' => $state, 'code' => $code, 'rules' => Rules::current()], $status);
    }

    /** GET /account/invite */
    public static function show(Request $req): Response
    {
        $id = (int) CustomerAuth::user()['id'];
        $code = Referrals::codeOf($id);
        return self::page('account/invite', [
            'title' => 'Invite a friend', 'active' => 'account', 'description' => "Invite a friend to T'TO.", 'rules' => Rules::current(), 'open' => Referrals::isOpen(),
            'bought' => $code !== null || Referrals::hasBought($id), 'link' => $code === null ? null : absolute_url('/invite/' . $code), 'code' => $code, 'totals' => Referrals::totals($id), 'flash' => Session::takeFlash(),
        ]);
    }

    /** POST /account/invite: "Get my link". Sending it twice keeps the first code. */
    public static function makeLink(Request $req): Response
    {
        if (!RateLimit::allow('invite', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        $r = Referrals::makeCode((int) CustomerAuth::user()['id']);
        Session::flash($r['message'], $r['ok'] ? 'ok' : 'error');
        return Response::redirect(url('/account/invite'));
    }

    /** GET /admin/loyalty/invitations */
    public static function rules(Request $req): Response
    {
        return self::rulesPage();
    }

    public static function saveRules(Request $req): Response
    {
        $v = Rules::validate($req->post);
        if ($v['errors']) {
            return self::rulesPage($v['errors'], $v['data'], 'Nothing was saved. Check the marked fields.');
        }
        $r = Rules::save($v['data'], (int) $req->input('version'), (int) Auth::user()['id']);
        if (!$r['ok']) {
            return self::rulesPage([], null, $r['message']); // the form shows the rules in force
        }
        Session::flash($r['message']);
        return Response::redirect(url('/admin/loyalty/invitations'));
    }

    /** @param array<string,string> $errors @param array<string,mixed>|null $old */
    private static function rulesPage(array $errors = [], ?array $old = null, ?string $error = null): Response
    {
        $versions = Rules::versions();
        return Response::html(View::render('admin/invitations', [
            'title' => 'Invitations', 'tab' => 'loyalty', 'now' => $versions[0], 'form' => ($old ?? []) + $versions[0], 'versions' => $versions, 'points' => PointRules::current()['is_on'] === 1, 'key' => Referrals::hasKey(),
            'errors' => $errors, 'error' => $error, 'flash' => Session::takeFlash(),
        ], 'layouts/app'), $error !== null ? 422 : 200);
    }

    /** @param array<string,mixed> $data */
    private static function page(string $view, array $data, int $status = 200): Response
    {
        $res = Response::html(View::render($view, $data + ['noindex' => true]), $status);
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }
}
