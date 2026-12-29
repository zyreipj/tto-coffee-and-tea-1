<?php
declare(strict_types=1);

// DineFlow Phase 9, Part C: the activity records in plain words, searching them, and what is never shown.
// Runs after the others, because it uses their helpers.

use Tto\App;
use Tto\Audit\ActivityLog;
use Tto\Audit\ActivityText;
use Tto\Audit\Audit;
use Tto\Auth\Auth;
use Tto\Auth\PasswordReset;
use Tto\Clock;
use Tto\Customer\Customers;
use Tto\Db;
use Tto\Devices\Devices;
use Tto\Http\Request;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Loyalty\Rules;
use Tto\Migrator;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

const ACTIVITY_DAY = '2026-12-01';

/** Adds a record as it is in the table, whoever it's by. */
function addRecord(string $action, array|string|null $details = null, string $type = 'team', ?int $by = 1, ?string $subject = null, ?int $id = null, string $at = ACTIVITY_DAY . ' 09:00:00', int $branch = 1): void
{
    Db::pdo()->prepare('INSERT INTO audit_logs (created_at, branch_id, actor_type, actor_id, action, subject_type, subject_id, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$at, $branch, $type, $by, $action, $subject, $id, is_array($details) ? json_encode($details, JSON_UNESCAPED_UNICODE) : $details]);
}

/** What the page says about the newest record: its words, screen, changes and number of hidden details. */
function lastActivity(): array
{
    $r = ActivityLog::search(between(ACTIVITY_DAY, '2026-12-31'))[0];
    return [$r['text'], $r['where'], array_map(static fn (array $l): string => "$l[0]: $l[1]" . ($l[2] === null ? '' : " (was $l[2])"), $r['lines']), $r['hidden']];
}

/** Every kind of record that this code writes. A kind that can't be read from the code comes back as "?". @return list<string> */
function kindsWritten(string $php, string $all): array
{
    $kinds = [];
    preg_match_all('/\bAudit::(record|recordAs|recordCustomer)\((?:[^()]|(\((?:[^()]|(?2))*\)))*\)/', $php, $calls);
    foreach ($calls[0] as $call) {
        preg_match_all('/([\'"])((?:\$type|[a-z_]+)\.[a-z_]+)\1/', $call, $m);
        if ($m[2] === []) {
            $kinds[] = '?';
        }
        foreach ($m[2] as $kind) {
            if (str_starts_with($kind, '$type.')) {
                preg_match_all("/MenuList::record\('([a-z_]+)'/", $all, $types);
                array_push($kinds, ...array_map(static fn (string $t): string => $t . substr($kind, 5), $types[1]));
            } else {
                $kinds[] = $kind;
            }
        }
    }
    return array_values(array_unique($kinds));
}

/** @return array<string,string> the app's own code, by path */
function appCode(): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TTO_PUBLIC . '/app', FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() === 'php') {
            $out[str_replace('\\', '/', substr($f->getPathname(), strlen(TTO_PUBLIC . '/app/')))] = (string) file_get_contents($f->getPathname());
        }
    }
    return $out;
}

/** An owner (1), manager (2), cashier (3) and kitchen (4), on 1 Dec 2026, with no records yet. The owner is signed in. */
function activityOwner(): void
{
    teamFixture();
    teamSignIn('owner@tto.test', 'role-password-123');
    Clock::fix(manila(ACTIVITY_DAY . ' 10:00'));
    Db::pdo()->exec('DELETE FROM audit_logs');
}

check('ACTIVITY: the page knows every kind of record that the app writes, and each can be searched', function () {
    $code = appCode();
    $all = implode("\n", $code);
    $written = [];
    $calls = 0;
    foreach ($code as $path => $php) {
        if ($path !== 'src/Audit/Audit.php') {
            $calls += substr_count($php, 'Audit::record');
            array_push($written, ...kindsWritten($php, $all));
        }
    }
    truthy($calls >= 40, "found $calls places that write a record");
    $written = array_values(array_unique($written));
    sort($written);
    $known = array_keys(ActivityText::SCREENS);
    sort($known);
    same([], array_values(array_diff($written, $known)), 'written, but without plain text in ActivityText');
    same([], array_values(array_diff($known, $written)), 'in ActivityText, but never written');
    // The check itself finds a new kind, and one whose name can't be read
    same(['order.split', '?'], kindsWritten("Audit::recordAs('team', \$f(\$id), 'order.split', 'order', 1, ['a' => g(h(1))]); Audit::record(\$what);", $all));
    $starts = array_merge(...array_column(ActivityText::GROUPS, 1));
    foreach ($known as $kind) {
        same(1, count(array_keys($starts, explode('.', $kind)[0], true)), "$kind is in one group");
    }
});

