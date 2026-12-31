<?php
declare(strict_types=1);

use Tto\App;
use Tto\Cafe\Status;
use Tto\Config;
use Tto\Http\Router;
use Tto\Http\Security;
use Tto\Migrator;

check('router matches a fixed path and a {param} path', function () {
    $r = new Router();
    $r->get('/', fn () => 'home');
    $r->get('/order/{token}', fn ($p) => $p['token']);
    $m = $r->match('GET', '/');
    same('found', $m['status']);
    $m = $r->match('GET', '/order/abc123/');
    same('found', $m['status']);
    same('abc123', ($m['handler'])($m['params']));
    same('not_found', $r->match('GET', '/order/a/b')['status']);
});

check('router answers 405 for a known path with the wrong method', function () {
    $r = new Router();
    $r->post('/order', fn () => 'x');
    $m = $r->match('GET', '/order');
    same('method_not_allowed', $m['status']);
    same(['POST'], $m['allowed']);
});

check('home page renders with header, nav, footer and the hero', function () {
    $res = App::handle('GET', '/');
    same(200, $res->status);
    foreach (['class="site-header"', 'aria-label="Main"', 'href="/menu"', 'href="/about"', 'href="/visit"', 'class="cart-btn"', 'data-menu-toggle', 'id="site-menu"', 'class="site-footer"', 'See you at the counter.', 'class="hero on-dark"', 'Skip to content', '<main id="main">'] as $needle) {
        truthy(str_contains($res->body, $needle), "home is missing $needle");
    }
});

check('the home page has exactly one h1 and the approved title', function () {
    $body = App::handle('GET', '/')->body;
    same(1, substr_count($body, '<h1'));
    truthy(str_contains($body, "<title>T'TO Coffee and Tea | Coffee, tea and pastries in Santa Rosa, Laguna</title>") || str_contains($body, '<title>T&#039;TO Coffee and Tea'), 'title');
});

check('unknown paths return the approved 404 page with status 404', function () {
    $res = App::handle('GET', '/does-not-exist');
    same(404, $res->status);
    truthy(str_contains($res->body, "We couldn't find that page") || str_contains($res->body, 'We couldn&#039;t find that page'), '404 text');
    truthy(str_contains($res->body, 'class="site-header"'), '404 uses the layout');
});

check('rendered pages have no inline style attributes (blocked by the CSP)', function () {
    foreach (['/', '/nope'] as $p) {
        $body = App::handle('GET', $p)->body;
        truthy(!preg_match('/\sstyle\s*=/i', $body), "inline style on $p");
    }
});

check('the only inline script is the js flag allowed by its CSP hash', function () {
    $body = App::handle('GET', '/')->body;
    preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#s', $body, $m);
    same([Security::INLINE_JS_FLAG], $m[1]);
    $csp = Security::headers()['Content-Security-Policy'];
    $hash = base64_encode(hash('sha256', Security::INLINE_JS_FLAG, true));
    truthy(str_contains($csp, "'sha256-$hash'"), 'CSP hash');
    truthy(!str_contains($csp, 'unsafe-inline'), 'no unsafe-inline');
    truthy(str_contains($csp, "frame-ancestors 'none'"), 'frame-ancestors');
});

check('security headers are set; staging/local is noindex, production too unless SEARCH_INDEXING=on', function () {
    $orig = Config::get('APP_ENV');
    $h = Security::headers();
    foreach (['X-Content-Type-Options', 'Referrer-Policy', 'X-Frame-Options', 'Permissions-Policy'] as $k) {
        truthy(isset($h[$k]), "missing $k");
    }
    truthy(isset($h['X-Robots-Tag']), 'noindex outside production');
    $tmp = tempnam(sys_get_temp_dir(), 'tto');
    file_put_contents($tmp, "APP_ENV=production\n");
    Config::load('', $tmp);
    same('noindex, nofollow', Security::headers()['X-Robots-Tag'] ?? '', 'production stays out of search by default (Owner decision 19 Nov 2026)');
    same("User-agent: *\nDisallow: /\n", App::handle('GET', '/robots.txt')->body, 'production robots blocks crawlers by default');
    file_put_contents($tmp, "APP_ENV=production\nSEARCH_INDEXING=on\n");
    Config::load('', $tmp);
    truthy(!isset(Security::headers()['X-Robots-Tag']), 'production with SEARCH_INDEXING=on is indexable');
    $robots = App::handle('GET', '/robots.txt')->body;
    truthy(str_starts_with($robots, "User-agent: *\nAllow: /\n"), 'production robots allows the public pages');
    foreach (['Disallow: /order/', 'Disallow: /team/', 'Disallow: /staff', 'Disallow: /admin/', 'Sitemap: '] as $line) {
        truthy(str_contains($robots, $line), "production robots: $line");
    }
    file_put_contents($tmp, "APP_ENV=staging\n");
    Config::load('', $tmp);
    same("User-agent: *\nDisallow: /\n", App::handle('GET', '/robots.txt')->body);
    unlink($tmp);
    Config::load();
    same($orig, Config::get('APP_ENV'));
});

