<?php
declare(strict_types=1);

namespace Tto\Staff;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Cafe\Ordering;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Menu\Menu;
use Tto\Order\OrderService;
use Tto\Order\Status;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The staff order screen: /staff, its polling endpoint and the actions on it (docs/API.md). */
final class StaffController
{
    public const POLL_MIN_SECONDS = 1.0; // P7: polling endpoints refuse more than one request a second per session

    public static function board(Request $req): Response
    {
        return Response::html(View::render('team/orders', self::data() + [
            'title' => 'Orders',
            'tab' => 'orders',
            'flash' => Session::takeFlash(),
            'scripts' => ['js/sound.js', 'js/net.js', 'js/staff.js'],
        ], 'layouts/app'));
    }

    /** GET /staff/orders.json?since=<cursor>: the board only when something changed. */
    public static function poll(Request $req): Response
    {
        $now = microtime(true);
        $last = (float) Session::get('_last_poll', 0.0);
        if ($now - $last < self::POLL_MIN_SECONDS) {
            return new Response((string) json_encode(['error' => 'Too many requests. Wait a second.']), 429, ['Content-Type' => 'application/json; charset=utf-8', 'Retry-After' => '1']);
        }
        Session::put('_last_poll', $now);
        $cursor = Board::cursor();
        $since = (string) ($req->query['since'] ?? '');
        if ($since !== '' && hash_equals($cursor, $since)) {
            return Response::json(['changed' => false, 'cursor' => $cursor]);
        }
        $d = self::data();
        $ids = [];
        foreach ($d['orders'] as $list) {
            foreach ($list as $o) {
                $ids[] = ['id' => (int) $o['id'], 'status' => $o['status'], 'number' => $o['order_number'], 'name' => $o['customer_name'], 'pickup' => Board::when((string) $o['pickup_at']), 'counter' => $o['channel'] === 'pos'];
            }
        }
        return Response::json([
            'changed' => true,
            'cursor' => $cursor,
            'orders' => $ids,
            'cancelled' => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'number' => $c['order_number'], 'name' => $c['customer_name']], $d['cancelled']),
            'html' => View::partial('team/board', $d),
        ]);
    }

    public static function status(Request $req, array $params): Response
    {
        $r = OrderService::changeStatus((int) ($params['id'] ?? 0), $req->input('from_status'), $req->input('to_status'), 'team', (int) Auth::user()['id'], 'orders_screen', self::reason($req), ctype_digit($req->input('version')) ? (int) $req->input('version') : null);
        return self::done($req, $r['ok'], $r['message'], $r['ok'] ? 200 : 409);
    }

    /** POST /staff/orders/{id}/remove-item: one item off an order that isn't paid yet. */
    public static function removeItem(Request $req, array $params): Response
    {
        $r = OrderService::removeItem((int) ($params['id'] ?? 0), (int) $req->input('item'), (int) $req->input('version', '-1'), $req->input('reason'), (int) Auth::user()['id']);
        return self::done($req, $r['ok'], $r['message'], $r['ok'] ? 200 : 409);
    }

    /** Anyone on shift can mark an item sold out for today, and back. */
    public static function soldOut(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $p = Menu::product($id);
        if ($p === null || (int) $p['is_shown'] !== 1) {
            return self::done($req, false, 'That item isn\'t on the menu.', 404);
        }
        $sold = $req->input('sold_out') === '1';
        Menu::setSoldOut($id, $sold);
        return self::done($req, true, $p['name'] . ($sold ? ' is marked sold out for today.' : ' is available again.'), 200);
    }

    /** @return array<string,mixed> */
    private static function data(): array
    {
        return [
            'cursor' => Board::cursor(), // read first, so a change made meanwhile is sent again, never missed
            'orders' => Board::active(),
            'cancelled' => Board::cancelledByCustomers(),
            'ordering' => Ordering::state(\Tto\Clock::now()),
            'products' => Board::products(),
        ];
    }

    private static function reason(Request $req): string
    {
        $key = $req->input('reason');
        if ($key === 'other') {
            return $req->input('reason_other');
        }
        return Status::CANCEL_REASONS[$key] ?? '';
    }

    /** JSON for the screen's script, or flash and back to the board without JavaScript. */
    private static function done(Request $req, bool $ok, string $message, int $status): Response
    {
        if (($req->post['_ajax'] ?? '') === '1') {
            return Response::json(['ok' => $ok, 'message' => $message], $status);
        }
        Session::flash($message, $ok ? 'ok' : 'error');
        return Response::redirect(url('/staff'));
    }
}
