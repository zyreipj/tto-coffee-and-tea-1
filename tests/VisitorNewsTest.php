<?php
declare(strict_types=1);

// DineFlow Phase 8, Part C: news and emails (docs/modules/MESSAGES.md, "News", "The choices", "Emails"). Uses dayIs(), dayEnds(),
// workWhile() (VisitorReferralTest), messagesOf(), moveTo() (VisitorMessageTest), campaignOn(), addStickers() (VisitorStickerTest),
// givePoints() (VisitorRewardTest), pointsSession(), pointRules(), pointsCustomer() (VisitorPointsTest), workElsewhere() (VisitorOrderTest),
// asRole(), aKey() (VisitorVoidTest) and the helpers listed there. No email leaves this computer: they are collected in
// Mailer::$outbox, or taken by tests/mail-server.php.

use Tto\App;
use Tto\Audit\ActivityLog;
use Tto\Auth\Auth;
use Tto\Clock;
use Tto\Config;
use Tto\Customer\Consent;
use Tto\Customer\CustomerAuth;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Http\Request;
use Tto\Loyalty\LoyaltyService;
use Tto\Mail\Deliveries;
use Tto\Mail\Mailer;
use Tto\Message\Messages;
use Tto\Message\Reminders;
use Tto\Migrator;
use Tto\News\News;
use Tto\Report\Messages as MessagesReport;
use Tto\Report\Period;

/** The owner is signed in, points are on, and optional emails too unless told otherwise. @return array{0:int, 1:int} owner and Ana */
function newsSession(bool $emails = true, string $at = '2026-12-01 10:00'): array
{
    [$me, $ana] = pointsSession();
    asRole($me, 'owner');
    dayIs($at);
    Mailer::$outbox = [];
    Mailer::$connect = null;
    $emails && same(true, Deliveries::switch(true, $me)['ok']);
    return [$me, $ana];
}

function newsEnds(): void
{
    Mailer::$outbox = null;
    Mailer::$connect = null;
    foreach (['HOST', 'USER', 'PASS', 'FROM'] as $k) {
        Config::set("MAIL_$k", '');
    }
    dayEnds();
}

/** @param array<string,string> $with */
function publishNews(int $me, array $with = []): int
{
    $v = News::validate($with + ['title' => 'Slow Sundays', 'body' => 'Every Sunday we open an hour later. Pour-over is ready from 9 AM.', 'last_day' => '2026-12-31']);
    same([], $v['errors']);
    return News::publish($v['data'], aKey(), $me)['id'];
}

/** Customers who chose news by email when they registered. @return list<int> */
function newsReaders(int $n): array
{
    return array_map(static fn (int $i): int => Customers::create("reader$i@example.test", ['name' => "Reader $i", 'phone' => '', 'marketing' => true], CUSTOMER_PW), range(1, $n));
}

/** @param list<string> $choices on, the others off */
function wants(int $customer, array $choices): void
{
    Consent::set($customer, array_map(static fn (string $c): bool => in_array($c, $choices, true), array_combine(array_keys(Consent::CHOICES), array_keys(Consent::CHOICES))), 'messages_page');
}

/** @return array<string,int> how many emails are in each state, without the empty ones */
function emailStates(): array
{
    return array_map('intval', Db::pdo()->query('SELECT state, COUNT(*) FROM email_deliveries GROUP BY state ORDER BY CAST(state AS CHAR)')->fetchAll(PDO::FETCH_KEY_PAIR));
}

/** Emails now go to an imitated mail server. @return array{0:int, 1:callable(): list<array{to:string, email:string}>, 2:callable(): int} its port, stop it and get what it took, and how often it was called */
function mailServer(string $how): array
{
    $file = tempnam(sys_get_temp_dir(), 'tto');
    $p = proc_open([PHP_BINARY, __DIR__ . '/mail-server.php', $how, $file], [['pipe', 'r'], ['pipe', 'w'], ['file', $file . '.log', 'w']], $pipes);
    $port = (int) fgets($pipes[1]);
    foreach (['HOST' => 'mail.example.test', 'USER' => 'u', 'PASS' => 'p', 'FROM' => 'cafe@example.test'] as $k => $v) {
        Config::set('MAIL_' . $k, $v);
    }
    Mailer::$connect = static fn (int $wait) => @stream_socket_client("tcp://127.0.0.1:$port", $no, $why, $wait);
    Mailer::$outbox = null;
    $calls = static fn (): int => is_file("$file.calls") ? count(file("$file.calls")) : 0;
    return [$port, static function () use ($p, $file): array {
        proc_terminate($p);
        proc_close($p);
        $took = array_map(static fn (string $l): array => json_decode($l, true), file($file, FILE_IGNORE_NEW_LINES));
        foreach (['', '.log', '.calls'] as $end) {
            @unlink($file . $end);
        }
        Mailer::$outbox = [];
        Mailer::$connect = null;
        return $took;
    }, $calls];
}

function undoNews(): void
{
    foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . '/scripts/undo/0032_create_news.sql')) as $sql) {
        Db::pdo()->exec($sql);
    }
}

/** Every insert into this table fails while $try runs. */
function whileBroken(string $table, callable $try): void
{
    Db::pdo()->exec("CREATE TRIGGER test_broken BEFORE INSERT ON $table FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'broken on purpose'");
    $failed = false;
    try {
        $try();
    } catch (PDOException) {
        $failed = true;
    } finally {
        Db::pdo()->exec('DROP TRIGGER test_broken');
    }
    same(true, $failed, "the change failed with $table");
}

