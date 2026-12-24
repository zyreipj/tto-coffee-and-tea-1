<?php
declare(strict_types=1);

namespace Tto\Cafe;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** Staff pause switch (POST /staff/ordering) and the owner's opening hours (/admin/hours). */
final class CafeController
{
    /** Staff and owner: one switch to pause or resume online ordering. */
    public static function setOrdering(Request $req): Response
    {
        $paused = $req->input('paused') === '1';
        \Tto\Db::tx(static function () use ($paused): void {
            Ordering::setPaused($paused, (int) Auth::user()['id']);
            \Tto\Audit\Audit::record($paused ? 'ordering.paused' : 'ordering.resumed');
        });
        $message = $paused
            ? 'Online orders are paused. Customers can still see the menu and are told to check back shortly.'
            : 'Taking online orders again.';
        if (($req->post['_ajax'] ?? '') === '1') {
            return Response::json(['ok' => true, 'message' => $message]);
        }
        Session::flash($message);
        return Response::redirect(url('/staff'));
    }

    public static function hours(Request $req, array $errors = [], ?array $rows = null, int $status = 200): Response
    {
        return Response::html(View::render('team/hours', [
            'title' => 'Opening hours',
            'tab' => 'hours',
            'rows' => $rows ?? Hours::week(),
            'errors' => $errors,
            'lastOrder' => \Tto\Settings::int('last_order_minutes_before_close', 30),
            'flash' => Session::takeFlash(),
        ], 'layouts/app'), $status);
    }

    public static function saveHours(Request $req): Response
    {
        $v = Hours::validate($req->post);
        if ($v['errors']) {
            return self::hours($req, $v['errors'], $v['rows'], 422);
        }
        \Tto\Db::tx(static function () use ($v): void {
            $line = static fn (array $r): string => $r['is_open'] ? $r['opens_at'] . '-' . $r['closes_at'] : 'closed';
            $before = array_map($line, array_column(Hours::week(), null, 'weekday'));
            Hours::save($v['rows'], (int) Auth::user()['id']);
            $after = array_map($line, array_column(Hours::week(), null, 'weekday'));
            $changed = array_diff_assoc($after, $before);
            if ($changed !== []) {
                \Tto\Audit\Audit::record('hours.changed', null, null, ['from' => array_intersect_key($before, $changed), 'to' => $changed]);
            }
        });
        Session::flash('Opening hours saved. Online ordering follows the new hours straight away.');
        return Response::redirect(url('/admin/hours'));
    }
}
