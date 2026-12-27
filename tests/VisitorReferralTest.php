<?php
declare(strict_types=1);

// DineFlow Phase 8, Part B: Share the Good (docs/modules/LOYALTY.md, "Invitations"). Uses messagesOf(), lineOf(), moveTo(), giveBack()
// (VisitorMessageTest), linesOf(), itemOf(), booksMatch(), givePoints() (VisitorRewardTest), pointsSession(), pointsCustomer(), pointRules(),
// paymentOf(), GCASH (VisitorPointsTest), asRole(), aKey() (VisitorVoidTest), workElsewhere() (VisitorOrderTest) and the helpers listed there.
// Settings: 50 points each, orders from ₱200, 30 days, 5 friends a month; collecting is 1 point for every ₱20.

use Tto\App;
use Tto\Audit\ActivityLog;
use Tto\Auth\Auth;
use Tto\Auth\Session;
use Tto\Clock;
use Tto\Config;
use Tto\Customer\CustomerAuth;
use Tto\Customer\Customers;
use Tto\Customer\EmailLinks;
use Tto\Db;
use Tto\Http\Request;
use Tto\Loyalty\LoyaltyService;
use Tto\Mail\Mailer;
use Tto\Migrator;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;
use Tto\Payment\Reconciliation;
use Tto\Referral\Referrals;
use Tto\Referral\Rules as Invitations;
use Tto\Report\Loyalty as LoyaltyReport;
use Tto\Report\Period;

const TEST_KEY = 'only-for-the-tests-0123456789abcdef';

/** From now on it's this moment, for the app and for the database. */
function dayIs(string $at): void
{
    Clock::fix(manila($at));
    Db::pdo()->exec('SET timestamp = ' . manila($at)->getTimestamp());
}

function dayEnds(): void
{
    Clock::fix(null);
    Db::pdo()->exec('SET timestamp = DEFAULT');
    Config::set('REFERRAL_KEY', '');
}

/** @param array<string,int> $with */
function invitationRules(int $me, array $with = []): void
{
    $now = Invitations::current();
    $r = Invitations::save($with + ['is_on' => 1] + array_intersect_key($now, Invitations::LIMITS), $now['id'], $me);
    same(true, $r['ok'], $r['message']);
}

/** Points and invitations on; Ana bought before, for ₱20, and has a link. @return array{0:int, 1:int, 2:string} team member, Ana and her code */
function inviteSession(array $rules = [], string $at = '2026-12-01 10:00'): array
{
    [$me, $ana] = pointsSession();
    Config::set('REFERRAL_KEY', TEST_KEY);
    dayIs($at);
    invitationRules($me, $rules);
    return [$me, $ana, codeFor($ana, $me)];
}

/** Lets a customer buy something small and get a link. */
function codeFor(int $customer, int $me): string
{
    orderOf($customer, $me, 20);
    $r = Referrals::makeCode($customer);
    same(true, $r['ok'], $r['message']);
    return (string) Referrals::codeOf($customer);
}

/** A new customer who registers with this code. */
function friendWith(string $code, string $email = 'ben@example.test', ?string $phone = '0918 111 1111', string $name = 'Ben Cruz'): int
{
    $inviter = Referrals::find($code, '203.0.113.9')['account'];
    truthy($inviter !== null, 'the code works');
    return Db::tx(static function (PDO $pdo) use ($email, $phone, $name, $inviter): int {
        $id = Customers::create($email, ['name' => $name, 'phone' => $phone, 'marketing' => false], CUSTOMER_PW);
        same(true, Referrals::register($pdo, $id, $inviter));
        return $id;
    });
}

/** One croissant at this price, moved on and paid as asked. The phone is the one typed on an online order: without one, the customer's own. */
function orderOf(?int $customer, int $me, int $pesos, string $to = 'picked_up', bool $pay = true, ?string $phone = null, bool $counter = false): int
{
    Db::pdo()->exec("UPDATE products SET price = $pesos WHERE name = 'Butter Croissant'");
    $day = Clock::now()->format('Y-m-d');
    $phone ??= Customers::find((int) $customer)['phone'] ?? '0999 000 00' . sprintf('%02d', (int) $customer);
    $r = OrderService::place(linesOf([['Butter Croissant', null, 1]]), ['name' => $counter ? '' : 'Ben Cruz', 'phone' => $counter ? '' : $phone, 'note' => '', 'pickup' => "$day 10:30"], aKey(), $customer, null, 'pickup',
        $counter ? ['user_id' => $me, 'device_id' => null, 'payment' => GCASH, 'hand_over' => $to === 'picked_up'] : null);
    truthy($r['order'] !== null, (string) $r['error']);
    $id = (int) $r['order']['id'];
    if (!$counter) {
        $pay && payFor($id, $me);
        foreach (['new' => [], 'ready' => [['new', 'preparing'], ['preparing', 'ready']], 'picked_up' => [['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']]][$to] as [$a, $b]) {
            moveTo($id, $a, $b, $me);
        }
    }
    return $id;
}

/** The balances, after checking that every balance equals its rows and that no order of that time has a problem. @return list<int> */
function has(int ...$customers): array
{
    same([], LoyaltyService::mismatches(), 'balances and rows');
    $texts = [];
    foreach (Db::pdo()->query('SELECT DISTINCT DATE(created_at) FROM orders')->fetchAll(PDO::FETCH_COLUMN) as $d) {
        array_push($texts, ...array_column(Reconciliation::forDay(manila($d)), 'text'));
    }
    same([], array_values(array_diff($texts, ['Picked up, but no payment is recorded.'])), 'orders, payments and invitations');
    return array_map(static fn (int $c): int => LoyaltyService::balance($c)['balance'], array_values($customers));
}

/** The one message about an invitation of this customer, newest invitation first; "* " marks an unread one. @return list<string> */
function invitationLines(int $customer): array
{
    return array_values(array_filter(messagesOf($customer), static fn (string $t): bool => str_contains($t, 'invitation')));
}

/** @return array{state:string, order:?int, friend:int, inviter:int} */
function invitationOf(int $friend): array
{
    $r = Db::pdo()->query("SELECT r.state, r.order_id, r.friend_points, r.inviter_points FROM referrals r JOIN loyalty_accounts a ON a.id = r.friend_account_id WHERE a.customer_id = $friend")->fetch();
    return ['state' => $r['state'], 'order' => $r['order_id'] === null ? null : (int) $r['order_id'], 'friend' => (int) $r['friend_points'], 'inviter' => (int) $r['inviter_points']];
}

function undoInvitations(): void
{
    foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . '/scripts/undo/0031_create_referrals.sql')) as $sql) {
        Db::pdo()->exec($sql);
    }
}

const GOT_IT = '* Your order counted for your invitation. You got 50 points for it.';
const ANA_GOT_IT = '* An invitation of yours counted. You got 50 points for it.';
const LOST_IT = "* Your order doesn't count for your invitation any more, so its 50 points were taken back.";
const ANA_LOST_IT = "* An invitation of yours doesn't count any more, so its 50 points were taken back.";
const REFUSED = ["* Your invitation doesn't count, so it gave no points.", "* One of your invitations doesn't count, so it gave no points."];

