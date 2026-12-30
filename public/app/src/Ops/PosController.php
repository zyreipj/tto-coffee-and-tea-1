<?php
declare(strict_types=1);

namespace Tto\Ops;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Cafe\Hours;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Codes;
use Tto\Loyalty\Rewards;
use Tto\Menu\Menu;
use Tto\Order\Cart;
use Tto\Order\Orders;
use Tto\Order\OrderService;
use Tto\Payment\Money;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Payment\Requests;
use Tto\Staff\Board;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * The counter screen (docs/phases/PHASE-5.md). Every route needs pos.use and a registered POS.
 * Forms work without JavaScript; with it, ops.js replaces only the order panel.
 */
final class PosController
{
    public const POLL_MIN_SECONDS = 1.0;
    public const MAX_LOOKUPS = 20; // customer searches per session in 10 minutes
    private const LOOKUP_SECONDS = 600;

    /** Session: the reward on the order being built, and the code typed for it. Cart::clearCounter() ends it. */
    private const REWARD = 'pos_reward';

    /** GET /pos: the menu and the order being built. ?item=ID shows that item's choices. */
    public static function sell(Request $req): Response
    {
        $item = isset($req->query['item']) ? self::item((int) $req->query['item']) : null;
        if (($req->query['_ajax'] ?? '') === '1') {
            return self::panel(null, $item);
        }
        return self::page('ops/pos', 'sell', ['title' => 'POS', 'groups' => Menu::grouped(true), 'item' => $item, 'cart' => self::cart()]);
    }

    public static function add(Request $req): Response
    {
        $id = (int) $req->input('product_id');
        $temp = $req->input('temperature');
        $extras = array_map('intval', array_filter((array) ($req->post['extras'] ?? []), 'is_scalar'));
        $error = Cart::once($req->input('once'), static fn () => Cart::add($id, $temp !== '' ? $temp : null, $extras, (int) ($req->input('quantity', '1') ?: 1), $req->input('note'), Cart::COUNTER));
        return self::back($req, $error);
    }

    public static function update(Request $req): Response
    {
        Cart::setQuantity($req->input('key'), (int) $req->input('quantity'), Cart::COUNTER);
        return self::back($req, null);
    }

    public static function clear(Request $req): Response
    {
        Cart::clearCounter();
        return self::back($req, null);
    }

    /** GET /pos/pay: name, customer account and payment. */
    public static function payForm(Request $req): Response
    {
        return self::payPage();
    }

    /** @param array<string,mixed> $old what was typed @param list<string> $changes */
    private static function payPage(?string $error = null, array $old = [], array $changes = [], int $status = 200): Response
    {
        $cart = self::cart();
        if ($cart['lines'] === []) {
            return Response::redirect(url('/pos'));
        }
        if (!is_string(Session::get('pos_key'))) {
            Session::put('pos_key', bin2hex(random_bytes(16)));
        }
        return self::page('ops/pos-pay', 'sell', [
            'title' => 'Take payment', 'cart' => $cart, 'customer' => self::customer(), 'key' => (string) Session::get('pos_key'),
            'error' => $error, 'changes' => $changes, 'old' => $old,
        ], $status);
    }

    /** POST /pos/pay: saves the order and its payment together. */
    public static function pay(Request $req): Response
    {
        $key = $req->input('key');
        if (!preg_match('/^[0-9a-f]{32}$/', $key)) {
            return self::payPage( 'Please take the payment again. Nothing was saved.', $req->post, [], 422);
        }
        if ($existing = Orders::findByKey($key)) { // the same form sent twice
            return self::paid($existing);
        }
        $customer = self::customer();
        $name = trim(preg_replace('/\s+/', ' ', $req->input('name')) ?? '');
        $note = trim(preg_replace('/\s+/', ' ', $req->input('note')) ?? '');
        if (mb_strlen($name) > 60 || mb_strlen($note) > 200) {
            return self::payPage( mb_strlen($name) > 60 ? 'Keep the name to 60 characters.' : 'Keep the note to 200 characters.', $req->post, [], 422);
        }
        $checkout = ['name' => $name !== '' ? $name : (string) ($customer['name'] ?? ''), 'phone' => '', 'note' => $note, 'pickup' => Clock::now()->setTimezone(Hours::tz())->format('Y-m-d H:i')];
        $r = OrderService::place(Cart::lines(Cart::COUNTER), $checkout, $key, $customer['id'] ?? null, $req->post['shown'] ?? [], 'pickup', [
            'user_id' => (int) Auth::user()['id'],
            'device_id' => (int) Devices::current('pos')['id'],
            'payment' => PaymentService::fromForm($req->post),
            'hand_over' => $req->input('hand_over') === '1',
        ], $customer === null ? null : Session::get(self::REWARD));
        return $r['order'] === null ? self::payPage( (string) $r['error'], $req->post, $r['changes'], 422) : self::paid($r['order']);
    }