/** Each kind once, with the details the app saves, and what the page must say. */
function activityExamples(): array
{
    $o = ['number' => 'TTO-0012'];
    $pos = ['source' => 'pos'];
    return [
        ['signin.locked', null, 'The system locked sign-in for Cashier, after too many wrong passwords.', 'Team sign-in', [], ['system', null, 'user', 3]],
        ['signin.locked', null, 'The system locked sign-in for an unknown account, after too many wrong passwords.', 'Team sign-in', [], ['system', null]],
        ['signin.locked', null, 'The system locked sign-in for Cashier, after too many wrong passwords while Owner was signed in there.', 'Team sign-in', [], ['team', 1, 'user', 3]],
        ['account.created', ['role' => 'kitchen'], 'Owner made a team account for Kitchen, as Kitchen.', 'Team', [], ['team', 1, 'user', 4]],
        ['account.created', ['role' => 'owner'], 'A team account was made for Owner, as Owner.', 'Setup', [], ['system', null, 'user', 1]],
        ['account.turned_on', null, 'Owner turned on the account of Cashier.', 'Team', [], ['team', 1, 'user', 3]],
        ['account.turned_off', null, 'Owner turned off the account of Cashier.', 'Team', [], ['team', 1, 'user', 3]],
        ['account.role_changed', ['from' => 'cashier', 'to' => 'manager'], 'Owner changed the role of Cashier from Cashier to Manager.', 'Team', [], ['team', 1, 'user', 3]],
        ['account.role_changed', ['from' => null, 'to' => 'manager'], 'Owner changed the role of a former team member from no role to Manager.', 'Team', [], ['team', 1, 'user', 99]],
        ['account.new_password', null, 'Owner set a new password for Cashier.', 'Team', [], ['team', 1, 'user', 3]],
        ['account.new_password', null, 'A new password was set for Owner, with the link sent by email.', 'Password link', [], ['system', null, 'user', 1]],
        ['device.registered', ['name' => 'Bar tablet', 'type' => 'kds'], 'Owner registered the device Bar tablet for Kitchen.', 'Devices', [], ['team', 1, 'device', 1]],
        ['device.revoked', null, 'Owner removed the device Counter.', 'Devices', [], ['team', 1, 'device', 1]],
        ['product.created', ['name' => 'Matcha Latte', 'price' => 165], 'Owner added Matcha Latte at ₱165.', 'Menu', []],
        ['product.renamed', ['from' => 'Matcha Latte', 'to' => 'Iced Matcha'], 'Owner renamed Matcha Latte to Iced Matcha.', 'Menu', []],
        ['product.price_changed', ['name' => 'Matcha Latte', 'from' => 165, 'to' => 170], 'Owner changed the price of Matcha Latte from ₱165 to ₱170.', 'Menu', []],
        ['product.shown', ['name' => 'Matcha Latte'], 'Owner showed Matcha Latte on the menu again.', 'Menu', []],
        ['product.hidden', ['name' => 'Matcha Latte'], 'Owner hid Matcha Latte from the menu.', 'Menu', []],
        ['product.text_changed', ['name' => 'Matcha Latte'], 'Owner changed the text of Matcha Latte.', 'Menu', []],
        ['product.sold_out', ['name' => 'Matcha Latte'], 'Owner marked Matcha Latte as sold out for the day.', 'Orders or Menu', []],
        ['product.available', ['name' => 'Matcha Latte'], 'Owner marked Matcha Latte as available again.', 'Orders or Menu', []],
        ['category.created', ['name' => 'Holiday'], 'Owner added the group Holiday.', 'Menu groups', []],
        ['category.renamed', ['from' => 'Holiday', 'to' => 'Christmas 2026'], 'Owner renamed the group Holiday to Christmas 2026.', 'Menu groups', []],
        ['category.price_changed', ['name' => 'Holiday', 'from' => 1, 'to' => 2], 'Owner changed the price of the group Holiday from ₱1 to ₱2.', 'Menu groups', []],
        ['category.shown', ['name' => 'Holiday'], 'Owner showed the group Holiday on the menu again.', 'Menu groups', []],
        ['category.hidden', ['name' => 'Holiday'], 'Owner hid the group Holiday from the menu.', 'Menu groups', []],
        ['category.text_changed', ['name' => 'Holiday'], 'Owner changed the text of the group Holiday.', 'Menu groups', []],
        ['extra.created', ['name' => 'Oat milk', 'price' => 0], 'Owner added the extra Oat milk at ₱0.', 'Menu extras', []],
        ['extra.renamed', ['from' => 'Oat milk', 'to' => 'Oat drink'], 'Owner renamed the extra Oat milk to Oat drink.', 'Menu extras', []],
        ['extra.price_changed', ['name' => 'Oat milk', 'from' => 30, 'to' => 35], 'Owner changed the price of the extra Oat milk from ₱30 to ₱35.', 'Menu extras', []],
        ['extra.shown', ['name' => 'Oat milk'], 'Owner showed the extra Oat milk on the menu again.', 'Menu extras', []],
        ['extra.hidden', ['name' => 'Oat milk'], 'Owner hid the extra Oat milk from the menu.', 'Menu extras', []],
        ['extra.text_changed', ['name' => 'Oat milk'], 'Owner changed the text of the extra Oat milk.', 'Menu extras', []],
        ['ordering.paused', null, 'Owner paused online ordering.', 'Orders', []],
        ['ordering.resumed', null, 'Owner turned online ordering on again.', 'Orders', []],
        ['kitchen.times_changed', ['from' => ['kitchen_late_minutes' => 15], 'to' => ['kitchen_late_minutes' => 1]], 'Owner changed the kitchen times.', 'Opening hours', ['Counter orders are "Late" after: 1 minute (was 15 minutes)']],
        ['hours.changed', ['from' => [1 => '07:00-21:00', 7 => '07:00-21:00'], 'to' => [1 => '10:00-21:30', 7 => 'closed']], 'Owner changed the opening hours.', 'Opening hours', ['Monday: 10:00 AM to 9:30 PM (was 7:00 AM to 9:00 PM)', 'Sunday: closed (was 7:00 AM to 9:00 PM)']],
        ['cafe.details_changed', ['fields' => ['cafe_phone', 'cafe_facebook']], 'Owner changed the café details: phone, Facebook link.', 'Café details', []],
        ['cafe.details_changed', ['fields' => ['customer_can_cancel'], 'customer_can_cancel' => false], 'Owner changed the café details: whether customers can cancel.', 'Café details', ['Customers can cancel an order: no']],
        ['order.placed', $o + $pos + ['customer_id' => null], 'Cashier made order TTO-0012 at the counter.', 'POS', [], ['team', 3]],
        ['order.placed', $o + $pos + ['customer_id' => 8731], 'Cashier made order TTO-0012 at the counter, for a customer with an account.', 'POS', [], ['team', 3]],
        ['order.status_changed', $o + ['from' => 'new', 'to' => 'preparing', 'source' => 'kitchen'], 'Kitchen changed order TTO-0012 from "New" to "Being prepared".', 'Kitchen', [], ['team', 4]],
        ['order.status_changed', $o + ['from' => 'ready', 'to' => 'cancelled', 'source' => 'orders_screen', 'reason' => 'no_show'], 'Cashier cancelled order TTO-0012. It was "Ready for pickup". Reason: Not picked up.', 'Orders', [], ['team', 3]],
        ['order.status_changed', $o + ['from' => 'new', 'to' => 'cancelled', 'source' => 'orders_screen', 'reason' => 'other'], 'Cashier cancelled order TTO-0012. It was "New". Reason: Other.', 'Orders', [], ['team', 3]],
        ['order.status_changed', $o + ['from' => 'picked_up', 'to' => 'cancelled', 'source' => 'owner_area'], 'Owner cancelled order TTO-0012. It was "Picked up".', 'Payments', []],
        ['order.status_changed', $o + ['from' => 'new', 'to' => 'cancelled', 'source' => 'website', 'reason' => 'customer'], 'A guest cancelled order TTO-0012. It was "New". Reason: The customer asked to cancel.', 'Website', [], ['customer', null]],
        ['order.status_changed', $o + ['from' => 'new', 'to' => 'cancelled', 'source' => 'website', 'reason' => 'customer'], 'A customer cancelled order TTO-0012. It was "New". Reason: The customer asked to cancel.', 'Website', [], ['customer', 8731]],
        ['order.item_removed', $o + ['item' => '2 × Matcha Latte', 'reason' => 'unavailable', 'total_from' => 425, 'total_to' => 95, 'source' => 'orders_screen'], 'Cashier took 2 × Matcha Latte off order TTO-0012. Reason: It ran out.', 'Orders', ['Total: ₱95 (was ₱425)'], ['team', 3]],
        ['order.item_removed', $o + ['item' => '1 × Matcha Latte', 'reason' => 'wrong_item', 'total_from' => 425, 'total_to' => 425, 'source' => 'owner_area'], 'Owner took 1 × Matcha Latte off order TTO-0012. Reason: It was the wrong item.', 'Payments', []],
        ['order.item_ready_undone', $o + ['item' => 'Matcha Latte', 'source' => 'kitchen'], 'Kitchen changed Matcha Latte in order TTO-0012 from Ready back to Preparing.', 'Kitchen', [], ['team', 4]],
        ['payment.recorded', $o + $pos + ['centavos' => 30050, 'method' => 'cash'], 'Cashier recorded a payment of ₱300.50 for order TTO-0012, by Cash.', 'POS', [], ['team', 3]],
        ['payment.recorded', $o + $pos + ['centavos' => 0, 'method' => 'reward'], 'Cashier saved order TTO-0012 with nothing to pay, because of a reward.', 'POS', [], ['team', 3]],
        ['payment.corrected', $o + ['from' => 'cash', 'to' => 'gcash'], 'Cashier corrected how order TTO-0012 was paid, from Cash to GCash.', 'POS', [], ['team', 3]],
        ['payment.voided', $o + ['centavos' => 30000, 'method' => 'cash', 'reason' => 'not_received'], 'Owner voided the payment of ₱300 for order TTO-0012, by Cash. Reason: Payment not received.', 'Payments', []],
        ['payment.voided', $o + ['centavos' => 0, 'method' => 'reward', 'reason' => 'cancelled'], 'The ₱0 payment of order TTO-0012 ended, because Owner cancelled the order.', 'Payments', []],
        ['payment.refunded', $o + ['centavos' => 9500, 'method' => 'gcash', 'reason' => 'other'], 'Owner refunded ₱95 for order TTO-0012, by GCash. Reason: Other.', 'Payments', []],
        ['payment.requested', ['kind' => 'refund', 'reason' => 'quality', 'centavos' => 9500], 'Cashier asked a manager to refund ₱95 for order not recorded. Reason: Quality problem.', 'POS', [], ['team', 3, 'payment', 999]],
        ['payment.requested', ['kind' => 'refund', 'reason' => 'quality', 'centavos' => null], 'Cashier asked a manager to refund everything for order not recorded. Reason: Quality problem.', 'POS', [], ['team', 3, 'payment', 999]],
        ['payment.requested', ['kind' => 'void', 'reason' => 'wrong_order', 'centavos' => null], 'Cashier asked a manager to void the payment for order not recorded. Reason: Wrong order.', 'POS', [], ['team', 3, 'payment', 999]],
        ['payment.request_declined', null, 'Owner declined the request about the payment for order not recorded.', 'Payments', [], ['team', 1, 'payment', 999]],
        ['loyalty.rules_changed', ['is_on' => ['from' => 0, 'to' => 1], 'pesos_per_point' => ['from' => 20, 'to' => 25], 'minimum_order' => ['from' => 0, 'to' => 100], 'category_ids' => ['from' => [1], 'to' => []], 'expiry_months' => ['from' => 12, 'to' => null]],
            'Owner changed the rules for points.', 'Points', ['Collecting points: on (was off)', 'Pesos for 1 point: ₱25 (was ₱20)', 'Smallest order: ₱100 (was none)', 'Menu groups: none (was GROUP1)', 'Points expire after: never (was 12 months)']],
        ['referral.rules_changed', ['is_on' => ['from' => 0, 'to' => 1], 'friend_points' => ['from' => 50, 'to' => 1], 'inviter_points' => ['from' => 50, 'to' => 60], 'minimum_order' => ['from' => 200, 'to' => 250], 'days' => ['from' => 30, 'to' => 1], 'monthly_limit' => ['from' => 5, 'to' => 6]],
            'Owner changed the rules for invitations.', 'Invitations', ['Invitations: on (was off)', 'Points for the friend: 1 point (was 50 points)', 'Points for the customer who invites: 60 points (was 50 points)', 'Smallest order: ₱250 (was ₱200)', 'Days to order: 1 (was 30)', 'Most rewarded friends in a month: 6 (was 5)']],
        ['loyalty.corrected', ['points' => 20, 'reason' => 'missing', 'balance' => 120], "Owner added 20 points for a customer. Reason: Points missing from an order.", "A customer's points and stickers", ['Balance: 120 points (was 100 points)'], ['team', 1, 'loyalty_account', 8731]],
        ['loyalty.corrected', ['points' => -1, 'reason' => 'mistake', 'balance' => 0], "Owner removed 1 point from a customer. Reason: Points given by mistake.", "A customer's points and stickers", ['Balance: 0 points (was 1 point)'], ['team', 1, 'loyalty_account', 8731]],
        ['stickers.corrected', ['campaign' => 'Eight drinks', 'stickers' => -2, 'reason' => 'undo', 'total' => 3], "Owner removed 2 stickers from a customer's card for Eight drinks. Reason: Undoing an earlier correction.", "A customer's points and stickers", ['Stickers in all: 3 stickers (was 5 stickers)'], ['team', 1, 'campaign_enrollment', 8731]],
        ['reward.added', ['name' => 'Free latte', 'kind' => 'free_item', 'points' => 300, 'amount' => 165, 'category_ids' => [1], 'is_shown' => 1], 'Owner added a reward.', 'Rewards', ['Name: Free latte', 'Kind: Free item', 'Price: 300 points', 'Worth: ₱165', 'Menu groups: GROUP1', 'Customers see it: yes']],
        ['reward.changed', ['is_shown' => ['from' => 1, 'to' => 0]], 'Owner changed the reward REWARD1.', 'Rewards', ['Customers see it: no (was yes)'], ['team', 1, 'loyalty_reward', 1]],
        ['reward.used', ['reward' => '₱50 off', 'points' => 200, 'card' => null, 'pesos' => 50, 'source' => 'website'], 'A customer used the reward ₱50 off on order not recorded, for 200 points. It took ₱50 off.', 'Website', [], ['customer', null, 'order', 999]],
        ['reward.used', ['reward' => 'Free latte', 'points' => 0, 'card' => 8731, 'pesos' => 165, 'source' => 'pos'], 'Cashier used the reward Free latte on order not recorded, for a full sticker card. It took ₱165 off.', 'POS', [], ['team', 3, 'order', 999]],
        ['reward.returned', ['reward' => '₱50 off', 'points' => 200, 'card' => null, 'source' => 'owner_area'], 'Owner removed the reward ₱50 off from order not recorded. 200 points went back to the customer.', 'Payments', [], ['team', 1, 'order', 999]],
        ['reward.returned', ['reward' => '₱50 off', 'points' => 0, 'card' => null, 'source' => 'orders_screen'], 'Cashier removed the reward ₱50 off from order not recorded. No points went back.', 'Orders', [], ['team', 3, 'order', 999]],
        ['reward.returned', ['reward' => 'Free latte', 'points' => 0, 'card' => 8731, 'source' => 'website'], 'A customer removed the reward Free latte from order not recorded. It had been paid for with a full sticker card.', 'Website', [], ['customer', 8731, 'order', 999]],
        ['campaign.added', ['name' => 'Eight drinks', 'description' => 'Come and see', 'first_day' => null, 'give' => 'per_item', 'minimum_order' => 0, 'most_per_order' => 4, 'category_ids' => [1], 'needed' => 8, 'most_cards' => 2, 'reward_id' => 1],
            'Owner added a sticker campaign.', 'Sticker campaigns', ['Name: Eight drinks', 'First day: not set', 'How stickers are given: One for each item', 'Smallest order: none', 'Most stickers per order: 4', 'Menu groups: GROUP1', 'Stickers for a full card: 8', 'Cards each customer can fill: 2', 'Reward for a full card: REWARD1']],
        ['campaign.changed', ['description' => ['from' => 'Come', 'to' => 'Go'], 'last_day' => ['from' => '2026-12-30', 'to' => '2026-12-31']], 'Owner changed the sticker campaign CAMPAIGN1.', 'Sticker campaigns', ['Description: changed', 'Last day: 31 December 2026 (was 30 December 2026)'], ['team', 1, 'sticker_campaign', 1]],
        ['campaign.turned_on', ['name' => 'Eight drinks', 'first_day' => '2026-12-01', 'last_day' => '2026-12-30', 'reward_last_day' => '2027-01-29'], 'Owner turned on the sticker campaign Eight drinks.', 'Sticker campaigns', ['First day: 1 December 2026', 'Last day: 30 December 2026', 'Last day to use a reward: 29 January 2027']],
        ['campaign.turned_off', ['name' => 'Eight drinks', 'joined' => 0], 'Owner turned off the sticker campaign Eight drinks. Nobody had joined it.', 'Sticker campaigns', []],
        ['campaign.stopped', ['name' => 'Eight drinks', 'joined' => 12], 'Owner stopped the sticker campaign Eight drinks early. Customers who had joined: 12.', 'Sticker campaigns', []],
        ['customer.new_password', null, 'A customer changed their password.', 'Customer account', [], ['customer', 8731, 'customer', 8731]],
        ['customer.deleted', ['reason' => 'customer asked'], 'A customer deleted their account.', 'Customer account', [], ['customer', 8731, 'customer', 8731]],
        ['customer.deleted', ['reason' => 'inactive'], "The system deleted a customer account that wasn't used for a long time.", 'Customer account', [], ['customer', 8731, 'customer', 8731]],
        ['news.published', ['title' => 'Slow Sundays', 'last_day' => '2026-12-31'], 'Owner published the news "Slow Sundays", until 31 December 2026.', 'News', []],
        ['news.ended', ['title' => 'Slow Sundays'], 'Owner ended the news "Slow Sundays".', 'News', []],
        ['news.emailed', ['title' => 'Slow Sundays', 'customers' => 128], 'Owner put the news "Slow Sundays" on the list to email, for 128 customers.', 'News', []],
        ['news.emailed', ['title' => 'Slow Sundays', 'customers' => 1], 'Owner put the news "Slow Sundays" on the list to email, for 1 customer.', 'News', []],
        ['news.emails_switched', ['is_on' => 1], "Owner switched the café's news and reminder emails on.", 'News', []],
        ['news.emails_switched', ['is_on' => 0], "Owner switched the café's news and reminder emails off.", 'News', []],
        ['report.downloaded', ['report' => 'payments', 'from' => '2026-11-01', 'to' => '2026-11-30', 'rows' => 128], 'Owner downloaded the report "Payments and refunds" for 1 November 2026 to 30 November 2026, with 128 rows.', 'Reports', []],
        ['report.downloaded', ['report' => 'sales', 'from' => '2026-12-01', 'to' => '2026-12-01', 'rows' => 1, 'branch' => 1], 'Owner downloaded the report "Sales by day" for 1 December 2026, BRANCH1, with 1 row.', 'Reports', []],
    ];
}

