<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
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
        return Response::html(View::render('admin/payments', [
            'title' => 'Payments', 'tab' => 'payments', 'day' => $day, 'today' => Summary::day(null, Clock::now()), 'q' => $q, 'method' => $method,
            'payments' => Payments::list($day, $q, $method),
        ], 'layouts/app'));
    }

    public static function show(Request $req, array $params): Response
    {
        $p = Payments::find((int) ($params['id'] ?? 0));
        return $p === null ? \Tto\App::notFound() : Response::html(View::render('admin/payment', ['title' => 'Payment for ' . $p['order_number'], 'tab' => 'payments', 'p' => $p], 'layouts/app'));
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
