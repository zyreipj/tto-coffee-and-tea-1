<?php
declare(strict_types=1);

// DineFlow Phase 3, Part A: groups, extras, order on the menu, "sold out today" and the records.
// Named to load after TeamAccessTest. Uses teamFixture(), auditRows() (TeamAccessTest), teamSignIn(),
// get(), post(), newVisitor(), pid(), makeOrder(), productByName().

use Tto\Clock;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Menu\Categories;
use Tto\Menu\Extras;
use Tto\Menu\Menu;
use Tto\Migrator;
use Tto\Order\Cart;
use Tto\Order\Orders;

function manilaTime(string $at): void
{
    Clock::fix(new DateTimeImmutable($at, new DateTimeZone('Asia/Manila')));
}

function catalogManager(): void
{
    manilaTime('2026-12-01 10:00');
    teamFixture();
    teamSignIn('manager@tto.test', 'role-password-123');
}

check('GROUPS: a manager adds, renames, reorders and hides them; a hidden group is gone everywhere', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    same(303, post('/admin/groups', ['name' => 'Café Snacks', 'note' => '', 'intro' => 'Small bites.', 'is_active' => '1'])->status);
    $new = Categories::all()[4];
    same(['Café Snacks', 'cafe-snacks', 5], [$new['name'], $new['slug'], (int) $new['sort_order']], 'added last');
    get('/admin/groups'); // shows "Added Café Snacks." once
    truthy(!str_contains(get('/menu')->body, 'Café Snacks'), 'an empty group is not shown to customers');
    same(422, post('/admin/groups', ['name' => 'drinks'])->status, 'same name refused');
    same(422, post('/admin/groups', ['name' => ''])->status);
    same(404, post('/admin/groups/999', ['name' => 'X'])->status);

    $tea = Categories::all()[2];
    post("/admin/groups/{$tea['id']}/move", ['to' => 'up']);
    same(['drinks', 'tea', 'beans', 'pastries', 'cafe-snacks'], array_column(Categories::all(), 'slug'));
    post('/admin/groups/1/move', ['to' => 'up']);
    same('drinks', Categories::all()[0]['slug'], 'the first stays first');

    // Rename and hide pastries, with one already in the cart.
    same(null, Cart::add(pid('Butter Croissant'), null, [], 1, ''));
    Devices::register('Counter', 'pos', 1);
    $p = Categories::all()[3];
    post("/admin/groups/{$p['id']}", ['name' => 'Bakes', 'note' => '', 'intro' => '', 'is_active' => '1']);
    truthy(str_contains(get('/menu')->body, 'Bakes') && str_contains(get('/menu')->body, 'id="pastries"'), 'renamed, and its link still works');
    post("/admin/groups/{$p['id']}", ['name' => 'Bakes']);
    foreach (['/menu', '/', '/pos', '/staff'] as $path) {
        truthy(!str_contains(get($path)->body, 'Classic Cinnamon Roll'), "hidden from $path");
    }
    truthy(str_contains(get('/admin/menu')->body, 'Classic Cinnamon Roll') && str_contains(get('/admin/menu')->body, 'Hidden group'), 'still in the editor');
    truthy(str_contains((string) Cart::add(pid('Almond Danish'), null, [], 1, ''), "isn't on the menu"), 'cannot be added');
    same(1, count(Cart::priced()['problems']), 'and blocks a cart filled earlier');
    same(404, post('/staff/products/' . pid('Almond Danish') . '/sold-out', ['sold_out' => '1', '_ajax' => '1'])->status);
    Clock::fix(null);
});

