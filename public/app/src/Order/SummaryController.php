<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Owner only: GET /admin/summary?day=YYYY-MM-DD (default today, Manila). */
final class SummaryController
{
    public static function show(Request $req): Response
    {
        $now = \Tto\Clock::now();
        $asked = isset($req->query['day']) ? (string) $req->query['day'] : null;
        $day = Summary::day($asked, $now);
        $today = Summary::day(null, $now);
        return Response::html(View::render('team/summary', [
            'title' => 'Daily summary',
            'tab' => 'summary',
            'day' => $day,
            'today' => $today,
            'notice' => $asked !== null && $asked !== $day->format('Y-m-d') ? 'That date isn\'t available, so today is shown. Choose a day up to today.' : null,
            's' => Summary::forDay($day),
            'issues' => \Tto\Payment\Reconciliation::forDay($day),
            'requests' => $day == $today && \Tto\Auth\Auth::can('payments.view') ? \Tto\Payment\Requests::open() : [],
        ], 'layouts/app'));
    }
}
