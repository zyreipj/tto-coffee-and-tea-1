<?php
declare(strict_types=1);

use Tto\App;
use Tto\Auth\Csrf;
use Tto\Auth\Users;
use Tto\Db;
use Tto\Http\Request;
use Tto\Menu\Menu;

/** Owner-or-staff POST with an optional uploaded file (tests can't use real uploads). */
function postWithFile(string $path, array $post, ?array $file = null): \Tto\Http\Response
{
    $post[Csrf::FIELD] = Csrf::token();
    \Tto\Auth\Auth::reset();
    return App::handle(new Request('POST', $path, $post, [], '203.0.113.9', $file ? ['photo' => $file] : []));
}

function fakeUpload(string $contents, string $name): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'ttoup');
    file_put_contents($tmp, $contents);
    return ['name' => $name, 'type' => 'image/jpeg', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => strlen($contents)];
}

function productByName(string $name): array
{
    $s = Db::pdo()->prepare('SELECT * FROM products WHERE name = ?');
    $s->execute([$name]);
    return $s->fetch() ?: [];
}

function menuOwner(): void
{
    Users::create('Mika Santos', 'owner@tto.test', 'owner-password-123', 'owner');
    signIn('owner@tto.test', 'owner-password-123');
}

check('SEED CHECK: all 25 items have the exact approved names, descriptions, prices, groups and options', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $approved = json_decode((string) file_get_contents(dirname(__DIR__) . '/design/menu.json'), true);
    $rows = Db::pdo()->query('SELECT p.*, c.slug AS cat FROM products p JOIN categories c ON c.id = p.category_id ORDER BY c.sort_order, p.sort_order')->fetchAll();
    same(25, count($rows), 'item count');
    $i = 0;
    $lines = [];
    foreach ($approved['categories'] as $c) {
        foreach ($c['items'] as $it) {
            $r = $rows[$i++];
            same($it['name'], $r['name']);
            same($it['desc'], $r['description'], $it['name']);
            same((int) $it['price'], (int) $r['price'], $it['name'] . ' price');
            same($c['slug'], $r['cat'], $it['name'] . ' group');
            $t = $it['temps'] ?? [];
            same([(int) in_array('Hot', $t, true), (int) in_array('Iced', $t, true), (int) in_array('Blended', $t, true)], [(int) $r['allows_hot'], (int) $r['allows_iced'], (int) $r['allows_blended']], $it['name'] . ' hot/iced/blended');
            $hasExtras = (int) Db::pdo()->query('SELECT COUNT(*) FROM product_extras WHERE product_id = ' . (int) $r['id'])->fetchColumn();
            same(!empty($it['extras']) ? 2 : 0, $hasExtras, $it['name'] . ' extras');
            truthy(is_file(TTO_PUBLIC . '/' . $r['photo_path']), $it['name'] . ' photo file exists');
            $lines[] = sprintf('%s %s', $r['name'], peso((int) $r['price']));
        }
    }
    same([['Oat milk', 30], ['Extra shot', 40]], array_map(fn ($x) => [$x['name'], (int) $x['price']], Menu::extras()));
    echo '          ' . implode('; ', $lines) . "\n";
});

check('cold brew is iced only and the frappe is blended only', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $cb = productByName('Vanilla Cold Brew');
    same([0, 1, 0], [(int) $cb['allows_hot'], (int) $cb['allows_iced'], (int) $cb['allows_blended']]);
    same(['Iced only'], Menu::chips($cb));
    $fr = productByName('Chocolate Cream Frappe');
    same([0, 0, 1], [(int) $fr['allows_hot'], (int) $fr['allows_iced'], (int) $fr['allows_blended']]);
    same(['Blended'], Menu::chips($fr));
    same(['Hot', 'Iced'], Menu::chips(productByName('Classic Spanish Latte')));
    same([], Menu::chips(productByName('House Blend')));
});

