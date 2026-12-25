<?php
declare(strict_types=1);

namespace Tto\Account;

use Tto\Auth\Session;
use Tto\Customer\CustomerAuth;
use Tto\Http\RateLimit;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Loyalty\Rules;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The signed-in customer's own points, sticker cards and rewards. */
final class RewardsController
{
    /** Session: the code this customer opened. Only its hash is in the database. */
    private const CODE = 'reward_code';

    /** GET /account/rewards: the balance, the cards, the rewards, an open code and every row. */
    public static function show(Request $req): Response
    {
        $customerId = (int) CustomerAuth::user()['id'];
        $points = LoyaltyService::balance($customerId);
        $page = max(1, min(1000, (int) ($req->query['page'] ?? 1)));
        $stickerPage = max(1, min(1000, (int) ($req->query['stickers'] ?? 1)));
        $res = Response::html(View::render('account/rewards', [
            'title' => 'Rewards', 'active' => 'account', 'noindex' => true, 'description' => "Your T'TO points and sticker cards.",
            'points' => $points, 'rows' => $points['id'] === null ? [] : LoyaltyService::rows($points['id'], $page), 'page' => $page,
            'cards' => Campaigns::cards($customerId), 'joinable' => Campaigns::joinable($customerId), 'stickerPage' => $stickerPage,
            'stickerRows' => $points['id'] === null ? [] : LoyaltyService::stickerRows($points['id'], $stickerPage),
            'rewards' => Rewards::shown(), 'code' => self::code($customerId),
            'rules' => Rules::current(), 'groups' => Rules::groupNames(Rules::current()),
            'flash' => Session::takeFlash(),
        ]));
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }

    /** POST /account/rewards/join: from now on this customer's orders count for the campaign. */
    public static function join(Request $req): Response
    {
        if (!RateLimit::allow('reward', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        $r = LoyaltyService::join((int) CustomerAuth::user()['id'], (int) $req->input('id'));
        Session::flash($r['message'], $r['ok'] ? 'ok' : 'error');
        return Response::redirect(url('/account/rewards'));
    }

    /** POST /account/rewards/code: a one-time code for the counter, for a reward ('id') or a full sticker card ('card'). It replaces an earlier one. */
    public static function openCode(Request $req): Response
    {
        if (!RateLimit::allow('reward', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        $customerId = (int) CustomerAuth::user()['id'];
        $card = (int) $req->input('card') ?: null;
        $id = $card === null ? (int) $req->input('id') : Campaigns::cardReward($card, $customerId)['id'];
        $r = Codes::create($customerId, $id, $card);
        if ($r['ok']) {
            Session::put(self::CODE, ['id' => $r['id'], 'code' => $r['code'], 'customer' => $customerId, 'card' => $card !== null, 'name' => (string) (Rewards::find($id)['name'] ?? 'Reward')]);
        } else {
            Session::flash($r['message'], 'error');
        }
        return Response::redirect(url('/account/rewards'));
    }

    /** The open code, or null. A code that ended is forgotten. @return array{code:string, name:string, card:bool, state:string, until:string}|null */
    private static function code(int $customerId): ?array
    {
        $c = Session::get(self::CODE);
        $s = is_array($c) && $c['customer'] === $customerId ? Codes::state($c['id'], $customerId) : ['state' => null];
        if ($s['state'] === null) {
            Session::forget(self::CODE);
            return null;
        }
        return ['code' => $c['code'], 'name' => $c['name'], 'card' => $c['card'] ?? false, 'state' => $s['state'], 'until' => (new \DateTimeImmutable($s['expires_at']))->format('g:i A')];
    }
}
