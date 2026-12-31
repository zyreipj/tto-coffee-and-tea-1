<?php
declare(strict_types=1);

// Phase 10 Part E: the security checks that can be done again and again, over every page and every form of the site.
// docs/testing/SECURITY_CHECKLIST.md says which line each one answers. Runs last (run.php), because it uses helpers from all the other files.

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Auth\PasswordReset;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Config;
use Tto\Customer\Consent;
use Tto\Customer\CustomerAuth;
use Tto\Customer\EmailLinks;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Http\Response;
use Tto\Mail\Mailer;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Payment\Requests;
use Tto\Referral\Referrals;

/** Typed text that would become a part of the page if any page forgot to make it harmless: a tag, and an attribute. */
const PLANTED = "\"'><planted onplanted=1>";

/**
 * A café on 1 December 2026, 10 AM, with something on every page: orders of every kind, payments, points, stickers, an invitation, news and links.
 * The owner is signed in on a registered POS and kitchen device, and Ana in the same browser.
 * @return array<string,mixed>
 */
function safeCafe(): array
{
    [$me, $ana] = newsSession();
    Config::set('REFERRAL_KEY', TEST_KEY);
    invitationRules($me);
    $code = codeFor($ana, $me);
    setPrice('products', 'Butter Croissant', 95); // codeFor() sold one for less
    givePoints($ana, $me, 400);
    $campaign = campaignOn($me);
    same(true, \Tto\Loyalty\LoyaltyService::join($ana, $campaign)['ok']);
    $ben = friendWith($code);
    foreach (['manager' => 'Lea Ramos', 'cashier' => 'Jun Dela Cruz', 'kitchen' => 'Tess Bautista'] as $role => $name) {
        Users::create($name, "$role@tto.test", 'role-password-123', $role);
    }
    Devices::register('Bar', 'kds', $me);
    $c = ['me' => $me, 'ana' => $ana, 'ben' => $ben, 'campaign' => $campaign, 'code' => $code, 'news' => publishNews($me)];
    $c['guest'] = threeItems()[0];
    $c['new'] = memberOrder($ana, $me, 'new', [['Caramel Macchiato', 'iced', 1]], false);
    $c['ready'] = memberOrder($ana, $me, 'ready');
    $c['done'] = memberOrder($ana, $me);
    $c['bens'] = memberOrder($ben, $me, 'new', [['Butter Croissant', null, 1]], false);
    $c['reward'] = rewardOrder($ana, $me, 'money_off', CROISSANTS);
    $c['cancelled'] = threeItems('Fe Garcia')[0];
    same(true, OrderService::changeStatus($c['cancelled'], 'new', 'cancelled', 'team', $me, 'orders_screen', array_values(\Tto\Order\Status::CANCEL_REASONS)[0])['ok']);
    $c['paid'] = paymentOf($c['done']);
    same(true, PaymentService::refund($c['paid'], 1000, 'quality', 'The cup was cold', true, aKey(), $me)['ok']);
    $asked = Requests::ask(paymentOf($c['ready']), 'refund', 'quality', 500, 'Asked at the counter', $me, null);
    same(true, $asked['ok'], $asked['message'] ?? '');
    $token = static function (string $kind): string {
        preg_match('#/(' . $kind . ')/(\w+)#', (string) end(Mailer::$outbox)['text'], $m);
        return (string) ($m[2] ?? '');
    };
    EmailLinks::request('register', 'new.friend@example.test', '127.0.0.1');
    $c['finish'] = $token('finish');
    EmailLinks::request('reset', 'ben@example.test', '127.0.0.1');
    $c['reset'] = $token('reset');
    PasswordReset::request('board-staff@tto.test', '127.0.0.1');
    $c['team_reset'] = $token('reset');
    truthy($c['finish'] !== '' && $c['reset'] !== '' && $c['team_reset'] !== $c['reset'], 'the three links were sent');
    $c['stop'] = bin2hex(random_bytes(16));
    Db::pdo()->prepare('UPDATE customers SET stop_code = ? WHERE id = ?')->execute([$c['stop'], $ana]);
    $c['link'] = static fn (int $o): string => (string) Db::pdo()->query("SELECT public_token FROM orders WHERE id = $o")->fetchColumn();
    signedInAs($ana);
    fillCarts();
    return $c;
}

/** This customer, in the browser where a team member may be signed in too. */
function signedInAs(int $customer): void
{
    $email = Db::pdo()->query("SELECT email FROM customers WHERE id = $customer")->fetchColumn();
    accountPost('/account/login', ['email' => $email, 'password' => CUSTOMER_PW], '203.0.113.81');
    same($customer, (int) (CustomerAuth::user()['id'] ?? 0), 'the customer is signed in');
}

/** Something in the visitor's cart and on the POS. */
function fillCarts(): void
{
    \Tto\Order\Cart::add(pid('Butter Croissant'), null, [], 2, 'warm please');
    posAdd('Caramel Macchiato', 'iced', ['Oat milk'], 1, 'less ice');
}

/** Every page of the site, by route, with numbers and links that exist. @return array<string,list<string>> */
function everyPage(array $c): array
{
    $link = $c['link'];
    $of = [
        '/order' => ['/order', '/order?item=' . pid('Café Americano')],
        '/menu/{item}' => [\Tto\Menu\Menu::path(productByName('Butter Croissant'))],
        '/order/{token}' => array_map(static fn (string $k): string => '/order/' . $link($c[$k]), ['guest', 'new', 'ready', 'done', 'cancelled', 'reward']),
        '/order/{token}/status.json' => ['/order/' . $link($c['ready']) . '/status.json'],
        '/account/finish/{token}' => ["/account/finish/{$c['finish']}"],
        '/account/reset/{token}' => ["/account/reset/{$c['reset']}"],
        '/team/reset/{token}' => ["/team/reset/{$c['team_reset']}"],
        '/stop-emails/{token}' => ["/stop-emails/n{$c['stop']}"],
        '/invite/{code}' => ["/invite/{$c['code']}"],
        '/{app}.webmanifest' => ['/tto.webmanifest', '/pos.webmanifest', '/kds.webmanifest'],
        '/pos/orders/{id}' => ["/pos/orders/{$c['guest']}", "/pos/orders/{$c['ready']}", "/pos/orders/{$c['done']}", "/pos/orders/{$c['reward']}"],
        '/pos/orders/{id}/receipt' => ["/pos/orders/{$c['done']}/receipt"],
        '/admin/menu' => ['/admin/menu', '/admin/menu?edit=1'],
        '/admin/groups' => ['/admin/groups', '/admin/groups?edit=1'],
        '/admin/extras' => ['/admin/extras', '/admin/extras?edit=1'],
        '/admin/payments' => ['/admin/payments', '/admin/payments?day=2026-12-01'],
        '/admin/payments/{id}' => ["/admin/payments/{$c['paid']}", '/admin/payments/' . paymentOf($c['ready'])],
        '/admin/payments/{id}/receipt' => ["/admin/payments/{$c['paid']}/receipt"],
        '/admin/loyalty/rewards' => ['/admin/loyalty/rewards', '/admin/loyalty/rewards?edit=1'],
        '/admin/loyalty/campaigns' => ['/admin/loyalty/campaigns', '/admin/loyalty/campaigns?edit=1', "/admin/loyalty/campaigns?edit={$c['campaign']}"],
        '/admin/news/{id}' => ["/admin/news/{$c['news']}"],
    ];
    $all = [];
    foreach (App::router()->routes() as $r) {
        if ($r['method'] === 'GET') {
            $all[$r['pattern']] = $of[$r['pattern']] ?? [$r['pattern']];
            truthy(!str_contains($all[$r['pattern']][0], '{'), "say which page to open for {$r['pattern']}");
        }
    }
    return $all;
}

