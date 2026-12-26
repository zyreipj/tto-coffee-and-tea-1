<?php
declare(strict_types=1);

namespace Tto\Loyalty;

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Customer\Customers;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Menu\Menu;
use Tto\Referral\Referrals;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The points pages in the owner area: rules, rewards and campaigns (loyalty.manage), and one account's points and stickers (loyalty.adjust). */
final class LoyaltyController
{
    public const MAX_LOOKUPS = 20; // per session in 10 minutes, like the counter
    private const LOOKUP_SECONDS = 600;

    public static function rules(Request $req): Response
    {
        return self::rulesPage();
    }

    /** @param array<string,string> $errors @param array<string,mixed>|null $old */
    private static function rulesPage(array $errors = [], ?array $old = null, ?string $error = null): Response
    {
        $versions = Rules::versions();
        $now = $versions[count($versions) - 1];
        return Response::html(View::render('admin/loyalty', [
            'title' => 'Points', 'tab' => 'loyalty', 'now' => $now, 'form' => ($old ?? []) + $now, 'versions' => array_reverse($versions), 'groups' => Menu::categories(),
            'errors' => $errors, 'error' => $error, 'mismatches' => LoyaltyService::mismatches(), 'cardMismatches' => LoyaltyService::cardMismatches(), 'flash' => Session::takeFlash(),
        ], 'layouts/app'), $errors || $error !== null ? 422 : 200);
    }

    public static function saveRules(Request $req): Response
    {
        $v = Rules::validate($req->post);
        if ($v['errors']) {
            return self::rulesPage($v['errors'], $v['data']);
        }
        $r = Rules::save($v['data'], (int) $req->input('version'), (int) Auth::user()['id']);
        if (!$r['ok']) {
            return self::rulesPage([], null, $r['message']); // the form shows the newer rules
        }
        Session::flash($r['message']);
        return Response::redirect(url('/admin/loyalty'));
    }

    /** GET /admin/loyalty/rewards: the list, and an editor beside it. */
    public static function rewards(Request $req): Response
    {
        return self::rewardsPage(Rewards::find((int) ($req->query['edit'] ?? 0)));
    }

    /** @param array<string,mixed>|null $was the reward being changed @param array<string,string> $errors @param array<string,mixed> $old */
    private static function rewardsPage(?array $was, array $errors = [], array $old = [], ?string $error = null): Response
    {
        $empty = ['id' => null, 'name' => '', 'kind' => 'money_off', 'points' => '', 'amount' => '', 'minimum_order' => '', 'category_ids' => [], 'is_shown' => 1, 'is_used' => 0];
        return Response::html(View::render('admin/rewards', [
            'title' => 'Rewards', 'tab' => 'loyalty', 'rewards' => Rewards::all(), 'form' => $old + ($was ?? $empty), 'groups' => Menu::categories(),
            'errors' => $errors, 'error' => $error, 'flash' => Session::takeFlash(),
        ], 'layouts/app'), $errors || $error !== null ? 422 : 200);
    }

    public static function saveReward(Request $req, array $params = []): Response
    {
        $was = isset($params['id']) ? Rewards::find((int) $params['id']) : null;
        if (isset($params['id']) && $was === null) {
            return App::notFound();
        }
        $v = Rewards::validate($req->post, $was);
        if ($v['errors']) {
            return self::rewardsPage($was, $v['errors'], $v['data']);
        }
        $r = Rewards::save($v['data'], $was['id'] ?? null, (int) Auth::user()['id']);
        if (!$r['ok']) {
            return self::rewardsPage(Rewards::find((int) ($was['id'] ?? 0)), [], [], $r['message']);
        }
        Session::flash($r['message']);
        return Response::redirect(url('/admin/loyalty/rewards'));
    }

    /** GET /admin/loyalty/campaigns: the list, and an editor beside it. */
    public static function campaigns(Request $req): Response
    {
        return self::campaignsPage(Campaigns::find((int) ($req->query['edit'] ?? 0)));
    }

    /** @param array<string,mixed>|null $was the campaign being changed @param array<string,string> $errors @param array<string,mixed> $old */
    private static function campaignsPage(?array $was, array $errors = [], array $old = [], ?string $error = null): Response
    {
        $empty = ['id' => null, 'name' => '', 'description' => '', 'state' => 'off', 'joined' => 0, 'first_day' => null, 'last_day' => null, 'reward_last_day' => null, 'give' => 'per_item',
            'minimum_order' => 0, 'most_per_order' => 4, 'category_ids' => [], 'needed' => 8, 'most_cards' => 1, 'reward_id' => 0];
        return Response::html(View::render('admin/campaigns', [
            'title' => 'Sticker campaigns', 'tab' => 'loyalty', 'campaigns' => Campaigns::all(), 'form' => $old + ($was ?? $empty), 'groups' => Menu::categories(),
            'rewards' => array_column(Rewards::all(), null, 'id'), 'errors' => $errors, 'error' => $error, 'flash' => Session::takeFlash(),
        ], 'layouts/app'), $errors || $error !== null ? 422 : 200);
    }

