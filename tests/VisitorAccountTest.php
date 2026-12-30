<?php
declare(strict_types=1);

// DineFlow Phase 2, Part B: customer accounts. Runs last (name order); uses get(), post(), newVisitor()
// (AuthTest), checkoutForm(), pid() (OrderTest), manila(), teamSignIn(), samplePath(), auditRows().

use Tto\App;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Clock;
use Tto\Customer\CustomerAuth;
use Tto\Customer\Customers;
use Tto\Customer\EmailLinks;
use Tto\Db;
use Tto\Http\Request;
use Tto\Mail\Mailer;
use Tto\Order\Cart;
use Tto\Order\Orders;

const CUSTOMER_PW = 'customer-password-1';

function linkFromEmail(string $kind): string
{
    $m = [];
    preg_match("#/account/$kind/([0-9a-f]{64})#", (string) (end(Mailer::$outbox)['text'] ?? ''), $m);
    truthy(isset($m[1]), "expected a $kind link in the last email");
    return $m[1];
}

function accountPost(string $path, array $post = [], string $ip = '203.0.113.80'): \Tto\Http\Response
{
    get('/account/login');
    return post($path, $post, true, $ip);
}

/** Registers through the emailed link and leaves that customer signed in. */
function registerCustomer(string $email = 'ana@example.test', array $over = []): int
{
    newVisitor();
    Mailer::$outbox = [];
    accountPost('/account/register', ['email' => $email]);
    $r = accountPost('/account/finish/' . linkFromEmail('finish'), $over + ['name' => 'Ana Reyes', 'phone' => '0917 123 4567', 'password' => CUSTOMER_PW]);
    same(303, $r->status, 'registered');
    return (int) CustomerAuth::user()['id'];
}

function customerSignIn(string $email = 'ana@example.test', string $pw = CUSTOMER_PW): \Tto\Http\Response
{
    newVisitor();
    return accountPost('/account/login', ['email' => $email, 'password' => $pw]);
}

function placeAs(string $name): array
{
    Clock::fix(manila('2026-12-01 08:02'));
    Cart::add(pid('Butter Croissant'), null, [], 2, 'warm please');
    $r = post('/order', checkoutForm(['name' => $name]));
    same(303, $r->status, 'order placed');
    return Orders::findByToken(basename($r->headers['Location']));
}

check('ACCOUNT: register by email, finish through the link, sign out and in; the link works once', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newVisitor();
    Mailer::$outbox = [];
    same(422, accountPost('/account/register', ['email' => 'nope'])->status);
    accountPost('/account/register', ['email' => 'Ana@Example.test']);
    same('ana@example.test', Mailer::$outbox[0]['to']);
    same(0, (int) Db::pdo()->query('SELECT COUNT(*) FROM customers')->fetchColumn(), 'nothing is created before the link is opened');
    $t = linkFromEmail('finish');
    same(0, (int) Db::pdo()->query("SELECT COUNT(*) FROM customer_links WHERE token_hash = '$t'")->fetchColumn(), 'only a hash is stored');
    $page = get("/account/finish/$t");
    same([200, 'no-referrer', 'no-store, private'], [$page->status, $page->headers['Referrer-Policy'], $page->headers['Cache-Control']]);
    same(200, get("/account/finish/$t")->status, 'opening it (or an email scanner opening it) does not use it up');
    $bad = accountPost("/account/finish/$t", ['name' => '', 'phone' => '123', 'password' => 'short']);
    same([422, 3], [$bad->status, substr_count($bad->body, 'class="err-msg"')]);
    same(303, accountPost("/account/finish/$t", ['name' => 'Ana Reyes', 'phone' => '', 'password' => CUSTOMER_PW])->status);
    truthy(str_contains(get('/account')->body, 'Hi, Ana'), 'signed in');
    same(410, accountPost("/account/finish/$t", ['name' => 'Eve', 'password' => 'another-password-1'])->status, 'used up');
    same([0, null], array_values(Db::pdo()->query('SELECT marketing_opt_in, phone FROM customers')->fetch()), 'no news unless asked; phone optional');
    accountPost('/account/logout');
    truthy(str_contains(get('/account')->body, 'Create an account'), 'signed out');
    same('/account', customerSignIn()->headers['Location']);
    newVisitor();
    same('/order', accountPost('/account/login', ['email' => 'ana@example.test', 'password' => CUSTOMER_PW, 'next' => '/order'])->headers['Location']);
    foreach (['//evil.example', 'https://evil.example', '/admin', '/staff'] as $next) {
        newVisitor();
        same('/account', accountPost('/account/login', ['email' => 'ana@example.test', 'password' => CUSTOMER_PW, 'next' => $next])->headers['Location'], "return address $next is ignored");
    }
});