/** Any address, with what comes after the question mark. */
function visit(string $address, string $ip = '203.0.113.60'): Response
{
    [$path, $q] = explode('?', $address, 2) + [1 => ''];
    parse_str($q, $query);
    return request('GET', $path, [], $query, $ip);
}

/** @param array<string,mixed> $post @param array<string,mixed> $query */
function request(string $method, string $path, array $post = [], array $query = [], string $ip = '203.0.113.60', array $files = []): Response
{
    Session::forget('_last_poll');
    Auth::reset();
    $method === 'POST' && $post += [Csrf::FIELD => Csrf::token()];
    return App::handle(new Request($method, $path, $post, array_map('strval', array_filter($query, 'is_scalar')), $ip, $files)); // the query as Request::fromGlobals() cleans it
}

/** Everything a request changed is undone again: saved rows, the session and what is kept in memory. */
function undone(callable $fn): mixed
{
    $session = $_SESSION;
    $cookies = Devices::$testCookies;
    Db::pdo()->beginTransaction();
    try {
        return $fn();
    } finally {
        Db::pdo()->inTransaction() && Db::pdo()->rollBack();
        $_SESSION = $session;
        Devices::$testCookies = $cookies;
        Auth::reset();
    }
}

/** The page as a browser reads it. */
function parsed(string $html): DOMXPath
{
    $d = new DOMDocument();
    $d->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($d);
}

/** The forms on a page that send something, each with its address and what is in its fields. @return list<array{0:string, 1:array<string,string>}> */
function formsOn(string $html): array
{
    $x = parsed($html);
    $forms = [];
    foreach ($x->query('//form[translate(@method,"POST","post")="post"]') as $f) {
        $fields = [];
        $id = $f->getAttribute('id');
        $more = $id !== '' ? " | //*[@form='$id'][@name]" : '';
        foreach ($x->query('.//input[@name] | .//select[@name] | .//textarea[@name] | .//button[@name]' . $more, $f) as $i) {
            $name = $i->getAttribute('name');
            $value = match (true) {
                $i->nodeName === 'textarea' => $i->textContent,
                $i->nodeName === 'select' => (string) ($x->evaluate('string((.//option[@selected]|.//option[1])[last()]/@value)', $i)),
                default => $i->getAttribute('value'),
            };
            $pick = in_array($i->getAttribute('type'), ['radio', 'checkbox'], true);
            if (!isset($fields[$name]) || ($pick && $i->hasAttribute('checked'))) {
                $fields[$name] = $value;
            }
        }
        unset($fields[Csrf::FIELD]);
        $forms[] = [$f->getAttribute('action'), $fields];
    }
    return $forms;
}

/** Fields named like shown[abc] or extras[] as PHP gives them to the app. @param array<string,mixed> $fields @return array<string,mixed> */
function asPosted(array $fields): array
{
    $post = [];
    foreach ($fields as $name => $value) {
        if ($value === null) {
            continue;
        }
        if (preg_match('/^([^\[]+)\[([^\]]*)\]$/', (string) $name, $m)) {
            $m[2] === '' ? $post[$m[1]][] = $value : $post[$m[1]][$m[2]] = $value;
        } else {
            $post[$name] = $value;
        }
    }
    return $post;
}

/** What a broken or bad program could send in a field. null: the field is missing. @return array<string,mixed> */
function oddValues(): array
{
    return [
        'missing' => null, 'empty' => '', 'a list' => ['x'], 'lists in a list' => ['a' => ['b' => ['c']]], 'broken letters' => "\xff\xfe\xc3", 'a zero character' => "ab\0cd-password", 'very long' => str_repeat('é', 6000),
        'a huge number' => '99999999999999999999999', 'below zero' => '-1', 'a number like 1e9' => '1e9', 'new lines' => "a\r\nSet-Cookie: planted=1\r\n\r\nb", 'part of a query' => "1' OR '1'='1' -- ", 'a script' => PLANTED, 'another site' => 'https://evil.example/', 'also another site' => '//evil.example',
    ];
}

/** What is wrong with an answer, whatever was sent: an error, typed text that became part of the page, or a way to another site. */
function wrongWith(Response $r): ?string
{
    if ($r->status >= 500) {
        return 'error ' . $r->status;
    }
    $to = $r->headers['Location'] ?? null;
    if ($to !== null && (!preg_match('#^/(?![/\\\\])#', $to) || str_contains($to, 'evil.example') && !str_contains($to, '?'))) {
        return "goes to $to";
    }
    if (preg_match('/[\r\n]/', implode('', $r->headers))) {
        return 'a new line in a header';
    }
    $html = $r->body;
    if (str_starts_with(ltrim($html), '{')) { // pieces of a page inside an answer for a script
        $html = '';
        $all = json_decode($r->body, true) ?? [];
        array_walk_recursive($all, static function ($v, $k) use (&$html): void { $html .= is_string($v) && str_contains((string) $k, 'html') ? $v : ''; });
    }
    return hasPlanted($html) ? 'typed text became a part of the page' : null;
}

function hasPlanted(string $html): bool
{
    return stripos($html, 'planted') !== false && (stripos($html, '<planted') !== false || parsed($html)->query('//planted | //*[@onplanted]')->length > 0);
}

/** Good answers for fields that are empty on the page, so that a form with one odd field gets past its other checks. */
const TYPED = ['name' => 'Something new', 'title' => 'Something new', 'body' => 'Only words.', 'email' => 'someone@example.test', 'phone' => '0917 555 0000', 'password' => 'a-good-password-1', 'password_confirm' => 'a-good-password-1', 'current' => CUSTOMER_PW, 'delete_password' => CUSTOMER_PW,
    'price' => '100', 'amount' => '10', 'cash_given' => '1000', 'points' => '50', 'reason' => 'quality', 'find' => 'ana@example.test', 'last_day' => '2026-12-31', 'year' => '2026'];

