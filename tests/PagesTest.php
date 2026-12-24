<?php
declare(strict_types=1);

// The public pages (Build the pages). Runs after OrderTest (name order) and uses its pid().

use Tto\App;
use Tto\Auth\Csrf;
use Tto\Auth\Session;
use Tto\Cafe\Hours;
use Tto\Clock;
use Tto\Db;
use Tto\Http\Request;

function page(string $path): \Tto\Http\Response
{
    return App::handle(new Request('GET', $path));
}

function openHour(): void
{
    Session::reset();
    \Tto\Auth\Auth::reset();
    Clock::fix(new DateTimeImmutable('2026-12-01 10:00', new DateTimeZone('Asia/Manila'))); // Tuesday
}

check('EVERY APPROVED PAGE is built and reachable from the navigation', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    $pages = ['/' => 'Your neighbourhood café', '/menu' => 'Our menu', '/about' => 'Meet T&#039;TO', '/visit' => 'Find T&#039;TO', '/order' => 'Your order'];
    $codes = [];
    foreach ($pages as $path => $heading) {
        $r = page($path);
        $codes[] = "$path {$r->status}";
        same(200, $r->status, $path);
        truthy(str_contains(html_entity_decode($r->body, ENT_QUOTES), html_entity_decode($heading, ENT_QUOTES)), "$path shows its heading");
        truthy(!preg_match('/\sstyle\s*=/i', $r->body), "$path has no inline styles (CSP)");
        same(substr_count($r->body, '<form'), substr_count($r->body, 'name="_csrf"'), "$path: every form has CSRF");
        same(1, substr_count($r->body, '<h1'), "$path has one main heading");
    }
    $missing = page('/no-such-page');
    same(404, $missing->status, 'unknown page');
    truthy(str_contains($missing->body, 'Page not found'), 'approved 404 page');

    // Every link in the header and footer leads somewhere real.
    preg_match_all('/href="(\/[a-z\/]*)"/', page('/')->body, $m);
    $links = array_values(array_unique(array_filter($m[1], static fn ($h) => !str_starts_with($h, '/assets'))));
    foreach ($links as $href) {
        same(200, page($href)->status, "link $href");
    }
    echo '          ' . implode('; ', $codes) . '; /no-such-page 404; links on the home page all 200: ' . implode(' ', $links) . "\n";
    Clock::fix(null);
});

check('CONTENT MATCHES what the client supplied: menu items, prices, café details and hours come from the data', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    $menu = json_decode((string) file_get_contents(dirname(__DIR__) . '/design/menu.json'), true);
    $items = [];
    foreach ($menu['categories'] as $g) {
        foreach ($g['items'] ?? [] as $it) {
            $items[$it['name']] = $it;
        }
    }
    $home = page('/')->body;
    foreach (['Classic Spanish Latte', 'Caramel Macchiato', 'Strawberry Matcha', 'Classic Cinnamon Roll', 'Matcha Latte', 'House Blend', 'Sunrise Arabica', 'Midnight Espresso', 'Breakfast Tea'] as $name) {
        $it = $items[$name] ?? null;
        truthy($it !== null, "$name is in the client's menu");
        truthy(str_contains($home, e($name)) && str_contains($home, e($it['desc'])) && str_contains($home, '₱' . number_format((int) $it['price'])), "home shows $name with the supplied description and price");
    }
    foreach (["Coffee, tea and pastries in Santa Rosa since 2021", 'Order ahead in three steps', "Take T'TO home", 'Come say hello', 'Sample St., Brgy. Sample, Santa Rosa, Laguna', 'Sample address', '7 AM to 9 PM', 'Open daily', 'Last online order 8:30 PM'] as $t) {
        truthy(str_contains(html_entity_decode($home, ENT_QUOTES), $t), "home: $t");
    }
    $about = page('/about')->body;
    foreach (['A neighbourhood café in Santa Rosa, Laguna, since 2021', 'Say hi to Tito', 'Our moustached uncle in the black hat says it best', 'What we serve', 'Matcha lattes and our Honey Citrus Tea.'] as $t) {
        truthy(str_contains(html_entity_decode($about, ENT_QUOTES), $t), "about: $t");
    }
    $visit = page('/visit')->body;
    foreach (['Sample St., Brgy. Sample', 'Santa Rosa, Laguna', '(sample) 0000 000 0000', 'Monday to Sunday', '7:00 AM to 9:00 PM', 'Last online order', '8:30 PM', 'Open in Maps', 'query=Santa+Rosa+Laguna', 'No exact pin for the sample address'] as $t) {
        truthy(str_contains($visit, $t), "visit: $t");
    }
    truthy(str_contains($visit, 'Facebook') === false && str_contains($home, 'Facebook') === false, 'no Facebook link (left out at the client\'s request)');

    // The pages follow the owner's changes: hours, prices and the café phone.
    $rows = Hours::week();
    $rows[7]['is_open'] = false;
    $rows[6]['closes_at'] = '22:00';
    Hours::save($rows, 0);
    Db::pdo()->exec("UPDATE products SET price = 150 WHERE name = 'Classic Spanish Latte'");
    \Tto\Settings::set('cafe_phone', '(sample) 0000 000 1111', null);
    $visit2 = page('/visit')->body;
    foreach (['Monday to Friday', '7:00 AM to 9:00 PM', 'Saturday', '7:00 AM to 10:00 PM', 'Sunday', 'Closed', '30 minutes before closing', '(sample) 0000 000 1111'] as $t) {
        truthy(str_contains($visit2, $t), "visit after owner changes: $t");
    }
    $home2 = page('/')->body;
    truthy(str_contains($home2, '₱150') && str_contains($home2, 'Open today'), 'home follows the new price and hours');
    truthy(str_contains($home2, 'Monday to Friday: 7:00 AM to 9:00 PM; Saturday: 7:00 AM to 10:00 PM; Sunday: Closed'), 'footer follows the new hours');
    echo "          home: 9 featured items with the client's names, descriptions and prices; about and visit text as approved; sample address and phone labelled; hours 'Monday to Sunday 7:00 AM to 9:00 PM', last online order 8:30 PM; after the owner closes Sunday and extends Saturday: 'Monday to Friday / Saturday 7:00 AM to 10:00 PM / Sunday Closed'\n";
    Clock::fix(null);
});