check('the public menu reads from the database: a change in the database shows on the page', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newVisitor();
    $page = get('/menu');
    same(200, $page->status);
    same(25, substr_count($page->body, '<li class="item'), '25 items listed');
    truthy(str_contains($page->body, 'Classic Spanish Latte') && str_contains($page->body, '₱145'), 'seed item');
    truthy(str_contains($page->body, 'oat milk +₱30, extra shot +₱40'), 'extras from the database');
    Db::pdo()->exec("UPDATE products SET name = 'Test Renamed Latte', price = 999 WHERE name = 'Classic Spanish Latte'");
    $page = get('/menu');
    truthy(str_contains($page->body, 'Test Renamed Latte') && str_contains($page->body, '₱999'), 'shows the database change');
    truthy(!str_contains($page->body, 'Classic Spanish Latte'), 'old name gone, so it was never hardcoded');
    Db::pdo()->exec("UPDATE products SET is_active = 0 WHERE name = 'House Blend'");
    Db::pdo()->exec("UPDATE products SET is_sold_out = 1 WHERE name = 'Blueberry Cheesecake'");
    $page = get('/menu');
    truthy(!str_contains($page->body, 'House Blend'), 'hidden item not shown');
    truthy(str_contains($page->body, 'Sold out today'), 'sold out shown');
    $templates = (string) file_get_contents(TTO_APP . '/views/pages/menu.php');
    foreach (['Spanish Latte', 'Croissant', '145', 'House Blend'] as $menuText) {
        truthy(!str_contains($templates, $menuText), "menu text '$menuText' found in the template");
    }
});

check('ONLY THE OWNER can add, edit, hide or change prices: staff and visitors are refused', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Jun', 'jun@tto.test', 'jun-password-123', 'staff');
    $latte = productByName('Classic Spanish Latte');
    $edit = ['name' => 'Classic Spanish Latte', 'description' => 'x', 'price' => '1', 'category_id' => $latte['category_id'], 'is_active' => '1'];
    signIn('jun@tto.test', 'jun-password-123');
    $r1 = postWithFile('/admin/menu/' . $latte['id'], $edit);
    $r2 = postWithFile('/admin/menu', ['name' => 'Free coffee', 'price' => '1', 'category_id' => $latte['category_id']]);
    $r3 = postWithFile('/admin/menu/' . $latte['id'] . '/sold-out', ['sold_out' => '1']);
    $r4 = get('/admin/menu');
    same([403, 403, 403, 403], [$r1->status, $r2->status, $r3->status, $r4->status], 'staff');
    newVisitor();
    get('/team/login');
    $r5 = postWithFile('/admin/menu/' . $latte['id'], $edit);
    same(303, $r5->status, 'visitor is sent to sign in');
    same(145, (int) productByName('Classic Spanish Latte')['price'], 'price unchanged');
    same([], productByName('Free coffee'), 'nothing added');
    same(0, (int) productByName('Classic Spanish Latte')['is_sold_out'], 'not marked sold out');
    echo "          staff POST /admin/menu/{$latte['id']} -> {$r1->status}; POST /admin/menu -> {$r2->status}; POST sold-out -> {$r3->status}; GET /admin/menu -> {$r4->status}; visitor POST -> {$r5->status}\n";
});

check('the owner edits an item (price, hot/iced, extras, hide) and adds a new one', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    menuOwner();
    $mac = productByName('Caramel Macchiato');
    $res = postWithFile('/admin/menu/' . $mac['id'], ['name' => 'Caramel Macchiato', 'description' => 'Espresso, vanilla milk, caramel drizzle', 'price' => '170', 'category_id' => $mac['category_id'], 'allows_iced' => '1', 'is_active' => '1', 'extras' => []]);
    same(303, $res->status);
    $mac = Menu::product((int) $mac['id']);
    same([170, 0, 1, []], [(int) $mac['price'], (int) $mac['allows_hot'], (int) $mac['allows_iced'], $mac['extra_ids']]);
    same('assets/img/menu/caramel-macchiato-cafe-delight.jpg', $mac['photo_path'], 'photo kept when none uploaded');
    $res = postWithFile('/admin/menu/' . $mac['id'], ['name' => 'Caramel Macchiato', 'price' => '170', 'category_id' => $mac['category_id']]);
    same(0, (int) Menu::product((int) $mac['id'])['is_active'], 'unticked "Show on the menu" hides it');
    $res = postWithFile('/admin/menu', ['name' => 'Ube Latte', 'description' => 'Espresso, milk, ube', 'price' => '165', 'category_id' => $mac['category_id'], 'allows_hot' => '1', 'allows_iced' => '1', 'is_active' => '1', 'extras' => ['1', '2', '99']]);
    same(303, $res->status);
    $ube = Menu::product((int) productByName('Ube Latte')['id']);
    same([1, 2], $ube['extra_ids'], 'unknown extra id ignored');
    $res = postWithFile('/admin/menu', ['name' => 'Ube Latte', 'price' => 'free', 'category_id' => '999']);
    same(422, $res->status);
    foreach (['Another item already has this name', 'Enter the price in whole pesos', 'Choose a group'] as $m) {
        truthy(str_contains($res->body, $m), "error: $m");
    }
});