/**
 * Every form of the site, once: those on its pages, with what is in their fields, and those that a page shows only at another moment.
 * @return list<array{0:string, 1:array<string,?string>}>
 */
function everyForm(array $c): array
{
    $found = [];
    $add = static function (string $to, array $fields) use (&$found): void {
        $names = array_unique(array_map(static fn (string $n): string => (string) preg_replace('/\[.*/', '', $n), array_keys($fields)));
        sort($names);
        $route = preg_replace(['/\?.*/', '#/([0-9]+|n?[0-9a-f]{32,})(?=/|$)#'], ['', '/{}'], $to);
        foreach ($fields as $n => $v) {
            $fields[$n] = $v === '' ? TYPED[$n] ?? '' : $v;
        }
        $found[$route . ' ' . implode(',', $names)] ??= [$to, $fields];
    };
    $asGuest = static function () { Session::reset(); return null; };
    foreach (everyPage($c) as $addresses) {
        foreach ($addresses as $a) {
            foreach ([static fn () => null, $asGuest] as $who) {
                foreach (undone(static function () use ($a, $who) { $who(); return formsOn(visit($a)->body); }) as [$to, $fields]) {
                    $add($to ?: $a, $fields);
                }
            }
        }
    }
    $link = $c['link'];
    foreach ([
        "/order/{$link($c['new'])}/cancel" => [],
        '/account/rewards/join' => ['id' => (string) $c['campaign']],
        '/account/invite' => [],
        "/stop-emails/n{$c['stop']}" => ['choice' => 'all'],
        '/team/setup' => ['key' => 'x', 'name' => '', 'email' => '', 'password' => ''],
        "/pos/orders/{$c['done']}/ask" => ['what' => 'refund', 'reason' => '', 'amount' => '', 'note' => 'n'],
        "/admin/payments/{$c['paid']}/remove-item" => ['item' => '1', 'version' => '0', 'reason' => 'unavailable', 'sent' => '1', 'key' => aKey()],
        '/admin/loyalty/correct' => ['customer' => (string) $c['ana'], 'what' => 'points', 'do' => 'add', 'points' => '', 'card' => (string) $c['campaign'], 'reason' => 'apology', 'key' => aKey()],
        "/admin/news/{$c['news']}/email" => [],
        "/admin/news/{$c['news']}/send" => ['json' => '1'],
    ] as $to => $fields) {
        $add($to, $fields);
    }
    return array_values($found);
}

/** Everything that is saved, as one number for each table. Left out: the counters of tries, and when a device was last seen. @return array<string,string> */
function savedNow(): array
{
    $all = [];
    foreach (Db::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        if (!in_array($t, ['login_attempts', 'customer_attempts', 'order_attempts', 'password_resets'], true)) {
            $all[$t] = $t === 'devices'
                ? (string) Db::pdo()->query('SELECT GROUP_CONCAT(id, name, COALESCE(revoked_at, 0)) FROM devices')->fetchColumn()
                : (string) Db::pdo()->query("CHECKSUM TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        }
    }
    return $all;
}

/** The answer to a request, and the tables it changed. Undone afterwards. @param array<string,mixed> $post @return array{0:Response, 1:list<string>} */
function tried(string $method, string $path, array $post = [], ?callable $as = null): array
{
    return undone(static function () use ($method, $path, $post, $as): array {
        $as !== null && $as();
        $before = savedNow();
        $r = request($method, $path, array_map(static fn ($v) => is_int($v) ? (string) $v : $v, $post));
        return [$r, array_keys(array_diff_assoc(savedNow(), $before))];
    });
}

/** Where these words are saved, over every text column of every table. @param list<string> $words @return list<string> */
function savedWhere(array $words): array
{
    $found = [];
    foreach (Db::pdo()->query("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('varchar', 'char', 'text', 'mediumtext', 'longtext') ORDER BY 1, 2")->fetchAll() as $c) {
        foreach ($words as $w) {
            $s = Db::pdo()->prepare("SELECT COUNT(*) FROM `{$c['t']}` WHERE `{$c['c']}` LIKE ?");
            $s->execute(["%$w%"]);
            (int) $s->fetchColumn() > 0 && $found[] = "$w in {$c['t']}.{$c['c']}";
        }
    }
    return $found;
}

/** Runs $fn while the error log goes to a file, and gives what was written. */
function logged(callable $fn): string
{
    $file = tempnam(sys_get_temp_dir(), 'ttolog');
    $was = ini_set('error_log', $file);
    try {
        $fn();
        return (string) file_get_contents($file);
    } finally {
        ini_set('error_log', (string) $was);
        unlink($file);
    }
}

foreach (['VISITORS AND CUSTOMERS' => false, 'THE TEAM' => true] as $whose => $team) {
    check("ODD INPUT, $whose: every field of every form with broken, huge, planted or missing values: no error page, no way out, nothing of it in the page", function () use ($team) {
        if (!useTestDatabase()) {
            return 'skip';
        }
        $c = safeCafe();
        Config::set('SETUP_KEY', $key = str_repeat('k', 40));
        $forms = array_filter(everyForm($c), static fn (array $f): bool => (bool) preg_match('#^/(team|staff|pos|kds|admin)#', $f[0]) === $team);
        $routes = [];
        $n = 0;
        $wrong = [];
        $log = logged(static function () use ($forms, $key, &$routes, &$n, &$wrong): void {
            foreach ($forms as [$to, $fields]) {
                $to === '/team/setup' && $fields = ['setup_key' => $key] + $fields;
                foreach (App::router()->routes() as $r) {
                    if ($r['method'] === 'POST' && preg_match('#^' . preg_replace('#\\\\\{[a-z_]+\\\\\}#', '[^/]+', preg_quote($r['pattern'], '#')) . '$#', explode('?', $to)[0])) {
                        $routes[$r['pattern']] = true;
                    }
                }
                foreach (array_keys($fields) as $name) {
                    foreach (oddValues() as $what => $odd) {
                        $sent = [asPosted([$name => $odd] + $fields)];
                        if (str_contains((string) $name, '[')) { // the whole list too
                            $sent[] = [explode('[', $name)[0] => $odd] + asPosted($fields);
                        }
                        foreach ($sent as $post) {
                            $w = wrongWith(undone(static fn () => request('POST', $to, $post)));
                            $n++;
                            $w !== null && $wrong[] = "$to, $name with $what: $w";
                        }
                    }
                }
            }
        });
        Config::set('SETUP_KEY', '');
        newsEnds();
        same([], array_slice($wrong, 0, 10), count($wrong) . ' of ' . $n);
        same('', $log, 'and nothing in the error log');
        $all = array_filter(App::router()->routes(), static fn (array $r): bool => $r['method'] === 'POST' && (bool) preg_match('#^/(team|staff|pos|kds|admin)#', $r['pattern']) === $team);
        same([], array_values(array_diff(array_column($all, 'pattern'), array_keys($routes), ['/account/logout', '/team/logout'])), 'every address that takes a form was tried');
        echo "          $n requests to " . count($routes) . " addresses\n";
    });
}

check('ODD ADDRESSES: anything in the address or after the question mark, on every page, signed in and not', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    $code = '';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TTO_PUBLIC . '/app', FilesystemIterator::SKIP_DOTS)) as $f) {
        $code .= file_get_contents((string) $f);
    }
    preg_match_all("/query\['([a-z_]+)'\]/", $code, $m);
    $names = array_values(array_unique($m[1]));
    truthy(count($names) >= 14, 'the words that pages read: ' . implode(' ', $names));
    $n = 0;
    $wrong = [];
    $try = static function (string $what, callable $fn) use (&$n, &$wrong): void {
        foreach ([false, true] as $guest) {
            $w = wrongWith(undone(static function () use ($fn, $guest): Response { $guest && Session::reset(); return $fn(); }));
            $n++;
            $w !== null && $wrong[] = $what . ($guest ? ', signed out' : '') . ": $w";
        }
    };
    $log = logged(static function () use ($c, $names, $try): void {
        $odd = array_filter(oddValues(), 'is_string');
        foreach (everyPage($c) as [$a]) {
            foreach ($odd as $what => $v) {
                $path = explode('?', $a)[0];
                $try("$path with $what", static fn () => request('GET', $path, [], array_fill_keys($names, $v)));
            }
        }
        foreach (App::router()->routes() as $r) {
            foreach (str_contains($r['pattern'], '{') ? $odd + ['zero' => '0', 'a number and a word' => '1abc', 'up a folder' => '../../.env'] : [] as $what => $v) {
                foreach ([$v, rawurlencode($v)] as $written) {
                    $v !== '' && $try("{$r['method']} {$r['pattern']} with $what", static fn () => request($r['method'], preg_replace_callback('/\{[a-z_]+\}/', static fn () => $written, $r['pattern']), ['x' => '1']));
                }
            }
        }
    });
    newsEnds();
    same([], array_slice($wrong, 0, 10), count($wrong) . ' of ' . $n);
    same('', $log, 'and nothing in the error log');
    echo "          $n requests, with the words " . implode(', ', $names) . "\n";
});

