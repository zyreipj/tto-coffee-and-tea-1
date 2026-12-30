<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Auth\Session;
use Tto\Cafe\Ordering;
use Tto\Customer\CustomerAuth;
use Tto\Http\RateLimit;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Menu\Menu;
use Tto\Menu\MenuController;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Cart, checkout and the order page (docs/API.md, P5). */
final class OrderController
{
    /** Session: the reward a signed-in customer chose for this order. */
    private const REWARD = 'order_reward';

    /** Session: the order this visitor sent last. The empty order page points to it for a while, in case the answer never reached them. */
    private const SENT = 'order_sent';
    private const SENT_MINUTES = 30;

    /** POST /account/rewards/use: puts a reward on the order being built: 'id' for one that costs points, or 'card' for a full sticker card. Neither takes it off. Nothing is used yet. */
    public static function chooseReward(Request $req): Response
    {
        $customerId = (int) CustomerAuth::user()['id'];
        $card = (int) $req->input('card') ?: null;
        $id = (int) $req->input('id');
        if ($id < 1 && $card === null) {
            Session::forget(self::REWARD);
            return Response::redirect(url('/order'));
        }
        $r = Rewards::pick($id, $card, $customerId);
        if ($r === null || $r['is_shown'] !== 1) {
            Session::flash($card === null ? Rewards::GONE : Campaigns::CARD_GONE, 'error');
            return Response::redirect(url('/order'));
        }
        Session::put(self::REWARD, ['id' => $r['id'], 'card' => $card, 'customer' => $customerId]);
        Session::flash($r['name'] . (Cart::lines() === [] ? ' is chosen. Now add something to your order.' : ' is on your order. Your ' . ($card === null ? 'points are' : 'full card is') . ' used when you send it.'));
        return Response::redirect(url('/order'));
    }

    /** The order being built, with the reward this customer chose. @param ?array<string,mixed> $customer @return array<string,mixed> */
    private static function cart(?array $customer): array
    {
        $priced = Cart::priced();
        $chosen = Session::get(self::REWARD);
        if (!is_array($chosen) || $customer === null || $chosen['customer'] !== (int) $customer['id']) {
            return $priced;
        }
        return $priced['lines'] === [] ? $priced : Rewards::preview($priced, $chosen['id'], $chosen['card'] ?? null, $chosen['customer']);
    }

    /** The order this visitor sent a moment ago, or null. Never one from an account they aren't signed in to. @param ?array<string,mixed> $customer @return ?array<string,mixed> */
    private static function justSent(?array $customer): ?array
    {
        $sent = Session::get(self::SENT);
        if (!is_array($sent) || $sent['at'] < \Tto\Clock::now()->getTimestamp() - self::SENT_MINUTES * 60) {
            return null;
        }
        $o = Orders::findByToken((string) $sent['token']);
        return $o !== null && in_array($o['customer_id'], [null, $customer['id'] ?? null]) ? $o : null;
    }

    /** The rewards this customer has enough points for. @return list<array<string,mixed>> */
    private static function usable(int $customerId): array
    {
        $points = LoyaltyService::balance($customerId)['balance'];
        return array_values(array_filter(Rewards::shown(), static fn (array $r): bool => $r['points'] <= $points));
    }

    /** The order page: the summary and checkout. */
    public static function show(Request $req, array $errors = [], array $old = [], int $status = 200, ?string $itemError = null, array $changes = [], ?array $priced = null): Response
    {
        $now = \Tto\Clock::now();
        $customer = CustomerAuth::user();
        if ($old === [] && $customer !== null) {
            $old = ['name' => $customer['name'], 'phone_raw' => (string) $customer['phone']];
        }
        // Links from before items had their own pages.
        if ($itemError === null && isset($req->query['item'])) {
            $p = Cart::product((int) $req->query['item']);
            if ($p && (int) $p['is_shown'] === 1) {
                return Response::redirect(url(Menu::path($p)));
            }
        }
        // One key per checkout form: a double click or a resend of the same form can't make two orders.
        $k = Session::get('_checkout_key');
        if (!is_string($k) || !preg_match('/^[0-9a-f]{32}$/', $k)) {
            Session::put('_checkout_key', bin2hex(random_bytes(16)));
        }
        $priced ??= self::cart($customer);
        return Response::html(View::render('pages/order', [
            'title' => 'Order for pickup',
            'active' => 'order',
            'canonical' => '/order',
            'description' => "Order T'TO coffee, tea and pastries for pickup in Santa Rosa, Laguna. Choose hot or iced and extras, pick a time, and pay at the counter.",
            'cart' => $priced,
            'sent' => $priced['lines'] === [] ? self::justSent($customer) : null,
            'changes' => $changes,
            'itemError' => $itemError,
            'slots' => Pickup::slots($now),
            'ordering' => Ordering::state($now),
            'errors' => $errors,
            'old' => $old,
            'signedIn' => $customer !== null,
            'points' => $customer !== null ? LoyaltyService::forCart($priced) : 0,
            'stickers' => $customer !== null ? LoyaltyService::stickersForCart($priced, (int) $customer['id']) : [],
            'cards' => $customer !== null && $priced['reward'] === null ? array_reverse(array_column(array_reverse(Campaigns::ready((int) $customer['id'])), null, 'campaign')) : [], // one card of each campaign
            'rewards' => $customer !== null && $priced['reward'] === null ? self::usable((int) $customer['id']) : [],
            'checkoutKey' => (string) Session::get('_checkout_key'),
            'flash' => Session::takeFlash(),
        ]), $status);
    }