check('config: .env parsing, server file wins over .env, missing files fall back to defaults', function () {
    same(['A' => '1', 'B' => 'two words', 'C' => 'x=y'], Config::parseEnv("# c\nA=1\nB=\"two words\"\n\nC=x=y\nbad line\n"));
    $env = tempnam(sys_get_temp_dir(), 'tto');
    $srv = tempnam(sys_get_temp_dir(), 'tto') . '.php';
    file_put_contents($env, "APP_ENV=local\nDB_NAME=fromenv\n");
    file_put_contents($srv, "<?php return ['APP_ENV' => 'staging', 'DB_NAME' => 'fromserver'];");
    Config::load($srv, $env);
    same('server', Config::source());
    same('fromserver', Config::get('DB_NAME'));
    Config::load('/no/such/file.php', $env);
    same('env', Config::source());
    same('fromenv', Config::get('DB_NAME'));
    Config::load('/no/such/file.php', '/no/such/.env');
    same('defaults', Config::source());
    same('staging', Config::env(), 'default environment is treated as non-production');
    unlink($env);
    unlink($srv);
    Config::load();
});

check('café status uses Manila time: open 7:00 AM to 9:00 PM, closed otherwise', function () {
    $tz = new DateTimeZone('Asia/Manila');
    same(['state' => 'open', 'label' => 'Open until 9:00 PM'], Status::at(new DateTimeImmutable('2026-12-01 07:00', $tz)));
    same(['state' => 'open', 'label' => 'Open until 9:00 PM'], Status::at(new DateTimeImmutable('2026-12-01 20:59', $tz)));
    same(['state' => 'closed', 'label' => 'Closed, opens 7:00 AM'], Status::at(new DateTimeImmutable('2026-12-01 21:00', $tz)));
    same(['state' => 'closed', 'label' => 'Closed, opens 7:00 AM'], Status::at(new DateTimeImmutable('2026-12-01 06:59', $tz)));
    // 23:30 UTC on 30 Nov is 7:30 AM on 1 Dec in Manila
    same('open', Status::at(new DateTimeImmutable('2026-11-30 23:30', new DateTimeZone('UTC')))['state']);
});

check('helpers: escaping, peso format, icons are decorative', function () {
    same('&lt;b&gt;&quot;T&#039;TO&quot;&lt;/b&gt;', e('<b>"T\'TO"</b>'));
    same('₱1,234', peso(1234));
    same('₱95', peso(95));
    truthy(str_contains(icon('bag'), 'aria-hidden="true"'), 'icon aria-hidden');
    truthy(str_starts_with(asset('css/tto.css'), '/assets/css/tto.css?v='), 'asset url');
});

check('design tokens: the site stylesheet is the approved design system, unchanged', function () {
    $approved = dirname(__DIR__) . '/design/pages/tto.css';
    $site = TTO_PUBLIC . '/assets/css/tto.css';
    same(hash_file('sha256', $approved), hash_file('sha256', $site), 'public/assets/css/tto.css differs from design/pages/tto.css');
    $css = (string) file_get_contents($site);
    foreach (['--espresso:#45230E', '--roast:#2E1708', '--crema:#FBF1DF', '--paper:#FFFAF1', '--brass:#A86A1C', '--brass-text:#86520F', '--leaf-dark:#3D5419', '--danger:#A3261C'] as $token) {
        truthy(str_contains($css, $token), "token $token");
    }
});

check('every asset the layout references exists', function () {
    $body = App::handle('GET', '/')->body;
    preg_match_all('#(?:href|src)="(/assets/[^"?]+)#', $body, $m);
    truthy(count($m[1]) >= 8, 'expected several assets');
    foreach (array_unique($m[1]) as $path) {
        truthy(is_file(TTO_PUBLIC . $path), "missing $path");
    }
    foreach (glob(TTO_PUBLIC . '/assets/fonts/*.woff2') ?: [] as $f) {
        truthy(str_contains((string) file_get_contents(TTO_PUBLIC . '/assets/css/fonts.css'), basename($f)), basename($f) . ' not in fonts.css');
    }
});