check('PLANTED SCRIPTS: saved in every place that holds typed text, they are only words on every page, for every role', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    addStickers($c['ana'], $c['me'], 3);
    // Every column with text that somebody typed, or that a page shows as a name. The others hold codes and words that only the app writes.
    $typed = ['branches.name', 'categories.name', 'categories.note', 'categories.intro', 'customers.name', 'customers.phone', 'devices.name', 'extras.name', 'loyalty_rewards.name', 'news.title', 'news.body', 'orders.customer_name', 'orders.customer_phone', 'orders.note', 'orders.cancelled_reason',
        'order_items.product_name', 'order_items.note', 'order_item_extras.extra_name', 'order_status_history.reason', 'payments.reference', 'payment_events.note', 'payment_events.detail', 'payment_requests.note', 'products.name', 'products.description', 'reward_redemptions.name', 'roles.name', 'roles.summary',
        'sticker_campaigns.name', 'sticker_campaigns.description', 'users.name'];
    $links = everyPage($c); // before the names in them change
    $pdo = Db::pdo();
    foreach ($typed as $n => $column) {
        [$t, $col] = explode('.', $column);
        $room = (int) $pdo->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t' AND COLUMN_NAME = '$col'")->fetchColumn();
        $text = $room >= 40 ? "\"'><planted onplanted=1 c$n>" : "'><planted c$n>"; // the number shows later which one was on a page
        $unique = in_array($col, ['name', 'title'], true) ? "CONCAT(?, id)" : '?'; // some names can't be used twice
        $pdo->prepare("UPDATE $t SET $col = $unique")->execute([$text]);
    }
    foreach (['cafe_address', 'cafe_phone'] as $n => $name) {
        \Tto\Settings::set($name, "\"'><planted onplanted=1 s$n>, Town, Laguna", $c['me']);
    }
    $pdo->prepare("UPDATE audit_logs SET details = REPLACE(REPLACE(details, 'Counter', ?), 'Butter Croissant', ?)")->execute(["'><planted a1>", "'><planted a1>"]);
    $seen = '';
    $pages = 0;
    foreach (['owner', 'manager', 'cashier', 'kitchen', 'a customer', 'nobody'] as $who) {
        foreach ($links as $addresses) {
            foreach ($addresses as $a) {
                $r = undone(static function () use ($a, $who, $c): Response {
                    if ($who === 'nobody') {
                        Session::reset();
                    } elseif ($who === 'a customer') {
                        Session::forget('user_id');
                    } elseif ($who !== 'owner') {
                        \Tto\Auth\Roles::change($c['me'], $who);
                    }
                    return visit($a);
                });
                same(null, wrongWith($r), "$a for $who");
                $seen .= $r->body;
                $pages++;
            }
        }
    }
    newsEnds();
    $shown = array_filter($typed, static fn (int $n): bool => (bool) preg_match("/planted(?: onplanted=1)? c$n(?!\d)/", $seen), ARRAY_FILTER_USE_KEY);
    truthy(str_contains($seen, '&lt;planted onplanted=1 s0') && str_contains($seen, '&lt;planted onplanted=1 s1'), 'the address and phone of the café were shown');
    $not = array_values(array_diff($typed, $shown));
    truthy(count($shown) >= 25, 'most were really on a page, as words. Not: ' . implode(', ', $not));
    echo "          $pages pages; " . count($shown) . ' of ' . count($typed) . ' columns were on a page, as words' . ($not === [] ? '' : ' (never shown: ' . implode(', ', $not) . ')') . "\n";
});