check('ACTIVITY: every kind in plain words, with who, where, and the old and new value', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    activityOwner();
    Devices::register('Counter', 'pos', 1);
    $name = static fn (string $table): string => (string) Db::pdo()->query("SELECT name FROM $table WHERE id = 1")->fetchColumn();
    $names = ['GROUP1' => $name('categories'), 'REWARD1' => $name('loyalty_rewards'), 'CAMPAIGN1' => $name('sticker_campaigns'), 'BRANCH1' => $name('branches')];
    $seen = [];
    foreach (activityExamples() as $x) {
        [$action, $details, $text, $where, $lines] = $x;
        Db::pdo()->exec('DELETE FROM audit_logs');
        addRecord($action, $details, ...($x[5] ?? ['team', 1]));
        same([strtr($text, $names), $where, array_map(static fn (string $l): string => strtr($l, $names), $lines), 0], lastActivity(), $action);
        $b = reportPage('/admin/activity');
        truthy(str_contains($b, strtr($text, $names)) && str_contains($b, 'Tue 1 Dec 2026, 9:00 AM') && !str_contains(withoutCodes($b), '8731'), "$action on the page, without a customer's number");
        $seen[$action] = 1;
    }
    same([], array_keys(array_diff_key(ActivityText::SCREENS, $seen)), 'every kind has an example');
    // Names are escaped
    addRecord('product.hidden', ['name' => '<b>Latte</b> & "co"']);
    truthy(str_contains(App::handle(new Request('GET', '/admin/activity'))->body, 'Owner hid &lt;b&gt;Latte&lt;/b&gt; &amp; &quot;co&quot; from the menu.'), 'escaped');
    Clock::fix(null);
});