check('withoutCodes() takes out only what is random, so checks can look for a short number in a page', function () {
    $hex = str_repeat('0917400abcdef555', 4);
    foreach ([64, 40, 32, 24, 20] as $n) {
        same('value=""', withoutCodes('value="' . substr($hex, 0, $n) . '"'), "a code of $n");
    }
    same('/stop-emails/ staff.css?v=" "wording":""', withoutCodes("/stop-emails/n" . substr($hex, 0, 32) . ' staff.css?v=1790917400" "wording":"0917400abcde"'));
    foreach (['400 points', 'data-points="400"', '>400<', '0917 123 4567', 'tel:09171234567', '+639171234567', 'x=639171234567&y', '555', 'v=400', 'GC4455667788', '?points=400'] as $kept) {
        same($kept, withoutCodes($kept));
    }
});

check('migration file splitting ignores comments and blank statements', function () {
    same(['CREATE TABLE a (x INT)', "INSERT INTO a VALUES (1),\n(2)"], Migrator::split("-- c\nCREATE TABLE a (x INT);\n\nINSERT INTO a VALUES (1),\n(2);\n"));
});

check('migrations apply once, in order, on a test database', function () {
    $name = getenv('DB_TEST_NAME') ?: 'tto_test';
    testDatabaseServer();
    if (!Config::has('DB_USER')) {
        return 'skip';
    }
    try {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', Config::get('DB_HOST', '127.0.0.1'), (int) Config::get('DB_PORT', '3306'), $name), (string) Config::get('DB_USER'), (string) Config::get('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException) {
        return 'skip';
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '', $t) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $m = new Migrator($pdo, TTO_PUBLIC . '/migrations');
    same($m->available(), $m->migrate());
    same([], $m->migrate(), 'second run applies nothing');
    same('Sample St., Brgy. Sample, Santa Rosa, Laguna', $pdo->query("SELECT value FROM settings WHERE name='cafe_address'")->fetchColumn());
    same('utf8mb4_unicode_ci', $pdo->query("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='settings'")->fetchColumn());
});

check('server config is found next to public_html on staging (site in a subfolder) and production (site is public_html)', function () {
    same('/home/u786398934/domains/dev.constntdev.com', Config::domainDir('/home/u786398934/domains/dev.constntdev.com/public_html/tto-coffee-and-tea-1'), 'staging');
    same('/home/u786398934/domains/ttocoffeeandtea.constntdev.com', Config::domainDir('/home/u786398934/domains/ttocoffeeandtea.constntdev.com/public_html'), 'production');
    same(dirname('/work/tto/public', 2), Config::domainDir('/work/tto/public'), 'local: two levels up, as before');
    echo "          staging -> domains/dev.constntdev.com/private/...; production -> domains/ttocoffeeandtea.constntdev.com/private/...\n";
});

check('BROWSER CHECKS, heavy use and the restore rehearsal refuse the site\'s own database, and any address or database that isn\'t on this computer', function () {
    $run = static function (array $command, array $env): array {
        $p = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env + ['BROWSER_WORK' => sys_get_temp_dir()] + getenv());
        $said = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        return [proc_close($p), $said];
    };
    $cafe = [PHP_BINARY, __DIR__ . '/browser/cafe.php', 'new'];
    foreach ([['DB_TEST_NAME' => 'tto_local'], ['DB_TEST_NAME' => ' TTO_Local '], ['DB_TEST_NAME' => 'tto_none', 'DB_TEST_HOST' => '10.0.0.5'], ['DB_TEST_NAME' => 'tto_none', 'BROWSER_WORK' => __DIR__ . '/none']] as $env) {
        foreach ([$cafe, [PHP_BINARY, __DIR__ . '/load.php', 'heavy'], [PHP_BINARY, __DIR__ . '/restore.php', 'same']] as $command) {
            [$code, $said] = $run($command, $env);
            truthy($code === 1 && str_starts_with($said, 'Refused: '), basename($command[1]) . ' with ' . json_encode($env) . " gave $code: $said");
        }
    }
    foreach (['tto_local', 'tto_none'] as $second) { // the second database of restore.php: the site's own, or the first again
        [$code, $said] = $run([PHP_BINARY, __DIR__ . '/restore.php', 'same'], ['DB_TEST_NAME' => 'tto_none', 'RESTORE_NAME' => $second]);
        truthy($code === 1 && str_contains($said, 'Refused: '), "restore.php with $second gave $code: $said");
    }
    try {
        [$code] = $run(['node', '--version'], []);
    } catch (Throwable) {
        $code = 1;
    }
    if ($code !== 0) {
        return; // the browser checks need Node.js; without it they can't start at all
    }
    foreach (['https://ttocoffeeandtea.constntdev.com', 'http://staging.example.test', 'http://127.0.0.1.example.test', 'http://192.168.1.20:8123', 'file:///C:/'] as $site) {
        [$code, $said] = $run(['node', __DIR__ . '/browser/run.mjs', 'runs', "--site=$site"], ['DB_TEST_NAME' => 'tto_none']);
        truthy($code === 1 && str_contains($said, 'Refused: '), "$site gave $code: $said");
    }
});