check("OTHER PEOPLE'S NUMBERS: another customer's card, messages, orders and links, and a payment, order or tablet of another café", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    $pdo = Db::pdo();
    addStickers($c['ana'], $c['me'], 8);
    $card = readyCards($c['ana'])[0];
    truthy(tried('POST', '/account/rewards/code', ['card' => $card])[1] === ['reward_codes'], "Ana's full card gives Ana a code");
    signedInAs($c['ben']);
    foreach ([['/account/rewards/use', ['card' => $card]], ['/account/rewards/use', ['card' => $card, 'id' => rewardId('free_item')]], ['/account/rewards/code', ['card' => $card]]] as [$to, $post]) {
        [$r, $changed] = tried('POST', $to, $post);
        same([303, []], [$r->status, $changed], "Ben sends Ana's card to $to");
    }
    $of = static fn (int $o): string => (string) Db::pdo()->query("SELECT order_number FROM orders WHERE id = $o")->fetchColumn();
    foreach (['/account', '/account/messages', '/account/rewards', '/account/details', '/account/invite'] as $page) {
        $b = visit($page . '?id=' . $c['ana'] . '&customer=' . $c['ana'])->body;
        foreach ([$of($c['new']), $of($c['done']), 'ana@example.test', '0917 123 4567', 'Reyes', $c['code'], ($c['link'])($c['new'])] as $hers) {
            truthy(!str_contains($b, $hers), "$page shows Ben nothing of Ana ($hers)");
        }
    }
    // An order opens only with its whole link.
    $link = ($c['link'])($c['new']);
    foreach ([$c['new'], $of($c['new']), substr($link, 0, 63), substr($link, 0, 63) . ($link[63] === 'a' ? 'b' : 'a'), strtoupper($link) === $link ? 'x' : strtoupper($link), $link . '0', "$link%20", '%25'] as $guess) {
        foreach ([['GET', ''], ['GET', '/status.json'], ['POST', '/cancel']] as [$how, $end]) {
            [$r, $changed] = tried($how, "/order/$guess$end");
            same([404, []], [$r->status, $changed], "$how /order/$guess$end");
        }
    }
    wants($c['ana'], array_keys(Consent::CHOICES)); // she gets every kind of email
    foreach (["n{$c['stop']}" => true, 'n' . strrev($c['stop']) => false, "r{$c['stop']}x" => false, "n{$c['ana']}" => false] as $code => $right) {
        same($right, tried('POST', "/stop-emails/$code")[1] !== [], "stopping emails with $code");
    }
    // Orders, payments and tablets of another café, which doesn't exist yet.
    $pdo->exec("INSERT INTO branches (code, name) VALUES ('second', 'Second café')");
    $second = (int) $pdo->lastInsertId();
    $o = $c['new']; // not paid yet, on its way to the kitchen
    $item = itemOf($o, 'Caramel Macchiato');
    $v = orderVersion($o);
    $paid = memberOrder($c['ana'], $c['me'], 'ready');
    $p = paymentOf($paid);
    $mine = Devices::$testCookies;
    $tablet = Devices::register('Their tablet', 'kds', $c['me']);
    Db::pdo()->exec("UPDATE devices SET revoked_at = NULL, revoked_by = NULL WHERE name = 'Bar'"); // the tablet of this browser goes on
    Devices::$testCookies = $mine;
    $try = [['GET', "/pos/orders/$paid"], ['GET', "/pos/orders/$paid/receipt"], ['POST', "/pos/orders/$o/pay", ['key' => aKey(), 'total' => '165', 'method' => 'gcash', 'confirmed' => '1']], ['POST', "/pos/orders/$paid/correct", ['form' => 'x', 'method' => 'cash']], ['POST', "/pos/orders/$paid/ask", ['what' => 'refund:quality', 'amount' => '5']],
        ['POST', "/staff/orders/$o/status", ['from_status' => 'new', 'to_status' => 'preparing']], ['POST', "/staff/orders/{$c['bens']}/status", ['from_status' => 'new', 'to_status' => 'cancelled', 'reason' => (string) array_key_first(\Tto\Order\Status::CANCEL_REASONS)]], ['POST', "/kds/orders/$o/status", ['version' => $v, 'to_status' => 'preparing']], ['POST', "/kds/items/$item/status", ['version' => itemVersion($item), 'to_status' => 'preparing']],
        ['GET', "/admin/payments/$p"], ['GET', "/admin/payments/$p/receipt"], ['POST', "/admin/payments/$p/refund", ['key' => aKey(), 'amount' => '5', 'reason' => 'quality', 'sent' => '1']], ['POST', "/admin/payments/$p/void", ['reason' => 'wrong_method', 'cancel' => '0']], ['POST', '/admin/payments/' . paymentOf($c['ready']) . '/decline'], ['POST', "/admin/devices/$tablet/revoke"]];
    $fails = array_filter($try, static fn (array $t): bool => $t[0] === 'GET' ? tried(...$t)[0]->status !== 200 : tried(...$t)[1] === []);
    same([], array_column($fails, 1), 'all of them work in the own café, so the numbers are right');
    $pdo->exec("UPDATE orders SET branch_id = $second WHERE id IN ($o, $paid, {$c['bens']}, {$c['ready']})");
    $pdo->exec("UPDATE payments SET branch_id = $second WHERE order_id IN ($paid, {$c['ready']})");
    $pdo->exec("UPDATE devices SET branch_id = $second WHERE name = 'Their tablet'");
    foreach ($try as $t) {
        [$r, $changed] = tried(...$t);
        same([], $changed, "$t[0] $t[1] changes nothing in another café");
        truthy(in_array($r->status, [404, 303], true) && !str_contains($r->body, 'Ana Reyes'), "$t[0] $t[1] shows nothing of another café");
    }
    newsEnds();
    echo '          ' . count($try) . " actions work in the own café; none in another\n";
});

