<?php
declare(strict_types=1);

use Tto\Auth\PasswordReset;
use Tto\Auth\Users;
use Tto\Db;
use Tto\Mail\Mailer;

// The owner's password reset by email (change request, 19 Nov 2026). Uses post(), get(), signIn()
// and newVisitor() from AuthTest.php. Emails are collected in Mailer::$outbox, never sent.

/** Fresh owner and staff accounts for each check, with no earlier requests. */
function resetFixture(): array
{
    $pdo = Db::pdo();
    $pdo->exec('DELETE FROM password_resets');
    $pdo->exec('DELETE FROM login_attempts');
    $pdo->exec('DELETE FROM users');
    $ownerPw = 'old-owner-' . bin2hex(random_bytes(6));
    Users::create('Mika Santos', 'owner@example.test', $ownerPw, 'owner');
    Users::create('Staff Member', 'staff@example.test', 'staff-' . bin2hex(random_bytes(6)), 'staff');
    Mailer::$outbox = [];
    newVisitor();
    return ['ownerPw' => $ownerPw];
}

function askForLink(string $email, string $ip = '203.0.113.7'): \Tto\Http\Response
{
    get('/team/forgot');
    return post('/team/forgot', ['email' => $email], true, $ip);
}

function tokenFromOutbox(): string
{
    $last = end(Mailer::$outbox);
    truthy($last !== false, 'expected an email');
    preg_match('#/team/reset/([0-9a-f]{64})#', $last['text'], $m);
    truthy(isset($m[1]), 'expected a reset link in the email');
    return $m[1];
}

check('RESET: the sign-in page links to "Forgot your password?"', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    newVisitor();
    truthy(str_contains(get('/team/login')->body, '/team/forgot'), 'link on the sign-in page');
    truthy(str_contains(get('/team/forgot')->body, 'Send the link'), 'the form');
});

check('RESET: the owner gets one email with a single-use link; only its hash is stored', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    resetFixture();
    $res = askForLink('Owner@Example.test ');
    same(200, $res->status);
    same(1, count(Mailer::$outbox));
    same('owner@example.test', Mailer::$outbox[0]['to']);
    truthy(str_contains(Mailer::$outbox[0]['text'], 'Hi Mika'), 'greets by first name');
    $token = tokenFromOutbox();
    $stored = Db::pdo()->query('SELECT token_hash FROM password_resets WHERE token_hash IS NOT NULL')->fetchColumn();
    same(hash('sha256', $token), $stored, 'hash stored');
    $raw = (int) Db::pdo()->query("SELECT COUNT(*) FROM password_resets WHERE token_hash = '" . $token . "'")->fetchColumn();
    same(0, $raw, 'the token itself is never stored');
});

check('RESET: unknown, staff and turned-off accounts get the same reply and no email', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    resetFixture();
    $ownerReply = askForLink('owner@example.test')->body;
    Mailer::$outbox = [];
    foreach (['nobody@example.test', 'staff@example.test'] as $email) {
        $body = askForLink($email)->body;
        truthy(str_contains($body, "is the owner's email, a link"), "neutral reply for $email");
        same(substr_count($ownerReply, 'notice ok'), substr_count($body, 'notice ok'), "same reply shape for $email");
    }
    Db::pdo()->exec("UPDATE users SET is_active = 0 WHERE role = 'owner'");
    askForLink('owner@example.test');
    same(0, count(Mailer::$outbox), 'no email to staff, unknown or turned-off accounts');
});

check('RESET: a bad email is refused; posting without the form token is refused', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    resetFixture();
    same(422, askForLink('not-an-email')->status);
    get('/team/forgot');
    same(403, post('/team/forgot', ['email' => 'owner@example.test'], false)->status);
    same(0, count(Mailer::$outbox));
});

check('RESET: limits: 3 an hour per email and 10 an hour per address, then nothing is sent', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    resetFixture();
    for ($i = 0; $i < 5; $i++) {
        askForLink('owner@example.test');
    }
    same(3, count(Mailer::$outbox), 'per email');
    resetFixture();
    for ($i = 0; $i < 10; $i++) {
        askForLink("person$i@example.test", '198.51.100.9');
    }
    askForLink('owner@example.test', '198.51.100.9');
    same(0, count(Mailer::$outbox), 'per address');
    askForLink('owner@example.test', '198.51.100.10');
    same(1, count(Mailer::$outbox), 'another address still works');
});

check("RESET: the link sets a new password, signs out other sessions, and can't be used again", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $f = resetFixture();
    same(303, signIn('owner@example.test', $f['ownerPw'])->status, 'signed in with the old password');
    $oldSession = $_SESSION;

    newVisitor();
    askForLink('owner@example.test');
    $token = tokenFromOutbox();
    $page = get('/team/reset/' . $token);
    same(200, $page->status);
    truthy(str_contains($page->body, 'Choose a new password'), 'form shown');
    same('no-store', $page->headers['Cache-Control'] ?? '');
    same('no-referrer', $page->headers['Referrer-Policy'] ?? '');

    same(422, post('/team/reset/' . $token, ['password' => 'short', 'password_confirm' => 'short'])->status, 'too short');
    same(422, post('/team/reset/' . $token, ['password' => 'a-long-new-password-1', 'password_confirm' => 'something-else-123'])->status, "don't match");
    $new = 'new-owner-' . bin2hex(random_bytes(6));
    $done = post('/team/reset/' . $token, ['password' => $new, 'password_confirm' => $new]);
    same(303, $done->status, 'saved');

    // The earlier session no longer counts: its password fingerprint changed.
    $_SESSION = $oldSession;
    \Tto\Auth\Auth::reset();
    truthy(!\Tto\Auth\Auth::check(), 'older session signed out');

    same(410, get('/team/reset/' . $token)->status, 'link used up');
    same(410, post('/team/reset/' . $token, ['password' => $new . 'x', 'password_confirm' => $new . 'x'])->status, 'no second use');
    same(422, signIn('owner@example.test', $f['ownerPw'])->status, 'old password refused');
    same(303, signIn('owner@example.test', $new)->status, 'new password works');
});

check("RESET: expired, replaced and made-up links don't work; a reset clears the sign-in lock", function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    resetFixture();
    askForLink('owner@example.test');
    $first = tokenFromOutbox();
    askForLink('owner@example.test');
    $second = tokenFromOutbox();
    same(null, PasswordReset::userFor($first), 'a newer link replaces the older one');
    truthy(PasswordReset::userFor($second) !== null, 'newest link works');
    Db::pdo()->exec('UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 MINUTE');
    same(null, PasswordReset::userFor($second), 'expired');
    same(410, get('/team/reset/' . str_repeat('a', 64))->status, 'made up');
    truthy(get('/team/reset/not-a-token')->status === 410, 'a token of the wrong shape shows the expired page');

    // Five wrong passwords lock sign-in; a completed reset unlocks it.
    for ($i = 0; $i < 5; $i++) {
        signIn('owner@example.test', 'wrong-password-' . $i);
    }
    askForLink('owner@example.test');
    $token = tokenFromOutbox();
    $new = 'unlocked-' . bin2hex(random_bytes(6));
    same(true, PasswordReset::complete($token, $new));
    same(303, signIn('owner@example.test', $new)->status, 'signed in right after the reset');
});

Mailer::$outbox = null;
