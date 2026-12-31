<?php
/**
 * Sends one order from a second process, for the checks in VisitorOrderTest where two things happen
 * at the same moment. Input (JSON): lines, shown, key, and counter for a paid counter order;
 * or pay (an order id), payment, key and user; or refund (a payment id), amount, key and user;
 * or ask (a payment id) and user, for a refund that a manager must do; or item (an item id), version and to; or all (an order id), version and to; or status (an order id), from and to; or remove (an order id), item_id and version; or delete (a customer id); or remind (a customer id); or correct (a customer id), points, key and user. An order can have a customer (an id) and a reward (its id, code for a claimed one, and card for a full sticker card); or open (a customer id), use and card for a reward code; or join (a customer id) and campaign; or claim (a code) and user; or link (a customer id) for an invitation link; or register (an email) and inviter (a points account); or news (publish, email, end or send), id or key, and user; or choose (a customer id), set and place; or sign_in, what a team sign-in emails. mail is the port of an imitated mail server; without it emails are only collected. at is another moment. Output (JSON): order, created, error, changes.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('TTO_PUBLIC', dirname(__DIR__) . '/public');
require TTO_PUBLIC . '/app/bootstrap.php';

\Tto\Config::set('DB_NAME', getenv('DB_TEST_NAME') ?: 'tto_test');
foreach (['PORT', 'USER', 'PASS'] as $k) {
    if (getenv('DB_TEST_' . $k) !== false) {
        \Tto\Config::set('DB_' . $k, (string) getenv('DB_TEST_' . $k));
    }
}
\Tto\Config::set('REFERRAL_KEY', 'only-for-the-tests-0123456789abcdef');
\Tto\Clock::fix(new DateTimeImmutable('2026-12-01 08:02:00', new DateTimeZone('Asia/Manila')));
$in = json_decode((string) stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
if (isset($in['at'])) {
    \Tto\Clock::fix(new DateTimeImmutable($in['at'], new DateTimeZone('Asia/Manila')));
}
\Tto\Mail\Mailer::$outbox = [];
if (isset($in['mail'])) {
    foreach (['HOST' => 'mail.example.test', 'USER' => 'u', 'PASS' => 'p', 'FROM' => 'cafe@example.test'] as $k => $v) {
        \Tto\Config::set('MAIL_' . $k, $v);
    }
    \Tto\Mail\Mailer::$connect = static fn (int $wait) => @stream_socket_client('tcp://127.0.0.1:' . $in['mail'], $no, $why, $wait);
    \Tto\Mail\Mailer::$outbox = null;
}
if (isset($in['news'])) {
    $r = match ($in['news']) {
        'publish' => \Tto\News\News::publish(['title' => 'Twice', 'body' => 'Sent twice.', 'last_day' => '2026-12-31'], $in['key'], $in['user']),
        'email' => \Tto\News\News::email($in['id'], $in['user']),
        'end' => \Tto\News\News::end($in['id'], $in['user']),
        'send' => \Tto\Mail\Deliveries::sendNews($in['id']),
    };
    echo json_encode($r + ['to' => array_column(\Tto\Mail\Mailer::$outbox ?? [], 'to')], JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['choose'])) {
    echo json_encode(['changed' => \Tto\Customer\Consent::set($in['choose'], $in['set'], $in['place'])], JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['sign_in'])) {
    echo json_encode(['tried' => \Tto\Mail\Deliveries::atSignIn($in['sign_in']), 'to' => array_column(\Tto\Mail\Mailer::$outbox ?? [], 'to')], JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['pay'])) { // the payment of an order that already exists
    echo json_encode(\Tto\Payment\PaymentService::record($in['pay'], $in['payment'], $in['key'], $in['user'], null, 'pos', false, $in['shown_total'] ?? null), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['refund'])) {
    echo json_encode(\Tto\Payment\PaymentService::refund($in['refund'], $in['amount'], 'quality', '', true, $in['key'], $in['user']), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['ask'])) {
    echo json_encode(\Tto\Payment\Requests::ask($in['ask'], 'refund', 'quality', null, '', $in['user'], null), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['remove'])) {
    echo json_encode(\Tto\Order\OrderService::removeItem($in['remove'], $in['item_id'], $in['version'], 'unavailable', $in['user']), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['delete'])) {
    \Tto\Customer\Customers::delete($in['delete'], 'customer asked');
    echo json_encode(['ok' => true]);
    exit;
}
if (isset($in['remind'])) { // what signing in does
    \Tto\Message\Reminders::make($in['remind']);
    echo json_encode(['ok' => true]);
    exit;
}
if (isset($in['correct'])) {
    echo json_encode(\Tto\Loyalty\LoyaltyService::correct($in['correct'], $in['points'], 'mistake', $in['key'], $in['user']), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['open'])) {
    echo json_encode(\Tto\Loyalty\Codes::create($in['open'], $in['use'], $in['card'] ?? null), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['join'])) {
    echo json_encode(\Tto\Loyalty\LoyaltyService::join($in['join'], $in['campaign']), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['claim'])) {
    echo json_encode(\Tto\Loyalty\Codes::claim($in['claim'], $in['user']), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['link'])) {
    echo json_encode(\Tto\Referral\Referrals::makeCode($in['link']), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['register'])) { // what finishing an account does
    $invited = \Tto\Order\OrderService::retryOnce(static fn () => \Tto\Db::tx(static fn (\PDO $pdo): bool => \Tto\Referral\Referrals::register($pdo, \Tto\Customer\Customers::create($in['register'], ['name' => 'Dee', 'phone' => null, 'marketing' => false], 'customer-password-1'), $in['inviter'])));
    echo json_encode(['ok' => true, 'invited' => $invited], JSON_THROW_ON_ERROR);
    exit;
}
$kitchen = new \Tto\Order\Actor('team', $in['user'] ?? null, 'kitchen');
if (isset($in['item'])) {
    echo json_encode(\Tto\Order\OrderService::changeItem($in['item'], $in['version'], $in['to'], $kitchen), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['all'])) {
    echo json_encode(\Tto\Order\OrderService::changeAllItems($in['all'], null, $in['to'], $in['version'], $kitchen), JSON_THROW_ON_ERROR);
    exit;
}
if (isset($in['status'])) {
    echo json_encode(\Tto\Order\OrderService::changeStatus($in['status'], $in['from'], $in['to'], 'team', $in['user'], 'orders_screen', 'The customer asked to cancel'), JSON_THROW_ON_ERROR);
    exit;
}
$r = \Tto\Order\OrderService::place($in['lines'], ['name' => 'Bea', 'phone' => '0917 123 4567', 'note' => '', 'pickup' => '2026-12-01 08:30'], $in['key'], $in['customer'] ?? null, $in['shown'], 'pickup', $in['counter'] ?? null, $in['reward'] ?? null);
echo json_encode(['order' => $r['order']['id'] ?? null, 'created' => $r['created'], 'error' => $r['error'], 'changes' => $r['changes']], JSON_THROW_ON_ERROR);