check('ONLY IMAGE FILES can be uploaded, and they are resized', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    menuOwner();
    $mac = productByName('Caramel Macchiato');
    $form = ['name' => 'Caramel Macchiato', 'description' => 'Espresso, vanilla milk, caramel drizzle', 'price' => '165', 'category_id' => $mac['category_id'], 'allows_hot' => '1', 'allows_iced' => '1', 'is_active' => '1'];

    // A PHP file renamed to .jpg is refused by its content.
    $res = postWithFile('/admin/menu/' . $mac['id'], $form, fakeUpload("<?php echo 'hi'; ?>", 'photo.jpg'));
    same(422, $res->status, 'renamed script refused');
    truthy(str_contains($res->body, 'Only photos can be uploaded'), 'clear message');
    // A text file and a fake "image" are refused too.
    same(422, postWithFile('/admin/menu/' . $mac['id'], $form, fakeUpload('just text', 'menu.png'))->status);
    same(422, postWithFile('/admin/menu/' . $mac['id'], $form, fakeUpload("\xFF\xD8\xFF\xE0garbage", 'broken.jpg'))->status, 'broken JPEG refused');
    same('assets/img/menu/caramel-macchiato-cafe-delight.jpg', Menu::product((int) $mac['id'])['photo_path'], 'photo unchanged after refusals');

    // A large real PNG is accepted, converted to JPEG and resized to fit 900 px.
    $img = imagecreatetruecolor(2400, 1600);
    imagefill($img, 0, 0, imagecolorallocate($img, 120, 60, 20));
    ob_start();
    imagepng($img);
    $png = (string) ob_get_clean();
    $res = postWithFile('/admin/menu/' . $mac['id'], $form, fakeUpload($png, 'big.png'));
    same(303, $res->status, 'real photo accepted');
    $path = Menu::product((int) $mac['id'])['photo_path'];
    truthy((bool) preg_match('#^uploads/menu/[0-9a-f]{24}\.jpg$#', $path), 'random name, .jpg');
    $size = getimagesize(TTO_PUBLIC . '/' . $path);
    same([900, 600, 'image/jpeg'], [$size[0], $size[1], $size['mime']], 'resized to 900×600 JPEG');
    echo "          refused: PHP renamed .jpg, text renamed .png, broken JPEG; accepted: 2400×1600 PNG -> {$size[0]}×{$size[1]} JPEG at $path\n";
    // Replacing it deletes the previous upload (never the bundled photos).
    $res = postWithFile('/admin/menu/' . $mac['id'], $form, fakeUpload($png, 'again.png'));
    truthy(!is_file(TTO_PUBLIC . '/' . $path), 'old upload removed');
    \Tto\Menu\Photo::deleteUploaded(Menu::product((int) $mac['id'])['photo_path']);
    \Tto\Menu\Photo::deleteUploaded('assets/img/menu/caramel-macchiato-cafe-delight.jpg');
    truthy(is_file(TTO_PUBLIC . '/assets/img/menu/caramel-macchiato-cafe-delight.jpg'), 'bundled photo never deleted');
});

check('owner marks an item sold out and back from the list', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    menuOwner();
    $id = (int) productByName('Blueberry Cheesecake')['id'];
    same(303, postWithFile("/admin/menu/$id/sold-out", ['sold_out' => '1'])->status);
    same(1, (int) Menu::product($id)['is_sold_out']);
    postWithFile("/admin/menu/$id/sold-out", ['sold_out' => '0']);
    same(0, (int) Menu::product($id)['is_sold_out']);
    $editor = get('/admin/menu')->body;
    same(25, substr_count($editor, '/sold-out"'), 'a switch per item');
    truthy(!preg_match('/\sstyle\s*=/i', $editor), 'no inline styles');
    same(substr_count($editor, '<form'), substr_count($editor, 'name="_csrf"'), 'every form has CSRF');
});
