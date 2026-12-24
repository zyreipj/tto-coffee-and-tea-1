<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Auth\Session;
use Tto\Customer\CustomerAuth;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rules;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The signed-in customer's own points. */
final class RewardsController
{
    /** GET /account/rewards: the balance, when it expires, and every row. */
    public static function show(Request $req): Response
    {
        $points = LoyaltyService::balance((int) CustomerAuth::user()['id']);
        $page = max(1, min(1000, (int) ($req->query['page'] ?? 1)));
        $res = Response::html(View::render('account/rewards', [
            'title' => 'Rewards', 'active' => 'account', 'noindex' => true, 'description' => "Your T'TO points.",
            'points' => $points, 'rows' => $points['id'] === null ? [] : LoyaltyService::rows($points['id'], $page), 'page' => $page,
            'rules' => Rules::current(), 'groups' => Rules::groupNames(Rules::current()),
            'flash' => Session::takeFlash(),
        ]));
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }
}