check('WHO MAY OPEN WHAT: every address of the site needs exactly what this list says, and none is open to everybody by accident', function () {
    $approved = [
        'a signed-in customer' => 'GET /account/messages, GET /account/rewards, GET+POST /account/details, GET+POST /account/invite, POST /account/delete, POST /account/messages/choices, POST /account/password, POST /account/rewards/code, POST /account/rewards/join, POST /account/rewards/use',
        'activity.view' => 'GET /admin/activity',
        'cafe.manage' => 'GET+POST /admin/cafe',
        'devices.manage' => 'GET+POST /admin/devices, POST /admin/devices/{id}/revoke',
        'everybody' => 'GET /, GET /about, GET /account, GET /invite/{code}, GET /menu, GET /menu/{item}, GET /offline, GET /order-policy, GET /order/{token}, GET /order/{token}/status.json, GET /privacy, GET /robots.txt, GET /sitemap.xml, GET /sw.js, GET /terms, GET /visit, GET /{app}.webmanifest, GET+POST /account/finish/{token}, GET+POST /account/forgot, GET+POST /account/login, GET+POST /account/register, GET+POST /account/reset/{token}, GET+POST /order, GET+POST /stop-emails/{token}, GET+POST /team/forgot, GET+POST /team/login, GET+POST /team/reset/{token}, GET+POST /team/setup, POST /account/logout, POST /cart/add, POST /cart/update, POST /order/{token}/cancel, POST /team/logout',
        'hours.manage' => 'GET+POST /admin/hours',
        'kds.use' => 'GET /kds, GET /kds/orders.json, POST /kds/items/{id}/status, POST /kds/orders/{id}/status',
        'loyalty.adjust' => 'GET /admin/loyalty/account, POST /admin/loyalty/correct, POST /admin/loyalty/find',
        'loyalty.manage' => 'GET /admin/loyalty, GET+POST /admin/loyalty/campaigns, GET+POST /admin/loyalty/invitations, GET+POST /admin/loyalty/rewards, POST /admin/loyalty/campaigns/{id}, POST /admin/loyalty/campaigns/{id}/on, POST /admin/loyalty/campaigns/{id}/stop, POST /admin/loyalty/rewards/{id}, POST /admin/loyalty/rules',
        'menu.manage' => 'GET+POST /admin/extras, GET+POST /admin/groups, GET+POST /admin/menu, POST /admin/extras/{id}, POST /admin/extras/{id}/move, POST /admin/groups/{id}, POST /admin/groups/{id}/move, POST /admin/menu/{id}, POST /admin/menu/{id}/move, POST /admin/menu/{id}/sold-out',
        'news.manage' => 'GET /admin/news/{id}, GET+POST /admin/news, POST /admin/news/emails, POST /admin/news/{id}/email, POST /admin/news/{id}/end, POST /admin/news/{id}/send',
        'orders.manage' => 'GET /staff, GET /staff/orders.json, POST /staff/ordering, POST /staff/orders/{id}/remove-item, POST /staff/orders/{id}/status, POST /staff/products/{id}/sold-out',
        'payments.refund' => 'POST /admin/payments/{id}/decline, POST /admin/payments/{id}/refund, POST /admin/payments/{id}/remove-item',
        'payments.view' => 'GET /admin/payments, GET /admin/payments/{id}, GET /admin/payments/{id}/receipt',
        'payments.void' => 'POST /admin/payments/{id}/void',
        'pos.use' => 'GET /pos, GET /pos/orders, GET /pos/orders.json, GET /pos/orders/{id}, GET /pos/orders/{id}/receipt, GET /pos/payments, GET+POST /pos/pay, POST /pos/cart/add, POST /pos/cart/clear, POST /pos/cart/update, POST /pos/customer, POST /pos/orders/{id}/ask, POST /pos/orders/{id}/correct, POST /pos/orders/{id}/pay, POST /pos/reward',
        'reports.export' => 'POST /admin/reports/export',
        'reports.view' => 'GET /admin, GET /admin/reports, GET /admin/reports/items, GET /admin/reports/loyalty, GET /admin/reports/messages, GET /admin/reports/preparation, GET /admin/summary',
        'team.manage' => 'GET+POST /admin/team, POST /admin/team/{id}/active, POST /admin/team/{id}/password, POST /admin/team/{id}/role',
    ];
    $found = [];
    foreach (\Tto\App::router()->routes() as $r) {
        $found[$r['permission'] ?? ($r['customer'] ? 'a signed-in customer' : 'everybody')][$r['pattern']][] = $r['method'];
    }
    foreach ($found as $who => $patterns) {
        $is = array_map(static fn (string $p, array $m): string => implode('+', $m) . ' ' . $p, array_keys($patterns), $patterns);
        $wanted = explode(', ', $approved[$who] ?? '');
        same([[], []], [array_values(array_diff($is, $wanted)), array_values(array_diff($wanted, $is))], "$who: addresses that aren't in the list, and ones that are gone. Change the list only when the Owner approved it");
    }
    same([], array_values(array_diff(array_keys($approved), array_keys($found))), 'nothing in the list without an address');
});

check('RECORDS, EVERY FORM: whatever a team member changes leaves a line in the activity log', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    // Not recorded on purpose: the order of a list on the screen, and saving a page that was not changed.
    $without = ['/admin/menu/{}/move', '/admin/groups/{}/move', '/admin/extras/{}/move'];
    $other = ['name' => 'Another name', 'active' => '0', 'paused' => '1', 'role' => 'kitchen', 'cafe_phone' => '0917 000 1111', 'minimum_order' => '333', 'to' => 'down', 'opens[1]' => '09:00'];
    $seen = [];
    $missing = [];
    foreach (everyForm($c) as [$to, $fields]) {
        if (!preg_match('#^/(staff|pos|kds|admin)/#', $to)) {
            continue;
        }
        $changes = array_intersect_key($other, $fields);
        foreach ($changes === [] ? [[]] : array_map(static fn (string $k): array => [$k => $changes[$k]], array_keys($changes)) as $with) {
            $changed = tried('POST', $to, asPosted($with + $fields))[1];
            $saved = array_diff($changed, ['audit_logs']);
            $route = preg_replace(['/\?.*/', '#/\d+(?=/|$)#'], ['', '/{}'], $to);
            if (in_array('audit_logs', $changed, true)) {
                $seen[$route] = true;
            } elseif ($saved !== [] && !in_array($route, $without, true)) {
                $missing[] = "$route " . json_encode($with) . ' changed ' . implode(', ', $saved);
            }
        }
    }
    newsEnds();
    same([], $missing, 'changed without a record');
    truthy(count($seen) >= 35, count($seen) . ' kinds of change were really tried: ' . implode(' ', array_keys($seen)));
    echo '          ' . count($seen) . " addresses changed something, and each left a record\n";
});

check('PERSONAL DETAILS are gone from the whole database after their time, and after deleting the account', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    $guest = ['Zqguest', '0918 333 4444', 'Zqnote', 'Zqitem', 'Zqreason', 'Zqrefund', 'Zqasked'];
    $member = ['Zqmember', 'zqmail', '0917 111 2222', 'Zqown', '203.0.113.77'];
    Db::pdo()->exec("UPDATE customers SET name = 'Zqmember Reyes', email = 'zqmail@example.test', phone = '0917 111 2222' WHERE id = $ana");
    $order = static function (string $name, string $phone, string $note, string $itemNote, ?int $customer, bool $finish = true) use ($me): int {
        $lines = linesOf([['Butter Croissant', null, 2]]);
        $lines = array_map(static fn (array $l): array => ['note' => $itemNote] + $l, $lines);
        $o = (int) OrderService::place($lines, ['name' => $name, 'phone' => $phone, 'note' => $note, 'pickup' => '2026-12-01 10:30'], aKey(), $customer)['order']['id'];
        payFor($o, $me);
        foreach ($finish ? [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']] : [] as [$a, $b]) {
            moveTo($o, $a, $b, $me);
        }
        return $o;
    };
    $o = $order('Zqguest', '0918 333 4444', 'Zqnote', 'Zqitem', null);
    same(true, PaymentService::refund(paymentOf($o), 1000, 'quality', 'Zqrefund', true, aKey(), $me)['ok']);
    same(true, Requests::ask(paymentOf($o), 'refund', 'quality', 500, 'Zqasked', $me, null)['ok']);
    $x = (int) makeOrder([['Butter Croissant', null, [], 1, 'Zqitem']], 'Zqguest', '2026-12-01 10:30', 'Zqnote')['id'];
    Db::pdo()->exec("UPDATE orders SET customer_phone = '0918 333 4444' WHERE id = $x");
    moveTo($x, 'new', 'cancelled', $me, 'Zqreason of this person');
    $order('Zqmember Reyes', '0917 111 2222', 'Zqown', 'Zqown', $ana);
    // Tries to sign in and links, also for an address that never got an account.
    EmailLinks::request('register', 'zqmail2@example.test', '203.0.113.77');
    EmailLinks::request('reset', 'zqmail@example.test', '203.0.113.77');
    PasswordReset::request('zqmail3@example.test', '203.0.113.77');
    accountPost('/account/login', ['email' => 'zqmail@example.test', 'password' => 'wrong'], '203.0.113.77');
    post('/team/login', ['email' => 'zqmail@example.test', 'password' => 'wrong'], true, '203.0.113.77');
    $before = count(savedWhere([...$guest, ...$member]));
    truthy($before >= 20, "planted in $before places");

    dayIs('2026-12-30 09:00');
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    truthy(count(savedWhere($guest)) >= 7, 'after 29 days they are still there');
    dayIs('2026-12-31 10:01');
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    same([], savedWhere($guest), 'after 30 days nothing of the guest is left, in any table');
    same([], array_values(array_filter(savedWhere(['zqmail', '203.0.113.77']), static fn (string $w): bool => $w !== 'zqmail in customers.email')), 'nor of the tries and links');
    \Tto\Customer\Customers::delete($ana, 'customer');
    same([], savedWhere($member), 'after deleting the account nothing of the customer is left, in any table');
    newsEnds();
    echo "          $before places before; none after\n";
});

