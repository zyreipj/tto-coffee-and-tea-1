<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Payment\Reconciliation;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** GET /admin/reports?period=last7, or ?from=YYYY-MM-DD&to=YYYY-MM-DD. Read-only. */
final class ReportController
{
    public static function sales(Request $req): Response
    {
        $data = self::read($req);
        return Response::html(View::render('admin/reports', $data + [
            'title' => 'Reports', 'tab' => 'reports', 'changes' => $data['link'] ? Sales::changes($data['period']) : null,
        ], 'layouts/app'));
    }

    /**
     * What the overview and the reports share.
     * @return array{period: Period, branches: array<int,string>, s: array<string,mixed>, issues: list<array<string,mixed>>, link: bool} link: whether figures may link to their payments
     */
    public static function read(Request $req): array
    {
        $branches = self::branches();
        $period = Period::fromQuery($req->query, Clock::now(), $branches);
        return ['period' => $period, 'branches' => $branches, 's' => Sales::forPeriod($period), 'issues' => Reconciliation::forPeriod($period), 'link' => self::mayLink($period)];
    }

    /** The branches to choose from. Empty when there is nothing to choose. @return array<int,string> */
    public static function branches(): array
    {
        $all = Branch::allowing((int) (Auth::user()['id'] ?? 0), 'reports.view');
        return count($all) > 1 ? $all : [];
    }

    public static function mayLink(Period $period): bool
    {
        return Auth::can('payments.view') && $period->isCurrentBranch();
    }
}