check('INVITATIONS UPGRADE: off, with the approved settings; undo removes everything, or keeps points once given', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $r = Invitations::current();
    same([0, 50, 50, 200, 30, 5], [$r['is_on'], $r['friend_points'], $r['inviter_points'], $r['minimum_order'], $r['days'], $r['monthly_limit']], 'the demo settings');
    same(false, Referrals::isOpen());
    $up = static fn (): array => (new Migrator(Db::pdo(), TTO_PUBLIC . '/migrations'))->migrate();
    $left = static fn (): array => [Db::pdo()->query("SHOW TABLES LIKE 'referral%'")->fetchAll(PDO::FETCH_COLUMN), count(Db::pdo()->query("SHOW COLUMNS FROM loyalty_accounts LIKE 'invited'")->fetchAll()), count(Db::pdo()->query("SHOW COLUMNS FROM customer_links LIKE 'referral_code'")->fetchAll())];
    [$me, $ana, $code] = inviteSession();
    $ben = friendWith($code);
    orderOf($ben, $me, 150);
    Referrals::find('WRONGONE', '203.0.113.9');
    $rest = static fn (): array => array_map(static fn (string $t): array => Db::pdo()->query("SELECT * FROM $t")->fetchAll(), ['orders', 'payments', 'refunds', 'notifications', 'loyalty_transactions', 'customers']);
    $was = $rest();
    foreach ([1, 2] as $time) {
        undoInvitations();
        same([[], 0, 0], $left(), "undone, time $time: nothing given, so nothing stays");
        same($was, $rest(), 'orders, points and messages as they were');
        same(['0031_create_referrals.sql'], $up());
        same([0, false], [countOf('referrals'), Referrals::isOpen()], 'off again');
    }
    // Once points were given, they and the invitations stay.
    [$me, $ana, $code] = useTestDatabase() ? inviteSession() : [];
    $ben = friendWith($code);
    $first = orderOf($ben, $me, 250);
    giveBack($first, 10000, $me);
    $second = orderOf($ben, $me, 200);
    $cy = friendWith($code, 'cy@example.test', '0919 222 2222');
    $all = static fn (): array => array_map(static fn (string $t): array => Db::pdo()->query("SELECT * FROM $t")->fetchAll(), ['loyalty_transactions', 'loyalty_accounts', 'referrals', 'referral_codes', 'referral_rules', 'notifications', 'orders']);
    $was = $all();
    foreach ([1, 2] as $time) {
        undoInvitations();
        same([['referral_codes', 'referral_rules', 'referrals'], 1, 0], $left(), 'points were given: the records stay, unused');
        same([[], [67, 51]], [LoyaltyService::mismatches(), [LoyaltyService::balance($ben)['balance'], LoyaltyService::balance($ana)['balance']]], 'no balance changes');
        same([6, 0], [(int) Db::pdo()->query("SELECT COUNT(*) FROM loyalty_transactions WHERE kind = 'corrected' AND reason = 'invitation'")->fetchColumn(), (int) Db::pdo()->query("SELECT COUNT(*) FROM loyalty_transactions WHERE kind = ''")->fetchColumn()], 'as corrections');
        same(['0031_create_referrals.sql'], $up());
        same($was, $all(), "upgraded again, time $time: every row as it was");
    }
    same([67, 51], has($ben, $ana));
    giveBack($second, 20000, $me);
    same([7, 1], has($ben, $ana), 'and a refund still takes them back');
    dayIs('2026-12-20 10:00');
    orderOf($cy, $me, 200);
    same([60, 51], has($cy, $ana), 'a friend from before still gets the promise');
    dayEnds();
});

check('THE WORKED EXAMPLE of the plan, with its numbers typed in by hand', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession([], '2027-02-20 10:00');
    givePoints($ana, $me, 5); // so a balance below zero isn't mixed up with an empty one
    $start = has($ana)[0];
    dayIs('2027-03-01 10:00');
    $ben = friendWith($code);
    same([0, $start], has($ben, $ana), '1 March: registered');
    same(['points' => 50, 'minimum_order' => 200, 'last_day' => '2027-03-31'], Referrals::waitingFor($ben));
    dayIs('2027-03-03 10:00');
    $o = orderOf($ben, $me, 250, 'ready');
    same([0, $start], has($ben, $ana), 'paid, not picked up');
    moveTo($o, 'ready', 'picked_up', $me);
    same([62, $start + 50], has($ben, $ana), '3 March: 12 + 50');
    same([[GOT_IT], [ANA_GOT_IT], null], [invitationLines($ben), invitationLines($ana), Referrals::waitingFor($ben)]);
    dayIs('2027-03-04 10:00');
    giveBack($o, 10000, $me);
    same([7, $start], has($ben, $ana), '4 March: ₱150 is kept, 62 - 5 - 50');
    same([[LOST_IT], [ANA_LOST_IT], '2027-03-31'], [invitationLines($ben), invitationLines($ana), Referrals::waitingFor($ben)['last_day']]);
    dayIs('2027-03-20 10:00');
    orderOf($ben, $me, 200);
    same([67, $start + 50], has($ben, $ana), '20 March: 7 + 10 + 50');
    same([[GOT_IT], [ANA_GOT_IT]], [invitationLines($ben), invitationLines($ana)], 'the same line, right again');
    dayIs('2027-03-25 10:00');
    orderOf($ben, $me, 400);
    same([87, $start + 50], has($ben, $ana), 'a later order: normal points only');
    same(['month' => 1, 'registered' => 1, 'counted' => 1, 'refused' => 0, 'points' => 50], Referrals::totals($ana));
    dayEnds();
});

check('WHEN AN ORDER CHANGES: every row of the table, for both customers', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession(['monthly_limit' => 100]);
    $n = 0;
    $new = static function () use ($code, &$n): int {
        $n++;
        return friendWith($code, "f$n@example.test", '0918 000 00' . sprintf('%02d', $n));
    };
    $a = has($ana)[0];
    $counts = static function (int $f, int $friend, int $extra, string $what) use ($ana, $a): void {
        same([$friend, $a + $extra], has($f, $ana), $what);
    };
    // Cancelled before it was paid
    $f = $new();
    moveTo(orderOf($f, $me, 200, 'new', false), 'new', 'cancelled', $me, 'An item ran out');
    $counts($f, 0, 0, 'cancelled');
    same(['open', []], [invitationOf($f)['state'], invitationLines($f)], 'still open, and nothing to tell');
    // Voided, keeping the order; then the right payment
    $o = orderOf($f, $me, 200);
    $counts($f, 60, 50, 'counted');
    same(true, PaymentService::void(paymentOf($o), 'wrong_method', '', false, $me)['ok']);
    $counts($f, 0, 0, 'voided: taken back');
    same('open', invitationOf($f)['state']);
    payFor($o, $me);
    $counts($f, 60, 50, 'given again');
    // Voided, cancelling the order; open again for another one
    same(true, PaymentService::void(paymentOf($o), 'wrong_order', '', true, $me)['ok']);
    $counts($f, 0, 0, 'voided and cancelled');
    same([[LOST_IT], ANA_LOST_IT], [invitationLines($f), invitationLines($ana)[0]]);
    // Full refund before pickup
    giveBack(orderOf($f, $me, 200, 'ready'), 20000, $me);
    $counts($f, 0, 0, 'refunded before pickup');
    // Full refund after pickup
    $o = orderOf($f, $me, 200);
    $counts($f, 60, 50, 'another order takes its place');
    giveBack($o, 20000, $me);
    $counts($f, 0, 0, 'refunded after pickup');
    same('open', invitationOf($f)['state']);
    // Partial refunds: ₱250 kept, then exactly ₱200, then a centavo less
    $o = orderOf($f, $me, 300);
    $counts($f, 65, 50, '15 + 50');
    giveBack($o, 5000, $me);
    $counts($f, 62, 50, '₱250 kept: 12 + 50');
    giveBack($o, 5000, $me);
    $counts($f, 60, 50, '₱200 kept is enough');
    giveBack($o, 1, $me);
    $counts($f, 9, 0, '₱199.99 kept is not');
    // One item taken off, paid
    $f = $new();
    Db::pdo()->exec("UPDATE products SET price = 150 WHERE name IN ('Butter Croissant', 'Café Americano')");
    $two = static function (int $f) use ($me): int {
        $r = OrderService::place(linesOf([['Butter Croissant', null, 1], ['Café Americano', 'hot', 1]]), ['name' => 'Ben', 'phone' => '0918 999 9999', 'note' => '', 'pickup' => '2026-12-01 10:30'], aKey(), $f);
        payFor((int) $r['order']['id'], $me);
        return (int) $r['order']['id'];
    };
    $o = $two($f);
    same(true, PaymentService::refundItem(paymentOf($o), itemOf($o, 'Butter Croissant'), orderVersion($o), 'unavailable', true, aKey(), $me)['ok']);
    foreach ([['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']] as [$from, $to]) {
        moveTo($o, $from, $to, $me);
    }
    $counts($f, 7, 0, 'an item off: ₱150 is left');
    // Wrong payment method corrected
    $o = orderOf($f, $me, 200);
    $counts($f, 67, 50, 'the next one counts');
    $was = Db::pdo()->query('SELECT * FROM loyalty_transactions')->fetchAll();
    same(true, PaymentService::correctMethod(paymentOf($o), 'cash', true, $me, null)['ok']);
    same($was, Db::pdo()->query('SELECT * FROM loyalty_transactions')->fetchAll(), 'method corrected: no change');
    // Paid completely by a reward
    $f = $new();
    givePoints($f, $me, 300);
    Db::pdo()->exec("UPDATE products SET price = 165 WHERE name = 'Café Americano'");
    $free = rewardOrder($f, $me, 'free_item', [['Café Americano', 'hot', 1]], 'picked_up', true);
    same(0, (int) Db::pdo()->query("SELECT total FROM orders WHERE id = $free")->fetchColumn());
    $counts($f, 0, 50, 'nothing was paid, so it does not count');
    Db::pdo()->exec("UPDATE orders SET customer_phone = '0918 000 9999' WHERE id = $free"); // that helper types Ana's number
    // Too small doesn't use up the invitation; an earlier picked-up order never takes the place of a refunded one
    orderOf($f, $me, 199);
    $counts($f, 9, 50, '₱199');
    $first = orderOf($f, $me, 200);
    $later = orderOf($f, $me, 220);
    $counts($f, 9 + 10 + 11 + 50, 100, 'the first one counts');
    giveBack($first, 20000, $me);
    giveBack($later, 1, $me);
    $counts($f, 9 + 10, 50, '₱219.99 kept, but giving money back earns nothing');
    // Points that were already used are still taken back, below zero
    $f = $new();
    $o = orderOf($f, $me, 200);
    same(true, LoyaltyService::correct($f, -55, 'mistake', aKey(), $me)['ok']);
    giveBack($o, 20000, $me);
    $counts($f, -55, 50, 'below zero');
    // Picked up at the counter in one step
    $f = $new();
    orderOf($f, $me, 200, counter: true);
    $counts($f, 60, 100, 'at the counter');
    dayEnds();
});