function choicesForm(array $on, string $shown, ?string $wording = null): \Tto\Http\Response
{
    return accountPost('/account/messages/choices', array_fill_keys($on, '1') + ['shown' => $shown, 'wording' => $wording ?? Consent::version('messages_page')]);
}

check('NEWS UPGRADE: every new choice and the café\'s emails start off, earlier answers about news by email stay, and undo removes only this part', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession(false);
    [$ben] = newsReaders(1);
    $rest = static fn (): array => array_map(static fn (string $t): array => Db::pdo()->query("SELECT * FROM $t")->fetchAll(), ['orders', 'loyalty_accounts', 'loyalty_transactions', 'team' => 'users']);
    $answers = static fn (): array => Db::pdo()->query('SELECT id, marketing_opt_in, marketing_changed_at, points_messages FROM customers ORDER BY id')->fetchAll();
    givePoints($ana, $me, 10);
    [$was, $said] = [$rest(), $answers()];
    $may = static fn (): array => Db::pdo()->query("SELECT r.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE rp.permission_code = 'news.manage'")->fetchAll(PDO::FETCH_COLUMN);
    same([false, ['owner']], [Deliveries::isOn(), $may()], 'off, and for the owner only');
    foreach ([1, 2] as $time) {
        Deliveries::switch(true, $me);
        wants($ana, ['points_messages', 'news_in_account']);
        News::email(publishNews($me), $me);
        Reminders::make($ana);
        undoNews();
        $left = Db::pdo()->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('news', 'email_deliveries', 'consent_changes')")->fetchAll(PDO::FETCH_COLUMN);
        same([[], [], 0, 0], [$left, $may(), countOf("notifications WHERE kind = 'news'"), countOf("settings WHERE name = 'optional_emails'")], "undone, time $time");
        same([$was, $said], [$rest(), $answers()], 'the rest is as it was');
        same(['0032_create_news.sql'], (new Migrator(Db::pdo(), TTO_PUBLIC . '/migrations'))->migrate());
        \Tto\Settings::get('optional_emails', '0');
        same([['points_messages' => true, 'news_in_account' => false, 'news_by_email' => false, 'reminder_emails' => false], ['points_messages' => true, 'news_in_account' => false, 'news_by_email' => true, 'reminder_emails' => false]],
            [Consent::of($ana), Consent::of($ben)], "upgraded again, time $time");
        same([$said, '0', ['owner']], [$answers(), Db::pdo()->query("SELECT value FROM settings WHERE name = 'optional_emails'")->fetchColumn(), $may()]);
    }
    newsEnds();
});

check('NEWS ROLES: every page and form is for the owner; the report for who may see reports; the stop page for everyone', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me] = newsSession();
    $n = publishNews($me);
    $forms = ['/admin/news' => ['title' => 'x', 'body' => 'y', 'last_day' => '2026-12-31', 'key' => aKey(), 'step' => 'publish'], '/admin/news/emails' => ['on' => '0'], "/admin/news/$n/end" => [], "/admin/news/$n/email" => [], "/admin/news/$n/send" => []];
    foreach (['manager', 'cashier', 'kitchen', 'staff'] as $role) {
        if (countOf("roles WHERE code = '$role'") === 0) {
            continue;
        }
        asRole($me, $role);
        same([403, 403], [get('/admin/news')->status, get("/admin/news/$n")->status], $role);
        foreach ($forms as $path => $post) {
            same(403, staffPost($path, $post)->status, "$role: $path");
        }
        same($role === 'manager' ? 200 : 403, get('/admin/reports/messages')->status, "$role: the report");
        same(false, str_contains(get('/admin')->body, 'href="/admin/news"'), "$role: no link");
    }
    asRole($me, 'owner');
    same([200, 200, 200], [get('/admin/news')->status, get("/admin/news/$n")->status, get('/admin/reports/messages')->status], 'owner');
    same([404, 404, 404], [get('/admin/news/999')->status, staffPost('/admin/news/999/send', [])->status, staffPost('/admin/news/999/end', [])->status], 'no such news');
    foreach ($forms as $path => $post) {
        same(403, post($path, $post, false)->status, "$path without the form's key");
    }
    customerSignIn();
    foreach (['a customer' => null, 'signed out' => newVisitor(...)] as $who => $do) {
        $do && $do();
        same([303, 303], [get('/admin/news')->status, get('/admin/reports/messages')->status], $who);
        get('/account/login');
        foreach ($forms as $path => $f) {
            same(303, post($path, $f)->status, "$who: $path");
        }
    }
    same([1, true, 'showing', 0], [countOf('news'), Deliveries::isOn(), News::find($n)['state'], countOf('email_deliveries')], 'nothing changed');
    newsEnds();
});

