<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Loyalty\Rewards;
use Tto\Order\Orders;
use Tto\Order\Summary;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** All payments, for people with payments.view. The counter's own list is in PosController. */
final class PaymentController
{
    public static function index(Request $req): Response
    {
        $day = Summary::day($req->query['day'] ?? null, Clock::now());
        $q = mb_substr(trim($req->query['q'] ?? ''), 0, 20);
        $method = $req->query['method'] ?? '';
        $state = $req->query['state'] ?? '';
        return Response::html(View::render('admin/payments', [
            'title' => 'Payments', 'tab' => 'payments', 'day' => $day, 'today' => Summary::day(null, Clock::now()), 'q' => $q, 'method' => $method, 'state' => $state,
            'payments' => Payments::list($day, $q, $method, $state), 'refunds' => $q === '' ? Payments::refundsOn($day) : [], 'requests' => Requests::open(),
        ], 'layouts/app'));
    }

    public static function show(Request $req, array $params): Response
    {
        return self::page((int) ($params['id'] ?? 0));
    }

    public static function refund(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $p = Payments::find($id);
        if ($p === null) {
            return \Tto\App::notFound();
        }
        $typed = trim($req->input('amount'));
        $amount = $typed === '' ? (int) $p['amount_centavos'] - (int) $p['refunded_centavos'] : Money::parse($typed);
        return self::done($req, $id, PaymentService::refund($id, $amount, $req->input('reason'), $req->input('note'), $req->input('sent') === '1', $req->input('key'), (int) Auth::user()['id']));
    }

    /** POST /admin/payments/{id}/remove-item: one item off a paid order, with its refund. */
    public static function removeItem(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        return self::done($req, $id, PaymentService::refundItem($id, (int) $req->input('item'), (int) $req->input('version', '-1'), $req->input('reason'), $req->input('sent') === '1', $req->input('key'), (int) Auth::user()['id']));
    }

    public static function void(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $cancel = $req->input('cancel');
        return self::done($req, $id, in_array($cancel, ['0', '1'], true)
            ? PaymentService::void($id, $req->input('reason'), $req->input('note'), $cancel === '1', (int) Auth::user()['id'])
            : ['ok' => false, 'message' => 'Choose what happens to the order.']);
    }

    public static function decline(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        return self::done($req, $id, Requests::decline($id, (int) Auth::user()['id']));
    }

    /** @param array{ok: bool, message: string} $r */
    private static function done(Request $req, int $id, array $r): Response
    {
        if (!$r['ok']) {
            return self::page($id, $r['message'], $req->post);
        }
        Session::flash($r['message']);
        return Response::redirect(url("/admin/payments/$id"));
    }

    /** @param array<string,mixed> $old */
    private static function page(int $id, ?string $error = null, array $old = []): Response
    {
        $p = Payments::find($id);
        if ($p === null) {
            return \Tto\App::notFound();
        }
        $items = Orders::items((int) $p['order_id']);
        $reward = Orders::reward(['id' => $p['order_id'], 'discount' => $p['order_discount']]);
        $back = []; // with a reward, an item can give back less than its price
        foreach ($reward === null ? [] : array_column($items, null, 'id') as $itemId => $it) {
            if ($it['prep_status'] !== 'cancelled') {
                $cut = Rewards::without(array_column($items, null, 'id'), $itemId, (int) $p['order_discount'], $reward);
                $back[$itemId] = $cut['before'] - $cut['after'];
            }
        }
        return Response::html(View::render('admin/payment', ['title' => 'Payment for ' . $p['order_number'], 'tab' => 'payments', 'p' => $p, 'items' => $items, 'reward' => $reward, 'back' => $back, 'request' => Requests::openFor($id),
            'error' => $error, 'old' => $old, 'key' => bin2hex(random_bytes(16)), 'flash' => Session::takeFlash(), 'scripts' => ['js/net.js', 'js/ops.js']], 'layouts/app'), $error === null ? 200 : 422);
    }

    public static function receipt(Request $req, array $params): Response
    {
        $p = Payments::find((int) ($params['id'] ?? 0));
        $r = $p === null ? null : Payments::receipt((int) $p['order_id']);
        return $r === null ? \Tto\App::notFound() : self::receiptPage($r, '/admin/payments/' . (int) $p['id']);
    }

    /** @param array{order: array<string,mixed>, payment: array<string,mixed>} $r */
    public static function receiptPage(array $r, string $back): Response
    {
        return Response::html(View::render('ops/receipt', $r + ['title' => 'Order slip ' . $r['order']['order_number'], 'back' => $back], 'layouts/receipt'));
    }
}