    /** POST /pos/customer: attach the account of a customer who asks for it, or remove it. */
    public static function attach(Request $req): Response
    {
        if ($req->input('remove') === '1') {
            Session::forget('pos_customer');
            Session::forget(self::REWARD);
            return Response::redirect(url('/pos/pay'));
        }
        $now = time();
        $recent = array_values(array_filter((array) Session::get('pos_lookups', []), static fn ($t) => (int) $t > $now - self::LOOKUP_SECONDS));
        if (count($recent) >= self::MAX_LOOKUPS) {
            Session::flash('Too many searches. Wait a few minutes, or go on without an account.', 'error');
            return Response::redirect(url('/pos/pay'));
        }
        Session::put('pos_lookups', [...$recent, $now]);
        $r = Customers::lookUp(mb_substr($req->input('find'), 0, 190));
        if ($r['customer'] === null) {
            Session::flash((string) $r['error'], 'error');
        } else {
            Session::put('pos_customer', $r['customer']);
            Session::forget(self::REWARD); // it belongs to the customer whose code was typed
        }
        return Response::redirect(url('/pos/pay'));
    }

    /** POST /pos/reward: the one-time code from the customer's account adds the account and the reward. Or remove the reward. */
    public static function reward(Request $req): Response
    {
        if ($req->input('remove') === '1') {
            Session::forget(self::REWARD);
            return $req->input('from') === 'pay' ? Response::redirect(url('/pos/pay')) : self::back($req, null);
        }
        $now = time();
        $wrong = array_values(array_filter((array) Session::get('pos_wrong_codes', []), static fn ($t) => (int) $t > $now - self::LOOKUP_SECONDS));
        if (count($wrong) >= self::MAX_LOOKUPS) {
            Session::flash('Too many wrong codes. Wait a few minutes, or go on without the reward.', 'error');
            return Response::redirect(url('/pos/pay'));
        }
        $r = Codes::claim($req->input('code'), (int) Auth::user()['id']);
        if ($r['ok']) {
            Session::put('pos_customer', $r['customer']);
            Session::put(self::REWARD, ['id' => $r['reward_id'], 'code' => $r['id'], 'card' => $r['card']]);
        } else {
            Session::put('pos_wrong_codes', [...$wrong, $now]);
            Session::flash($r['message'], 'error');
        }
        return Response::redirect(url('/pos/pay'));
    }

    /** The order being built, with the reward whose code was typed. @return array<string,mixed> */
    private static function cart(): array
    {
        $priced = Cart::price(Cart::lines(Cart::COUNTER));
        $r = Session::get(self::REWARD);
        $customer = self::customer();
        if (!is_array($r) || $customer === null || $priced['lines'] === []) {
            return $priced;
        }
        return Rewards::preview($priced, $r['id'], $r['card'] ?? null, (int) $customer['id'], Codes::isHeld($r['code'], (int) $customer['id'], $r['id'], $r['card'] ?? null, (int) Auth::user()['id']) ? null : Codes::REPLACED);
    }

    /** GET /pos/orders: every open order, from the website and the counter. ?find= opens one by its number. */
    public static function orders(Request $req): Response
    {
        $find = trim($req->query['find'] ?? '');
        if ($find !== '') {
            $s = Db::pdo()->prepare('SELECT id FROM orders WHERE order_number = ?');
            $s->execute([Payments::orderNumber($find) ?? '']);
            $id = (int) $s->fetchColumn();
            if (self::find($id) !== null) {
                return Response::redirect(url("/pos/orders/$id"));
            }
            Session::flash('No open order has that number, and none was paid today.', 'error');
        }
        return self::page('ops/pos-orders', 'orders', ['title' => 'Open orders', 'cursor' => Board::cursor(), 'orders' => self::openOrders()]);
    }