check('ACTIVITY: what the app itself writes is shown in full, from sign-in to stickers', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    [$me, $ana] = rewardSession(500);
    $drinks = [['Café Americano', 'hot', 4]];
    // The counter: a sale, a corrected and a voided payment, requests, an item taken off, a cancelled order
    [$o, $p] = soldAtCounter();
    staffPost("/pos/orders/$o/correct", ['method' => 'gcash', 'confirmed' => '1']);
    staffPost("/pos/orders/$o/ask", ['what' => 'refund:quality', 'amount' => '95', 'note' => 'Ana was upset']);
    asRole($me, 'manager');
    staffPost("/admin/payments/$p/decline", []);
    PaymentService::refund($p, 1000, 'quality', 'Ana was upset', true, aKey(), $me);
    PaymentService::refund($p, 18000, 'other', 'Ana was very upset', true, aKey(), $me);
    asRole($me, 'cashier');
    [, $p2] = soldAtCounter(['hand_over' => '1']);
    asRole($me, 'manager');
    same(true, PaymentService::void($p2, 'wrong_order', '', true, $me)['ok']);
    $o = soldOn(ACTIVITY_DAY . ' 10:20', $me, [['Matcha Latte', 'iced', 1], ['Butter Croissant', null, 1]], null, false, 'new');
    same(true, OrderService::removeItem($o, itemOf($o, 'Butter Croissant'), orderVersion($o), 'unavailable', $me)['ok']);
    tapOrder($o, 'preparing', ACTIVITY_DAY . ' 10:21:00', $me);
    tapOrder($o, 'ready', ACTIVITY_DAY . ' 10:22:00', $me);
    tapItem($o, 'Matcha Latte', 'preparing', ACTIVITY_DAY . ' 10:23:00', $me);
    same(true, OrderService::changeStatus($o, 'preparing', 'cancelled', 'team', $me, 'orders_screen', 'Ana Reyes called us')['ok']);
    // Rewards, one that covers everything, points and stickers
    $o = rewardOrder($ana, $me, 'money_off', CROISSANTS);
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']);
    $o = soldOn(ACTIVITY_DAY . ' 10:30', $me, [['Caramel Macchiato', 'iced', 1]], 'reward', false, 'new', $ana, 'free_item');
    same(true, OrderService::changeStatus($o, 'new', 'cancelled', 'team', $me, 'orders_screen', 'Not picked up')['ok']);
    $rules = Rules::current();
    same(true, Rules::save(['pesos_per_point' => 33, 'expiry_months' => ''] + array_intersect_key($rules, array_flip(['is_on', 'minimum_order', 'category_ids'])), $rules['id'], $me)['ok']);
    $invite = \Tto\Referral\Rules::current();
    same(true, \Tto\Referral\Rules::save(['days' => 14] + array_intersect_key($invite, ['is_on' => 0] + \Tto\Referral\Rules::LIMITS), $invite['id'], $me)['ok']);
    $reward = array_intersect_key(Rewards::find(rewardId('money_off')), array_flip(['name', 'kind', 'points', 'amount', 'minimum_order', 'category_ids', 'is_shown']));
    same(true, Rewards::save(['name' => 'Another reward'] + $reward, null, $me)['ok']);
    same(true, Rewards::save(['is_shown' => 0, 'name' => 'Another reward'] + $reward, (int) $pdo->query('SELECT MAX(id) FROM loyalty_rewards')->fetchColumn(), $me)['ok']);
    $c = campaignOn($me);
    same(true, LoyaltyService::join($ana, $c)['ok']);
    addStickers($ana, $me, 2, $c);
    $data = array_intersect_key(Campaigns::find($c), array_flip(['name', 'description', 'first_day', 'last_day', 'reward_last_day', 'give', 'minimum_order', 'most_per_order', 'category_ids', 'needed', 'most_cards', 'reward_id']));
    same(true, Campaigns::save(['description' => 'New words'] + $data, $c, $me)['ok']);
    same([true, true], [Campaigns::stop($c, $me)['ok'], Campaigns::stop(campaignOn($me), $me)['ok']]);
    // The customer
    Customers::setPassword($ana, 'another-password-1');
    Customers::delete($ana, 'customer asked');
    Customers::delete(pointsCustomer('ben@example.test', '0917 765 4321'), 'inactive');
    // The owner's screens
    \Tto\Auth\Users::create('Mika', 'mika@tto.test', 'role-password-123', 'owner');
    $mika = (int) $pdo->lastInsertId() ?: (int) $pdo->query("SELECT id FROM users WHERE name = 'Mika'")->fetchColumn();
    \Tto\Auth\Users::setPassword($mika, 'role-password-123');
    teamSignIn('mika@tto.test', 'role-password-123');
    post("/admin/team/$me/active", ['active' => '0']);
    post("/admin/team/$me/active", ['active' => '1']);
    post("/admin/team/$me/password", ['password' => 'fresh-password-789']);
    post('/admin/devices', ['name' => 'Bar', 'type' => 'kds']);
    post('/admin/devices/' . $pdo->query('SELECT MAX(id) FROM devices')->fetchColumn() . '/revoke');
    $x = $pdo->query("SELECT * FROM products WHERE name = 'Butter Croissant'")->fetch();
    $item = ['name' => $x['name'], 'description' => $x['description'], 'category_id' => $x['category_id'], 'price' => $x['price'], 'is_active' => '1'];
    foreach ([['price' => (string) ($x['price'] + 5)], ['name' => 'Plain Croissant'], ['is_active' => null], []] as $with) {
        post("/admin/menu/{$x['id']}", array_filter($with + $item, static fn ($v) => $v !== null));
    }
    post('/admin/menu', ['name' => 'New item'] + $item);
    post("/admin/menu/{$x['id']}/sold-out", ['sold_out' => '1']);
    post("/admin/menu/{$x['id']}/sold-out", ['sold_out' => '0']);
    foreach (['groups' => [], 'extras' => ['price' => '20']] as $list => $more) {
        $table = ['groups' => 'categories', 'extras' => 'extras'][$list];
        post("/admin/$list", $more + ['name' => 'Holiday', 'is_active' => '1']);
        $id = (int) $pdo->query("SELECT MAX(id) FROM $table")->fetchColumn();
        foreach ([['name' => 'Christmas'], ['is_active' => '0'], ['is_active' => '1', 'intro' => 'For December', 'note' => 'New', 'price' => '25']] as $with) {
            post("/admin/$list/$id", array_filter($with + $more + ['name' => 'Christmas', 'is_active' => '1'], static fn ($v) => $v !== '0'));
        }
    }
    post('/staff/ordering', ['paused' => '1']);
    post('/staff/ordering', ['paused' => '0']);
    post('/admin/hours', hoursForm(['opens' => [1 => '10:00']]) + ['kitchen_waiting_minutes' => '5', 'kitchen_late_minutes' => '8']);
    same(200, post('/admin/reports/export', ['report' => 'items', 'from' => ACTIVITY_DAY, 'to' => ACTIVITY_DAY])->status);
    \Tto\Mail\Mailer::$outbox = [];
    \Tto\Customer\Customers::create('reader@example.test', ['name' => 'Reader', 'phone' => '', 'marketing' => true], CUSTOMER_PW);
    post('/admin/news/emails', ['on' => '1']);
    post('/admin/news', ['title' => 'Holiday hours', 'body' => 'We open later.', 'last_day' => ACTIVITY_DAY, 'key' => bin2hex(random_bytes(16)), 'step' => 'publish']);
    $news = (int) $pdo->query('SELECT MAX(id) FROM news')->fetchColumn();
    post("/admin/news/$news/email");
    post("/admin/news/$news/end");
    \Tto\Mail\Mailer::$outbox = null;
    post('/admin/cafe', ['cafe_address' => 'Secret St., Santa Rosa, Laguna', 'cafe_phone' => '0917 555 0000']);
    Clock::fix(null);
    newVisitor();
    get('/team/login');
    foreach (['board-staff@tto.test', 'nobody@tto.test'] as $email) {
        for ($i = 0; $i < 6; $i++) {
            post('/team/login', ['email' => $email, 'password' => 'wrong'], true, "203.0.113.$i");
        }
    }

    $written = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    same(['product.text_changed', 'category.price_changed', 'extra.text_changed'], array_values(array_diff(array_keys(ActivityText::SCREENS), $written)), 'the app wrote every kind (a group has no price, and only a group\'s texts are recorded)');
    $texts = [];
    $pdo->exec("UPDATE audit_logs SET created_at = '" . ACTIVITY_DAY . " 09:00:00'");
    for ($page = 1; $page < 9; $page++) {
        foreach (array_slice(ActivityLog::search(between(ACTIVITY_DAY, ACTIVITY_DAY), '', null, null, $page), 0, ActivityLog::PAGE) as $r) {
            $texts[] = $r['text'];
            $all = $r['text'] . $r['where'] . json_encode($r['lines'], JSON_UNESCAPED_UNICODE);
            same(0, $r['hidden'], "nothing hidden: $all");
            foreach (['Hidden detail', 'not recorded', 'a former', "doesn't know", 'Ana', 'upset', '0917', 'Secret', 'example.test', '@tto', 'nobody', 'password-'] as $never) {
                truthy(!str_contains($all, $never), "no \"$never\" in: $all");
            }
        }
    }
    same((int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(), count($texts), 'every record was read');
    foreach (['Mika changed the price of Butter Croissant from ₱95 to ₱100.', 'The system locked sign-in for an unknown account, after too many wrong passwords.', 'Mika changed the café details: address, phone' ] as $t) {
        truthy(array_filter($texts, static fn (string $x): bool => str_starts_with($x, $t)) !== [], $t);
    }
});

