<?php
declare(strict_types=1);

namespace Tto\Ops;

use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Order\Summary;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The owner's overview. The POS is PosController and the kitchen screen KitchenController. */
final class OpsController
{
    public static function overview(Request $req): Response
    {
        return Response::html(View::render('admin/overview', [
            'title' => 'Overview',
            'tab' => 'overview',
            's' => Summary::forDay(Summary::day(null, Clock::now())),
        ], 'layouts/app'));
    }
}