check('MISUSE: every row of the table', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession(['monthly_limit' => 2]);
    $a = has($ana)[0];
    $refused = static function (int $f, int $points, string $why, string $what) use ($ana): void {
        same([$points], has($f), "$what: only its normal points");
        same([[REFUSED[0]], REFUSED[1]], [invitationLines($f), invitationLines($ana)[0]], "$what: says that, and not why");
        same($why, Db::pdo()->query("SELECT refused_for FROM referrals r JOIN loyalty_accounts a ON a.id = r.friend_account_id WHERE a.customer_id = $f")->fetchColumn(), $what);
    };
    // The same number as the customer who invited: on the account, or only on the order; written in another way
    $f = friendWith($code, 'b1@example.test', '0917 123 4567');
    orderOf($f, $me, 200);
    $refused($f, 10, 'phone', "Ana's number on the account");
    $f = friendWith($code, 'b2@example.test', null);
    orderOf($f, $me, 200, phone: '0917 123 4567');
    $refused($f, 10, 'phone', "Ana's number on an online order");
    $f = friendWith($code, 'b3@example.test', '0918 333 3333');
    $o = orderOf($f, $me, 100, phone: '0917 123 4567');
    orderOf($f, $me, 200, phone: '0918 333 3333');
    $refused($f, 15, 'phone', "Ana's number on an earlier order");
    same([$a, 0], [has($ana)[0], Referrals::totals($ana)['month']], 'Ana got nothing');
    // Refused is final
    dayIs('2026-12-02 10:00');
    orderOf($f, $me, 300);
    same([30, $a], has($f, $ana), 'the next order: normal points only');
    // The number of another friend who was rewarded
    $ben = friendWith($code, 'ben@example.test', '0918 444 4444');
    orderOf($ben, $me, 200, phone: '0918 444 4444');
    same([60, $a + 50], has($ben, $ana));
    foreach ([['b4@example.test', '0918 444 4444', '0918 555 5555'], ['b5@example.test', '0918 555 5555', '0918 444 4444']] as [$email, $own, $typed]) {
        $f = friendWith($code, $email, $own);
        orderOf($f, $me, 200, phone: $typed);
        $refused($f, 10, 'phone', "Ben's number, $email");
    }
    // Two friends without any number, at the counter: can't be prevented, and the limit caps it
    $f = friendWith($code, 'c1@example.test', null);
    orderOf($f, $me, 200, counter: true);
    same([60, $a + 100], has($f, $ana), 'no number at all');
    $f = friendWith($code, 'c2@example.test', null);
    $third = orderOf($f, $me, 200, counter: true);
    same([60, $a + 100], has($f, $ana), 'above the limit: the friend still gets points, Ana does not');
    same(['* An invitation of yours counted, but you had already reached the limit for that month, so it gave you no points.', GOT_IT], [invitationLines($ana)[0], invitationLines($f)[0]]);
    same(['month' => 2, 'registered' => 8, 'counted' => 3, 'refused' => 5, 'points' => 100], Referrals::totals($ana));
    // Taken back: it no longer counts for the limit, and the third one gives Ana nothing to take back
    giveBack($third, 20000, $me);
    same([0, $a + 100], has($f, $ana));
    truthy(!in_array(ANA_LOST_IT, invitationLines($ana), true), 'nothing was taken from her');
    giveBack((int) invitationOf($ben)['order'], 20000, $me);
    same([0, $a + 50, 1], [...has($ben, $ana), Referrals::totals($ana)['month']], 'a reward that was taken back');
    orderOf($f, $me, 200);
    same([60, $a + 100], has($f, $ana), 'makes room for another');
    // One invitation for each customer, and only while registering
    $refusedTwice = false;
    try {
        Db::tx(static fn (PDO $pdo) => Referrals::register($pdo, $f, Referrals::find($code, '203.0.113.9')['account']));
    } catch (PDOException $e) {
        $refusedTwice = $e->errorInfo[1] === 1062;
    }
    same(true, $refusedTwice, 'the database refuses a second invitation');
    // Nobody can be invited by themselves or by someone newer
    foreach (['themselves' => $ana, 'someone newer' => $f] as $what => $by) {
        $no = false;
        try {
            Db::pdo()->exec("INSERT INTO referrals (branch_id, inviter_account_id, friend_account_id, rules_id, registered_at, last_day) SELECT 1, i.id, f.id, 1, NOW(), NOW() FROM loyalty_accounts i JOIN loyalty_accounts f ON f.customer_id = $ana WHERE i.customer_id = $by");
        } catch (PDOException) {
            $no = true;
        }
        same(true, $no, "invited by $what");
    }
    dayEnds();
});