check("ACCOUNT: replies never reveal who has an account; one email goes out either way", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    registerCustomer();
    $strip = static fn (string $b): string => preg_replace(['/name="_csrf" value="[^"]*"/', '/(ana|bob)@example\.test/'], '', $b);
    foreach (['/account/register', '/account/forgot'] as $path) {
        $seen = [];
        foreach (['ana@example.test', 'bob@example.test'] as $email) {
            newVisitor();
            Mailer::$outbox = [];
            $r = accountPost($path, ['email' => $email]);
            $seen[] = [$r->status, $strip($r->body), count(Mailer::$outbox)];
        }
        same($seen[0], $seen[1], "$path: same reply and one email for both");
        same(1, $seen[0][2]);
    }
    same($strip(customerSignIn('ana@example.test', 'wrong-password-1')->body), $strip(customerSignIn('bob@example.test', 'wrong-password-1')->body), 'sign-in');
});

check('ACCOUNT: limits on signing in, on asking for links, and expired or replaced links', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    registerCustomer();
    for ($i = 0; $i < 5; $i++) {
        same(422, customerSignIn('ana@example.test', 'wrong-password-1')->status);
    }
    same(429, customerSignIn()->status, 'locked, even with the right password');
    Db::pdo()->exec('UPDATE customer_attempts SET attempted_at = NOW() - INTERVAL 16 MINUTE');
    same(303, customerSignIn()->status, 'open again after 15 minutes');

    newVisitor();
    Mailer::$outbox = [];
    for ($i = 0; $i < 5; $i++) {
        same(200, accountPost('/account/register', ['email' => 'cy@example.test'])->status);
    }
    same(3, count(Mailer::$outbox), '3 an hour per email');
    preg_match('#finish/([0-9a-f]{64})#', Mailer::$outbox[0]['text'], $first);
    same(410, get('/account/finish/' . $first[1])->status, 'a newer link replaces an older one');
    $last = linkFromEmail('finish');
    same(410, get("/account/reset/$last")->status, 'a register link is not a reset link');
    Db::pdo()->exec('UPDATE customer_links SET expires_at = NOW() - INTERVAL 1 MINUTE');
    same(410, accountPost("/account/finish/$last", ['name' => 'Cy', 'password' => CUSTOMER_PW])->status, 'expired');
    Mailer::$outbox = [];
    for ($i = 0; $i < 25; $i++) {
        EmailLinks::request('register', "p$i@example.test", '198.51.100.7');
    }
    same(20, count(Mailer::$outbox), '20 an hour per address');
});

check('ACCOUNT: a new password, by link or from the account, signs out every other session', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    registerCustomer();
    $other = $_SESSION;
    newVisitor();
    accountPost('/account/forgot', ['email' => 'ana@example.test']);
    $t = linkFromEmail('reset');
    same(422, accountPost("/account/reset/$t", ['password' => 'short'])->status);
    same(303, accountPost("/account/reset/$t", ['password' => 'second-password-22'])->status);
    same(410, accountPost("/account/reset/$t", ['password' => 'third-password-333'])->status, 'works once');
    $_SESSION = $other;
    same(null, CustomerAuth::user(), 'the old session is signed out');
    same(422, customerSignIn()->status, 'the old password stops working');
    same(303, customerSignIn('ana@example.test', 'second-password-22')->status);
    $other = $_SESSION;
    same(422, accountPost('/account/password', ['current' => 'wrong-password-1', 'password' => 'fourth-password-4'])->status);
    same(303, accountPost('/account/password', ['current' => 'second-password-22', 'password' => 'fourth-password-4'])->status);
    truthy(CustomerAuth::user() !== null, 'this browser stays signed in');
    $_SESSION = $other;
    same(null, CustomerAuth::user(), 'others are signed out');
    same(2, count(auditRows('customer.new_password')));
});