    /** GET /pos/orders.json?since=<cursor> */
    public static function poll(Request $req): Response
    {
        $now = microtime(true);
        if ($now - (float) Session::get('_last_pos_poll', 0.0) < self::POLL_MIN_SECONDS) {
            return new Response((string) json_encode(['error' => 'Too many requests. Wait a second.']), 429, ['Content-Type' => 'application/json; charset=utf-8', 'Retry-After' => '1']);
        }
        Session::put('_last_pos_poll', $now);
        $cursor = Board::cursor();
        if (hash_equals($cursor, (string) ($req->query['since'] ?? ''))) {
            return Response::json(['changed' => false, 'cursor' => $cursor]);
        }
        return Response::json(['changed' => true, 'cursor' => $cursor, 'html' => View::partial('ops/pos-order-list', ['orders' => self::openOrders()])]);
    }

    /** Orders that still need something: first the ones handed over whose payment was voided. @return list<array<string,mixed>> */
    private static function openOrders(): array
    {
        $owed = Db::pdo()->query("SELECT * FROM orders WHERE status = 'picked_up' AND payment_status = 'voided' ORDER BY id")->fetchAll();
        return array_merge(array_map(static fn (array $o): array => $o + ['items' => Orders::items((int) $o['id'])], $owed), ...array_values(Board::active()));
    }

    /** GET /pos/orders/{id}: open orders, and orders paid today. */
    public static function order(Request $req, array $params): Response
    {
        $o = self::find((int) ($params['id'] ?? 0));
        return $o === null ? \Tto\App::notFound() : self::orderPage($o);
    }

    /** POST /pos/orders/{id}/pay: the payment of an order that isn't paid yet, such as an online order at pickup. */
    public static function payOrder(Request $req, array $params): Response
    {
        $o = self::find((int) ($params['id'] ?? 0));
        if ($o === null) {
            return \Tto\App::notFound();
        }
        $key = $req->input('key');
        $total = $req->input('total');
        $r = !preg_match('/^[0-9a-f]{32}$/', $key) || !ctype_digit($total)
            ? ['ok' => false, 'message' => 'Please take the payment again. Nothing was saved.']
            : PaymentService::record((int) $o['id'], PaymentService::fromForm($req->post), $key, (int) Auth::user()['id'], (int) Devices::current('pos')['id'], 'pos', $req->input('pick_up') === '1', (int) $total);
        if (!$r['ok']) {
            return self::orderPage(self::find((int) $o['id']) ?? $o, $r['message'], $req->post);
        }
        Session::flash($r['message']);
        return Response::redirect(url('/pos/orders/' . (int) $o['id']));
    }

    /** POST /pos/orders/{id}/correct: Cash and GCash swapped, by the person who took the payment. */
    public static function correct(Request $req, array $params): Response
    {
        return self::fix($req, $params, static fn (int $payment, int $user, int $device): array => PaymentService::correctMethod($payment, $req->input('method'), $req->input('confirmed') === '1', $user, $device));
    }

    /** POST /pos/orders/{id}/ask: a refund or void, for a manager to decide. */
    public static function ask(Request $req, array $params): Response
    {
        [$kind, $reason] = explode(':', $req->input('what') . ':');
        $typed = trim($req->input('amount'));
        $amount = $typed === '' ? null : (Money::parse($typed) ?? 0); // 0 is refused
        return self::fix($req, $params, static fn (int $payment, int $user, int $device): array => Requests::ask($payment, $kind, $reason, $amount, $req->input('note'), $user, $device));
    }

    /** @param array<string,mixed> $params @param callable(int, int, int): array{ok: bool, message: string} $do */
    private static function fix(Request $req, array $params, callable $do): Response
    {
        $o = self::find((int) ($params['id'] ?? 0));
        if ($o === null || $o['payment'] === null) {
            return \Tto\App::notFound();
        }
        $r = $do((int) $o['payment']['id'], (int) Auth::user()['id'], (int) Devices::current('pos')['id']);
        if (!$r['ok']) {
            return self::orderPage(self::find((int) $o['id']) ?? $o, $r['message'], $req->post);
        }
        Session::flash($r['message']);
        return Response::redirect(url('/pos/orders/' . (int) $o['id']));
    }