check('STARTING AGAIN: the scrambled email code stops a second reward for 12 months, and needs the key', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $a = has($ana)[0];
    $open = friendWith($code, 'open@example.test', '0918 777 7777');
    Customers::delete($open, 'customer asked');
    same(0, countOf('referral_repeats'), 'never rewarded: nothing is kept');
    $ben = friendWith($code, 'Ben@Example.test');
    $o = orderOf($ben, $me, 200);
    same(true, Referrals::wasRewarded($ben));
    dayIs('2026-12-03 10:00');
    Customers::delete($ben, 'customer asked');
    $kept = Db::pdo()->query('SELECT * FROM referral_repeats')->fetchAll();
    same([['scrambled' => hash_hmac('sha256', 'ben@example.test', TEST_KEY), 'created_at' => '2026-12-03 10:00:00']], $kept);
    $everything = '';
    foreach (Db::pdo()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $everything .= json_encode(Db::pdo()->query("SELECT * FROM `$t`")->fetchAll(), JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
    truthy(stripos($everything, 'ben@example') === false && !str_contains($everything, TEST_KEY), 'the address and the key are nowhere in the database');
    // The other customer keeps the points, and a later refund takes nothing back
    giveBack($o, 20000, $me);
    same([$a + 50], has($ana));
    // The same address again, with another number
    $again = friendWith($code, 'ben@example.test', '0918 666 6666');
    orderOf($again, $me, 200);
    same([[10, $a + 50], [REFUSED[0]]], [has($again, $ana), invitationLines($again)]);
    same('repeat', Db::pdo()->query("SELECT refused_for FROM referrals WHERE state = 'refused'")->fetchColumn());
    // Deleting that one keeps the old code with its old date
    Customers::delete($again, 'customer asked');
    same($kept, Db::pdo()->query('SELECT * FROM referral_repeats')->fetchAll(), 'not kept for longer');
    // After 12 months it is gone, also before a team member signs in
    dayIs('2027-12-03 09:59');
    same(0, Referrals::removeOld());
    dayIs('2027-12-03 10:01');
    $late = friendWith($code, 'ben@example.test', '0918 666 6666');
    orderOf($late, $me, 200);
    same([60], has($late), 'after 12 months it counts again');
    signIn('board-staff@tto.test', 'staff-password-123');
    same(0, countOf('referral_repeats'), 'removed when a team member signs in');
    // Without the key the account can still be deleted, and nobody can register with a code
    Config::set('REFERRAL_KEY', 'too short');
    same(false, Referrals::isOpen());
    ini_set('error_log', $log = tempnam(sys_get_temp_dir(), 'tto'));
    Customers::delete($late, 'customer asked');
    ini_restore('error_log');
    truthy(str_contains((string) file_get_contents($log), 'REFERRAL_KEY is missing') && !str_contains((string) file_get_contents($log), 'ben@'), 'the log says so, without the address');
    unlink($log);
    same([0, null], [countOf('referral_repeats'), Customers::find($late)]);
    dayEnds();
});

check('DELETED ACCOUNTS: the link stops, promises are kept, and nothing is left with a name', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $ben = friendWith($code);
    $cy = friendWith($code, 'cy@example.test', '0919 222 2222');
    $first = orderOf($cy, $me, 200);
    Customers::delete($ana, 'customer asked');
    same([0, null], [countOf('referral_codes'), Referrals::find($code, '203.0.113.9')['account']], 'the link stops');
    orderOf($ben, $me, 200);
    same([60, 50, 0], [has($ben)[0], ...array_slice(array_values(invitationOf($ben)), 2)], 'a friend who already registered still gets the reward');
    giveBack($first, 20000, $me);
    same([0], has($cy), 'a refund takes back only from the one who is still there');
    $closed = Db::pdo()->query('SELECT balance, customer_id FROM loyalty_accounts ORDER BY id LIMIT 1')->fetch();
    same([0, null], [(int) $closed['balance'], $closed['customer_id']], 'the closed account stays at zero');
    // Closed after 24 months: the notice says what is kept
    Mailer::$outbox = [];
    Db::pdo()->exec("UPDATE customers SET last_login_at = NOW() - INTERVAL 24 MONTH + INTERVAL 5 DAY, created_at = NOW() - INTERVAL 30 MONTH WHERE id = $ben");
    Customers::closeInactive();
    $mail = array_column(Mailer::$outbox, 'text', 'to');
    truthy(str_contains($mail['ben@example.test'] ?? '', 'scrambled code of your email address for 12 months'), 'the notice');
    customerSignIn('ben@example.test');
    truthy(str_contains(get('/account/details')->body, 'scrambled code of your email address for 12 months'), 'the delete page');
    customerSignIn('cy@example.test');
    truthy(!str_contains(get('/account/details')->body, 'scrambled code'), 'not for someone without the reward');
    dayEnds();
});

check('DATES around midnight in Manila: the last day to order, and the turn of the month', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession(['monthly_limit' => 1]);
    $a = has($ana)[0];
    dayIs('2026-12-01 23:59:59');
    $x = friendWith($code, 'x@example.test', '0918 000 0001');
    dayIs('2026-12-02 00:00:00');
    $y = friendWith($code, 'y@example.test', '0918 000 0002');
    same(['2026-12-31', '2027-01-01'], [Referrals::waitingFor($x)['last_day'], Referrals::waitingFor($y)['last_day']]);
    // Placed one second before and at midnight; picked up later
    $place = static function (int $f, string $at, bool $pay = true) use ($me): int {
        $o = orderOf($f, $me, 200, 'ready', $pay);
        Db::pdo()->exec("UPDATE orders SET created_at = '$at' WHERE id = $o");
        return $o;
    };
    dayIs('2026-12-30 10:00');
    $late = $place($x, '2027-01-01 00:00:00');
    $z = friendWith($code, 'z@example.test', '0918 000 0003');
    $inTime = $place($y, '2027-01-01 23:59:59', false);
    $december = $place($z, '2026-12-30 10:00:00');
    dayIs('2026-12-31 23:59:59');
    truthy(Referrals::waitingFor($x) !== null, 'still the last day');
    moveTo($december, 'ready', 'picked_up', $me);
    same([60, $a + 50, 1], [...has($z, $ana), Referrals::totals($ana)['month']], 'the one for December');
    dayIs('2027-01-01 00:00:00');
    same([null, 0], [Referrals::waitingFor($x), Referrals::totals($ana)['month']], 'the last day is over, and a new month starts');
    moveTo($late, 'ready', 'picked_up', $me);
    same([10, $a + 50], has($x, $ana), 'placed a second too late');
    dayIs('2027-01-05 10:00');
    payFor($inTime, $me);
    moveTo($inTime, 'ready', 'picked_up', $me);
    same([60, $a + 100], has($y, $ana), 'placed in the last second, paid and picked up later, in the new month');
    // Voided and paid again after the last day still counts, because it was placed in time
    same(true, PaymentService::void(paymentOf($inTime), 'wrong_method', '', false, $me)['ok']);
    same([0, $a + 50], has($y, $ana));
    payFor($inTime, $me);
    same([60, $a + 100], has($y, $ana));
    dayEnds();
});

check('RULES: an invitation keeps the version its friend registered under; switching off keeps every promise', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $a = has($ana)[0];
    $ben = friendWith($code);
    invitationRules($me, ['friend_points' => 80, 'inviter_points' => 20, 'minimum_order' => 100, 'days' => 1]);
    $cy = friendWith($code, 'cy@example.test', '0919 222 2222');
    orderOf($ben, $me, 150);
    orderOf($cy, $me, 150);
    same([7, 87, $a + 20], has($ben, $cy, $ana));
    invitationRules($me, ['is_on' => 0]);
    same([false, 'Invitations are switched off right now.'], array_values(Referrals::makeCode(codeless($me))));
    pointRules($me, ['is_on' => 0]);
    orderOf($ben, $me, 200);
    same([57, 87, $a + 70], has($ben, $cy, $ana), 'both are off, but Ben gets what was promised; the order itself collects nothing');
    pointRules($me);
    orderOf($ben, $me, 200);
    same([67, $a + 70], has($ben, $ana), 'collecting is on again: normal points only');
    // Rules can't be turned on without points or the key, and an old form changes nothing
    pointRules($me, ['is_on' => 0]);
    $now = Invitations::current();
    $on = ['is_on' => 1] + array_intersect_key($now, Invitations::LIMITS);
    truthy(str_contains(Invitations::save($on, $now['id'], $me)['message'], 'Turn on collecting points first'), 'points are off');
    pointRules($me);
    Config::set('REFERRAL_KEY', '');
    truthy(str_contains(Invitations::save($on, $now['id'], $me)['message'], 'REFERRAL_KEY'), 'no key');
    Config::set('REFERRAL_KEY', TEST_KEY);
    truthy(str_contains(Invitations::save($on, $now['id'] - 1, $me)['message'], 'another screen'), 'an old form');
    same($now, Invitations::current(), 'nothing was saved');
    foreach (['friend_points' => ['0', '501', '-1', '1.5', '', 'x'], 'minimum_order' => ['0', '100001'], 'days' => ['0', '366'], 'monthly_limit' => ['0', '101']] as $k => $bad) {
        foreach ($bad as $v) {
            same([$k], array_keys(Invitations::validate([$k => $v] + array_map('strval', $on))['errors']), "$k = $v");
        }
    }
    dayEnds();
});

/** Another customer who bought something and has no code. */
function codeless(int $me): int
{
    $id = pointsCustomer('dan@example.test', '0920 000 0000');
    orderOf($id, $me, 20);
    return $id;
}