check('ERRORS: the page and the log say nothing about the inside of the site, and nothing that somebody typed', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    Config::set('APP_ENV', 'production');
    try {
        $r = null;
        $log = logged(static function () use (&$r, $c): void {
            Db::pdo()->exec('RENAME TABLE products TO products_away');
            $r = [visit('/menu'), undone(static fn () => request('POST', '/admin/menu', ['name' => 'Zqsecret', 'price' => '10', 'category_id' => '1', 'is_active' => '1']))];
            Db::pdo()->exec('RENAME TABLE products_away TO products');
        });
        foreach ($r as $page) {
            same(500, $page->status);
            foreach (['products', 'SQLSTATE', 'PDO', '.php', TTO_APP, 'Exception', 'Zqsecret', (string) Config::get('DB_NAME')] as $inside) {
                truthy(!str_contains($page->body, $inside), "the page doesn't say $inside");
            }
        }
        truthy(str_contains($log, 'products') && !str_contains($log, 'Zqsecret'), 'the log says what broke, for the developer');
        // The database repeats a value that is there already: an email address, for example.
        Db::pdo()->exec("UPDATE settings SET name = 'cafe_phone' WHERE name = 'cafe_phone'");
        $log = logged(static function (): void {
            Db::pdo()->exec("CREATE TRIGGER zq BEFORE INSERT ON order_attempts FOR EACH ROW SIGNAL SQLSTATE '23000' SET MESSAGE_TEXT = 'Duplicate entry ''zq@example.test'' for key ''email'''");
            try {
                undone(static function (): Response {
                    $form = checkoutForm(['pickup' => '2026-12-01 10:30']);
                    return request('POST', '/order', $form);
                });
            } finally {
                Db::pdo()->exec('DROP TRIGGER IF EXISTS zq');
            }
        });
        truthy(str_contains($log, 'Duplicate entry (left out)') && !str_contains($log, 'zq@example.test'), 'the log leaves out what was typed: ' . $log);
        same(404, visit('/team/setup')->status, 'no setup page without a key');
    } finally {
        Config::set('APP_ENV', 'local');
        newsEnds();
    }
});

check("THE VISITOR'S ADDRESS comes only from the connection, and links in emails never from what the browser says", function () {
    $was = $_SERVER;
    try {
        $_SERVER = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '203.0.113.5'] + $was;
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_CLUSTER_CLIENT_IP'] as $h) {
            $_SERVER[$h] = '198.51.100.99';
        }
        same('203.0.113.5', Request::fromGlobals()->ip, 'a made-up address in the request is ignored');
        $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_X_FORWARDED_HOST'] = 'evil.example';
        truthy(!str_contains(absolute_url('/account/reset/x'), 'evil.example'), 'nor is a made-up name of the site');
    } finally {
        $_SERVER = $was;
    }
    $reads = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TTO_PUBLIC . '/app', FilesystemIterator::SKIP_DOTS)) as $f) {
        if (preg_match_all("/_SERVER\['(\w+)'\]|getenv\('(\w+)'\)|getallheaders|apache_request_headers/", (string) file_get_contents((string) $f), $m)) {
            array_push($reads, ...array_filter([...$m[1], ...$m[2]]));
        }
    }
    same([], array_values(array_filter($reads, static fn (string $n): bool => (bool) preg_match('/FORWARD|CLIENT|REAL_IP|HOST$/', $n) && $n !== 'DB_HOST')), 'the code reads no such header');
});

check("THE CAFÉ'S WI-FI: everybody there has one address. What its limits stop, and what goes on", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    $wifi = '192.0.2.10';
    $team = static function (string $ip, string $password = 'role-password-123', string $email = 'cashier@tto.test'): bool {
        newVisitor();
        request('GET', '/team/login');
        return request('POST', '/team/login', ['email' => $email, 'password' => $password], [], $ip)->status === 303;
    };
    // Orders: 5 in 10 minutes for one address.
    $order = static function (string $ip): int {
        newVisitor();
        \Tto\Order\Cart::add(pid('Butter Croissant'), null, [], 1, '');
        return request('POST', '/order', checkoutForm(['pickup' => '2026-12-01 10:30']), [], $ip)->status;
    };
    same([303, 303, 303, 303, 303, 429], array_map(static fn () => $order($wifi), range(1, 6)), 'five guests order, the sixth waits');
    same(303, $order('192.0.2.11'), 'a guest who uses mobile data can order');
    same(true, $team($wifi), 'the team signs in from the same Wi-Fi');
    same(303, post('/pos/cart/add', ['product_id' => (string) pid('Butter Croissant')], true, $wifi)->status);
    $sold = tried('POST', '/pos/pay', payForm());
    same([303, true], [$sold[0]->status, in_array('payments', $sold[1], true)], 'and the counter sells: its orders have no such limit');
    $working = $_SESSION;
    // Team sign-in: 20 wrong tries for one address, whatever the email.
    for ($i = 1; $i <= 20; $i++) {
        same(false, $team($wifi, 'wrong', "guess$i@example.test"));
    }
    same(false, $team($wifi), 'a guest who guesses 20 times locks team sign-in for the whole Wi-Fi');
    same(true, $team('192.0.2.11'), 'but not elsewhere');
    $_SESSION = $working;
    same(200, visit('/pos', $wifi)->status, 'who is signed in already goes on working');
    signedInAs($c['ben']);
    same(303, request('POST', '/account/login', ['email' => 'ben@example.test', 'password' => CUSTOMER_PW], [], $wifi)->status, "and customers sign in: theirs is another limit");
    dayIs('2026-12-01 10:16');
    same(true, $team($wifi), 'after 15 minutes the team can sign in there again');
    newsEnds();
});

