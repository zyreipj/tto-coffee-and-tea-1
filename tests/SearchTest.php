<?php
declare(strict_types=1);

// Search basics: titles, descriptions, sharing tags, sitemap and robots.
// Runs after OrderTest (name order); uses its pid() and checkoutForm-free helpers only.

use Tto\App;
use Tto\Clock;
use Tto\Config;
use Tto\Http\Request;

function meta(string $html, string $attr, string $name): ?string
{
    return preg_match('/<meta ' . $attr . '="' . preg_quote($name, '/') . '" content="([^"]*)"/', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES) : null;
}

/** Runs $fn as if on the live site at $url, then restores the settings. */
function asProduction(string $url, callable $fn): void
{
    // Indexing switched on, to test what search engines would see; T'TO's own production keeps it off.
    $env = Config::get('APP_ENV', 'local');
    $old = Config::get('APP_URL', '');
    $idx = Config::get('SEARCH_INDEXING', 'off');
    Config::set('APP_ENV', 'production');
    Config::set('APP_URL', $url);
    Config::set('SEARCH_INDEXING', 'on');
    try {
        $fn();
    } finally {
        Config::set('APP_ENV', (string) $env);
        Config::set('APP_URL', (string) $old);
        Config::set('SEARCH_INDEXING', (string) $idx);
    }
}

check('EVERY PAGE HAS A TITLE AND DESCRIPTION, plus sharing tags with the right image', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    \Tto\Auth\Session::reset();
    Clock::fix(new DateTimeImmutable('2026-12-01 10:00', new DateTimeZone('Asia/Manila')));
    $rows = [];
    asProduction('https://www.tto-cafe.example', function () use (&$rows) {
        $titles = [];
        $descs = [];
        foreach (['/', '/menu', '/order', '/about', '/visit'] as $path) {
            $h = App::handle(new Request('GET', $path))->body;
            preg_match('/<title>([^<]+)<\/title>/', $h, $t);
            $title = html_entity_decode($t[1] ?? '', ENT_QUOTES);
            $desc = meta($h, 'name', 'description');
            truthy($title !== '' && mb_strlen($title) <= 70, "$path title: $title");
            truthy($desc !== null && mb_strlen($desc) >= 50 && mb_strlen($desc) <= 160, "$path description length " . mb_strlen((string) $desc));
            same('https://www.tto-cafe.example' . $path, meta($h, 'property', 'og:url'), "$path og:url comes from APP_URL (absolute_url() never reads the Host header)");
            truthy(str_contains($h, '<link rel="canonical" href="https://www.tto-cafe.example' . $path . '">'), "$path canonical");
            same('https://www.tto-cafe.example/assets/img/share/tto-share.jpg', meta($h, 'property', 'og:image'), "$path sharing image");
            same([$title, $desc], [meta($h, 'property', 'og:title'), meta($h, 'property', 'og:description')], "$path sharing title and description");
            same('summary_large_image', meta($h, 'name', 'twitter:card'), "$path large preview card");
            truthy(!str_contains($h, 'name="robots"'), "$path is indexable in production");
            $titles[] = $title;
            $descs[] = $desc;
            $rows[] = "$path: \"$title\" (" . mb_strlen((string) $desc) . ' chars)';
        }
        same(count($titles), count(array_unique($titles)), 'titles are all different');
        same(count($descs), count(array_unique($descs)), 'descriptions are all different');
    });
    $img = getimagesize(TTO_PUBLIC . '/assets/img/share/tto-share.jpg');
    same([1200, 630, 'image/jpeg'], [$img[0], $img[1], $img['mime']], 'sharing image is 1200 x 630 JPEG');
    truthy(filesize(TTO_PUBLIC . '/assets/img/share/tto-share.jpg') < 300 * 1024, 'and small enough for link previews');
    echo '          ' . implode('; ', $rows) . "; og:image 1200x630 /assets/img/share/tto-share.jpg\n";
    Clock::fix(null);
});

check('private pages are never indexed, even on the live site; staging is never indexed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    \Tto\Auth\Session::reset();
    $noindex = [];
    asProduction('https://www.tto-cafe.example', function () use (&$noindex) {
        foreach (['/no-such-page', '/team/login', '/order/' . str_repeat('a', 64)] as $path) {
            $h = App::handle(new Request('GET', $path))->body;
            truthy(str_contains($h, '<meta name="robots" content="noindex, nofollow">'), "$path is noindex in production");
            $noindex[] = $path;
        }
    });
    truthy(str_contains(App::handle(new Request('GET', '/'))->body, '<meta name="robots" content="noindex, nofollow">'), 'staging/local pages are noindex');
    echo '          noindex on the live site: ' . implode(', ', $noindex) . " (and the customer's order page); every page is noindex outside production\n";
});

check('SITEMAP AND ROBOTS FILE: public pages listed; order links and team screens kept out', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $sitemap = '';
    $robots = '';
    asProduction('https://www.tto-cafe.example', function () use (&$sitemap, &$robots) {
        $r = App::handle(new Request('GET', '/sitemap.xml'));
        same(200, $r->status);
        same('application/xml; charset=utf-8', $r->headers['Content-Type'] ?? '');
        $sitemap = $r->body;
        $robots = App::handle(new Request('GET', '/robots.txt'))->body;
    });
    $xml = simplexml_load_string($sitemap);
    truthy($xml !== false, 'sitemap is valid XML');
    $locs = [];
    foreach ($xml->url as $u) {
        $locs[] = (string) $u->loc;
    }
    same(['https://www.tto-cafe.example/', 'https://www.tto-cafe.example/menu', 'https://www.tto-cafe.example/order', 'https://www.tto-cafe.example/about', 'https://www.tto-cafe.example/visit'], array_slice($locs, 0, 5), 'the five public pages');
    same(25, count(array_filter($locs, static fn ($l) => preg_match('#/menu/\d+-[a-z0-9-]+$#', $l) === 1)), 'and the 25 item pages');
    same(30, count($locs));
    foreach (['/order/', '/team', '/staff', '/admin'] as $private) {
        truthy(!str_contains($sitemap, 'example' . $private), "sitemap leaves out $private");
    }
    truthy(str_contains($robots, 'Sitemap: https://www.tto-cafe.example/sitemap.xml'), 'robots points to the sitemap');
    same("User-agent: *\nDisallow: /\n", App::handle(new Request('GET', '/robots.txt'))->body, 'staging robots blocks everything');
    echo "          sitemap: " . implode(' ', $locs) . "; robots (live): Allow /, Disallow /order/ /cart/ /team/ /staff /admin/, Sitemap line; robots (staging): Disallow /\n";
});
