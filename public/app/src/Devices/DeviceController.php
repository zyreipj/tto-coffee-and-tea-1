<?php
declare(strict_types=1);

namespace Tto\Devices;

use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The Devices page (owner and manager), and the page an unregistered browser sees at /pos or /kds. */
final class DeviceController
{
    /** @param array<string,string> $errors @param array<string,string> $old */
    public static function index(Request $req, array $errors = [], array $old = [], int $status = 200): Response
    {
        return Response::html(View::render('admin/devices', [
            'title' => 'Devices',
            'tab' => 'devices',
            'devices' => Devices::all(),
            'here' => array_filter(['pos' => Devices::current('pos')['id'] ?? null, 'kds' => Devices::current('kds')['id'] ?? null]),
            'errors' => $errors,
            'old' => $old,
            'flash' => Session::takeFlash(),
        ], 'layouts/app'), $status);
    }

    public static function register(Request $req): Response
    {
        $name = trim(preg_replace('/\s+/', ' ', $req->input('name')) ?? '');
        $type = $req->input('type');
        $errors = Devices::validate($name, $type);
        if ($errors) {
            return self::index($req, $errors, ['name' => $name, 'type' => $type], 422);
        }
        Devices::register($name, $type, (int) Auth::user()['id']);
        Session::flash($name . ' is registered. This browser can now open the ' . Devices::TYPES[$type] . ' screen.');
        return Response::redirect(url($req->input('open') === '1' ? "/$type" : '/admin/devices'));
    }

    public static function revoke(Request $req, array $params): Response
    {
        $ok = Devices::revoke((int) ($params['id'] ?? 0), (int) Auth::user()['id']);
        Session::flash($ok ? "The device is revoked. It can't open its screen any more." : 'That device is already revoked.', $ok ? 'ok' : 'error');
        return Response::redirect(url('/admin/devices'));
    }

    public static function needsDevice(string $type): Response
    {
        return Response::html(View::render('ops/unregistered', [
            'title' => Devices::TYPES[$type] . ' screen',
            'tab' => $type,
            'type' => $type,
        ], 'layouts/app'), 403);
    }
}