    public static function receipt(Request $req, array $params): Response
    {
        $o = self::find((int) ($params['id'] ?? 0));
        $r = $o === null ? null : Payments::receipt((int) $o['id']);
        return $r === null ? \Tto\App::notFound() : \Tto\Payment\PaymentController::receiptPage($r, '/pos/orders/' . (int) $o['id']);
    }

    /** GET /pos/payments: today only. Other days need payments.view. */
    public static function payments(Request $req): Response
    {
        return self::page('ops/pos-payments', 'payments', ['title' => "Today's payments", 'payments' => Payments::list(\Tto\Order\Summary::day(null, Clock::now()))]);
    }

    /** @param array<string,mixed> $o from find() @param array<string,mixed> $old */
    private static function orderPage(array $o, ?string $error = null, array $old = []): Response
    {
        return self::page('ops/pos-order-page', 'orders', ['title' => (string) $o['order_number'], 'order' => $o, 'payment' => $o['payment'], 'request' => $o['payment'] === null ? null : Requests::latestFor((int) $o['payment']['id']), 'error' => $error, 'old' => $old,
            'key' => bin2hex(random_bytes(16))], $error === null ? 200 : 422);
    }

    /** An order the counter may open: still open, paid today, or handed over and then voided, so it needs a payment. @return array<string,mixed>|null */
    private static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM orders WHERE id = ? AND branch_id = ?');
        $s->execute([$id, \Tto\Branch::currentId()]);
        $o = $s->fetch();
        if (!$o) {
            return null;
        }
        $payment = Payments::forOrder($id);
        $today = Clock::now()->setTimezone(Hours::tz())->format('Y-m-d');
        $owed = $o['status'] === 'picked_up' && $o['payment_status'] === 'voided';
        if (!$owed && !in_array($o['status'], \Tto\Order\Status::ACTIVE, true) && substr((string) ($payment['paid_at'] ?? ''), 0, 10) !== $today) {
            return null;
        }
        return $o + ['items' => Orders::items($id), 'payment' => $payment, 'reward' => Orders::reward($o)];
    }

    /** @param array<string,mixed> $order */
    private static function paid(array $order): Response
    {
        Cart::clearCounter();
        Session::flash($order['order_number'] . ((int) $order['total'] === 0 ? ' is saved. Nothing to pay.' : ' is paid.') . ($order['status'] === 'picked_up' ? ' Hand it over now.' : ''));
        return Response::redirect(url('/pos/orders/' . (int) $order['id']));
    }

    /** The attached account, checked again because it can be deleted meanwhile. @return array{id:int,name:string,email:string}|null */
    private static function customer(): ?array
    {
        $c = Session::get('pos_customer');
        if (!is_array($c) || Customers::find((int) $c['id']) === null) {
            Session::forget('pos_customer');
            Session::forget(self::REWARD);
            return null;
        }
        return $c;
    }

    /** @return array<string,mixed>|null an item that can be sold now, with its extras */
    private static function item(int $id): ?array
    {
        $p = Menu::product($id);
        if ($p === null || (int) $p['is_shown'] !== 1 || (int) $p['is_sold_out'] === 1) {
            return null;
        }
        $ids = Cart::allowedExtraIds($id);
        $p['extras'] = array_values(array_filter(Menu::extras(), static fn (array $x): bool => in_array((int) $x['id'], $ids, true)));
        return $p;
    }

    private static function back(Request $req, ?string $error): Response
    {
        if ($req->input('_ajax') === '1') {
            return self::panel($error, null);
        }
        if ($error !== null) {
            Session::flash($error, 'error');
        }
        return Response::redirect(url('/pos'));
    }

    /** The order panel alone, for ops.js. @param array<string,mixed>|null $item */
    private static function panel(?string $error, ?array $item): Response
    {
        return Response::json(['ok' => $error === null, 'html' => View::partial('ops/pos-panel', ['cart' => self::cart(), 'item' => $item, 'error' => $error])], $error === null ? 200 : 422);
    }

    /** @param array<string,mixed> $data */
    private static function page(string $view, string $tab, array $data, int $status = 200): Response
    {
        return Response::html(View::render($view, $data + ['surface' => 'pos', 'posTab' => $tab, 'flash' => Session::takeFlash()], 'layouts/ops'), $status);
    }
}
