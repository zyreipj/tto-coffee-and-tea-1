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

/** GET /admin/reports, /admin/reports/items and /admin/reports/preparation, with ?period=last7 or ?from=YYYY-MM-DD&to=YYYY-MM-DD. Read-only. */
final class ReportController
{
    public static function sales(Request $req): Response
    {
        $data = self::read($req);
        return Response::html(View::render('admin/reports', $data + [
            'title' => 'Reports', 'tab' => 'reports', 'changes' => $data['link'] ? Sales::changes($data['period']) : null,
        ], 'layouts/app'));
    }

    /** ?sort=quantity, or by amount */
    public static function items(Request $req): Response
    {
        [$period, $branches] = self::period($req);
        $sort = ($req->query['sort'] ?? '') === 'quantity' ? 'quantity' : 'amount';
        return Response::html(View::render('admin/report-items', [
            'title' => 'Items and groups', 'tab' => 'reports', 'period' => $period, 'branches' => $branches, 'sort' => $sort,
            'sold' => Items::forPeriod($period, $sort), 'extras' => Items::extras($period),
        ], 'layouts/app'));
    }

    public static function preparation(Request $req): Response
    {
        [$period, $branches] = self::period($req);
        return Response::html(View::render('admin/report-preparation', ['title' => 'Preparation times', 'tab' => 'reports', 'period' => $period, 'branches' => $branches, 't' => PrepTimes::forPeriod($period)], 'layouts/app'));
    }

    /** @return array{Period, array<int,string>} the period asked for, and the branches to choose from */
    private static function period(Request $req): array
    {
        $branches = self::branches();
        return [Period::fromQuery($req->query, Clock::now(), $branches), $branches];
    }

    /**
     * What the overview and the sales report share.
     * @return array{period: Period, branches: array<int,string>, s: array<string,mixed>, issues: list<array<string,mixed>>, link: bool} link: whether figures may link to their payments
     */
    public static function read(Request $req): array
    {
        [$period, $branches] = self::period($req);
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