check('NO PLACEHOLDER TEXT on any public page', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    $found = [];
    foreach (['/', '/menu', '/about', '/visit', '/order', '/terms', '/order-policy', '/menu/' . pid('Caramel Macchiato') . '-caramel-macchiato', '/no-such-page'] as $path) {
        // Tags become spaces, so words from neighbouring elements don't run together ("Explore" + "Menu").
        $text = strtolower(html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0 ', page($path)->body)), ENT_QUOTES));
        foreach (['lorem', 'ipsum', 'todo', 'tbd', 'placeholder', 'coming soon', 'example figures', 'example orders', 'for the design', 'xxx', '{{', 'insert text', 'your text'] as $bad) {
            if (preg_match('/(?<![a-z])' . preg_quote($bad, '/') . '(?![a-z])/', $text)) {
                $found[] = "$path: $bad";
            }
        }
    }
    same([], $found, 'no placeholder words');
    echo "          checked /, /menu, /about, /visit, /order, an item's options page and the 404 page: no lorem ipsum, TODO, TBD, placeholder, coming soon or design-example text. The agreed 'Sample' labels on the café details stay.\n";
    Clock::fix(null);
});

check('the Add buttons on the home page work like the menu (options, direct add, sold out, closed)', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    openHour();
    $home = page('/')->body;
    truthy(str_contains($home, 'href="/menu/' . pid('Classic Spanish Latte') . '-classic-spanish-latte"'), 'a drink with options opens its options');
    truthy(str_contains($home, 'name="product_id" value="' . pid('House Blend') . '"><input type="hidden" name="back" value="home">'), 'coffee beans add directly');
    $post = ['product_id' => (string) pid('House Blend'), 'back' => 'home', Csrf::FIELD => Csrf::token()];
    $r = App::handle(new Request('POST', '/cart/add', $post, [], '198.51.100.77'));
    same([303, '/#added'], [$r->status, $r->headers['Location'] ?? ''], 'back to the home page after adding');
    truthy(str_contains(page('/')->body, 'Added House Blend to your order.'), 'with a confirmation');
    \Tto\Menu\Menu::setSoldOut(pid('Caramel Macchiato'), true);
    truthy(str_contains(page('/')->body, 'Sold out today'), 'sold out shows on the home page');
    Clock::fix(new DateTimeImmutable('2026-12-01 22:00', new DateTimeZone('Asia/Manila')));
    truthy(str_contains(page('/')->body, 'disabled aria-label="Add House Blend: online ordering is closed"'), 'Add is off while ordering is closed');
    Clock::fix(null);
});
