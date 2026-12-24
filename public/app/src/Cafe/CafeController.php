<?php
declare(strict_types=1);

namespace Tto\Cafe;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Order\Preparation;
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

    /** @param array<string,mixed> $typed kitchen times as typed */
    public static function hours(Request $req, array $errors = [], ?array $rows = null, int $status = 200, array $typed = [], ?string $timesError = null): Response
    {
        return Response::html(View::render('team/hours', [
            'title' => 'Opening hours',
            'tab' => 'hours',
            'rows' => $rows ?? Hours::week(),
            'errors' => $errors,
            'lastOrder' => \Tto\Settings::int('last_order_minutes_before_close', 30),
            'times' => array_replace(Preparation::times(), array_filter(array_intersect_key($typed, Preparation::TIMES), 'is_string')),
            'timesError' => $timesError,
            'flash' => Session::takeFlash(),
        ], 'layouts/app'), $status);
    }

    public static function saveHours(Request $req): Response
    {
        $v = Hours::validate($req->post);
        $kitchen = Preparation::validateTimes($req->post);
        if ($v['errors'] || $kitchen['error'] !== null) {
            return self::hours($req, $v['errors'], $v['rows'], 422, $req->post, $kitchen['error']);
        }
        \Tto\Db::tx(static function () use ($v, $kitchen): void {
            $was = Preparation::times();
            $times = array_diff_assoc($kitchen['times'], $was);
            foreach ($times as $name => $minutes) {
                \Tto\Settings::set($name, (string) $minutes, (int) Auth::user()['id']);
            }
            if ($times !== []) {
                \Tto\Audit\Audit::record('kitchen.times_changed', null, null, ['from' => array_intersect_key($was, $times), 'to' => $times]);
            }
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

    /** The owner's address, phone and social links. @param array<string,string> $errors @param array<string,string>|null $values */
    public static function details(Request $req, array $errors = [], ?array $values = null, int $status = 200): Response
    {
        return Response::html(View::render('admin/cafe', [
            'title' => 'Café details',
            'tab' => 'cafe',
            'values' => $values ?? Details::values(),
            'errors' => $errors,
            'flash' => Session::takeFlash(),
        ], 'layouts/app'), $status);
    }

    public static function saveDetails(Request $req): Response
    {
        $v = Details::validate($req->post);
        if ($v['errors']) {
            return self::details($req, $v['errors'], $v['data'], 422);
        }
        \Tto\Db::tx(static function () use ($v): void {
            $changed = array_diff_assoc($v['data'], Details::values());
            foreach ($changed as $name => $value) {
                \Tto\Settings::set($name, $value, (int) Auth::user()['id']);
            }
            if ($changed !== []) {
                \Tto\Audit\Audit::record('cafe.details_changed', null, null, ['fields' => array_keys($changed)]
                    + (isset($changed['customer_can_cancel']) ? ['customer_can_cancel' => $changed['customer_can_cancel'] === '1'] : []));
            }
        });
        Session::flash('Café details saved. The website shows them now.');
        return Response::redirect(url('/admin/cafe'));
    }
}
