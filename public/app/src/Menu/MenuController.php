<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\Auth\Session;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/** The public menu page and the owner's menu editor. */
final class MenuController
{
    /** Public menu: everything shown comes from the database. */
    public static function publicMenu(Request $req): Response
    {
        return Response::html(View::render('pages/menu', [
            'title' => 'Menu',
            'active' => 'menu',
            'canonical' => '/menu',
            'description' => "The T'TO menu with prices: coffee and matcha drinks hot or iced, coffee beans, teas and pastries. Oat milk and extra shot available. Order ahead for pickup.",
            'groups' => Menu::grouped(true),
            'extras' => Menu::extras(),
            'ordering' => \Tto\Cafe\Ordering::state(\Tto\Clock::now()),
            'flash' => Session::exists() ? Session::takeFlash() : null,
        ]));
    }

    /** Owner: list of items, with the editor for one item (or a new one). */
    public static function editor(Request $req, array $errors = [], ?array $old = null, int $status = 200): Response
    {
        $editId = isset($req->query['edit']) ? (int) $req->query['edit'] : null;
        $item = $old;
        if ($item === null && $editId) {
            $item = Menu::product($editId);
        }
        if ($item === null) {
            $item = ['id' => null, 'name' => '', 'description' => '', 'price' => '', 'category_id' => 0, 'allows_hot' => 0, 'allows_iced' => 0, 'allows_blended' => 0, 'is_active' => 1, 'is_sold_out' => 0, 'extra_ids' => [], 'photo_path' => null, 'photo_crop' => 'center'];
        }
        return Response::html(View::render('admin/menu', [
            'title' => 'Menu',
            'tab' => 'menu',
            'groups' => Menu::grouped(false),
            'categories' => Menu::categories(),
            'extras' => Menu::extras(),
            'item' => $item,
            'errors' => $errors,
            'flash' => Session::takeFlash(),
        ], 'layouts/app'), $status);
    }

    public static function create(Request $req): Response
    {
        return self::persist($req, null);
    }

    public static function update(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        if (Menu::product($id) === null) {
            return \Tto\App::notFound();
        }
        return self::persist($req, $id);
    }

    public static function soldOut(Request $req, array $params): Response
    {
        $id = (int) ($params['id'] ?? 0);
        $p = Menu::product($id);
        if ($p === null) {
            return \Tto\App::notFound();
        }
        $sold = $req->input('sold_out') === '1';
        Menu::setSoldOut($id, $sold);
        Session::flash($p['name'] . ($sold ? ' is marked sold out for today.' : ' is available again.'));
        return Response::redirect(url('/admin/menu'));
    }

    private static function persist(Request $req, ?int $id): Response
    {
        $v = Menu::validate($req->post, $id);
        $errors = $v['errors'];
        $photo = [];
        if (!$errors) {
            $photo = Photo::store($req->files['photo'] ?? null, PHP_SAPI !== 'cli');
            if (isset($photo['error'])) {
                $errors['photo'] = $photo['error'];
            }
        }
        if ($errors) {
            $old = $v['data'] + ['id' => $id, 'photo_path' => $id ? (Menu::product($id)['photo_path'] ?? null) : null, 'photo_crop' => 'center'];
            $req->query['edit'] = (string) $id;
            return self::editor($req, $errors, $old, 422);
        }
        $previous = $id ? Menu::product($id) : null;
        $savedId = \Tto\Db::tx(static function () use ($v, $id, $photo, $previous): int {
            $savedId = Menu::save($v['data'], $id, $photo['path'] ?? null);
            $price = (int) $v['data']['price'];
            if ($previous === null) {
                \Tto\Audit\Audit::record('product.created', 'product', $savedId, ['name' => $v['data']['name'], 'price' => $price]);
            } elseif ((int) $previous['price'] !== $price) {
                \Tto\Audit\Audit::record('product.price_changed', 'product', $savedId, ['name' => $v['data']['name'], 'from' => (int) $previous['price'], 'to' => $price]);
            }
            return $savedId;
        });
        if (isset($photo['path']) && $previous) {
            Photo::deleteUploaded($previous['photo_path']);
        }
        Session::flash(($id ? 'Saved ' : 'Added ') . $v['data']['name'] . '.');
        return Response::redirect(url('/admin/menu') . '?edit=' . $savedId);
    }
}