check('EXTRAS: a manager adds, reprices, reorders and hides them; past orders do not change', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    $order = makeOrder([['Matcha Latte', 'iced', ['Oat milk'], 1, '']], 'Ana', '2026-12-01 11:00');
    $was = Orders::items((int) $order['id']);
    teamSignIn('manager@tto.test', 'role-password-123');
    $oat = Extras::all()[0];
    same(303, post("/admin/extras/{$oat['id']}", ['name' => 'Oat drink', 'price' => '45', 'is_active' => '1'])->status);
    post('/admin/menu/' . pid('Matcha Latte'), ['name' => 'Matcha', 'description' => '', 'price' => '200', 'category_id' => '1', 'allows_iced' => '1', 'is_active' => '1', 'extras' => ['1', '2']]);
    same($was, Orders::items((int) $order['id']), 'the order keeps its names and prices');
    same(422, post('/admin/extras', ['name' => 'Oat drink', 'price' => '10'])->status, 'same name refused');
    foreach (['', '0', '-5', '1.5', 'free'] as $bad) {
        same(422, post('/admin/extras', ['name' => 'Syrup', 'price' => $bad])->status, "price '$bad'");
    }
    post('/admin/extras', ['name' => 'Syrup', 'price' => '20', 'is_active' => '1']);
    post('/admin/extras/3/move', ['to' => 'up']);
    same(['Oat drink', 'Syrup', 'Extra shot'], array_column(Extras::all(), 'name'));

    Cart::clear();
    Cart::add(pid('Matcha'), 'iced', [1], 1, '');
    same(245, Cart::priced()['total']);
    post('/admin/extras/1', ['name' => 'Oat drink', 'price' => '45']);
    truthy(!str_contains(get('/menu')->body, 'oat drink'), 'hidden extra is not advertised');
    truthy(str_contains((string) Cart::add(pid('Matcha'), 'iced', [1], 1, ''), "isn't available"), 'nor accepted');
    same(1, count(Cart::priced()['problems']), 'and blocks a cart filled earlier');
    Clock::fix(null);
});

check('SOLD OUT TODAY ends at midnight in Manila, and an old editor form cannot bring it back', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    $id = pid('Butter Croissant');
    manilaTime('2026-12-01 23:59');
    post("/admin/menu/$id/sold-out", ['sold_out' => '1']);
    same(1, (int) Menu::product($id)['is_sold_out']);
    same('Butter Croissant is sold out today.', Cart::add($id, null, [], 1, ''));
    $cursor = \Tto\Staff\Board::cursor();
    manilaTime('2026-12-02 00:00');
    same(0, (int) Menu::product($id)['is_sold_out'], 'a new day');
    truthy(!str_contains(get('/menu')->body, 'Sold out today'), 'on the menu again');
    truthy($cursor !== \Tto\Staff\Board::cursor(), 'the staff screen notices');
    $form = ['name' => 'Butter Croissant', 'description' => '', 'price' => '95', 'category_id' => '4', 'is_active' => '1', 'is_sold_out' => '1'];
    post("/admin/menu/$id", $form);
    same(0, (int) Menu::product($id)['is_sold_out'], 'yesterday\'s form');
    same(null, Cart::add($id, null, [], 1, ''));
    post("/admin/menu/$id/sold-out", ['sold_out' => '1']);
    same(1, (int) Menu::product($id)['is_sold_out'], 'and it can be marked again');
    Clock::fix(null);
});

check('ITEMS: moved within their group; a new group puts them last; renaming keeps the home page and warns about the photo', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    $names = static fn (int $g): array => array_column(Menu::grouped(false)[$g]['items'], 'name');
    post('/admin/menu/' . pid('Brown Sugar Latte') . '/move', ['to' => 'up']);
    same(['Brown Sugar Latte', 'Classic Spanish Latte', 'Caramel Macchiato'], array_slice($names(0), 0, 3));
    same(['House Blend', 'Sunrise Arabica', 'Midnight Espresso'], $names(1), 'other groups untouched');
    post('/admin/menu/' . pid('House Blend') . '/move', ['to' => 'up']);
    same('House Blend', $names(1)[0], 'does not leave its group');

    $roll = productByName('Classic Cinnamon Roll');
    $form = ['name' => 'Tito Roll', 'description' => 'Soft roll', 'price' => '120', 'category_id' => $roll['category_id'], 'is_active' => '1'];
    post("/admin/menu/{$roll['id']}", $form);
    truthy(str_contains(get('/admin/menu')->body, 'still has the old name printed in it'), 'photo reminder');
    truthy(str_contains(get('/')->body, 'Tito Roll'), 'still on the home page');
    post("/admin/menu/{$roll['id']}", ['category_id' => '3'] + $form);
    same('Tito Roll', $names(2)[4], 'last in its new group');
    Clock::fix(null);
});