check('WRITING NEWS: checked before publishing, once per form, never changed, and without anybody\'s details', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me] = newsSession(false);
    foreach (['title' => ['', str_repeat('x', 61), 'Write to cafe@example.test'], 'body' => ['', str_repeat('é', 301), 'Text 0917 123 4567', 'Call +63 917 123 4567', 'Call (0917) 123-4567', 'Ref 1234567890', 'ana@example.test won'], 'last_day' => ['', '2026-11-30', '2027-12-02', '2026-13-01', 'soon']] as $field => $bad) {
        foreach ($bad as $value) {
            $v = News::validate([$field => $value] + ['title' => 'A', 'body' => 'B', 'last_day' => '2026-12-01']);
            same([$field], array_keys($v['errors']), "$field: $value");
        }
    }
    $good = News::validate(['title' => "  Holiday\r\n hours ", 'body' => str_repeat('é', 270) . ' ₱200, 7 AM - 10 PM, 24-26 Dec', 'last_day' => '2027-12-01']);
    same([[], 'Holiday hours'], [$good['errors'], $good['data']['title']], 'spaces and lines become one space');
    same(['title', 'body', 'last_day'], array_keys(News::validate(['title' => ['a'], 'body' => "\xff"])['errors']), 'not text at all');
    $f = ['title' => 'Slow <b>Sundays</b>', 'body' => 'We open "later".', 'last_day' => '2026-12-01', 'key' => aKey()];
    $r = staffPost('/admin/news', $f + ['step' => 'check']);
    same([200, 0, true, true], [$r->status, countOf('news'), str_contains($r->body, 'Slow &lt;b&gt;Sundays&lt;/b&gt;'), str_contains($r->body, 'value="publish"')], 'first shown, not saved');
    same([200, 0, true], [($r = staffPost('/admin/news', $f + ['step' => 'change']))->status, countOf('news'), str_contains($r->body, 'id="n-title"')], 'back to the form');
    same([422, 0], [staffPost('/admin/news', ['title' => ''] + $f + ['step' => 'publish'])->status, countOf('news')]);
    same([200, 0], [staffPost('/admin/news', ['key' => 'x', 'step' => 'publish'] + $f)->status, countOf('news')], 'without its one-time key it is shown again');
    $first = staffPost('/admin/news', $f + ['step' => 'publish']);
    $again = staffPost('/admin/news', $f + ['step' => 'publish']);
    same([303, $first->headers['Location'], 1, 1], [$again->status, $again->headers['Location'], countOf('news'), count(auditRows('news.published'))], 'sent twice');
    truthy(str_contains(get(substr($first->headers['Location'], (int) strpos($first->headers['Location'], '/admin')))->body, 'already published'), 'said so');
    $key = aKey();
    $second = workWhile(static fn () => News::publish(['title' => 'Twice', 'body' => 'Sent twice.', 'last_day' => '2026-12-31'], $key, $me), ['news' => 'publish', 'key' => $key, 'user' => $me]);
    same([2, News::all()[0]['id'], 'This news is already published.'], [countOf('news'), $second['id'], $second['message']], 'sent twice at the same moment');
    whileBroken('audit_logs', static fn () => publishNews($me));
    same(2, countOf('news'), 'no news without its record');
    $id = News::all()[1]['id'];
    whileBroken('audit_logs', static fn () => News::end($id, $me));
    same('showing', News::find($id)['state'], 'not ended without its record');
    staffPost("/admin/news/$id/end", []);
    staffPost("/admin/news/$id/end", []);
    same(['ended', 1], [News::find($id)['state'], count(auditRows('news.ended'))], 'ended once');
    newsEnds();
});

check('NEWS IN THE ACCOUNT: only for who chose it, new once, gone after its last day in Manila or when it is ended', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession(false);
    $n = publishNews($me, ['title' => 'Slow <Sundays>', 'last_day' => '2026-12-03']);
    $page = static function (): string {
        Auth::reset();
        return get('/account/messages')->body;
    };
    customerSignIn();
    same([false, 0, 0], [str_contains($page(), 'Slow &lt;Sundays&gt;'), Messages::unread($ana), countOf("notifications WHERE kind = 'news'")], 'not chosen');
    same(303, choicesForm(['points_messages', 'news_in_account'], 'points_messages')->status);
    Reminders::make($ana);
    same(1, Messages::unread($ana), 'counted in the menu');
    get('/account/messages');
    same(0, Messages::unread($ana), 'read');
    $b = $page();
    same([true, false], [str_contains($b, 'Slow &lt;Sundays&gt;'), str_contains($b, 'There is news from')], 'at the top, not also in the list');
    same([1, 1], [preg_match('/<li><div><p class="no-mb"><b>Slow/', $b), countOf("notifications WHERE kind = 'news'")], 'not new any more');
    foreach (['2026-12-03 23:59:59' => true, '2026-12-04 00:00:00' => false, '2026-12-03 12:00' => true] as $at => $there) {
        dayIs($at);
        same($there, str_contains($page(), 'Slow &lt;Sundays&gt;'), $at);
    }
    choicesForm(['points_messages'], 'points_messages,news_in_account');
    same(false, str_contains($page(), 'Slow &lt;Sundays&gt;'), 'switched off');
    choicesForm(['points_messages', 'news_in_account'], 'points_messages');
    same([true, 0], [str_contains($page(), 'Slow &lt;Sundays&gt;'), Messages::unread($ana)], 'on again: there, and not new again');
    $later = publishNews($me, ['title' => 'Later']);
    Reminders::make($ana);
    same(1, Messages::unread($ana));
    News::end($later, $me);
    News::end($n, $me);
    same([0, []], [Messages::unread($ana), Messages::news($ana)], 'ended: not shown, and not counted');
    same(false, str_contains($page(), 'News from'));
    newsEnds();
});

