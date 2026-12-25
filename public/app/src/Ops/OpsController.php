<?php
declare(strict_types=1);

namespace Tto\Ops;

use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Report\Items;
use Tto\Report\Loyalty;
use Tto\Report\ReportController;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The overview for the owner and managers: any period, today at first. The POS is PosController and the kitchen screen KitchenController. */
final class OpsController
{
    public static function overview(Request $req): Response
    {
        $data = ReportController::read($req);
        return Response::html(View::render('admin/overview', $data + ['sold' => Items::forPeriod($data['period']), 'loyalty' => Loyalty::forPeriod($data['period']), 'title' => 'Overview', 'tab' => 'overview'], 'layouts/app'));
    }
}