check('SEPARATION: a customer is refused on every team route, and a team member is not a customer', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $id = registerCustomer();
    Users::create('Mika', 'mika@tto.test', 'owner-password-123', 'owner'); // the same id number as the customer
    same(1, $id);
    $n = 0;
    foreach (App::router()->routes() as $r) {
        if ($r['permission'] !== null) {
            $path = samplePath($r['pattern']);
            $res = $r['method'] === 'GET' ? get($path) : post($path, ['x' => '1']);
            truthy($res->status === 303 && str_starts_with($res->headers['Location'], '/team/login'), "customer at $path");
            $n++;
        }
    }
    same(null, Auth::user());
    teamSignIn('mika@tto.test', 'owner-password-123');
    same(null, CustomerAuth::user());
    foreach (App::router()->routes() as $r) {
        if ($r['customer']) {
            $res = $r['method'] === 'GET' ? get($r['pattern']) : post($r['pattern'], ['x' => '1']);
            truthy($res->status === 303 && str_starts_with($res->headers['Location'], '/account/login'), "team member at {$r['pattern']}");
        }
    }
    echo "          $n team routes refuse a signed-in customer\n";
});

check("ORDERS: a member's order is saved to their account only; guests order as before", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $bea = registerCustomer('bea@example.test', ['name' => 'Bea Cruz']);
    $ana = registerCustomer();
    Clock::fix(manila('2026-12-01 08:02'));
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    truthy(str_contains(get('/order')->body, 'value="Ana Reyes"') && str_contains(get('/order')->body, 'value="0917 123 4567"'), 'checkout is filled in');
    Cart::clear();
    $o = placeAs('Ana Reyes');
    same($ana, (int) $o['customer_id']);
    $b = get('/account')->body;
    truthy(str_contains($b, $o['order_number']) && str_contains($b, '2 × Butter Croissant'), 'in the history');
    customerSignIn('bea@example.test');
    truthy(!str_contains(get('/account')->body, $o['order_number']), "not in someone else's");
    same([], Customers::orders($bea));
    newVisitor();
    $g = placeAs('Guest');
    same(null, $g['customer_id'], 'guest checkout needs no account');
    Clock::fix(null);
});

check("ORDERS: a customer who was signed out meanwhile is asked, and never becomes a guest without a word", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $ana = registerCustomer();
    Clock::fix(manila('2026-12-01 08:02'));
    Cart::add(pid('Butter Croissant'), null, [], 1, '');
    truthy(str_contains(get('/order')->body, 'name="account" value="1"'), 'the page says that the order goes to the account');
    Customers::setPassword($ana, 'changed-on-another-phone-1');
    $before = orderCount();
    $r = accountPost('/order', checkoutForm(['account' => '1']));
    truthy($r->status === 422 && str_contains($r->body, 'You were signed out, so your order wasn&#039;t sent.'), 'refused, and it says why');
    same($before, orderCount(), 'nothing saved');
    truthy(!str_contains($r->body, 'name="account"') && str_contains($r->body, 'Sign in</a> to save this order'), 'the page is now a guest page');
    same(303, accountPost('/order', checkoutForm())->status, 'sending it again as a guest works');
    same(null, Db::pdo()->query('SELECT customer_id FROM orders ORDER BY id DESC LIMIT 1')->fetchColumn());
    $o = placeAs('Guest');
    truthy(str_contains(get('/order')->body, $o['order_number']), 'their own order');
    customerSignIn('ana@example.test', 'changed-on-another-phone-1');
    $mine = placeAs('Ana Reyes');
    truthy(str_contains(get('/order')->body, $mine['order_number']), 'the order of the account');
    accountPost('/account/logout');
    truthy(!str_contains(get('/order')->body, $mine['order_number']), 'after signing out, the page no longer points to an order of the account');
    Clock::fix(null);
});