    public static function add(Request $req): Response
    {
        if (!RateLimit::allow('cart', $req->ip)) {
            return RateLimit::tooMany(($req->post['_ajax'] ?? '') === '1');
        }
        $pid = (int) $req->input('product_id');
        // Checked on the server: while closed or paused the Add buttons are off, and a post is refused too.
        $state = Ordering::state(\Tto\Clock::now());
        $extras = array_map('intval', array_filter((array) ($req->post['extras'] ?? []), 'is_scalar'));
        $temp = $req->input('temperature');
        $error = !$state['accepting'] ? $state['message'] : Cart::once($req->input('once'), static fn () => Cart::add($pid, $temp !== '' ? $temp : null, $extras, (int) ($req->input('quantity', '1') ?: 1), $req->input('note')));
        $wantsJson = ($req->post['_ajax'] ?? '') === '1';
        if ($wantsJson) {
            return Response::json($error ? ['ok' => false, 'error' => $error] : ['ok' => true, 'count' => Cart::count(), 'total' => Cart::priced()['total']], $error ? 422 : 200);
        }
        if ($error) {
            $p = Cart::product($pid);
            return $p && (int) $p['is_shown'] === 1 ? MenuController::itemPage($p, $error, 422) : self::show($req, [], [], 422, $error);
        }
        $p = Cart::product($pid);
        Session::flash('Added ' . ($p['name'] ?? 'the item') . ' to your order.');
        $back = $req->input('back');
        return Response::redirect(match ($back) {
            'menu' => url('/menu') . '#added',
            'home' => url('/') . '#added',
            default => url('/order'),
        });
    }

