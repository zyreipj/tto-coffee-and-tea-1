<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Auth\Session;
use Tto\Cafe\Ordering;
use Tto\Http\RateLimit;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Menu\Menu;
use Tto\Menu\MenuController;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Cart, checkout and the order page (docs/API.md, P5). */
final class OrderController
{
    /** The order page: the summary and checkout. */
    public static function show(Request $req, array $errors = [], array $old = [], int $status = 200, ?string $itemError = null, array $changes = [], ?array $priced = null): Response
    {
        $now = \Tto\Clock::now();
        $customer = \Tto\Customer\CustomerAuth::user();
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
        return Response::html(View::render('pages/order', [
            'title' => 'Order for pickup',
            'active' => 'order',
            'canonical' => '/order',
            'description' => "Order T'TO coffee, tea and pastries for pickup in Santa Rosa, Laguna. Choose hot or iced and extras, pick a time, and pay at the counter.",
            'cart' => $priced ?? Cart::priced(),
            'changes' => $changes,
            'itemError' => $itemError,
            'slots' => Pickup::slots($now),
            'ordering' => Ordering::state($now),
            'errors' => $errors,
            'old' => $old,
            'signedIn' => $customer !== null,
            'points' => $customer !== null ? \Tto\Loyalty\LoyaltyService::forCart($priced ??= Cart::priced()) : 0,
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
        $error = !$state['accepting'] ? $state['message'] : Cart::add($pid, $temp !== '' ? $temp : null, $extras, (int) ($req->input('quantity', '1') ?: 1), $req->input('note'));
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
        $priced = Cart::priced();
        $errors = $v['errors'];
        if ($priced['lines'] === []) {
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
        $r = OrderService::place(Cart::lines(), $v['data'], $key, \Tto\Customer\CustomerAuth::user()['id'] ?? null, $shown, $req->input('order_type', 'pickup'));
        if ($r['order'] === null) {
            return self::show($req, ['form' => (string) $r['error']], $v['data'], 422, null, $r['changes'], $r['priced']);
        }
        if ($r['created']) {
            Orders::recordAttempt($req->ip);
        }
        Cart::clear();
        Session::forget('_checkout_key');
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
        $res = Response::html(View::render('pages/order-status', ['title' => 'Your order ' . $o['order_number'], 'active' => '', 'order' => $o, 'noindex' => true, 'points' => \Tto\Loyalty\LoyaltyService::order((int) $o['id']),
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