check('THE CHOICES: separate, off until ticked, only what was changed, and each change kept with time, place and words', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession(false);
    customerSignIn();
    $b = get('/account/messages')->body;
    preg_match_all('/name="([a-z_]+)" value="1"( checked)?/', $b, $m);
    same([array_keys(Consent::CHOICES), [' checked', '', '', '']], [$m[1], $m[2]], 'only points messages start on');
    truthy(str_contains($b, "isn't sending news or reminder emails right now") || str_contains($b, 'sending news or reminder emails right now'), 'says that emails are off');
    $kept = static fn (): array => Db::pdo()->query("SELECT choice, is_on, place, wording, changed_at FROM consent_changes WHERE customer_id = $ana ORDER BY id")->fetchAll(PDO::FETCH_NUM);
    dayIs('2026-12-02 08:15');
    choicesForm(['points_messages', 'reminder_emails'], 'points_messages');
    [$label, $hint] = Consent::WORDS['messages_page']['reminder_emails'];
    same([['reminder_emails', 1, 'messages_page', "$label. $hint", '2026-12-02 08:15:00']], $kept(), 'one change, one record');
    foreach ([$label, $hint] as $shown) {
        truthy(str_contains($b, e($shown)), 'the words that were shown');
    }
    choicesForm(['points_messages', 'reminder_emails'], 'points_messages');
    same(1, count($kept()), 'sent twice');
    choicesForm(['points_messages', 'news_by_email'], 'points_messages', 'other-words');
    same([1, false], [count($kept()), Consent::of($ana)['news_by_email']], 'the words changed meanwhile: nothing saved');
    // A page opened while an email was still on, and stopped from the email since
    choicesForm(['points_messages', 'news_by_email'], 'points_messages,reminder_emails');
    same(['points_messages' => true, 'news_in_account' => false, 'news_by_email' => true, 'reminder_emails' => false], Consent::of($ana));
    Consent::set($ana, ['news_by_email' => false], 'stop_link');
    choicesForm(['points_messages', 'news_by_email', 'news_in_account'], 'points_messages,news_by_email');
    same(['points_messages' => true, 'news_in_account' => true, 'news_by_email' => false, 'reminder_emails' => false], Consent::of($ana), 'an old page does not switch it on again');
    accountPost('/account/details', ['name' => 'Ana', 'phone' => '', 'marketing' => '1', 'reminder_emails' => '1']);
    same([false, false], [Consent::of($ana)['news_by_email'], Consent::of($ana)['reminder_emails']], '"Your details" changes no choice');
    $n = count($kept());
    whileBroken('consent_changes', static fn () => Consent::set($ana, ['news_by_email' => true], 'messages_page'));
    same([$n, false], [count($kept()), Consent::of($ana)['news_by_email']], 'no choice without its record');
    // Registering
    $ben = registerCustomer('ben@example.test', ['marketing' => '1', 'wording' => Consent::version('registering')]);
    same(['points_messages' => true, 'news_in_account' => false, 'news_by_email' => true, 'reminder_emails' => false], Consent::of($ben), 'the box is about email only');
    same('registering', Db::pdo()->query("SELECT place FROM consent_changes WHERE customer_id = $ben")->fetchColumn());
    $cy = registerCustomer('cy@example.test');
    same([false, 0], [Consent::of($cy)['news_by_email'], countOf("consent_changes WHERE customer_id = $cy")], 'not ticked');
    newVisitor();
    Mailer::$outbox = [];
    accountPost('/account/register', ['email' => 'dee@example.test']);
    $r = accountPost('/account/finish/' . linkFromEmail('finish'), ['name' => 'Dee', 'phone' => '', 'password' => CUSTOMER_PW, 'marketing' => '1', 'wording' => 'other']);
    same([422, 0], [$r->status, countOf("customers WHERE email = 'dee@example.test'")], 'other words than the page has now');
    Customers::delete($ben, 'customer');
    same(0, countOf("consent_changes WHERE customer_id = $ben"), 'gone with the account');
    newsEnds();
});

check('THE STOP LINK: opening it changes nothing, the button works at once without signing in, and it never says whose it is', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    wants($ana, ['news_by_email', 'reminder_emails']);
    News::email(publishNews($me), $me);
    Deliveries::sendNews(1);
    $link = Mailer::$outbox[0]['stop'];
    $path = (string) parse_url($link, PHP_URL_PATH);
    truthy((bool) preg_match('#^/stop-emails/n[0-9a-f]{32}$#', $path), $path);
    News::email(publishNews($me, ['title' => 'Next']), $me);
    newVisitor();
    foreach (['GET', 'HEAD', 'GET'] as $method) { // as mail programs do
        Auth::reset();
        $r = App::handle(new Request($method, $path));
        same([200, 'no-store, private', 'no-referrer'], [$r->status, $r->headers['Cache-Control'], $r->headers['Referrer-Policy']], $method);
        same([true, 1], [Consent::of($ana)['news_by_email'], countOf("email_deliveries WHERE state = 'waiting'")], "$method changes nothing");
    }
    $b = get($path)->body;
    foreach (['Ana', 'Reyes', 'ana@example.test', '0917'] as $private) {
        same(false, str_contains(withoutCodes($b), $private), "doesn't show $private");
    }
    truthy(str_contains($b, 'noindex'), 'not for search engines');
    same(403, post($path, [], false)->status, 'not from another website');
    same(true, Consent::of($ana)['news_by_email']);
    same([303, true, false, 0], [post($path)->status, Consent::of($ana)['reminder_emails'], Consent::of($ana)['news_by_email'], countOf("email_deliveries WHERE state = 'waiting'")], 'stopped, with the waiting email; the other kind stays');
    truthy(str_contains(get($path)->body, 'News emails are stopped'), 'said so');
    same([303, 1], [post($path)->status, countOf("consent_changes WHERE place = 'stop_link'")], 'used twice');
    same(true, workWhile(static fn () => Consent::set($ana, ['reminder_emails' => false], 'stop_link'), ['choose' => $ana, 'set' => ['reminder_emails' => false], 'place' => 'stop_link'])['changed'] === [], 'two buttons at the same moment');
    same(2, countOf("consent_changes WHERE place = 'stop_link'"));
    $unknown = get('/stop-emails/n' . str_repeat('0', 32));
    Customers::delete($ana, 'customer');
    $gone = get($path);
    same([404, 404, 404, 404], [$unknown->status, $gone->status, post($path)->status, get('/stop-emails/nope')->status], 'unknown or deleted');
    $strip = static fn (string $b): string => (string) preg_replace('/name="_csrf[^>]+>|nonce="[^"]+"|[0-9a-f]{32,}/', '', $b);
    same($strip($unknown->body), $strip($gone->body), 'an unknown link and a deleted account look the same');
    newsEnds();
});