check('REGISTERING WITH A CODE: the same reply for every address, in another browser, typed, wrong, and after too many tries', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $who = static fn (string $email): ?string => Db::pdo()->query("SELECT r.state FROM customers c LEFT JOIN loyalty_accounts a ON a.customer_id = c.id LEFT JOIN referrals r ON r.friend_account_id = a.id WHERE c.email = '$email'")->fetchColumn() ?: null;
    $form = static fn (array $with = []): array => $with + ['name' => 'Ben Cruz', 'phone' => '', 'password' => CUSTOMER_PW];
    newVisitor();
    $page = get("/invite/$code");
    same([200, 'no-store, private'], [$page->status, $page->headers['Cache-Control']]);
    truthy(str_contains($page->body, 'name="code" value="' . $code . '"') && str_contains($page->body, 'noindex'), 'the form keeps the code');
    // The same reply for an address with and without an account
    Mailer::$outbox = [];
    $reply = static fn (string $email): string => str_replace([$email, Session::get('csrf') ?? '-'], '#', accountPost('/account/register', ['email' => $email, 'code' => $code])->body);
    same($reply('ana@example.test'), $reply('new1@example.test'), 'nobody learns who has an account');
    truthy(!str_contains(Mailer::$outbox[0]['text'], $code) && !str_contains(Mailer::$outbox[1]['text'], $code), 'no code in the emails');
    same(422, accountPost('/account/register', ['email' => 'x', 'code' => $code])->status);
    // In another browser
    $t = linkFromEmail('finish');
    newVisitor();
    truthy(str_contains(get("/account/finish/$t")->body, 'value="' . $code . '"'), 'the code came with the link');
    $bad = accountPost("/account/finish/$t", ['name' => '', 'password' => 'short', 'code' => $code]);
    same([422, true], [$bad->status, str_contains($bad->body, 'value="' . $code . '"')], 'and stays after a mistake');
    $r = accountPost("/account/finish/$t", $form(['code' => $code]));
    same([303, 'open'], [$r->status, $who('new1@example.test')]);
    truthy(str_contains($home = get('/account')->body, 'your invitation is saved') && str_contains($home, '<b>31 December 2026</b>') && str_contains($home, '50 points'), 'the account page says what is needed, and by when');
    same(410, accountPost("/account/finish/$t", $form(['code' => $code]))->status, 'the form sent twice');
    same([1, 2], [countOf('referrals'), countOf('customers')]);
    // Typed in the account form: small letters, with spaces, or the whole link; or taken out
    foreach (['t1' => strtolower($code), 't2' => substr($code, 0, 4) . ' ' . substr($code, 4), 't3' => "http://127.0.0.1:8080/invite/$code?x=1"] as $name => $typed) {
        newVisitor();
        accountPost('/account/register', ['email' => "$name@example.test"]);
        same(303, accountPost('/account/finish/' . linkFromEmail('finish'), $form(['code' => $typed]))->status, $typed);
        same('open', $who("$name@example.test"), $typed);
    }
    newVisitor();
    accountPost('/account/register', ['email' => 'out@example.test', 'code' => $code]);
    accountPost('/account/finish/' . linkFromEmail('finish'), $form(['code' => '']));
    same([true, null], [Customers::findByEmail('out@example.test') !== null, $who('out@example.test')], 'taken out of the form');
    // A wrong code is said once and never stops anyone
    $finish = static function (string $email, array $with) use ($form): \Tto\Http\Response {
        newVisitor();
        accountPost('/account/register', ['email' => $email]);
        return accountPost('/account/finish/' . linkFromEmail('finish'), $form($with));
    };
    $r = $finish('wrong@example.test', ['code' => 'AAAABBBB']);
    same([422, true, null], [$r->status, str_contains(html_entity_decode($r->body, ENT_QUOTES), "That code doesn't work."), Customers::findByEmail('wrong@example.test')]);
    truthy(str_contains($r->body, 'name="tried" value="AAAABBBB"'), 'remembered in the form');
    $r = accountPost('/account/finish/' . linkFromEmail('finish'), $form(['code' => 'AAAABBBB', 'tried' => 'AAAABBBB']));
    same([303, null, true], [$r->status, $who('wrong@example.test'), str_contains(html_entity_decode(get('/account')->body, ENT_QUOTES), 'but without an invitation')], 'sent again');
    // Too many wrong tries from one address: also a right code isn't looked up, and registering goes on
    newVisitor();
    Db::pdo()->exec("DELETE FROM customer_attempts WHERE kind = 'code'");
    $try = static fn (string $c, string $ip): int => App::handle(new Request('GET', "/invite/$c", [], [], $ip))->status;
    for ($i = 0; $i < Referrals::MAX_WRONG; $i++) {
        same(404, $try('ZZZZZZZ' . 'ABCDEFGHJKMNPQRSTUVWXYZ'[$i], '203.0.113.80'));
    }
    same([429, 429, 200], [$try('ZZZZZZZZ', '203.0.113.80'), $try($code, '203.0.113.80'), $try($code, '203.0.113.81')], 'only that address waits');
    same(Referrals::MAX_WRONG, countOf("customer_attempts WHERE kind = 'code'"));
    same([303, null], [$finish('late@example.test', ['code' => $code])->status, $who('late@example.test')], 'registering is not stopped');
    Db::pdo()->exec("UPDATE customer_attempts SET attempted_at = attempted_at - INTERVAL 16 MINUTE WHERE kind = 'code'");
    newVisitor();
    same(200, $try($code, '203.0.113.80'), 'after 15 minutes');
    // The customer who invites deletes their account while the friend is typing
    accountPost('/account/register', ['email' => 'gone@example.test', 'code' => $code]);
    $t = linkFromEmail('finish');
    $inviter = Referrals::find($code, '203.0.113.9')['account'];
    Customers::delete($ana, 'customer asked');
    same(false, Db::tx(static fn (PDO $pdo) => Referrals::register($pdo, Customers::create('late2@example.test', ['name' => 'L', 'phone' => null, 'marketing' => false], CUSTOMER_PW), $inviter)), 'looked up before, deleted after');
    newVisitor();
    accountPost("/account/finish/$t", $form(['code' => $code, 'tried' => $code]));
    same([true, null], [Customers::findByEmail('gone@example.test') !== null, $who('gone@example.test')]);
    // Switched off
    invitationRules($me, ['is_on' => 0]);
    newVisitor();
    accountPost('/account/register', ['email' => 'off@example.test', 'code' => $code]);
    $t = linkFromEmail('finish');
    truthy(str_contains($b = get("/account/finish/$t")->body, 'Invitations are switched off right now') && !str_contains($b, 'name="code"'), 'the form says so');
    same(303, accountPost("/account/finish/$t", $form(['code' => $code]))->status);
    same(null, $who('off@example.test'));
    dayEnds();
});

