<?php
declare(strict_types=1);

// DineFlow Phase 3, Part B: item pages, café details, social links, terms and order policy.
// Named to load after the files whose helpers it uses: manilaTime(), catalogManager() (TeamCatalogTest),
// teamFixture(), auditRows(), teamSignIn(), get(), post(), newVisitor(), pid(), page(), openHour(), meta().

use Tto\Clock;
use Tto\Db;
use Tto\Menu\Menu;
use Tto\Order\Cart;
use Tto\Settings;

check('ITEM PAGES: all 25 open with their own title, photo, price and choices', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    $titles = [];
    $menu = page('/menu')->body;
    foreach (Menu::grouped(true) as $g) {
        foreach ($g['items'] as $p) {
            $path = Menu::path($p);
            $r = page($path);
            same(200, $r->status, $path);
            $text = html_entity_decode($r->body, ENT_QUOTES);
            foreach ([$p['name'], $p['description'], peso((int) $p['price']), $p['photo_path'], 'Add to order'] as $want) {
                truthy(str_contains($text, (string) $want), "$path shows $want");
            }
            same(1, substr_count($r->body, '<h1'), "$path has one main heading");
            same(count($p['extra_ids']), substr_count($r->body, 'name="extras[]"'), "$path extras");
            truthy(!preg_match('/\sstyle\s*=|allergen/i', $r->body), "$path: no inline styles and no allergen claim");
            $d = mb_strlen((string) meta($r->body, 'name', 'description'));
            truthy($d >= 50 && $d <= 160, "$path description length $d");
            truthy(str_contains($menu, 'href="' . $path . '"'), "the menu links to $path");
            preg_match('/<title>([^<]+)/', $r->body, $m);
            $titles[] = $m[1];
            foreach ([$p['photo_path'], str_replace('/menu/', '/menu/thumb/', $p['photo_path'])] as $f) {
                truthy(@getimagesize(TTO_PUBLIC . '/' . $f) !== false, "$f is a picture");
            }
        }
    }
    same(25, count(array_unique($titles)));
    truthy(str_contains($menu, 'One size. Hot or iced at the same price. Extras for some items: oat milk +₱30, extra shot +₱40.'), 'drinks text');
    same(1, substr_count($menu, 'Extras for'), 'only where extras are offered');
    Clock::fix(null);
});

check('ITEM PAGES: hidden, unknown, renamed, sold out and closed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    $id = pid('Café Americano');
    same("/menu/$id-cafe-americano", Menu::path(Menu::product($id)));
    foreach (['/menu/999', '/menu/abc', '/menu/0', '/menu/99999999999', "/menu/{$id}x"] as $path) {
        same(404, page($path)->status, $path);
    }
    foreach (["/menu/$id", "/menu/$id-old-name"] as $path) {
        same([302, "/menu/$id-cafe-americano"], [page($path)->status, page($path)->headers['Location'] ?? ''], $path);
    }
    Db::pdo()->exec("UPDATE products SET name = '珈琲' WHERE id = $id");
    same(["/menu/$id", 200], [Menu::path(Menu::product($id)), page("/menu/$id")->status], 'a name with no usable letters');

    Menu::setSoldOut($id, true);
    $b = page("/menu/$id")->body;
    truthy(str_contains($b, 'is sold out today') && !str_contains($b, 'data-configure'), 'sold out: no Add');
    $r = post('/cart/add', ['product_id' => (string) $id, 'temperature' => 'hot']);
    truthy($r->status === 422 && str_contains($r->body, 'role="alert"') && str_contains($r->body, 'is sold out today'), 'refused, on its page');
    Menu::setSoldOut($id, false);
    manilaTime('2026-12-01 22:00');
    $b = page("/menu/$id")->body;
    truthy(str_contains($b, 'Online ordering is closed') && !str_contains($b, 'data-configure'), 'closed: no Add');
    openHour();
    Db::pdo()->exec("UPDATE categories SET is_active = 0 WHERE slug = 'drinks'");
    same(404, page("/menu/$id")->status, 'hidden with its group');
    truthy(!str_contains(page('/sitemap.xml')->body, "/menu/$id<"), 'and not in the sitemap');
    same(200, page('/order')->status);
    $r = post('/cart/add', ['product_id' => (string) $id, 'temperature' => 'hot']);
    truthy($r->status === 422 && str_contains(html_entity_decode($r->body, ENT_QUOTES), "That item isn't on the menu."), 'and the reason is shown');
    same([], Cart::lines());
    Clock::fix(null);
});

