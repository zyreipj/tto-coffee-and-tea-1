<?php
declare(strict_types=1);

namespace Tto\Report;

use Tto\App;
use Tto\Auth\Auth;
use Tto\Branch;
use Tto\Clock;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Payment\Reconciliation;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * GET /admin/reports, /admin/reports/items, /admin/reports/preparation, /admin/reports/loyalty and /admin/reports/messages, with ?period=last7 or ?from=YYYY-MM-DD&to=YYYY-MM-DD,
 * and POST /admin/reports/export for the files. Read-only, apart from the activity record of a download.
 */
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

    public static function loyalty(Request $req): Response
    {
        [$period, $branches] = self::period($req);
        return Response::html(View::render('admin/report-loyalty', [
            'title' => 'Discounts and loyalty', 'tab' => 'reports', 'period' => $period, 'branches' => $branches,
            'l' => Loyalty::forPeriod($period), 'orders' => Loyalty::orders($period), 'gross' => Sales::forPeriod($period)['gross'], 'link' => self::mayLink($period),
        ], 'layouts/app'));
    }

    /** Messages and emails belong to no branch, so there is none to choose. */
    public static function messages(Request $req): Response
    {
        $period = Period::fromQuery(array_diff_key($req->query, ['branch' => 1]), Clock::now());
        return Response::html(View::render('admin/report-messages', ['title' => 'Messages', 'tab' => 'reports', 'period' => $period, 'm' => Messages::forPeriod($period)], 'layouts/app'));
    }

    /** One report as a file, with the period and branch of its page. With a wrong period there is no file: the page says what's wrong. */
    public static function export(Request $req): Response
    {
        $report = $req->input('report');
        if (!isset(Export::REPORTS[$report])) {
            return App::notFound();
        }
        $asked = new Request('GET', '/admin/reports', [], ['from' => $req->input('from'), 'to' => $req->input('to'), 'branch' => $req->input('branch')], $req->ip);
        [$period] = self::period($asked);
        if (!Export::allowed($report, $period->branch)) {
            return App::forbidden();
        }
        if ($period->problem !== null) {
            $page = match (Export::REPORTS[$report][1]) {
                'items' => self::items($asked),
                'preparation' => self::preparation($asked),
                'loyalty' => self::loyalty($asked),
                default => self::sales($asked),
            };
            $page->status = 422;
            return $page;
        }
        $file = Export::file($report, $period);
        return new Response($file['body'], 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="' . $file['name'] . '"', 'Cache-Control' => 'no-store']);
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
