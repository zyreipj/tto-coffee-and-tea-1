<?php
declare(strict_types=1);

// DineFlow Phase 1: the customer, POS, kitchen and owner areas, and the app shell.
// Runs after StaffBoardTest and SummaryTest (name order); uses makeOrder(), staffSession(), teamSignIn(), pid().

use Tto\App;
use Tto\Auth\Users;
use Tto\Devices\Devices;
use Tto\Clock;
use Tto\Http\Request;
use Tto\Menu\Menu;

check('AREAS: each one opens only for the right people, and sign-in returns to it', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newVisitor();
    same(200, get('/account')->status, 'the customer area is public');
    foreach (['/pos', '/kds', '/admin'] as $p) {
        $r = get($p);
        same(303, $r->status, "$p for a visitor");
        same('/team/login?next=' . rawurlencode($p), $r->headers['Location'], "$p remembers where to return");
    }
    Users::create('Mika', 'surf-owner@tto.test', 'owner-password-123', 'owner');
    Users::create('Jun', 'surf-staff@tto.test', 'staff-password-123', 'staff');
    Devices::register('Counter', 'pos', 1);
    Devices::register('Bar', 'kds', 1);
    foreach (['surf-staff@tto.test' => ['staff-password-123', 403], 'surf-owner@tto.test' => ['owner-password-123', 200]] as $email => [$pw, $admin]) {
        teamSignIn($email, $pw);
        same(200, get('/pos')->status, "$email POS");
        same(200, get('/kds')->status, "$email kitchen");
        same($admin, get('/admin')->status, "$email overview");
    }
    newVisitor();
    get('/team/login');
    same('/pos', post('/team/login', ['email' => 'surf-staff@tto.test', 'password' => 'staff-password-123', 'next' => '/pos'])->headers['Location'], 'back to the POS after signing in');
    foreach (['/posh', '//evil.example', '/pos/../x', 'https://evil.example/pos'] as $bad) {
        newVisitor();
        get('/team/login');
        same('/staff', post('/team/login', ['email' => 'surf-staff@tto.test', 'password' => 'staff-password-123', 'next' => $bad])->headers['Location'], "return address $bad is ignored");
    }
});

check('AREAS: one main heading each, noindex, CSRF on every form, no inline styles or handlers', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    Users::create('Mika', 'surf-owner@tto.test', 'owner-password-123', 'owner');
    teamSignIn('surf-owner@tto.test', 'owner-password-123');
    Devices::register('Counter', 'pos', 1);
    Devices::register('Bar', 'kds', 1);
    foreach (['/account', '/admin/devices', '/pos', '/kds', '/kds?show=done', '/admin', '/admin/reports', '/admin/reports/items', '/admin/reports/preparation', '/admin/reports/loyalty', '/admin/summary', '/admin/activity', '/admin/hours', '/offline'] as $p) {
        $b = get($p)->body;
        same(1, substr_count($b, '<h1'), "$p h1");
        same(substr_count($b, '<form') - substr_count($b, 'method="get"'), substr_count($b, 'name="_csrf"'), "$p CSRF"); // a search form changes nothing
        truthy(str_contains($b, 'content="noindex, nofollow"'), "$p noindex");
        truthy(!preg_match('/\s(style|on[a-z]+)="/', $b), "$p has nothing the CSP would block");
    }
});

check('POS shows the real menu: 25 items, a hidden item left out, a sold-out item labelled', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    Devices::register('Counter', 'pos', 1);
    same(25, substr_count(get('/pos')->body, '<li class="pos-item'));
    Menu::setSoldOut(pid('Butter Croissant'), true);
    \Tto\Db::pdo()->prepare('UPDATE products SET is_active = 0 WHERE id = ?')->execute([pid('Café Mocha')]);
    $b = get('/pos')->body;
    same(24, substr_count($b, '<li class="pos-item'));
    same(1, substr_count($b, 'Sold out'));
    truthy(!str_contains($b, 'Café Mocha'), 'hidden item is not shown');
    Clock::fix(null);
});

check('KITCHEN shows items, choices and notes, but never the customer name or phone', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    staffSession();
    Devices::register('Bar', 'kds', 1);
    truthy(substr_count(get('/kds')->body, 'No orders here.') === 3, 'empty state in each column');
    $o = makeOrder([['Matcha Latte', 'iced', ['Oat milk'], 2, 'less ice']], 'Zenaida Quizon', '2026-12-01 10:30', 'Please pack separately');
    $b = get('/kds')->body;
    foreach ([$o['order_number'], '2 × Matcha Latte', 'Iced, oat milk', 'less ice', 'Please pack separately', '10:30 AM'] as $want) {
        truthy(str_contains($b, $want), "kitchen shows $want");
    }
    foreach (['Zenaida', 'Quizon', '0917'] as $never) {
        truthy(!str_contains(withoutCodes($b), $never), "kitchen must not show $never");
    }
    Clock::fix(null);
});