check('CAFÉ DETAILS: only the owner changes them, and the website follows', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    catalogManager();
    same([403, 403], [get('/admin/cafe')->status, post('/admin/cafe', ['cafe_phone' => 'x'])->status], 'a manager');
    teamSignIn('owner@tto.test', 'role-password-123');
    $form = ['cafe_address' => 'Sample St., Brgy. Sample, Santa Rosa, Laguna', 'cafe_phone' => '(sample) 0000 000 0000', 'cafe_details_are_samples' => '1', 'cafe_facebook' => '', 'cafe_instagram' => '', 'cafe_tiktok' => ''];
    same(303, post('/admin/cafe', $form)->status);
    same([], auditRows('cafe.details_changed'), 'nothing changed, nothing recorded');
    foreach (['/', '/visit'] as $path) {
        truthy(!preg_match('/Facebook|Instagram|TikTok/', get($path)->body), "no empty social links on $path");
    }
    foreach (['javascript:alert(1)', 'http://facebook.com/tto', 'https://facebook.com.evil.test/tto', 'https://evilfacebook.com/x', 'https://facebook.com@evil.test/', 'https://evil.test/#.facebook.com', 'facebook.com/tto'] as $bad) {
        same(422, post('/admin/cafe', ['cafe_facebook' => $bad] + $form)->status, $bad);
        same('', Settings::get('cafe_facebook'));
    }
    same(422, post('/admin/cafe', ['cafe_address' => ''] + $form)->status);
    same(303, post('/admin/cafe', ['cafe_address' => '1 <b>Test</b> St., Santa Rosa, Laguna', 'cafe_phone' => '0917 000 0000', 'cafe_instagram' => 'https://www.instagram.com/example'] + $form)->status);
    $rows = auditRows('cafe.details_changed');
    same([1, ['fields' => ['cafe_address', 'cafe_phone', 'cafe_instagram']]], [count($rows), json_decode($rows[0]['details'], true)]);
    truthy(!str_contains($rows[0]['details'], '0917'), 'the number itself is not in the record');
    $v = get('/visit')->body;
    truthy(str_contains($v, '1 &lt;b&gt;Test&lt;/b&gt; St.') && str_contains($v, '0917 000 0000') && str_contains($v, 'href="https://www.instagram.com/example"'), 'shown, and escaped');
    post('/admin/cafe', array_diff_key($form, ['cafe_details_are_samples' => 1]));
    $v = get('/visit')->body;
    truthy(!str_contains($v, 'Sample address') && !str_contains($v, 'details shown are samples'), 'sample label off');
    Clock::fix(null);
});

check('TERMS AND ORDER POLICY are drafts that follow the settings and say what is not decided', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    Settings::set('min_lead_minutes', '25', null);
    foreach (['/terms', '/order-policy'] as $path) {
        $r = page($path);
        same(200, $r->status);
        truthy(str_contains($r->body, '<b>Draft.</b>') && stripos($r->body, 'not decided yet') !== false, "$path is a draft");
        truthy(!str_contains(page('/sitemap.xml')->body, $path), "$path is not in the sitemap");
        truthy(str_contains(page('/')->body, "href=\"$path\""), "$path is in the footer");
    }
    $b = page('/order-policy')->body;
    truthy(str_contains($b, '25 minutes after you order') && str_contains($b, 'at 8:30 PM'), 'from the settings');
    Clock::fix(null);
});
