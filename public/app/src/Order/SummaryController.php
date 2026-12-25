<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Report\Period;
use Tto\Report\ReportController;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** GET /admin/summary?day=YYYY-MM-DD (default today, Manila), for whoever may see reports. */
final class SummaryController
{
    public static function show(Request $req): Response
    {
        $now = \Tto\Clock::now();
        $asked = isset($req->query['day']) ? (string) $req->query['day'] : null;
        $day = Summary::day($asked, $now);
        $today = Summary::day(null, $now);
        $branches = ReportController::branches();
        [$branch, $wrongBranch] = Period::branch($req->query, $branches);
        $period = Period::ofDay($day, $branch);
        return Response::html(View::render('team/summary', [
            'title' => 'Daily summary',
            'tab' => 'summary',
            'day' => $day,
            'today' => $today,
            'notice' => $asked !== null && $asked !== $day->format('Y-m-d') ? 'That date isn\'t available, so today is shown. Choose a day up to today.' : $wrongBranch,
            'period' => $period,
            'branches' => $branches,
            'link' => ReportController::mayLink($period),
            's' => Summary::forDay($day, $branch),
            'issues' => \Tto\Payment\Reconciliation::forPeriod($period),
            'requests' => $day == $today && \Tto\Auth\Auth::can('payments.view') ? \Tto\Payment\Requests::open() : [],
        ], 'layouts/app'));
    }
}