check('ACTIVITY, HIDDEN: a planted email, phone, password or unknown detail is never in the page or its source', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    activityOwner();
    $secrets = ['ana.reyes@example.test', '0917 123 4567', '+63 917-123-4567', '(049) 123 4567', '639171234567', 'https://tto.test/reset/abc', '$2y$10$abcdefghijk', str_repeat('a1b2', 16)];
    $page = static function (string $what) use ($secrets): string {
        $raw = App::handle(new Request('GET', '/admin/activity', [], ['period' => 'today']));
        same(200, $raw->status, $what);
        foreach ([...$secrets, 'Zenaida', 'hunter2', 'planted'] as $s) {
            truthy(!str_contains($raw->body, $s) && !str_contains(html_entity_decode($raw->body), $s), "$what: \"$s\" is not in the source");
        }
        return html_entity_decode($raw->body);
    };
    // Details with names that no kind has, on every kind
    $planted = ['email' => $secrets[0], 'phone' => $secrets[1], 'password' => 'hunter2', 'planted_key' => ['x' => 'Zenaida'], 'customer' => 'Zenaida', 'note' => 'Zenaida was upset'];
    $n = 0;
    foreach (activityExamples() as $x) {
        Db::pdo()->exec('DELETE FROM audit_logs');
        addRecord($x[0], (array) $x[1] + $planted, ...($x[5] ?? ['team', 1]));
        same(count($planted), lastActivity()[3], "$x[0]: all six are hidden");
        truthy(str_contains($page($x[0]), ' · Hidden detail (6)'), $x[0]);
        // The same secrets in place of each value that is on the approved list, also inside lists
        foreach (array_keys((array) $x[1]) as $key) {
            foreach ($secrets as $secret) {
                addRecord($x[0], [$key => $secret] + $x[1], ...($x[5] ?? ['team', 1]));
                addRecord($x[0], [$key => ['from' => $secret, 'to' => $secret]] + $x[1], ...($x[5] ?? ['team', 1]));
                addRecord($x[0], [$key => ['from' => [1 => $secret, $secret => $secret], 'to' => [$secret]]] + $x[1], ...($x[5] ?? ['team', 1]));
                $n += 3;
                $page("$x[0], $key");
            }
        }
    }
    truthy($n > 1000, "$n planted records");
    // A typed reason, a name instead of a code, a damaged record, and kinds the page doesn't know
    foreach ([['order.status_changed', ['number' => 'TTO-0001', 'from' => 'new', 'to' => 'cancelled', 'reason' => 'Zenaida called']], ['payment.refunded', ['number' => 'Zenaida', 'centavos' => '100', 'method' => 'planted', 'reason' => 'planted']], ['customer.deleted', ['reason' => 'Zenaida']],
        ['cafe.details_changed', ['fields' => ['cafe_phone', 'planted', ['Zenaida']]]], ['cafe.details_changed', ['fields' => 'planted']]] as [$action, $details]) {
        Db::pdo()->exec('DELETE FROM audit_logs');
        addRecord($action, $details);
        truthy(str_contains($page($action), 'Hidden detail'), "$action: marked as hidden");
    }
    Db::pdo()->exec('DELETE FROM audit_logs');
    addRecord('order.split', ['number' => 'TTO-0001', 'planted' => 'planted'], 'team', 3);
    truthy(str_contains($page('unknown'), "Cashier made a change that this page doesn't know yet: order.split.") && lastActivity()[3] === 2, 'a kind the page doesn\'t know: its name, with everything hidden');
    addRecord('hunter2 0917 123 4567');
    addRecord('product.renamed', '{"from": "Zenaida');
    truthy(str_contains($page('damaged'), "Owner made a change that this page doesn't know yet."), 'a strange name of a kind');
    Clock::fix(null);
});