check('THE PAGES: the offer, the link, the numbers and the rules, each form sent twice, for everyone who may', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana] = pointsSession();
    Config::set('REFERRAL_KEY', TEST_KEY);
    dayIs('2026-12-01 10:00');
    $body = static fn (string $p): string => html_entity_decode(get($p)->body, ENT_QUOTES);
    $clean = static fn (string $b): bool => !preg_match('/\s(style|on[a-z]+)="/', $b) && substr_count($b, '<h1') === 1;
    // Off
    customerSignIn();
    truthy(str_contains($body('/account/invite'), 'Invitations are switched off right now') && !str_contains($body('/account'), '/account/invite'), 'off');
    // On, nothing bought yet
    invitationRules($me);
    truthy(str_contains($body('/account'), '/account/invite'), 'on the account page');
    truthy(str_contains($b = $body('/account/invite'), 'once your first order is paid and picked up') && !str_contains($b, 'Get my link'), 'nothing bought');
    accountPost('/account/invite');
    same(0, countOf('referral_codes'), 'nor by sending the form');
    orderOf($ana, $me, 20, 'ready');
    accountPost('/account/invite');
    same(0, countOf('referral_codes'), 'not picked up');
    moveTo((int) Db::pdo()->query('SELECT MAX(id) FROM orders')->fetchColumn(), 'ready', 'picked_up', $me);
    truthy(str_contains($body('/account/invite'), 'Get my link'), 'now possible');
    same([303, url('/account/invite')], [($r = accountPost('/account/invite'))->status, $r->headers['Location']]);
    $code = (string) Referrals::codeOf($ana);
    accountPost('/account/invite');
    same([1, $code, true], [countOf('referral_codes'), Referrals::codeOf($ana), (bool) preg_match('/^[A-HJKMNP-Z2-9]{8}$/', $code)], 'sent twice: the same code');
    $b = $body('/account/invite');
    foreach (["/invite/$code", 'readonly', '50 points', '₱200', '30 days', '0 of 5', 'We never ask'] as $t) {
        truthy(str_contains($b, $t), "the page shows: $t");
    }
    truthy($clean($b), 'nothing the CSP blocks');
    same(403, post('/account/invite', [], false)->status, 'needs the form\'s key');
    // Signed in: own link, another link and a wrong one
    truthy(str_contains($body("/invite/$code"), 'This is your own link'), 'your own');
    truthy(str_contains($x = $body('/invite/AAAABBBB'), 'Invitations are for new customers') && !str_contains($x, '<form method="post" action="' . url('/account/register')), 'signed in');
    same(0, countOf("customer_attempts WHERE kind = 'code'"), 'a signed-in customer learns nothing about a code');
    // Signed out
    newVisitor();
    truthy(str_contains($b = $body("/invite/$code"), 'A friend invites you') && !str_contains($b, 'Ana') && $clean($b), 'the offer, without a name');
    same([404, 404, 404], [get('/invite/AAAABBBB')->status, get('/invite/x')->status, get('/invite/' . str_repeat('A', 500))->status]);
    same([303, url('/account/login') . '?next=' . rawurlencode('/account/invite')], [($r = get('/account/invite'))->status, $r->headers['Location']]);
    same('/account/invite', accountPost('/account/login', ['email' => 'ana@example.test', 'password' => CUSTOMER_PW, 'next' => '/account/invite'])->headers['Location'], 'and back after signing in');
    // Numbers, and the link from the message
    $ben = friendWith($code);
    orderOf($ben, $me, 200);
    $b = preg_replace('/\s+/', ' ', strip_tags($body('/account/invite')));
    truthy(str_contains($b, 'With your link or code.1') && str_contains($b, 'large enough.1') && str_contains($b, 'taken back.50') && str_contains($b, '1 of 5'), $b);
    truthy(str_contains($m = $body('/account/messages'), 'An invitation of yours counted.') && str_contains($m, 'See your invitations'), 'the message leads there');
    truthy(str_contains($body('/account/rewards'), 'For inviting a friend'), 'the points page');
    // The team: rules and one customer's numbers
    signIn('board-staff@tto.test', 'staff-password-123');
    asRole($me, 'manager');
    truthy(str_contains($body('/admin/loyalty'), '/admin/loyalty/invitations') && str_contains($b = $body('/admin/loyalty/invitations'), 'Share the Good is on.') && $clean($b), 'the rules page');
    $form = ['version' => (string) Invitations::current()['id'], 'is_on' => '1', 'friend_points' => '60', 'inviter_points' => '40', 'minimum_order' => '250', 'days' => '14', 'monthly_limit' => '3'];
    same([303, 303], [staffPost('/admin/loyalty/invitations', $form)->status, staffPost('/admin/loyalty/invitations', $form)->status], 'sent twice');
    same([3, 1], [countOf('referral_rules'), count(auditRows('referral.rules_changed')) - 1], 'saved once');
    $r = staffPost('/admin/loyalty/invitations', ['friend_points' => '0', 'days' => 'soon'] + $form);
    same([422, 2], [$r->status, substr_count($r->body, 'class="err-msg"')]);
    truthy(str_contains($r->body, 'value="soon"') && countOf('referral_rules') === 3, 'what was typed stays');
    same(422, staffPost('/admin/loyalty/invitations', ['days' => '20'] + $form)->status, 'an old form');
    $say = array_values(array_filter(ActivityLog::search(between('2026-12-01', '2026-12-31')), static fn (array $r): bool => str_contains($r['text'], 'rules for invitations')))[0];
    same(['Jun changed the rules for invitations.', 'Invitations', 0], [$say['text'], $say['where'], $say['hidden']]);
    same('Points for the friend: 60 points (was 50 points)', $say['lines'][0][0] . ': ' . $say['lines'][0][1] . ' (was ' . $say['lines'][0][2] . ')');
    same(5, count($say['lines']));
    staffPost('/admin/loyalty/find', ['find' => 'ana@example.test']);
    truthy(str_contains($b = $body('/admin/loyalty/account'), '1 friend registered, 1 counted, 0 refused. This customer got 50 points for them.') && !str_contains($b, 'ben@'), 'numbers, never who');
    dayEnds();
});

check('INVITATIONS, ACCESS: every new route for every role, signed out, and as a customer', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $rules = Invitations::current();
    $post = ['version' => (string) $rules['id'], 'is_on' => '1'] + array_map('strval', array_intersect_key($rules, Invitations::LIMITS)); // changes nothing
    $all = static fn (): array => [get('/admin/loyalty/invitations')->status, staffPost('/admin/loyalty/invitations', $post)->status, get('/account/invite')->status, staffPost('/account/invite', [])->status, get("/invite/$code")->status];
    signIn('board-staff@tto.test', 'staff-password-123');
    foreach (['owner' => 200, 'manager' => 200, 'cashier' => 403, 'kitchen' => 403] as $role => $want) {
        asRole($me, $role);
        same([$want, $want === 200 ? 303 : 403, 303, 303, 200], $all(), $role);
    }
    newVisitor();
    same([303, 303, 303, 303, 200], $all(), 'signed out');
    customerSignIn();
    same([303, 303, 200, 303, 200], $all(), 'a customer');
    same(1, countOf('referral_codes'));
    Config::set('SEARCH_INDEXING', 'on');
    Config::set('APP_ENV', 'production');
    $robots = get('/robots.txt')->body;
    Config::set('APP_ENV', 'local');
    Config::set('SEARCH_INDEXING', '');
    truthy(str_contains($robots, "Disallow: /invite/\nDisallow: /stop-emails/\n"), $robots);
    truthy(!str_contains(get('/sitemap.xml')->body, 'invite'), 'not in the list for search engines');
    dayEnds();
});