check('APP SHELL: manifests, icons and service worker are valid; only the offline page and its files are stored', function () {
    foreach (['tto' => '/', 'pos' => '/pos', 'kds' => '/kds'] as $app => $start) {
        $r = App::handle(new Request('GET', "/$app.webmanifest"));
        same(200, $r->status);
        same('application/manifest+json; charset=utf-8', $r->headers['Content-Type']);
        $m = json_decode($r->body, true, 8, JSON_THROW_ON_ERROR);
        same([$start, $start], [$m['start_url'], $m['scope']], $app);
        foreach ($m['icons'] as $i) {
            $size = getimagesize(TTO_PUBLIC . parse_url($i['src'], PHP_URL_PATH));
            same($i['sizes'], $size[0] . 'x' . $size[1], $i['src']);
        }
    }
    $sw = App::handle(new Request('GET', '/sw.js'));
    same(['text/javascript; charset=utf-8', 'no-cache'], [$sw->headers['Content-Type'], $sw->headers['Cache-Control']]);
    truthy((bool) preg_match('/const SHELL = (\[.*?\]);/', $sw->body, $mm), 'file list');
    foreach (json_decode($mm[1], true) as $i => $f) {
        truthy($i === 0 ? $f === '/offline' : (str_starts_with($f, '/assets/') && is_file(TTO_PUBLIC . parse_url($f, PHP_URL_PATH))), "stored file $f");
    }
    truthy(!str_contains($sw->body, 'cache.put') && !str_contains($sw->body, '.put('), 'pages are never stored while browsing');
});

check('APP SHELL: the offline page is the same for everyone, and an unknown manifest is not found', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newVisitor();
    $visitor = get('/offline')->body;
    staffSession();
    \Tto\Order\Cart::add(pid('Butter Croissant'), null, [], 2, '');
    same($visitor, get('/offline')->body, 'nothing about the person or their order');
    same(404, get('/other.webmanifest')->status);
    Clock::fix(null);
});

check('BAD CONNECTION: no page script waits forever for an answer, or sends a form again by itself', function () {
    // tests/browser (stuck, cut, lost) tries it in a real browser; this keeps a new script from bringing it back.
    foreach (glob(TTO_PUBLIC . '/assets/js/*.js') ?: [] as $file) {
        $name = basename($file);
        $js = (string) file_get_contents($file);
        if (!in_array($name, ['net.js', 'kds.js'], true)) {
            truthy(preg_match('/(?<![.\w])fetch\(/', $js) === 0, "$name asks the server through TtoNet.ask()");
        }
        truthy(preg_match('/catch\(function \(\w*\) \{\s*(?:\w+\.)?submit\(\)/', $js) === 0 && !str_contains($js, 'catch(function () { form.submit(); })'), "$name never sends a form again after a lost answer");
    }
    foreach (['net.js', 'kds.js'] as $name) {
        truthy(str_contains((string) file_get_contents(TTO_PUBLIC . "/assets/js/$name"), 'GIVE_UP_MS = 10000'), "$name gives up after 10 seconds");
    }
    if (!useTestDatabase()) {
        return 'skip';
    }
    newVisitor();
    staffSession();
    foreach (['/' => 'site.js', '/staff' => 'staff.js'] as $path => $script) {
        $page = get($path)->body;
        truthy(($net = strpos($page, '/js/net.js')) !== false && $net < strpos($page, "/js/$script"), "$path loads net.js before $script");
    }
});

check('SMALL SCREENS: the rules that Phase 10 found missing in a real browser stay in the stylesheet', function () {
    // tests/browser measures the result; this only keeps the rules from getting lost in between.
    $css = preg_replace('/\s+/', ' ', (string) file_get_contents(TTO_PUBLIC . '/assets/css/site.css'));
    truthy(str_contains($css, '.table-wrap{position:relative;overflow-x:auto;'), 'hidden labels stay inside a table that scrolls, so the Team page is no wider than a phone');
    truthy(str_contains($css, '.qty input{width:44px;height:44px;'), 'the number between minus and plus is 44 px high');
    foreach (['.logo', '.nav a', '.mini-step', '.link-muted', '.sum-head a', '.app-bar .wrap > a', '.app-bar .link-btn'] as $small) {
        truthy(preg_match('/(^|[,}\/] ?)' . preg_quote($small, '/') . '::after[,{]/', $css) === 1, "$small reacts to a finger just outside it");
    }
    truthy(str_contains($css, '.hero .wrap > *,.board > .item,.item > *{min-width:0}'), 'text at 200 % goes to the next line');
});