    public static function saveCampaign(Request $req, array $params = []): Response
    {
        $was = isset($params['id']) ? Campaigns::find((int) $params['id']) : null;
        if (isset($params['id']) && $was === null) {
            return App::notFound();
        }
        $v = Campaigns::validate($req->post, $was);
        if ($v['errors']) {
            return self::campaignsPage($was, $v['errors'], $v['data'], 'Nothing was saved. Check the marked fields.');
        }
        return self::campaignChanged(Campaigns::save($v['data'], $was['id'] ?? null, (int) Auth::user()['id']), $was['id'] ?? 0);
    }

    public static function turnOnCampaign(Request $req, array $params): Response
    {
        return self::campaignChanged(Campaigns::turnOn((int) $params['id'], (int) Auth::user()['id']), (int) $params['id']);
    }

    public static function stopCampaign(Request $req, array $params): Response
    {
        return self::campaignChanged(Campaigns::stop((int) $params['id'], (int) Auth::user()['id']), (int) $params['id']);
    }

    /** @param array{ok: bool, message: string} $r */
    private static function campaignChanged(array $r, int $id): Response
    {
        if (!$r['ok']) {
            return self::campaignsPage(Campaigns::find($id), [], [], $r['message']);
        }
        Session::flash($r['message']);
        return Response::redirect(url('/admin/loyalty/campaigns'));
    }

    /** POST, so an email or number is never in an address. The account stays open for this person only. */
    public static function find(Request $req): Response
    {
        $now = time();
        $recent = array_values(array_filter((array) Session::get('loyalty_lookups', []), static fn ($t) => (int) $t > $now - self::LOOKUP_SECONDS));
        if (count($recent) >= self::MAX_LOOKUPS) {
            Session::flash('Too many searches. Wait a few minutes, then try again.', 'error');
            return Response::redirect(url('/admin/loyalty/account'));
        }
        Session::put('loyalty_lookups', [...$recent, $now]);
        $r = Customers::lookUp(mb_substr($req->input('find'), 0, 190));
        if ($r['customer'] === null) {
            Session::forget('loyalty_customer');
            Session::flash(str_replace(', or go on without an account', '', (string) $r['error']), 'error');
        } else {
            Session::put('loyalty_customer', $r['customer'] + ['by' => (int) Auth::user()['id']]);
        }
        return Response::redirect(url('/admin/loyalty/account'));
    }

    public static function account(Request $req): Response
    {
        return self::accountPage(max(1, min(1000, (int) ($req->query['page'] ?? 1))), max(1, min(1000, (int) ($req->query['stickers'] ?? 1))));
    }

    /** @param array<string,mixed> $old */
    private static function accountPage(int $page = 1, int $stickerPage = 1, ?string $error = null, array $old = []): Response
    {
        $c = self::customer();
        $points = $c === null ? null : LoyaltyService::balance((int) $c['id']);
        return Response::html(View::render('admin/loyalty-account', [
            'title' => 'A customer\'s points', 'tab' => 'loyalty', 'customer' => $c, 'points' => $points, 'page' => $page,
            'rows' => ($points['id'] ?? null) === null ? [] : LoyaltyService::rows($points['id'], $page),
            'cards' => $c === null ? [] : Campaigns::cards((int) $c['id'], true), 'stickerPage' => $stickerPage,
            'stickerRows' => ($points['id'] ?? null) === null ? [] : LoyaltyService::stickerRows($points['id'], $stickerPage),
            'invitations' => $c === null ? null : Referrals::totals((int) $c['id']), 'key' => bin2hex(random_bytes(16)), 'error' => $error, 'old' => $old, 'flash' => Session::takeFlash(),
        ], 'layouts/app'), $error === null ? 200 : 422);
    }

    /** Corrects the points, or with what=stickers the stickers of one 'card'. */
    public static function correct(Request $req): Response
    {
        $c = self::customer();
        if ($c === null || (int) $req->input('customer') !== (int) $c['id']) { // another account was opened in another tab
            Session::flash('Find the account again. Nothing was saved.', 'error');
            return Response::redirect(url('/admin/loyalty/account'));
        }
        $typed = $req->input('points');
        $card = $req->input('what') === 'stickers';
        $sign = ['add' => 1, 'remove' => -1][$req->input('do')] ?? 0;
        $r = $sign === 0 ? ['ok' => false, 'message' => 'Choose to add or remove ' . ($card ? 'stickers.' : 'points.')] : null;
        $n = preg_match('/^\d{1,4}$/', $typed) ? $sign * (int) $typed : 0;
        $r ??= $card ? LoyaltyService::correctStickers((int) $c['id'], (int) $req->input('card'), $n, $req->input('reason'), $req->input('key'), (int) Auth::user()['id'])
            : LoyaltyService::correct((int) $c['id'], $n, $req->input('reason'), $req->input('key'), (int) Auth::user()['id']);
        if (!$r['ok']) {
            return self::accountPage(1, 1, $r['message'], $req->post);
        }
        Session::flash($r['message']);
        return Response::redirect(url('/admin/loyalty/account'));
    }

    /** The account this person found, checked again because it can be deleted meanwhile. @return array<string,mixed>|null */
    private static function customer(): ?array
    {
        $c = Session::get('loyalty_customer');
        if (!is_array($c) || $c['by'] !== (int) Auth::user()['id'] || Customers::find((int) $c['id']) === null) {
            Session::forget('loyalty_customer');
            return null;
        }
        return $c;
    }
}