check('EMAILS ARE OFF for the café until the owner switches them on, which needs a mailbox; off again stops at once', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me] = newsSession(false);
    newsReaders(2);
    $n = publishNews($me);
    staffPost("/admin/news/$n/email", []);
    same([0, null], [countOf('email_deliveries'), News::find($n)['emailed_at']], 'off: nothing on the list');
    Mailer::$outbox = null; // no mailbox in the settings
    $r = staffPost('/admin/news/emails', ['on' => '1']);
    same([303, false, 0], [$r->status, Deliveries::isOn(), count(auditRows('news.emails_switched'))]);
    truthy(str_contains(get('/admin/news')->body, 'no mailbox yet'), 'said so');
    Mailer::$outbox = [];
    staffPost('/admin/news/emails', ['on' => '1']);
    staffPost('/admin/news/emails', ['on' => '1']);
    same([true, 1], [Deliveries::isOn(), count(auditRows('news.emails_switched'))], 'on, recorded once');
    staffPost("/admin/news/$n/email", []);
    staffPost("/admin/news/$n/email", []);
    same([2, 1], [countOf('email_deliveries'), count(auditRows('news.emailed'))], 'on the list once');
    same(0, count(Mailer::$outbox), 'nothing is sent by that');
    staffPost('/admin/news/emails', ['on' => '0']);
    $r = json_decode(staffPost("/admin/news/$n/send", ['json' => '1'])->body, true);
    same([0, 0, 2, false], [count(Mailer::$outbox), $r['sent'], $r['left'], $r['more']], 'off: the waiting ones stay unsent');
    whileBroken('audit_logs', static fn () => Deliveries::switch(true, $me));
    same('0', Db::pdo()->query("SELECT value FROM settings WHERE name = 'optional_emails'")->fetchColumn(), 'not switched without its record');
    newsEnds();
});

check('NEWS BY EMAIL: in groups of 10, once for each customer, and not for who stopped, left, or after the news ended', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    $readers = newsReaders(14);
    $n = publishNews($me);
    whileBroken('audit_logs', static fn () => News::email($n, $me));
    same([0, null], [countOf('email_deliveries'), News::find($n)['emailed_at']], 'no list without its record');
    truthy(str_contains(News::email($n, $me)['message'], '14 emails'), 'Ana did not choose it');
    same([], array_filter(Db::pdo()->query('SELECT * FROM email_deliveries LIMIT 1')->fetch(), static fn (mixed $v): bool => is_string($v) && str_contains($v, '@')), 'no address on the list');
    $r = json_decode(staffPost("/admin/news/$n/send", ['json' => '1'])->body, true);
    same([10, 4, true, 10], [$r['sent'], $r['left'], $r['more'], count(Mailer::$outbox)], 'the first group');
    $m = Mailer::$outbox[0];
    same(['Slow Sundays', 'Hi,', 1], [$m['subject'], strtok($m['text'], "\n"), substr_count($m['text'], $m['stop'])]);
    same(false, str_contains($m['text'], 'Reader'), 'no name');
    truthy(max(array_map('strlen', explode("\n", $m['text']))) < 200, 'short lines');
    Consent::set($readers[10], ['news_by_email' => false], 'messages_page');
    Customers::delete($readers[11], 'customer');
    same(303, staffPost("/admin/news/$n/send", [])->status, 'without JavaScript');
    same([12, ['dropped' => 1, 'sent' => 12]], [count(array_unique(array_column(Mailer::$outbox, 'to'))), emailStates()], 'the other two');
    staffPost("/admin/news/$n/send", []);
    Consent::set($readers[10], ['news_by_email' => true], 'messages_page');
    staffPost("/admin/news/$n/email", []);
    staffPost("/admin/news/$n/send", []);
    same(12, count(Mailer::$outbox), 'never again, also after choosing it again');
    Customers::delete($readers[0], 'customer');
    same([12, 1], [emailStates()['sent'], countOf("email_deliveries WHERE customer_id IS NULL AND state = 'sent'")], 'a deleted account stays only as a number');
    // The last day
    $late = publishNews($me, ['title' => 'Late', 'last_day' => '2026-12-05']);
    News::email($late, $me);
    dayIs('2026-12-05 23:59:58');
    same(10, Deliveries::sendNews($late)['sent'], 'on the last day');
    dayIs('2026-12-06 00:00:00');
    same([0, 0], [Deliveries::sendNews($late)['sent'], Deliveries::ofNews($late)['waiting']], 'after midnight in Manila');
    $ended = publishNews($me, ['title' => 'Ended']);
    News::email($ended, $me);
    $was = count(Mailer::$outbox);
    truthy(str_contains(News::end($ended, $me)['message'], 'not sent'), 'said so');
    same([0, $was, false], [Deliveries::sendNews($ended)['sent'], count(Mailer::$outbox), News::email($ended, $me)['ok']], 'ended first');
    newsEnds();
});