check('INVITATIONS AT THE SAME MOMENT, with two processes: one reward, and every balance equals its rows', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession(['monthly_limit' => 100]);
    $pdo = Db::pdo();
    $a = has($ana)[0];
    $n = 0;
    $new = static function () use ($code, &$n): int {
        $n++;
        return friendWith($code, "r$n@example.test", '0918 100 00' . sprintf('%02d', $n));
    };
    $race = static function (callable $here, array $there) use ($pdo): array {
        $pdo->beginTransaction();
        $here();
        $wait = workElsewhere($there);
        $pdo->commit();
        return $wait();
    };
    $pick = static fn (int $o): array => ['status' => $o, 'from' => 'ready', 'to' => 'picked_up', 'user' => $me];
    // Two first orders of one friend
    $f = $new();
    [$one, $two] = [orderOf($f, $me, 200, 'ready'), orderOf($f, $me, 200, 'ready')];
    same(true, $race(fn () => moveTo($one, 'ready', 'picked_up', $me), $pick($two))['ok']);
    same([[70, $a + 50], $one], [has($f, $ana), invitationOf($f)['order']], 'two first orders');
    // First orders of two friends of the same customer
    [$f, $g] = [$new(), $new()];
    [$one, $two] = [orderOf($f, $me, 200, 'ready'), orderOf($g, $me, 200, 'ready')];
    same(true, $race(fn () => moveTo($one, 'ready', 'picked_up', $me), $pick($two))['ok']);
    same([60, 60, $a + 150], has($f, $g, $ana), 'two friends');
    // The pickup against a refund, both ways
    $f = $new();
    $o = orderOf($f, $me, 200, 'ready');
    same(true, $race(fn () => moveTo($o, 'ready', 'picked_up', $me), ['refund' => paymentOf($o), 'amount' => 20000, 'key' => aKey(), 'user' => $me])['ok']);
    same([0, $a + 150], has($f, $ana), 'picked up, then refunded');
    $o = orderOf($f, $me, 200, 'ready');
    same(false, $race(fn () => giveBack($o, 20000, $me), $pick($o))['ok'], 'refunded before pickup cancels the order');
    same([0, $a + 150], has($f, $ana));
    // The pickup against deleting either account, both ways
    $o = orderOf($f, $me, 200, 'ready');
    same(true, $race(fn () => moveTo($o, 'ready', 'picked_up', $me), ['delete' => $f])['ok']);
    same([[$a + 200], 1], [has($ana), countOf('referral_repeats')], 'picked up, then the friend is deleted');
    $f = $new();
    $o = orderOf($f, $me, 200, 'ready');
    same(true, $race(fn () => Customers::delete($f, 'customer asked'), $pick($o))['ok']);
    same([[$a + 200], 1], [has($ana), countOf('referral_repeats')], 'the friend is deleted first: nobody gets anything');
    $bea = pointsCustomer('bea@example.test', '0921 000 0000');
    $beas = codeFor($bea, $me);
    $f = friendWith($beas, 'bf@example.test', '0918 200 0001');
    $g = friendWith($beas, 'bg@example.test', '0918 200 0002');
    [$one, $two] = [orderOf($f, $me, 200, 'ready'), orderOf($g, $me, 200, 'ready')];
    same(true, $race(fn () => moveTo($one, 'ready', 'picked_up', $me), ['delete' => $bea])['ok'], 'picked up, then the other customer is deleted');
    same([[60], 50], [has($f), invitationOf($f)['inviter']]);
    $cy = pointsCustomer('cy@example.test', '0922 000 0000');
    $h = friendWith(codeFor($cy, $me), 'ch@example.test', '0918 200 0003');
    $o = orderOf($h, $me, 200, 'ready');
    same(true, $race(fn () => Customers::delete($cy, 'customer asked'), $pick($o))['ok'], 'the other customer is deleted first');
    same([[60], 0], [has($h), invitationOf($h)['inviter']]);
    moveTo($two, 'ready', 'picked_up', $me);
    same([[60], 0], [has($g), invitationOf($g)['inviter']]);
    // The inviter's own order, and the same person inviting and being invited: no circle
    $f = $new();
    [$one, $two] = [orderOf($f, $me, 200, 'ready'), orderOf($ana, $me, 200, 'ready')];
    same(true, $race(fn () => moveTo($two, 'ready', 'picked_up', $me), $pick($one))['ok']);
    same([60, $a + 260], has($f, $ana), 'both at once');
    // Registering while the other customer is being deleted, and the link asked for twice
    $dan = pointsCustomer('dan@example.test', '0923 000 0000');
    orderOf($dan, $me, 20);
    same(true, $race(fn () => same(true, Referrals::makeCode($dan)['ok']), ['link' => $dan])['ok']);
    same(1, countOf("referral_codes c JOIN loyalty_accounts a ON a.id = c.account_id WHERE a.customer_id = $dan"), 'one code');
    $account = (int) Referrals::find((string) Referrals::codeOf($dan), '203.0.113.9')['account'];
    same(['ok' => true, 'invited' => false], $race(fn () => Customers::delete($dan, 'customer asked'), ['register' => 'd1@example.test', 'inviter' => $account]));
    $inviter = (int) Referrals::find($code, '203.0.113.9')['account'];
    $wait = workWhile(fn () => $pdo->query("SELECT id FROM loyalty_accounts WHERE id = $inviter FOR UPDATE")->fetchAll(), ['register' => 'd2@example.test', 'inviter' => $inviter]);
    same(['ok' => true, 'invited' => true], $wait, 'registering waits for a change of the other account');
    dayEnds();
});

/** @return array<string,mixed> what the other process did after $here was saved */
function workWhile(callable $here, array $there): array
{
    Db::pdo()->beginTransaction();
    $here();
    $wait = workElsewhere($there);
    Db::pdo()->commit();
    return $wait();
}

check('INVITATIONS, ALL OR NOTHING: when either reward or message cannot be saved, neither is the change of the order', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $pdo = Db::pdo();
    [$ben, $cy] = [friendWith($code), friendWith($code, 'cy@example.test', '0919 222 2222')];
    $ready = orderOf($ben, $me, 200, 'ready');
    $done = orderOf($cy, $me, 200);
    Db::pdo()->exec("UPDATE products SET price = 200 WHERE name = 'Butter Croissant'");
    $all = static fn (): array => array_map(static fn (string $t): array => $pdo->query("SELECT * FROM $t")->fetchAll(), ['orders', 'order_status_history', 'payments', 'payment_events', 'refunds', 'loyalty_accounts', 'loyalty_transactions', 'referrals', 'referral_repeats', 'notifications', 'audit_logs', 'customers']);
    $was = $all();
    $changes = [
        'picked up' => fn () => moveTo($ready, 'ready', 'picked_up', $me),
        'refunded' => fn () => giveBack($done, 20000, $me),
        'voided' => fn () => PaymentService::void(paymentOf($done), 'wrong_method', '', false, $me),
    ];
    foreach ([
        "BEFORE INSERT ON loyalty_transactions FOR EACH ROW IF NEW.source_key LIKE 'friend:%' THEN" => 'the friend\'s points',
        "BEFORE INSERT ON loyalty_transactions FOR EACH ROW IF NEW.source_key LIKE 'inviter:%' THEN" => 'the points of the customer who invited',
        'BEFORE UPDATE ON referrals FOR EACH ROW IF TRUE THEN' => 'the invitation',
    ] as $when => $what) {
        $pdo->exec("CREATE TRIGGER not_today $when SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'not today'; END IF");
        foreach ($changes as $name => $change) {
            $stopped = false;
            try {
                $change();
            } catch (PDOException $e) {
                $stopped = str_contains($e->getMessage(), 'not today');
            }
            same(true, $stopped, "$name, stopped by $what");
            same($was, $all(), "$name, $what: nothing is saved");
        }
        $pdo->exec('DROP TRIGGER not_today');
    }
    foreach (['INSERT', 'UPDATE'] as $when) {
        $pdo->exec("CREATE TRIGGER no_line_$when BEFORE $when ON notifications FOR EACH ROW IF NEW.kind = 'invited' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'not today'; END IF");
    }
    foreach ($changes as $name => $change) {
        $stopped = false;
        try {
            $change();
        } catch (PDOException $e) {
            $stopped = str_contains($e->getMessage(), 'not today');
        }
        same([true, true], [$stopped, $was === $all()], "$name, without the message to the other customer");
    }
    $pdo->exec('DROP TRIGGER no_line_INSERT');
    $pdo->exec('DROP TRIGGER no_line_UPDATE');
    // Deleting a rewarded friend is one save too
    $pdo->exec("CREATE TRIGGER not_today BEFORE INSERT ON referral_repeats FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'not today'");
    $stopped = false;
    try {
        Customers::delete($cy, 'customer asked');
    } catch (PDOException) {
        $stopped = true;
    }
    same([true, true], [$stopped, $was === $all()], 'deleting');
    $pdo->exec('DROP TRIGGER not_today');
    // A form for a refund sent twice, and settling again, change nothing more
    $key = aKey();
    foreach ([1, 2] as $time) {
        same(true, PaymentService::refund(paymentOf($done), 20000, 'quality', '', true, $key, $me)['ok']);
    }
    same([0], has($cy), 'the same refund twice');
    moveTo($ready, 'ready', 'picked_up', $me);
    $was = $all();
    foreach ([1, 2] as $time) {
        Db::tx(static fn (PDO $pdo) => LoyaltyService::settle($pdo, $ready, new \Tto\Order\Actor('team', $me, 'orders_screen')));
    }
    same($was, $all(), 'settling again');
    // The database itself refuses a second reward for the same payment
    $twice = false;
    try {
        $pdo->exec("INSERT INTO loyalty_transactions (account_id, branch_id, kind, points, source_key, actor_type, created_at) SELECT account_id, branch_id, kind, points, source_key, actor_type, created_at FROM loyalty_transactions WHERE source_key LIKE 'inviter:%' LIMIT 1");
    } catch (PDOException $e) {
        $twice = $e->errorInfo[1] === 1062;
    }
    same(true, $twice);
    dayEnds();
});

