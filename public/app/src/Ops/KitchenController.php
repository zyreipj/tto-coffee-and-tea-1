<?php
declare(strict_types=1);

namespace Tto\Ops;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * The kitchen screen (docs/phases/PHASE-6.md). Every route needs kds.use and a registered kitchen
 * device. Buttons are normal forms; with JavaScript, kds.js replaces only the tickets.
 */
final class KitchenController
{
    public const POLL_MIN_SECONDS = 1.0;

    /** GET /kds?show=open|new|preparing|ready|done */
    public static function show(Request $req): Response
    {
        $show = self::view((string) ($req->query['show'] ?? ''));
        return Response::html(View::render('ops/kds', self::data($show) + [
            'title' => 'Kitchen', 'surface' => 'kds', 'flash' => Session::takeFlash(), 'scripts' => ['js/sound.js', 'js/kds.js'],
        ], 'layouts/ops'));
    }

    /** GET /kds/orders.json?show=&since=<cursor>: the tickets only when something changed. */
    public static function poll(Request $req): Response
    {
        $now = microtime(true);
        if ($now - (float) Session::get('_last_kds_poll', 0.0) < self::POLL_MIN_SECONDS) {
            return new Response((string) json_encode(['error' => 'Too many requests. Wait a second.']), 429, ['Content-Type' => 'application/json; charset=utf-8', 'Retry-After' => '1']);
        }
        Session::put('_last_kds_poll', $now);
        $since = (string) ($req->query['since'] ?? '');
        $cursor = Kitchen::cursor();
        if ($since !== '' && hash_equals($cursor, $since)) {
            return Response::json(['changed' => false, 'cursor' => $cursor, 'time' => self::time()]);
        }
        return Response::json(self::json(self::view((string) ($req->query['show'] ?? ''))));
    }

    /** POST /kds/items/{id}/status: start an item, mark it ready, or undo that. */
    public static function item(Request $req, array $params): Response
    {
        return self::done($req, OrderService::changeItem((int) ($params['id'] ?? 0), (int) $req->input('version', '-1'), $req->input('to_status'), self::actor()));
    }

    /** POST /kds/orders/{id}/status: start or finish all items. */
    public static function order(Request $req, array $params): Response
    {
        return self::done($req, OrderService::changeAllItems((int) ($params['id'] ?? 0), null, $req->input('to_status'), (int) $req->input('version', '-1'), self::actor()));
    }

    private static function actor(): Actor
    {
        return new Actor('team', (int) Auth::user()['id'], 'kitchen', (int) Devices::current('kds')['id']);
    }

    private static function view(string $show): string
    {
        return isset(Kitchen::VIEWS[$show]) ? $show : 'open';
    }

    private static function time(): string
    {
        return Clock::now()->setTimezone(\Tto\Cafe\Hours::tz())->format('g:i A');
    }

    /** @return array<string,mixed> the change marker is read first, so a change made meanwhile is sent again, never missed */
    private static function data(string $show): array
    {
        return ['cursor' => Kitchen::cursor(), 'show' => $show, 'orders' => Kitchen::open(), 'cancelled' => Kitchen::cancelled(), 'done' => $show === 'done' ? Kitchen::done() : [], 'time' => self::time()];
    }

    /** @return array<string,mixed> */
    private static function json(string $show): array
    {
        $d = self::data($show);
        return [
            'changed' => true, 'cursor' => $d['cursor'], 'time' => $d['time'],
            'orders' => array_map(static fn (array $o): array => ['id' => (int) $o['id'], 'number' => $o['order_number'], 'status' => $o['status']], $d['orders']),
            'cancelled' => array_map(static fn (array $o): array => ['id' => (int) $o['id'], 'number' => $o['order_number']], $d['cancelled']),
            'html' => View::partial('ops/kds-board', $d),
        ];
    }

    /** The answer carries the tickets as they are now, also when the change was refused. @param array{ok: bool, message: string, status: ?string} $r */
    private static function done(Request $req, array $r): Response
    {
        $show = self::view($req->input('show'));
        if (($req->post['_ajax'] ?? '') === '1') {
            return Response::json(['ok' => $r['ok'], 'message' => $r['message']] + self::json($show), $r['ok'] ? 200 : 409);
        }
        Session::flash($r['message'], $r['ok'] ? 'ok' : 'error');
        return Response::redirect(url('/kds') . ($show === 'open' ? '' : '?show=' . $show));
    }
}