check('FAKE PHOTOS: code, web pages and drawings with the name of a photo are refused; code hidden in a real photo is gone', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    $id = pid('Butter Croissant');
    $form = null;
    foreach (formsOn(visit("/admin/menu?edit=$id")->body) as [$to, $fields]) {
        $to === "/admin/menu/$id" && $form = asPosted($fields);
    }
    unset($form['photo']);
    $files = static fn (): array => glob(TTO_PUBLIC . '/uploads/menu/*.*') ?: [];
    $before = $files();
    $send = static fn (string $what, string $name): Response => request('POST', "/admin/menu/$id", $form, [], '203.0.113.60', ['photo' => fakeUpload($what, $name)]);
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="planted()"/>';
    foreach ([['just words', 'a.jpg'], ['<?php /* harmless */ ?>', 'a.php'], ['<?php /* harmless */ ?>', 'a.php.jpg'], ['<html><planted></html>', 'a.html'], ['<html><planted></html>', 'a.png'], [$svg, 'a.svg'], [$svg, 'a.webp'], ["GIF89a\x01\x00\x01\x00<planted>", 'a.gif'], ["\xFF\xD8\xFF\xE0\x00\x10JFIF\x00<planted>", 'a.jpg'], ['', 'a.jpg'], ["\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 30000, 30000) . "\x08\x02\0\0\0", 'a.png']] as [$what, $name]) {
        $r = $send($what, $name);
        same([422, null], [$r->status, wrongWith($r)], "$name: " . substr($what, 0, 12));
        same($before, $files(), "$name isn't kept");
    }
    // A real photo with code behind the picture and in its comment.
    $img = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($img);
    $jpg = (string) ob_get_clean();
    $note = '<?php /* planted */ ?>';
    same(303, $send("\xFF\xD8\xFF\xFE" . pack('n', strlen($note) + 2) . $note . substr($jpg, 2) . $note, '../../../index.php')->status, 'a real photo is taken');
    $new = array_values(array_diff($files(), $before));
    same(1, count($new));
    truthy((bool) preg_match('#/uploads/menu/[0-9a-f]{24}\.jpg$#', $new[0]), 'under a name of its own, in its folder');
    $kept = file_get_contents($new[0]) . file_get_contents(dirname($new[0]) . '/thumb/' . basename($new[0]));
    \Tto\Menu\Photo::deleteUploaded('uploads/menu/' . basename($new[0]));
    truthy(!str_contains($kept, 'planted') && !str_contains($kept, '<?php'), 'only the picture itself is kept');
    // Too many pixels for the memory: a message, not an empty page.
    $big = imagecreatetruecolor(2600, 2600);
    ob_start();
    imagejpeg($big, null, 30);
    $big = (string) ob_get_clean();
    $was = ini_set('memory_limit', (string) (memory_get_usage(true) + 30_000_000));
    $r = $send($big, 'big.jpg');
    ini_set('memory_limit', (string) $was);
    same([422, true], [$r->status, str_contains($r->body, 'too many pixels')], 'a very large photo');
    newsEnds();
});

check('SECRETS: no password, code or key in any page, record, email list or slip', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $c = safeCafe();
    Config::set('SETUP_KEY', 'zq-setup-key-that-is-long-enough-for-this');
    foreach (['USER', 'PASS'] as $k) {
        Config::set("MAIL_$k", "zq-mail-$k");
    }
    $pdo = Db::pdo();
    $secret = ['$2y$', TEST_KEY, 'zq-setup', 'zq-mail', CUSTOMER_PW, 'role-password-123', $c['stop'], ...array_values(Devices::$testCookies), ...$pdo->query('SELECT token_hash FROM devices')->fetchAll(PDO::FETCH_COLUMN), ...array_filter([(string) Config::get('DB_PASS')], static fn (string $p): bool => strlen($p) >= 6)];
    $n = 0;
    foreach (everyPage($c) as $route => $addresses) {
        foreach ($addresses as $a) {
            $b = undone(static fn () => visit($a))->body;
            foreach ($secret as $i => $s) {
                truthy(!str_contains(str_replace($route === '/stop-emails/{token}' ? $c['stop'] : "\0", '', $b), $s), "$a shows a secret (number $i)");
            }
            $n++;
        }
    }
    foreach ([...array_values(Devices::$testCookies), $c['finish'], $c['reset'], $c['team_reset'], 'role-password-123', CUSTOMER_PW] as $i => $s) {
        same([], savedWhere([$s]), "is saved only as a scrambled code (number $i)");
    }
    Config::set('SETUP_KEY', '');
    newsEnds();
    echo "          $n pages and every table\n";
});

check('SECRETS IN THE GIT HISTORY: no setting with a value, no key and no address with a password, in any version of any file', function () {
    $git = static function (string ...$what): ?array {
        $p = proc_open(['git', '-C', dirname(__DIR__), 'log', '--all', '--format=', '--name-only', ...$what], [1 => ['pipe', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']], $pipes);
        $names = stream_get_contents($pipes[1]);
        return proc_close($p) === 0 ? array_values(array_unique(array_filter(explode("\n", trim((string) $names))))) : null;
    };
    $all = $git('--diff-filter=A');
    if ($all === null || count($all) < 100) {
        return 'skip'; // no Git here, or only a copy of the newest files
    }
    same([], array_values(array_filter($all, static fn (string $f): bool => (bool) preg_match('#(^|/)(\.env|config\.php|id_rsa|.*\.(pem|key|p12|sql\.gz|dump|bak))$#', $f))), 'no file with settings, keys or a copy of the database was ever in it');
    // Only the names of files are ever shown, never a value. guard.php has a made-up key for the browser checks.
    same(['tests/browser/guard.php'], $git('-E', '-G(DB_PASS|MAIL_PASS|SETUP_KEY|REFERRAL_KEY|LOCAL_[A-Z]+_PASSWORD)[\'"]? *(=>|=|:) *[\'"]?[^\'" ,;)($]{6,}'), 'files with a value for a secret setting');
    same([], $git('-E', '-GBEGIN [A-Z ]*PRIVATE ' . 'KEY|(sk|pk|rk)_live_[0-9A-Za-z]{10}|gh[pousr]_[0-9A-Za-z]{30}|AKIA[0-9A-Z]{16}|eyJ[A-Za-z0-9_-]{20,}\.eyJ|://[^/ :@\'"]+:[^/ :@\'"]{4,}@'), 'files with a key, a token or an address with a password');
    echo '          ' . count($all) . " files that were ever added\n";
});