check('ACTIVITY, SEARCH: period, kind, team member, order with its payments, branch, and 50 at a time', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    $pdo = Db::pdo();
    $me = posSession();
    [$o, $p] = soldAtCounter(['hand_over' => '1']);
    soldAtCounter();
    asRole($me, 'manager');
    PaymentService::refund($p, 1000, 'quality', '', true, aKey(), $me);
    asRole($me, 'owner');
    $pdo->exec('DELETE FROM audit_logs WHERE action LIKE \'account.%\' OR action LIKE \'device.%\'');
    $pdo->exec("UPDATE audit_logs SET created_at = '2026-11-20 12:00:00'");
    $texts = static function (array $q): array {
        preg_match_all('#<p class="what">([^<]*)</p>#', reportPage('/admin/activity', $q), $m);
        return $m[1];
    };
    $jun = \Tto\Auth\Users::create('Jun', 'jun@tto.test', 'role-password-123', 'cashier');
    $pdo->exec("DELETE FROM audit_logs WHERE action = 'account.created'");
    addRecord('product.hidden', ['name' => 'First second'], 'team', $me, null, null, '2026-12-01 00:00:00');
    addRecord('product.hidden', ['name' => 'Last second'], 'team', $jun, null, null, '2026-11-30 23:59:59');
    addRecord('hours.changed', ['from' => [1 => 'closed'], 'to' => [1 => '07:00-21:00']], 'team', $jun, null, null, '2026-11-30 10:00:00');
    addRecord('ordering.paused', null, 'team', $jun, null, null, '2026-11-30 09:00:00');
    addRecord('customer.new_password', null, 'customer', $jun, 'customer', $jun, '2026-11-30 08:00:00'); // the same number as Jun's, but a customer
    $name = $pdo->query("SELECT name FROM users WHERE id = $me")->fetchColumn();
    same(["$name hid First second from the menu."], $texts([]), 'today');
    same(['Jun hid Last second from the menu.', 'Jun changed the opening hours.', 'Jun paused online ordering.', 'A customer changed their password.'], $texts(['period' => 'yesterday']), 'newest first, to the last second');
    $nov = ['from' => '2026-11-01', 'to' => '2026-12-01'];
    same(2, count($texts($nov + ['kind' => 'menu'])));
    same(['Jun changed the opening hours.', 'Jun paused online ordering.'], $texts($nov + ['kind' => 'cafe']), 'hours and ordering, not orders');
    same(['A customer changed their password.'], $texts($nov + ['kind' => 'customers']));
    same(3, count($texts($nov + ['member' => (string) $jun])), 'a customer with the same number is not Jun');
    same(['Jun hid Last second from the menu.'], $texts($nov + ['member' => (string) $jun, 'kind' => 'menu']));
    same([], $texts($nov + ['kind' => 'points']));
    $all = count($texts($nov));
    foreach ([['kind' => 'x'], ['kind' => "menu' OR 1=1"], ['member' => '999'], ['member' => "1 OR 1"], ['page' => '0'], ['page' => '-1'], ['page' => 'x']] as $wrong) {
        same($all, count($texts($nov + $wrong)), 'a wrong choice is left out: ' . json_encode($wrong));
    }

    // An order number: that order and its payments, on any day
    $want = ["$name refunded ₱10 for order TTO-0001, by Cash. Reason: Quality problem.", "$name changed order TTO-0001 from \"New\" to \"Picked up\".", "$name recorded a payment of ₱190 for order TTO-0001, by Cash.", "$name made order TTO-0001 at the counter."];
    foreach (['TTO-0001', 'tto 1', '1', ' 0001 '] as $typed) {
        same($want, $texts(['order' => $typed]), "order \"$typed\"");
    }
    same([$want[0], $want[2]], $texts(['order' => '1', 'kind' => 'payments']), 'with a kind');
    same([], $texts(['order' => '1', 'member' => (string) $jun]), 'with a team member');
    truthy(str_contains(reportPage('/admin/activity', ['order' => '1', 'member' => (string) $jun]), 'No records found. Choose "All kinds" and "Everyone" to see more.') && !str_contains(reportPage('/admin/activity', ['period' => 'last_month', 'from' => 'x']), 'see more'), 'why nothing is found');
    $b = reportPage('/admin/activity', ['order' => '1', 'period' => 'yesterday', 'kind' => 'payments']);
    truthy(str_contains($b, 'Order TTO-0001 and its payments, any day') && !str_contains($b, 'aria-label="Period"') && str_contains($b, 'href="/admin/activity?period=yesterday">Clear search</a>'), 'the period is out of the way');
    foreach (['999' => 'There is no order TTO-0999. Check the number.', 'latte' => 'There is no order latte. Check the number.', '<i>' => 'There is no order <i>. Check the number.'] as $typed => $say) {
        truthy(str_contains(reportPage('/admin/activity', ['order' => (string) $typed]), $say), "order $typed");
        same([], $texts(['order' => (string) $typed]));
    }
    truthy(str_contains(App::handle(new Request('GET', '/admin/activity', [], ['order' => '<i>']))->body, 'no order &lt;i&gt;.'), 'escaped');

    // The choices stay when another one is made
    $b = reportPage('/admin/activity', $nov + ['kind' => 'menu', 'member' => (string) $jun]);
    truthy(str_contains($b, "/admin/activity?period=last7&kind=menu&member=$jun") && str_contains($b, '<input type="hidden" name="from" value="2026-11-01">') && str_contains($b, '<option value="menu" selected>') && str_contains($b, '" selected>Jun</option>'), 'kept');

    // 50 at a time, and one second with many records stays in order
    $pdo->exec("INSERT INTO audit_logs (created_at, branch_id, actor_type, actor_id, action, details) SELECT '2026-10-05 08:00:00', 1, 'team', $jun, 'product.hidden', JSON_OBJECT('name', CONCAT('Item ', seq)) FROM seq_1_to_120");
    $oct = ['from' => '2026-10-01', 'to' => '2026-10-31', 'kind' => 'menu'];
    $pages = array_map(static fn (int $page): array => $texts($oct + ['page' => (string) $page]), [1, 2, 3, 4]);
    same([50, 50, 20, 0], array_map('count', $pages));
    same(array_map(static fn (int $i): string => "Jun hid Item $i from the menu.", range(120, 1)), array_merge(...$pages), 'each once');
    [$first, $second, $third, $fourth] = array_map(static fn (int $page): string => reportPage('/admin/activity', $oct + ['page' => (string) $page]), [1, 2, 3, 4]);
    truthy(str_contains($first, 'Records 1 to 50') && str_contains($first, 'to=2026-10-31&kind=menu&page=2">Older') && !str_contains($first, '>Newer<'), 'first page');
    truthy(str_contains($second, 'Records 51 to 100') && str_contains($second, 'page=1">Newer') && str_contains($second, 'page=3">Older'), 'second');
    truthy(str_contains($third, 'Records 101 to 120') && !str_contains($third, '>Older<'), 'last');
    truthy(str_contains($fourth, 'There are no older records.') && str_contains($fourth, 'page=3">Newer'), 'past the end');
    truthy(str_contains(reportPage('/admin/activity', ['from' => '2026-02-30', 'to' => '2026-03-01']), "That isn't a date. Today is shown."), 'a wrong date');

    // Another branch
    $pdo->exec("INSERT INTO branches (code, name) VALUES ('second', 'Second branch')");
    $b2 = (int) $pdo->lastInsertId();
    addRecord('product.hidden', ['name' => 'Elsewhere'], 'team', $jun, null, null, '2026-12-01 09:00:00', $b2);
    truthy(!str_contains(implode('', $texts([])), 'Elsewhere') && !str_contains(reportPage('/admin/activity'), 'Second branch'), 'not shown, nor offered');
    truthy(str_contains(reportPage('/admin/activity', ['branch' => (string) $b2]), "That branch isn't available"), 'not without a role there');
    $pdo->exec("INSERT INTO user_roles (user_id, branch_id, role_id) SELECT $me, $b2, id FROM roles WHERE code = 'owner'");
    same(['Jun hid Elsewhere from the menu.'], $texts(['branch' => (string) $b2]));
    same([], $texts(['branch' => (string) $b2, 'order' => '1']), 'an order of the other branch');
    truthy(str_contains(reportPage('/admin/activity', ['branch' => (string) $b2, 'kind' => 'menu']), '<input type="hidden" name="branch" value="' . $b2 . '">'), 'the branch stays with the search');
    Clock::fix(null);
});