check('INVITATIONS KEEP SECRETS: nothing about the friend reaches the other customer, a report or a message', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $ben = friendWith($code, 'zenaida@secret.test', '0917 555 0199', 'Zenaida Quizon');
    $r = OrderService::place(linesOf([['Butter Croissant', null, 12]]), ['name' => 'Zenaida Quizon', 'phone' => '0917 555 0199', 'note' => 'SECRETNOTE', 'pickup' => '2026-12-01 10:30'], aKey(), $ben);
    $o = (int) $r['order']['id'];
    same(true, PaymentService::record($o, ['reference' => 'GC4455667788'] + GCASH, aKey(), $me, null, 'pos')['ok']);
    foreach ([['new', 'preparing'], ['preparing', 'ready'], ['ready', 'picked_up']] as [$from, $to]) {
        moveTo($o, $from, $to, $me);
    }
    $order = Db::pdo()->query("SELECT order_number, public_token FROM orders WHERE id = $o")->fetch();
    $secrets = ['Zenaida', 'Quizon', '555 0199', '5550199', 'SECRET', 'GC4455', 'zenaida@', $order['order_number'], $order['public_token']];
    $none = static function (string $text, string $where, array $words) use (&$none): void {
        foreach ($words as $w) {
            truthy(!str_contains($text, $w), "$where shows $w");
        }
    };
    $check = static function (string $when) use ($secrets, $none, $ana): void {
        customerSignIn();
        foreach (['/account', '/account/invite', '/account/messages', '/account/rewards'] as $p) {
            $none(html_entity_decode(get($p)->body), "$when, Ana's $p", $secrets);
        }
        $none(json_encode(Db::pdo()->query("SELECT kind, event_key, details FROM notifications WHERE customer_id = $ana OR kind IN ('invitation', 'invited')")->fetchAll()), "$when, the messages", $secrets);
    };
    $check('counted');
    customerSignIn('zenaida@secret.test');
    foreach (['/account', '/account/invite', '/account/messages', '/account/rewards'] as $p) {
        $none(html_entity_decode(get($p)->body), "the friend's $p", ['ana@example.test', 'Ana Reyes', '123 4567', $code]);
    }
    newVisitor();
    $none(get("/invite/$code")->body, 'the offer', ['Ana', 'Reyes', '123 4567', 'ana@']);
    signIn('board-staff@tto.test', 'staff-password-123');
    asRole($me, 'owner');
    $names = array_diff($secrets, [$order['order_number'], $order['public_token']]);
    $none(html_entity_decode(App::handle(new Request('GET', '/admin/reports/loyalty', [], ['from' => '2026-12-01', 'to' => '2026-12-01']))->body), 'the report', [...$names, 'Ana Reyes', $code]);
    $none(download('loyalty', '2026-12-01', '2026-12-01')->body, 'the file', [...$names, 'Ana Reyes', $code]);
    $none(json_encode(Db::pdo()->query('SELECT action, details FROM audit_logs')->fetchAll()), 'the activity records', [...$names, $code, TEST_KEY]);
    giveBack($o, 500, $me, 'SECRETREFUND');
    giveBack($o, (int) $r['order']['total'] * 100 - 500, $me, 'SECRETREFUND');
    $check('taken back');
    same([ANA_LOST_IT], array_slice(array_map(static fn ($t) => '* ' . ltrim($t, '* '), invitationLines($ana)), 0, 1));
    // Switched-off messages: no new line, and an existing one stays right without being unread
    $cy = friendWith($code, 'cy@example.test', '0919 222 2222');
    \Tto\Customer\Consent::set($cy, ['points_messages' => false], 'messages_page');
    $o = orderOf($cy, $me, 200);
    same([[], [60]], [invitationLines($cy), has($cy)], 'switched off: the points still come');
    readAll($ana);
    \Tto\Customer\Consent::set($ana, ['points_messages' => false], 'messages_page');
    giveBack($o, 20000, $me);
    same([substr(ANA_LOST_IT, 2), 0], [invitationLines($ana)[0], (int) Db::pdo()->query("SELECT COUNT(*) FROM notifications WHERE customer_id = $ana AND kind = 'invited' AND read_at IS NULL")->fetchColumn()]);
    dayEnds();
});

check('INVITATIONS IN THE REPORTS: their own lines, the totals still add up, and the matching check finds what is wrong', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    [$me, $ana, $code] = inviteSession();
    $ben = friendWith($code);
    $o = orderOf($ben, $me, 250);
    $cy = friendWith($code, 'cy@example.test', '0919 222 2222');
    dayIs('2026-12-02 10:00');
    giveBack($o, 10000, $me);
    $second = orderOf($cy, $me, 200);
    dayIs('2026-12-03 10:00');
    $l = LoyaltyReport::forPeriod(Period::ofDay(manila('2026-12-01')));
    same([['n' => 2, 'sum' => 100], ['registered' => 2, 'counted' => 1, 'taken_back' => 0]], [$l['points']['rows']['invitation'], $l['invitations']], '1 December');
    $l = LoyaltyReport::forPeriod(Period::ofDay(manila('2026-12-02')));
    same([['n' => 2, 'sum' => 100], ['n' => 2, 'sum' => -100], ['registered' => 0, 'counted' => 1, 'taken_back' => 1]], [$l['points']['rows']['invitation'], $l['points']['rows']['invitation_taken_back'], $l['invitations']], '2 December');
    foreach (['2026-12-01', '2026-12-02'] as $d) {
        $l = LoyaltyReport::forPeriod(Period::ofDay(manila($d)));
        $q = Db::pdo()->query("SELECT COUNT(*), SUM(points) FROM loyalty_transactions WHERE DATE(created_at) = '$d'")->fetch(PDO::FETCH_NUM);
        same(array_map('intval', $q), [array_sum(array_column($l['points']['rows'], 'n')), $l['points']['sum']], "$d: every row is in the table");
    }
    signIn('board-staff@tto.test', 'staff-password-123');
    asRole($me, 'owner');
    $page = html_entity_decode(App::handle(new Request('GET', '/admin/reports/loyalty', [], ['from' => '2026-12-01', 'to' => '2026-12-02']))->body);
    foreach (['Given for invitations', 'Taken back for invitations', 'Friends registered', 'Invitations that counted', 'Rewards taken back'] as $t) {
        truthy(str_contains($page, $t), "the report shows: $t");
    }
    $rows = fileRows(download('loyalty', '2026-12-01', '2026-12-02'));
    same([['Friends registered', '2'], ['Invitations that counted', '2'], ['Rewards taken back', '1']], tableUnder($rows, 'Invitations', 'Times'), 'the file');
    has($ana);
    // Broken on purpose
    $say = static fn (string $d): array => array_column(Reconciliation::forDay(manila($d)), 'text');
    $broken = static function (string $sql, string $d, string $want) use ($say): void {
        Db::pdo()->beginTransaction();
        Db::pdo()->exec($sql);
        truthy(in_array($want, $say($d), true), $want . ' / ' . implode(' ', $say($d)));
        Db::pdo()->rollBack();
    };
    $broken("DELETE FROM loyalty_transactions WHERE order_id = $second AND kind = 'invitation'", '2026-12-02', 'Its invitation gave 50 points to the friend, but the records add up to 0.');
    $broken("UPDATE loyalty_transactions SET points = 40 WHERE source_key LIKE 'inviter:2:%'", '2026-12-02', 'Its invitation gave 50 points to the customer who invited, but the records add up to 40.');
    $broken("UPDATE referrals SET state = 'counted', order_id = $o, friend_points = 50, inviter_points = 50 WHERE id = 1", '2026-12-01', "It counted for an invitation, but it shouldn't: the money kept is ₱150.");
    $broken("DELETE FROM loyalty_transactions WHERE order_id = $second AND kind = 'invitation'; UPDATE referrals SET state = 'open', order_id = NULL WHERE id = 2", '2026-12-02', 'It should have given points for an invitation, but none are recorded.');
    same([[], []], [$say('2026-12-01'), $say('2026-12-02')], 'and nothing when all is right');
    dayEnds();
});
