<?php
declare(strict_types=1);

namespace Tto\Ops;

use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Menu\Menu;
use Tto\Order\Summary;
use Tto\Staff\Board;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * The POS, kitchen and owner overview screens. Phase 1: layout and access only. Selling (Phase 5)
 * and item-by-item preparation (Phase 6) aren't built, and the screens say so.
 */
final class OpsController
{
    public static function pos(Request $req): Response
    {
        return Response::html(View::render('ops/pos', ['title' => 'POS', 'surface' => 'pos', 'groups' => Menu::grouped(true)], 'layouts/ops'));
    }

    public static function kds(Request $req): Response
    {
        return Response::html(View::render('ops/kds', ['title' => 'Kitchen', 'surface' => 'kds', 'orders' => self::kitchenOrders(), 'loadedAt' => Clock::now()->format('g:i A')], 'layouts/ops'));
    }

    public static function overview(Request $req): Response
    {
        return Response::html(View::render('admin/overview', [
            'title' => 'Overview',
            'tab' => 'overview',
            's' => Summary::forDay(Summary::day(null, Clock::now())),
        ], 'layouts/app'));
    }

    /**
     * Active orders with only what the kitchen needs: customer name and phone never reach the view.
     * @return array<string, list<array<string,mixed>>> keyed by status
     */
    public static function kitchenOrders(): array
    {
        $keep = array_flip(['id', 'order_number', 'status', 'pickup_at', 'note', 'items']);
        return array_map(static fn (array $list): array => array_map(static fn (array $o): array => array_intersect_key($o, $keep), $list), Board::active());
    }
}