    public static function update(Request $req): Response
    {
        if (!RateLimit::allow('cart', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        Cart::setQuantity($req->input('key'), (int) $req->input('quantity'));
        return Response::redirect(url('/order'));
    }

    public static function place(Request $req): Response
    {
        $now = \Tto\Clock::now();
        $key = $req->input('checkout_key');
        if (!preg_match('/^[0-9a-f]{32}$/', $key)) {
            return self::show($req, ['form' => 'Please send your order again.'], [], 422);
        }
        // A second submit of the same form goes to the order the first one created.
        if ($existing = Orders::findByKey($key)) {
            return Response::redirect(url('/order/' . $existing['public_token']));
        }
        // Open hours and the pause switch are checked here on the server, not only in the page.
        $state = Ordering::state($now);
        if (!$state['accepting']) {
            return self::show($req, ['form' => $state['message']], Orders::validateCheckout($req->post, $now)['data'], 422);
        }
        $v = Orders::validateCheckout($req->post, $now);
        $customer = CustomerAuth::user();
        $priced = self::cart($customer);
        $errors = $v['errors'];
        if ($req->input('account') === '1' && $customer === null) {
            // The page promised points and a place in the account. Their password was changed on another device, or the account was deleted.
            $errors['form'] = "You were signed out, so your order wasn't sent. Sign in to save it to your account, or send it without one.";
        } elseif ($priced['lines'] === []) {
            $errors['form'] = 'Your order is empty. Add something from the menu first.';
        } elseif ($priced['problems']) {
            $errors['form'] = $priced['problems'][0];
        }
        $shown = $req->post['shown'] ?? [];
        if ($errors) {
            // The page comes back with today's prices, so say what changed even when something else is wrong.
            $changes = $priced['lines'] === [] || !isset($req->post['shown']) ? [] : Cart::changes($priced, $shown);
            return self::show($req, $errors, $v['data'], 422, null, $changes, $priced);
        }
        if (Orders::recentAttempts($req->ip) >= Orders::MAX_ORDERS_PER_WINDOW) {
            return self::show($req, ['form' => 'You have sent several orders in a few minutes. Please wait a little, or call the café.'], $v['data'], 429);
        }
        // Checked again while saving: prices, sold out, opening hours and the pause switch.
        $r = OrderService::place(Cart::lines(), $v['data'], $key, $customer === null ? null : (int) $customer['id'], $shown, $req->input('order_type', 'pickup'), null, $priced['reward'] === null ? null : ['id' => $priced['reward']['id'], 'code' => null, 'card' => $priced['reward']['card']]);
        if ($r['order'] === null) {
            return self::show($req, ['form' => (string) $r['error']], $v['data'], 422, null, $r['changes'], $r['priced']);
        }
        if ($r['created']) {
            Orders::recordAttempt($req->ip);
        }
        Cart::clear();
        Session::put(self::SENT, ['token' => (string) $r['order']['public_token'], 'at' => $now->getTimestamp()]);
        Session::forget('_checkout_key');
        Session::forget(self::REWARD);
        return Response::redirect(url('/order/' . $r['order']['public_token']));
    }

    /** The customer's order page, reached only with the unguessable link. */
    public static function page(Request $req, array $params): Response
    {
        $o = Orders::findByToken((string) ($params['token'] ?? ''));
        if ($o === null) {
            return \Tto\App::notFound();
        }
        $o['updated_at'] = Orders::statusUpdatedAt((int) $o['id']);
        $o['cancelled_by'] = Orders::cancelledBy((int) $o['id']);
        $res = Response::html(View::render('pages/order-status', ['title' => ($o['status'] === 'ready' ? 'Ready: ' : 'Your order ') . $o['order_number'], 'scripts' => ['js/sound.js'], 'active' => '', 'order' => $o, 'noindex' => true, 'points' => LoyaltyService::order((int) $o['id']), 'stickers' => LoyaltyService::stickersFrom((int) $o['id']),
            'canCancel' => $o['status'] === 'new' && $o['channel'] === 'website' && !in_array($o['payment_status'], \Tto\Payment\PaymentService::HOLDS_MONEY, true) && OrderService::customersCanCancel(),
            'flash' => Session::exists() ? Session::takeFlash() : null, // never start a session just to look
            'description' => "The status of your T'TO pickup order."]));
        $res->headers['Cache-Control'] = 'no-store, private'; // personal: never kept by a browser or proxy cache
        return $res;
    }

    /** POST /order/{token}/cancel. Public because guests have no account; the private link is the key. */
    public static function cancel(Request $req, array $params): Response
    {
        if (!RateLimit::allow('cancel', $req->ip)) {
            return RateLimit::tooMany(false);
        }
        $o = Orders::findByToken((string) ($params['token'] ?? ''));
        if ($o === null) {
            return \Tto\App::notFound();
        }
        $r = OrderService::cancelByCustomer($o);
        if (!$r['ok'] && $r['status'] !== 'cancelled') { // already cancelled: the page says so
            Session::flash($r['message'], 'error');
        }
        return Response::redirect(url('/order/' . $o['public_token']));
    }

    public const STATUS_POLL_MIN_SECONDS = 1.0; // P7: one request a second per session

    /**
     * GET /order/{token}/status.json: only the status and when it changed (docs/API.md), so the
     * order page can refresh itself. Nothing personal is sent.
     */
    public static function statusJson(Request $req, array $params): Response
    {
        // Per visitor address, with or without a session (pre-launch security check), before any database read.
        if (!RateLimit::allow('status', $req->ip)) {
            return RateLimit::tooMany(true);
        }
        $o = Orders::findByToken((string) ($params['token'] ?? ''));
        if ($o === null) {
            return Response::json(['error' => 'Not found'], 404);
        }
        // Rate limit per session when the visitor has one (a session is never started just for this).
        if (Session::exists()) {
            $now = microtime(true);
            if ($now - (float) Session::get('_last_status_poll', 0.0) < self::STATUS_POLL_MIN_SECONDS) {
                return new Response((string) json_encode(['error' => 'Too many requests. Wait a second.']), 429, ['Content-Type' => 'application/json; charset=utf-8', 'Retry-After' => '1']);
            }
            Session::put('_last_status_poll', $now);
        }
        $res = Response::json(['status' => (string) $o['status'], 'updated_at' => Orders::statusUpdatedAt((int) $o['id'])]);
        $res->headers['Cache-Control'] = 'no-store, private';
        return $res;
    }
}