check('ACTIVITY, ACCESS: only the owner, at once after a role change, and nothing can change or delete a record', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    $status = static fn (): int => App::handle(new Request('GET', '/admin/activity', [], ['order' => '1']))->status;
    foreach (['owner' => 200, 'manager' => 403, 'cashier' => 403, 'kitchen' => 403] as $role => $want) {
        teamSignIn("$role@tto.test", 'role-password-123');
        same($want, $status(), $role);
        $b = get($role === 'kitchen' || $role === 'cashier' ? '/admin/activity' : '/admin')->body;
        same($want === 200 ? 2 : 0, substr_count($b, 'href="/admin/activity"'), "$role: the tab and the overview link");
    }
    truthy(!str_contains($b, 'class="what"'), 'no records on the refusal');
    asRole(4, 'owner');
    same(200, $status(), 'made owner while signed in');
    asRole(4, 'manager');
    same(403, $status(), 'and no longer');
    newVisitor();
    same(303, $status(), 'signed out');

    // Read-only: one GET route, no form that sends anything, no function that changes a record
    teamSignIn('owner@tto.test', 'role-password-123');
    same([['GET', 'activity.view']], array_values(array_map(static fn (array $r): array => [$r['method'], $r['permission']], array_filter(App::router()->routes(), static fn (array $r): bool => str_contains($r['pattern'], 'activity')))));
    $was = Db::pdo()->query('CHECKSUM TABLE audit_logs')->fetchAll();
    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
        truthy(in_array(App::handle(new Request($method, '/admin/activity', ['_csrf' => \Tto\Auth\Csrf::token(), 'id' => '1', 'delete' => '1']))->status, [404, 405], true), "$method is refused");
    }
    $b = get('/admin/activity')->body;
    preg_match_all('/<form[^>]*method="post"[^>]*action="([^"]*)"/', $b, $forms);
    same([['/team/logout']], [$forms[1]], 'the only form that sends something is Sign out');
    truthy(!preg_match('/\s(style|on[a-z]+)="/', $b), 'nothing the CSP would block');
    same($was, Db::pdo()->query('CHECKSUM TABLE audit_logs')->fetchAll(), 'reading changed nothing');
    $uses = [];
    foreach (appCode() as $path => $php) {
        preg_match_all('/(\w+)(?: IGNORE)? (?:INTO |FROM |TABLE )?`?audit_logs/i', $php, $m, PREG_SET_ORDER);
        foreach ($m as [$all, $verb]) {
            $uses[] = [$path, str_contains($all, 'FROM') ? 'FROM' : $verb];
        }
        same(substr_count($php, 'audit_logs'), count($m), "$path: each use is understood");
    }
    same([['src/Audit/ActivityLog.php', 'FROM'], ['src/Audit/Audit.php', 'INSERT']], $uses, 'one place reads the records and one adds to them');
    truthy(!preg_match('/\b(DELETE|UPDATE|REPLACE|TRUNCATE|DROP|ALTER)\b/', appCode()['src/Audit/ActivityLog.php'] . appCode()['src/Audit/Audit.php'] . appCode()['src/Audit/ActivityController.php']), 'no other statement there');
    $public = static fn (string $class): array => array_map(static fn (ReflectionMethod $m): string => $m->name, (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC));
    same([['record', 'recordCustomer', 'recordAs'], ['search', 'team', 'order']], [$public(Audit::class), $public(ActivityLog::class)]);
});