check('TWO AT ONCE: two screens send each email once, a stop is respected to the last moment, and an order never waits for the mail server', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    $readers = newsReaders(12);
    $n = publishNews($me);
    $twice = workWhile(static fn () => News::email($n, $me), ['news' => 'email', 'id' => $n, 'user' => $me]);
    same([12, 1, true], [countOf('email_deliveries'), count(auditRows('news.emailed')), str_contains($twice['message'], 'already')], 'put on the list twice at once');
    [$port, $stop] = mailServer('ok');
    [$a, $b] = [startWorker(['news' => 'send', 'id' => $n, 'user' => $me, 'mail' => $port, 'at' => '2026-12-01 10:00']), startWorker(['news' => 'send', 'id' => $n, 'user' => $me, 'mail' => $port, 'at' => '2026-12-01 10:00'])];
    [$a, $b] = [$a(), $b()];
    $to = array_column($stop(), 'to');
    sort($to);
    same([12, 12, 12, ['sent' => 12]], [$a['sent'] + $b['sent'], count($to), count(array_unique($to)), emailStates()], 'each customer once');
    // A stop, an ended news and a deleted account that come first
    foreach (['stopped' => static fn () => Consent::set($readers[0], ['news_by_email' => false], 'stop_link'), 'ended' => static fn (int $id) => News::end($id, $me), 'deleted' => static fn () => Customers::delete($readers[1], 'customer')] as $what => $first) {
        Db::pdo()->exec('DELETE FROM email_deliveries');
        $id = publishNews($me, ['title' => $what]);
        News::email($id, $me);
        $only = $readers[['stopped' => 0, 'deleted' => 1, 'ended' => 3][$what]];
        Db::pdo()->exec("DELETE FROM email_deliveries WHERE customer_id <> $only");
        $r = workWhile(static fn () => $first($id), ['news' => 'send', 'id' => $id, 'user' => $me, 'at' => '2026-12-01 10:00']);
        same([[], 0], [$r['to'], $r['sent']], "$what while the email was about to go");
        same(0, countOf("email_deliveries WHERE state IN ('sending', 'sent', 'waiting')"), $what);
    }
    // The mail server is slow: meanwhile everything else goes on
    Db::pdo()->exec('DELETE FROM email_deliveries');
    $id = publishNews($me, ['title' => 'Slow']);
    News::email($id, $me);
    $slow = $readers[2];
    Db::pdo()->exec("DELETE FROM email_deliveries WHERE customer_id <> $slow");
    [$port, $stop] = mailServer('slow');
    $done = startWorker(['news' => 'send', 'id' => $id, 'user' => $me, 'mail' => $port, 'at' => '2026-12-01 10:00']);
    for ($i = 0; $i < 100 && countOf("email_deliveries WHERE state = 'sending'") === 0; $i++) {
        usleep(50000);
    }
    same(1, countOf("email_deliveries WHERE state = 'sending'"), 'it is being sent now');
    $start = microtime(true);
    memberOrder($slow, $me, 'new');
    Consent::set($slow, ['news_by_email' => false], 'stop_link');
    News::end($id, $me);
    $took = microtime(true) - $start;
    truthy($took < 1.5, sprintf('an order, a stop and an end waited %.2f s', $took));
    same(1, countOf("email_deliveries WHERE state = 'sending'"), 'and it was still being sent');
    same([1, 1, ['sent' => 1]], [$done()['sent'], count($stop()), emailStates()]);
    newsEnds();
});

check('BROKEN MAIL SERVERS: at most once, "not known" when it may have arrived, again only when it surely was not taken, and never a long wait', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me] = newsSession();
    newsReaders(1);
    $log = ini_set('error_log', $file = tempnam(sys_get_temp_dir(), 'tto'));
    foreach (['ok' => 'sent', 'address' => 'failed', 'content' => 'failed', 'busy' => 'waiting', 'content_busy' => 'waiting', 'login' => 'waiting', 'half' => 'waiting', 'breaks' => 'unknown'] as $how => $state) {
        Db::pdo()->exec('DELETE FROM email_deliveries');
        $id = publishNews($me, ['title' => "News $how"]);
        News::email($id, $me);
        [, $stop, $calls] = mailServer($how);
        $r = Deliveries::sendNews($id);
        same([$state => 1], emailStates(), $how);
        same($state === 'waiting' || $state === 'unknown', $r['problem'] !== null, "$how: the owner is told");
        Deliveries::sendNews($id);
        Deliveries::sendNews($id);
        Deliveries::sendNews($id);
        same([$state === 'waiting' ? 3 : 1, $state === 'waiting' ? ['failed' => 1] : [$state => 1]], [$calls(), emailStates()], "$how: tried again only when it surely was not taken, at most 3 times");
        $took = $stop();
        same($how === 'ok' ? 1 : 0, count($took));
        if ($how === 'ok') {
            truthy(str_contains($took[0]['email'], 'List-Unsubscribe: <') && str_contains($took[0]['email'], base64_encode('News ok')), 'the whole email');
        }
    }
    foreach (['silent' => 'waiting', 'drip' => 'waiting'] as $how => $state) {
        [, $stop] = mailServer($how);
        $start = microtime(true);
        same('later', Mailer::deliver('reader1@example.test', 'x', 'y', null, 2), $how);
        truthy(microtime(true) - $start < 4, "$how: gives up in time");
        $stop();
    }
    Mailer::$outbox = null;
    Mailer::$connect = static fn (int $wait): bool => false;
    same('later', Mailer::deliver('reader1@example.test', 'x', 'y'), 'no mail server at all');
    Mailer::$outbox = [];
    // Three refusals in a row stop the group
    newsReadersMore(5);
    Db::pdo()->exec('DELETE FROM email_deliveries');
    $id = publishNews($me, ['title' => 'Refused']);
    News::email($id, $me);
    [, $stop] = mailServer('address');
    $r = Deliveries::sendNews($id);
    same([3, 3], [$r['failed'], $r['left']], 'stops after three');
    $stop();
    // The page was cut off while sending
    Db::pdo()->exec("UPDATE email_deliveries SET state = 'sending', changed_at = '2026-12-01 09:49:59' WHERE state = 'waiting' LIMIT 1");
    Db::pdo()->exec("UPDATE email_deliveries SET state = 'sending', changed_at = '2026-12-01 09:50:01' WHERE state = 'waiting' LIMIT 1");
    Mailer::$outbox = [];
    same(1, Deliveries::sendNews($id)['sent']);
    same(['failed' => 3, 'sending' => 1, 'sent' => 1, 'unknown' => 1], emailStates(), 'after 10 minutes it is "not known", and stays unsent');
    same(false, str_contains((string) file_get_contents($file), '@'), 'no address in the server log');
    ini_set('error_log', (string) $log);
    @unlink($file);
    newsEnds();
});

