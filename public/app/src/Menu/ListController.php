<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\App;
use Tto\Auth\Session;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The groups and extras screens: a list with an editor beside it, the same way for both. */
final class ListController
{
    public static function groups(Request $req): Response
    {
        return self::show('groups', $req);
    }

    public static function saveGroup(Request $req, array $params = []): Response
    {
        return self::save('groups', $req, $params);
    }

    public static function moveGroup(Request $req, array $params): Response
    {
        return self::move('groups', $req, $params);
    }

    public static function extras(Request $req): Response
    {
        return self::show('extras', $req);
    }

    public static function saveExtra(Request $req, array $params = []): Response
    {
        return self::save('extras', $req, $params);
    }

    public static function moveExtra(Request $req, array $params): Response
    {
        return self::move('extras', $req, $params);
    }

    /** @param array<string,string> $errors @param array<string,mixed>|null $old */
    private static function show(string $kind, Request $req, array $errors = [], ?array $old = null, int $status = 200): Response
    {
        $class = self::source($kind);
        $row = $old ?? $class::find((int) ($req->query['edit'] ?? 0)) ?? ['id' => null, 'name' => '', 'note' => '', 'intro' => '', 'price' => '', 'is_active' => 1];
        return Response::html(View::render("admin/$kind", [
            'title' => ucfirst($kind),
            'tab' => 'menu',
            'rows' => $class::all(),
            'row' => $row,
            'errors' => $errors,
            'flash' => Session::takeFlash(),
        ], 'layouts/app'), $status);
    }

    private static function save(string $kind, Request $req, array $params): Response
    {
        $class = self::source($kind);
        $id = isset($params['id']) ? (int) $params['id'] : null;
        if ($id !== null && $class::find($id) === null) {
            return App::notFound();
        }
        $v = $class::validate($req->post, $id);
        if ($v['errors']) {
            return self::show($kind, $req, $v['errors'], $v['data'] + ['id' => $id], 422);
        }
        $class::save($v['data'], $id);
        Session::flash(($id === null ? 'Added ' : 'Saved ') . $v['data']['name'] . '.');
        return Response::redirect(url("/admin/$kind"));
    }

    private static function move(string $kind, Request $req, array $params): Response
    {
        MenuList::move($kind === 'groups' ? 'categories' : 'extras', (int) $params['id'], $req->input('to') === 'up');
        return Response::redirect(url("/admin/$kind"));
    }

    /** @return class-string<Categories>|class-string<Extras> */
    private static function source(string $kind): string
    {
        return $kind === 'groups' ? Categories::class : Extras::class;
    }
}
