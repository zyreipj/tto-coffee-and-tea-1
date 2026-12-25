<?php
declare(strict_types=1);

namespace Tto\Audit;

use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Report\Period;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** GET /admin/activity: the activity records, for the owner. Read-only, and there is no route that isn't. */
final class ActivityController
{
    /** The period as in the reports, with ?kind=, ?member=, ?order= and ?page= */
    public static function show(Request $req): Response
    {
        $q = $req->query;
        $branches = Branch::allowing((int) (Auth::user()['id'] ?? 0), 'activity.view');
        $branches = count($branches) > 1 ? $branches : [];
        $period = Period::fromQuery($q, Clock::now(), $branches);
        $team = ActivityLog::team();
        $kind = isset(ActivityText::GROUPS[$q['kind'] ?? '']) ? $q['kind'] : '';
        $member = ctype_digit($q['member'] ?? '') && isset($team[(int) $q['member']]) ? (int) $q['member'] : null;
        $typed = mb_substr(trim($q['order'] ?? ''), 0, 20);
        $order = $typed === '' ? null : ActivityLog::order($typed, $period->branch);
        $page = preg_match('/^[1-9]\d{0,5}$/D', $q['page'] ?? '') ? (int) $q['page'] : 1;
        return Response::html(View::render('admin/activity', [
            'title' => 'Activity', 'tab' => 'activity', 'period' => $period, 'branches' => $branches, 'team' => $team, 'kind' => $kind, 'member' => $member, 'order' => $order, 'page' => $page,
            'rows' => $order !== null && $order['id'] === null ? [] : ActivityLog::search($period, $kind, $member, $order['id'] ?? null, $page),
        ], 'layouts/app'));
    }
}