check('REMINDERS BY EMAIL: at a team sign-in, at most two, soonest first, once each, and only while still true', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    pointRules($me, ['expiry_months' => 2]);
    [$ben, $cy, $dee] = array_map(static fn (string $n): int => pointsCustomer("$n@example.test", ''), ['ben', 'cy', 'dee']);
    foreach ([$ana, $ben, $cy, $dee] as $c) {
        givePoints($c, $me, 40);
    }
    $last = LoyaltyService::balance($ana)['last_day'] ?? Db::pdo()->query('SELECT 1')->fetchColumn();
    foreach ([$ana, $ben, $cy] as $c) {
        wants($c, ['reminder_emails']); // messages about points off: this is a choice of its own
    }
    $signIn = static function (): array {
        Mailer::$outbox = [];
        teamSignIn('board-staff@tto.test', 'staff-password-123');
        return array_column(Mailer::$outbox, 'to');
    };
    same([], $signIn(), "two months before (last day $last)");
    dayIs('2027-01-25 10:00');
    Deliveries::switch(false, $me);
    same([], $signIn(), 'emails off');
    Deliveries::switch(true, $me);
    $first = $signIn();
    same(["Your T'TO points end soon", 2], [Mailer::$outbox[0]['subject'], count($first)], 'at most two');
    $m = Mailer::$outbox[0];
    same([true, false, true], [str_contains($m['text'], '/account/rewards'), str_contains($m['text'], 'Ana'), str_contains((string) $m['stop'], '/stop-emails/r')]);
    $second = $signIn();
    same([1, 3, []], [count($second), count(array_unique([...$first, ...$second])), $signIn()], 'the third at the next sign-in, then none; Dee did not choose it');
    // Used in between: on the list, but no longer true
    $eve = pointsCustomer('eve@example.test', '');
    givePoints($eve, $me, 40);
    wants($eve, ['reminder_emails']);
    dayIs('2027-03-15 10:00');
    Db::pdo()->prepare("INSERT INTO email_deliveries (customer_id, kind, event_key, last_day, created_at, changed_at) VALUES (?, 'reminder', 'points_ending:2027-03-20', '2027-03-20', '2027-03-15 09:00:00', '2027-03-15 09:00:00')")->execute([$eve]);
    $to = $signIn();
    same('dropped', Db::pdo()->query("SELECT state FROM email_deliveries WHERE event_key = 'points_ending:2027-03-20'")->fetchColumn(), 'an untrue reminder is not sent');
    truthy(count($to) <= 1, 'only the true one');
    newsEnds();
});

check('REMINDERS BY EMAIL around midnight in Manila, for campaigns and full cards, and after the closing notices', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    $campaign = campaignOn($me, ['first_day' => '2026-12-01', 'last_day' => '2026-12-20', 'reward_last_day' => '2027-01-10']);
    same(true, LoyaltyService::join($ana, $campaign)['ok']);
    wants($ana, ['reminder_emails']);
    $sent = static function (int $max = 2): array {
        Mailer::$outbox = [];
        Deliveries::atSignIn($max);
        return array_column(Mailer::$outbox, 'subject');
    };
    $days = Reminders::CARD_DAYS;
    $start = manila('2026-12-20')->modify("-$days days");
    dayIs($start->modify('-1 second')->format('Y-m-d H:i:s'));
    same([], $sent(), 'a second too early');
    dayIs($start->format('Y-m-d H:i:s'));
    same(["A T'TO sticker campaign you joined ends soon"], $sent(), "from midnight, $days days before");
    same([], $sent(), 'once');
    dayIs('2026-12-20 23:59:59');
    addStickers($ana, $me, (int) Db::pdo()->query("SELECT needed FROM sticker_campaigns WHERE id = $campaign")->fetchColumn(), $campaign);
    dayIs('2027-01-10 23:59:59');
    same(["The reward of your T'TO sticker card ends soon"], $sent(), 'on the last day itself');
    // Too late: it was on the list, and the day ended
    Db::pdo()->exec("UPDATE email_deliveries SET state = 'waiting' WHERE event_key LIKE 'card%'");
    dayIs('2027-01-11 00:00:00');
    same([[], 1], [$sent(), countOf("email_deliveries WHERE state = 'dropped'")], 'after midnight it is not sent');
    // Two people from the team sign in at the same moment
    Db::pdo()->exec("UPDATE email_deliveries SET state = 'waiting', last_day = '2027-01-10' WHERE event_key LIKE 'card%'");
    $both = [startWorker(['sign_in' => 2, 'at' => '2027-01-10 12:00']), startWorker(['sign_in' => 2, 'at' => '2027-01-10 12:00'])];
    same(['ana@example.test'], array_merge(...array_map(static fn (callable $done): array => $done()['to'], $both)), 'sent by one of them only');
    // Closing notices go first and use up the two emails
    $olds = array_map(static fn (int $i): int => pointsCustomer("old$i@example.test", ''), [1, 2]);
    Db::pdo()->exec("UPDATE customers SET created_at = '2023-01-01', last_login_at = NULL WHERE id IN (" . implode(',', $olds) . ')');
    Db::pdo()->exec("UPDATE email_deliveries SET state = 'waiting', last_day = '2027-01-12' WHERE event_key LIKE 'card%'");
    Mailer::$outbox = [];
    teamSignIn('board-staff@tto.test', 'staff-password-123');
    same(['old1@example.test', 'old2@example.test'], array_column(Mailer::$outbox, 'to'), 'the closing notices only');
    same(1, countOf("email_deliveries WHERE state = 'waiting'"), 'the reminder waits');
    newsEnds();
});

