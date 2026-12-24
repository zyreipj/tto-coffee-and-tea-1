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

    /** GET /menu/{number}-{name} */
    public static function item(Request $req, array $params): Response
    {
        $p = preg_match('/^(\d{1,9})(?:-|$)/', (string) $params['item'], $m) ? Menu::product((int) $m[1]) : null;
        if ($p === null || (int) $p['is_shown'] !== 1) {
            return \Tto\App::notFound();
        }
        if ('/menu/' . $params['item'] !== Menu::path($p)) {
            return Response::redirect(url(Menu::path($p)), 302); // renamed since; it may be renamed back, so not permanent
        }
        return self::itemPage($p);
    }

    /** The item's page, also shown with an error when it couldn't be added. */
    public static function itemPage(array $p, ?string $error = null, int $status = 200): Response
    {
        $c = Categories::find((int) $p['category_id']);
        return Response::html(View::render('pages/item', [
            'title' => $p['name'],
            'active' => 'menu',
            'canonical' => Menu::path($p),
            'description' => mb_strimwidth($p['name'] . ', ' . peso((int) $p['price']) . ', at T\'TO Coffee and Tea in Santa Rosa, Laguna. ' . ($p['description'] !== '' ? rtrim((string) $p['description'], '.') . '. ' : '') . 'Order ahead for pickup.', 0, 160, '…'),
            'p' => $p,
            'category' => $c,
            'temps' => \Tto\Order\Cart::temperatures($p),
            'extras' => Menu::extrasOf($p),
            'ordering' => \Tto\Cafe\Ordering::state(\Tto\Clock::now()),
            'error' => $error,
        ]), $status);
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
            $item = ['id' => null, 'name' => '', 'description' => '', 'price' => '', 'category_id' => 0, 'allows_hot' => 0, 'allows_iced' => 0, 'allows_blended' => 0, 'is_active' => 1, 'extra_ids' => [], 'photo_path' => null, 'photo_crop' => 'center'];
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

    public static function move(Request $req, array $params): Response
    {
        MenuList::move('products', (int) $params['id'], $req->input('to') === 'up', 'category_id');
        return Response::redirect(url('/admin/menu') . '#item-' . (int) $params['id']);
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
        $savedId = Menu::save($v['data'], $id, $photo['path'] ?? null);
        if (isset($photo['path']) && $previous) {
            Photo::deleteUploaded($previous['photo_path']);
        }
        $message = ($id ? 'Saved ' : 'Added ') . $v['data']['name'] . '.';
        if ($previous && !isset($photo['path']) && $previous['photo_crop'] === 'bottom' && $previous['name'] !== $v['data']['name']) {
            $message .= ' Its photo still has the old name printed in it, so upload a new one.';
        }
        Session::flash($message);
        return Response::redirect(url('/admin/menu') . '?edit=' . $savedId);
    }
}