check('ACTIVITY, DATABASE: undoing removes the permission and keeps every record; upgrading brings it back', function () {
    if (!useTestDatabase()) {
        return 'skip';
    }
    teamFixture();
    teamSignIn('owner@tto.test', 'role-password-123');
    $pdo = Db::pdo();
    Audit::record('ordering.paused');
    $rows = static fn (): array => $pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll();
    $may = static fn (): array => $pdo->query("SELECT r.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE rp.permission_code = 'activity.view'")->fetchAll(PDO::FETCH_COLUMN);
    $others = static fn (): int => (int) $pdo->query("SELECT COUNT(*) FROM role_permissions WHERE permission_code <> 'activity.view'")->fetchColumn();
    $was = [$rows(), $others()];
    truthy(count($was[0]) >= 5, 'there are records');
    same(['owner'], $may());
    $file = '0028_add_activity_permission.sql';
    foreach (Migrator::split((string) file_get_contents(dirname(TTO_PUBLIC) . "/scripts/undo/$file")) as $sql) {
        $pdo->exec($sql);
    }
    Auth::reset();
    same([[], $was], [$may(), [$rows(), $others()]], 'undone: the records and the other permissions stay');
    same(403, get('/admin/activity')->status, 'nobody can open the page');
    same([$file], (new Migrator($pdo, TTO_PUBLIC . '/migrations'))->migrate());
    Auth::reset();
    same([['owner'], $was, 200], [$may(), [$rows(), $others()], get('/admin/activity')->status], 'upgraded again');
});