check('DETAILS: changing them, news consent dated, and deleting the account keeps only order totals', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $id = registerCustomer();
    $row = static fn () => Db::pdo()->query("SELECT * FROM customers WHERE id = $id")->fetch();
    Db::pdo()->exec("UPDATE customers SET marketing_changed_at = '2026-01-01 00:00:00'");
    accountPost('/account/details', ['name' => 'Ana R', 'phone' => '']);
    same(['Ana R', null, '2026-01-01 00:00:00'], [$row()['name'], $row()['phone'], $row()['marketing_changed_at']], 'consent date only moves when consent changes');
    accountPost('/account/messages/choices', ['wording' => \Tto\Customer\Consent::version('messages_page'), 'shown' => 'points_messages', 'points_messages' => '1', 'news_by_email' => '1']);
    truthy((int) $row()['marketing_opt_in'] === 1 && $row()['marketing_changed_at'] > '2026-01-02', 'consent dated');

    $done = placeAs('Ana Reyes');
    $open = placeAs('Ana Reyes');
    Clock::fix(null);
    Db::pdo()->exec("UPDATE orders SET status = 'picked_up' WHERE id = " . (int) $done['id']);
    Db::pdo()->exec('UPDATE order_status_history SET changed_at = NOW() - INTERVAL 40 DAY');
    Orders::removeOldCustomerDetails();
    same('Ana Reyes', Orders::findByToken($done['public_token'])['customer_name'], "a member's order keeps its details while the account is open");
    same(422, accountPost('/account/delete', ['delete_password' => 'wrong-password-1'])->status);
    truthy($row() !== false, 'not deleted with a wrong password');
    same(303, accountPost('/account/delete', ['delete_password' => CUSTOMER_PW])->status);
    same(false, $row());
    same(null, CustomerAuth::user());
    $d = Orders::findByToken($done['public_token']);
    same(['Removed', 'Removed', '', '', (int) $done['total'], null], [$d['customer_name'], $d['customer_phone'], $d['note'], $d['items'][0]['note'], (int) $d['total'], $d['customer_id']]);
    same('Ana Reyes', Orders::findByToken($open['public_token'])['customer_name'], 'an order still being made keeps the name for pickup');
    foreach (['customer_links', 'customer_attempts'] as $t) {
        same(0, (int) Db::pdo()->query("SELECT COUNT(*) FROM $t WHERE email = 'ana@example.test'")->fetchColumn(), $t);
    }
    $log = json_encode(Db::pdo()->query('SELECT * FROM audit_logs')->fetchAll());
    truthy(count(auditRows('customer.deleted')) === 1 && !str_contains($log, 'Ana') && !str_contains($log, 'example.test'), 'recorded without personal details');
});

check('D7: notice after 23 months, closed 30 days later; signing in cancels it; no notice sent, no closing', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $old = registerCustomer('old@example.test');
    $back = registerCustomer('back@example.test');
    registerCustomer('new@example.test');
    Db::pdo()->exec("UPDATE customers SET last_login_at = NOW() - INTERVAL 24 MONTH + INTERVAL 31 DAY WHERE id IN ($old, $back)");
    Mailer::$outbox = [];
    same(['notified' => 0, 'closed' => 0, 'tried' => 0], Customers::closeInactive(), 'a day too early');
    Db::pdo()->exec("UPDATE customers SET last_login_at = NOW() - INTERVAL 25 MONTH WHERE id IN ($old, $back)");
    Mailer::$outbox = null; // email isn't set up here, so sending fails
    $log = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    same(['notified' => 0, 'closed' => 0, 'tried' => 2], Customers::closeInactive(), 'nothing closes without a sent notice');
    ini_set('error_log', (string) $log);
    Mailer::$outbox = [];
    same(['notified' => 2, 'closed' => 0, 'tried' => 2], Customers::closeInactive());
    same(['notified' => 0, 'closed' => 0, 'tried' => 0], Customers::closeInactive(), 'one notice each');
    Db::pdo()->exec('UPDATE customers SET closing_notice_at = NOW() - INTERVAL 31 DAY WHERE closing_notice_at IS NOT NULL');
    same(303, customerSignIn('back@example.test')->status);
    Users::create('Mika', 'mika@tto.test', 'owner-password-123', 'owner');
    teamSignIn('mika@tto.test', 'owner-password-123'); // the cleanup runs here
    same(['back@example.test', 'new@example.test'], Db::pdo()->query('SELECT email FROM customers ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
});

check('PAGES: account pages have one heading, CSRF on every form, noindex, and nothing the CSP blocks', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $test = static function (string $p): void {
        $r = get($p);
        same(200, $r->status, $p);
        same(1, substr_count($r->body, '<h1'), "$p h1");
        same(substr_count($r->body, '<form'), substr_count($r->body, 'name="_csrf"'), "$p CSRF");
        truthy(str_contains($r->body, 'content="noindex, nofollow"'), "$p noindex");
        truthy(!preg_match('/\s(style|on[a-z]+)="/', $r->body), "$p CSP");
    };
    newVisitor();
    array_map($test, ['/account', '/account/login', '/account/register', '/account/forgot', '/privacy']);
    registerCustomer();
    array_map($test, ['/account', '/account/details']);
    truthy(str_contains(get('/privacy')->body, 'Draft.'), 'the privacy text is marked as a draft');
});