check('MENU RECORDS: each change writes one record, and saving without a change writes none', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    Db::pdo()->exec('DELETE FROM audit_logs');
    $id = pid('Butter Croissant');
    $item = ['description' => 'Freshly baked; buttery, golden and flaky', 'price' => '95', 'category_id' => '4'];
    $group = ['name' => 'Tea', 'note' => '10 tea bags', 'intro' => ''];
    foreach ([
        ["/admin/menu/$id", $item + ['name' => 'Butter Croissant', 'is_active' => '1'], null],
        ["/admin/menu/$id", $item + ['name' => 'Croissant', 'is_active' => '1'], 'product.renamed'],
        ["/admin/menu/$id", $item + ['name' => 'Croissant'], 'product.hidden'],
        ["/admin/menu/$id", $item + ['name' => 'Croissant', 'is_active' => '1'], 'product.shown'],
        ["/admin/menu/$id/sold-out", ['sold_out' => '1'], 'product.sold_out'],
        ["/admin/menu/$id/sold-out", ['sold_out' => '1'], null],
        ["/admin/menu/$id/sold-out", ['sold_out' => '0'], 'product.available'],
        ['/admin/groups/3', $group + ['is_active' => '1'], null],
        ['/admin/groups/3', ['note' => 'Ten bags', 'is_active' => '1'] + $group, 'category.text_changed'],
        ['/admin/groups/3', ['note' => 'Ten bags'] + $group, 'category.hidden'],
        ['/admin/groups', ['name' => 'New', 'is_active' => '1'], 'category.created'],
        ['/admin/extras/1', ['name' => 'Oat milk', 'price' => '35', 'is_active' => '1'], 'extra.price_changed'],
        ['/admin/extras', ['name' => 'Syrup', 'price' => '20', 'is_active' => '1'], 'extra.created'],
    ] as [$path, $data, $action]) {
        $n = (int) Db::pdo()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
        same(303, post($path, $data)->status, $path);
        same($action === null ? [] : [$action], array_column(Db::pdo()->query("SELECT action FROM audit_logs ORDER BY id LIMIT 100 OFFSET $n")->fetchAll(), 'action'), $path);
    }
    same(['name' => 'Oat milk', 'from' => 30, 'to' => 35], json_decode(auditRows('extra.price_changed')[0]['details'], true));
    Clock::fix(null);
});

check('MENU SCREENS: every form has a CSRF field, no inline styles, and markup in a name is escaped', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    post('/admin/groups', ['name' => '<b>x</b>', 'is_active' => '1']);
    post('/admin/extras', ['name' => '<b>x</b>', 'price' => '5', 'is_active' => '1']);
    foreach (['/admin/groups', '/admin/groups?edit=5', '/admin/extras', '/admin/menu', '/admin/menu?edit=1'] as $path) {
        [$p, $q] = explode('?edit=', $path) + [1 => null];
        $b = \Tto\App::handle(new \Tto\Http\Request('GET', $p, [], $q === null ? [] : ['edit' => $q]))->body;
        same(substr_count($b, '<form'), substr_count($b, 'name="_csrf"'), $path);
        truthy(!preg_match('/\sstyle\s*=/i', $b) && !str_contains($b, '<b>x</b>'), $path);
    }
    Clock::fix(null);
});

check('UNDO keeps today\'s sold-out marks and keeps items of a hidden group hidden', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Clock::fix(null); // the undo and the upgrade use the database's own date, so the site must use today's too
    $pdo = Db::pdo();
    [$today, $old] = [pid('House Blend'), pid('Sunrise Arabica')];
    $pdo->exec("INSERT INTO product_availability VALUES ($today, 1, CURDATE()), ($old, 1, CURDATE() - INTERVAL 1 DAY)");
    $pdo->exec("UPDATE products SET is_sold_out = 1 WHERE id = $old");
    $pdo->exec("UPDATE categories SET is_active = 0 WHERE slug = 'tea'");
    foreach (['0015_add_cafe_details', '0014_create_product_availability', '0013_extend_categories'] as $f) {
        foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$f.sql")) as $sql) {
            $pdo->exec($sql);
        }
    }
    same(['House Blend'], $pdo->query('SELECT name FROM products WHERE is_sold_out = 1')->fetchAll(PDO::FETCH_COLUMN));
    same(4, (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 0')->fetchColumn(), 'the four teas');
    (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate();
    same(1, (int) Menu::product($today)['is_sold_out'], 'still sold out after upgrading again');
});