check('OLD EMAILS AND MESSAGES: the list is removed after 12 months, and news messages with the others', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me] = newsSession();
    [$ana] = newsReaders(1);
    Consent::set($ana, ['news_in_account' => true], 'messages_page');
    $n = publishNews($me);
    News::email($n, $me);
    Deliveries::sendNews($n);
    Reminders::make($ana);
    dayIs('2027-12-01 09:59:59');
    Deliveries::tidy();
    same(1, countOf('email_deliveries'), 'just under 12 months');
    dayIs('2027-12-01 10:00:01');
    Deliveries::tidy();
    same(0, countOf('email_deliveries'));
    Mailer::$outbox = [];
    same([0, 0], [Deliveries::sendNews($n)['sent'], count(Mailer::$outbox)], 'still not sent again');
    newsEnds();
});

check('PRIVATE DETAILS stay out of the list, the report, the activity log and the news pages; the report gives totals only', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = newsSession();
    Db::pdo()->exec("UPDATE customers SET name = 'PlantedName', phone = '09995550000', email = 'planted@example.test' WHERE id = $ana");
    wants($ana, array_keys(Consent::CHOICES));
    $n = publishNews($me);
    News::email($n, $me);
    Reminders::make($ana);
    Messages::markRead($ana, Messages::news($ana));
    Deliveries::sendNews($n);
    memberOrder($ana, $me, 'ready');
    $code = (string) Db::pdo()->query("SELECT stop_code FROM customers WHERE id = $ana")->fetchColumn();
    asRole($me, 'owner');
    $where = ['news' => get('/admin/news')->body, 'one news' => get("/admin/news/$n")->body, 'report' => get('/admin/reports/messages')->body, 'activity' => get('/admin/activity')->body,
        'list' => json_encode(Db::pdo()->query('SELECT * FROM email_deliveries')->fetchAll()), 'choices' => json_encode(Db::pdo()->query('SELECT * FROM consent_changes')->fetchAll()),
        'audit' => json_encode(Db::pdo()->query("SELECT * FROM audit_logs WHERE action LIKE 'news%'")->fetchAll())];
    foreach ($where as $what => $text) {
        foreach (['PlantedName', '09995550000', 'planted@example.test', $code] as $private) {
            same(false, str_contains((string) $text, $private), "$what: $private");
        }
    }
    $said = $where['activity'];
    foreach (['published the news &quot;Slow Sundays&quot;, until ', 'on the list to email, for 1 customer.', 'news and reminder emails on.'] as $words) {
        truthy(str_contains($said, $words), $words);
    }
    $period = static fn (array $q): Period => Period::fromQuery($q, Clock::now());
    $r = MessagesReport::forPeriod($period(['from' => '2026-12-01', 'to' => '2026-12-01']));
    same([['n' => 1, 'read' => 1], ['n' => 1, 'read' => 0], ['sent' => 1, 'failed' => 0, 'unknown' => 0]], [$r['kinds']['News'], $r['kinds']['Orders'], $r['emails']['news']]);
    same(['all' => 1, 'points_messages' => 1, 'news_in_account' => 1, 'news_by_email' => 1, 'reminder_emails' => 1], $r['choices']);
    $before = MessagesReport::forPeriod($period(['from' => '2026-11-30', 'to' => '2026-11-30']));
    same([0, 0, false], [$before['all']['n'], array_sum($before['emails']['news']), $before['incomplete']], 'the day before');
    // Every kind of message has a row
    preg_match("/enum\((.+)\)/", (string) Db::pdo()->query("SHOW COLUMNS FROM notifications LIKE 'kind'")->fetch()['Type'], $m);
    $all = array_merge(...array_values(MessagesReport::KINDS));
    foreach (str_getcsv($m[1] ?? "''", ',', "'", '') as $kind) {
        truthy($kind === '' || in_array($kind, $all, true), "the report has $kind");
    }
    newsEnds();
});

/** More customers who chose news by email. */
function newsReadersMore(int $n): void
{
    foreach (range(1, $n) as $i) {
        Customers::create("more$i@example.test", ['name' => "More $i", 'phone' => '', 'marketing' => true], CUSTOMER_PW);
    }
}

/** Starts another process and doesn't expect it to wait. @param array<string,mixed> $in @return callable(): array<string,mixed> */
function startWorker(array $in): callable
{
    $p = proc_open([PHP_BINARY, __DIR__ . '/order-worker.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
    fwrite($pipes[0], json_encode($in));
    fclose($pipes[0]);
    return static function () use ($p, $pipes): array {
        [$out, $err] = [(string) stream_get_contents($pipes[1]), (string) stream_get_contents($pipes[2])];
        proc_close($p);
        return json_decode($out, true) ?? throw new RuntimeException("worker: $out $err");
    };
}
