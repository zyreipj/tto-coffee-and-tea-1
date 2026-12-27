<?php
declare(strict_types=1);

namespace Tto\Audit;

use Tto\Cafe\Hours;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Order\Preparation;
use Tto\Order\Status;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
use Tto\Report\Export;

defined('TTO_PUBLIC') || exit;

/**
 * An activity record in plain words (docs/phases/PHASE-9.md, Part C). Only the details that a kind of record names
 * here are shown, and only when they look as expected. Everything else is "Hidden detail".
 * A new kind of record needs its screen in SCREENS and its words in words(); a test checks it.
 */
final class ActivityText
{
    public const HIDDEN = 'Hidden detail';
    private const MISSING = 'not recorded';

    /** What to search by => [label, how the names of its records start] */
    public const GROUPS = [
        'signin' => ['Sign-in', ['signin']],
        'team' => ['Team', ['account']],
        'devices' => ['Devices', ['device']],
        'menu' => ['Menu and prices', ['product', 'category', 'extra']],
        'cafe' => ['Hours, ordering and café details', ['ordering', 'hours', 'kitchen', 'cafe']],
        'orders' => ['Orders', ['order']],
        'payments' => ['Payments', ['payment']],
        'points' => ['Points, rewards, stickers and invitations', ['loyalty', 'reward', 'campaign', 'stickers', 'referral']],
        'customers' => ['Customer accounts', ['customer']],
        'news' => ['News and emails', ['news']],
        'reports' => ['Report downloads', ['report']],
    ];

    /** Every kind of record the app writes => the screen it is done on. A record with a "source" says it itself. */
    public const SCREENS = [
        'signin.locked' => 'Team sign-in',
        'account.created' => 'Team', 'account.turned_on' => 'Team', 'account.turned_off' => 'Team', 'account.role_changed' => 'Team', 'account.new_password' => 'Team',
        'device.registered' => 'Devices', 'device.revoked' => 'Devices',
        'product.created' => 'Menu', 'product.renamed' => 'Menu', 'product.price_changed' => 'Menu', 'product.shown' => 'Menu', 'product.hidden' => 'Menu', 'product.text_changed' => 'Menu',
        'product.sold_out' => 'Orders or Menu', 'product.available' => 'Orders or Menu',
        'category.created' => 'Menu groups', 'category.renamed' => 'Menu groups', 'category.price_changed' => 'Menu groups', 'category.shown' => 'Menu groups', 'category.hidden' => 'Menu groups', 'category.text_changed' => 'Menu groups',
        'extra.created' => 'Menu extras', 'extra.renamed' => 'Menu extras', 'extra.price_changed' => 'Menu extras', 'extra.shown' => 'Menu extras', 'extra.hidden' => 'Menu extras', 'extra.text_changed' => 'Menu extras',
        'ordering.paused' => 'Orders', 'ordering.resumed' => 'Orders', 'kitchen.times_changed' => 'Opening hours', 'hours.changed' => 'Opening hours', 'cafe.details_changed' => 'Café details',
        'order.placed' => 'POS', 'order.status_changed' => '', 'order.item_removed' => '', 'order.item_ready_undone' => 'Kitchen',
        'payment.recorded' => 'POS', 'payment.corrected' => 'POS', 'payment.voided' => 'Payments', 'payment.refunded' => 'Payments', 'payment.requested' => 'POS', 'payment.request_declined' => 'Payments',
        'loyalty.rules_changed' => 'Points', 'loyalty.corrected' => "A customer's points and stickers", 'stickers.corrected' => "A customer's points and stickers",
        'reward.added' => 'Rewards', 'reward.changed' => 'Rewards', 'reward.used' => '', 'reward.returned' => '',
        'campaign.added' => 'Sticker campaigns', 'campaign.changed' => 'Sticker campaigns', 'campaign.turned_on' => 'Sticker campaigns', 'campaign.turned_off' => 'Sticker campaigns', 'campaign.stopped' => 'Sticker campaigns',
        'referral.rules_changed' => 'Invitations',
        'customer.new_password' => 'Customer account', 'customer.deleted' => 'Customer account',
        'news.published' => 'News', 'news.ended' => 'News', 'news.emailed' => 'News', 'news.emails_switched' => 'News',
        'report.downloaded' => 'Reports',
    ];

    /** Where an order, payment or reward was changed. The owner area is always the Payments page. */
    private const SOURCES = ['website' => 'Website', 'pos' => 'POS', 'orders_screen' => 'Orders', 'kitchen' => 'Kitchen', 'owner_area' => 'Payments', 'system' => 'Automatic'];

    private const CAFE_FIELDS = ['cafe_address' => 'address', 'cafe_phone' => 'phone', 'cafe_details_are_samples' => 'whether the details are samples', 'customer_can_cancel' => 'whether customers can cancel',
        'cafe_facebook' => 'Facebook link', 'cafe_instagram' => 'Instagram link', 'cafe_tiktok' => 'TikTok link'];

    /** @var array<string,mixed> the details not shown yet */
    private array $left;
    private int $hidden = 0;
    /** @var list<array{string, string, ?string}> what changed, the new value, the old one */
    private array $lines = [];

    /** @param array<string,mixed> $row @param array<string, array<int|string,string>> $names */
    private function __construct(private readonly array $row, private readonly array $names)
    {
        $d = $row['details'] === null ? [] : json_decode((string) $row['details'], true);
        if (!is_array($d)) {
            $d = [];
            $this->hidden = 1;
        }
        $this->left = $d;
    }

    /**
     * @param array<string,mixed> $row one activity record @param array<string, array<int|string,string>> $names behind the numbers in the records
     * @return array{at: string, text: string, where: string, lines: list<array{string, string, ?string}>, hidden: int} hidden: how many details aren't shown
     */
    public static function of(array $row, array $names): array
    {
        $r = new self($row, $names);
        $action = (string) $row['action'];
        if (isset(self::SCREENS[$action])) {
            $where = isset($r->left['source']) ? $r->code('source', self::SOURCES) : self::SCREENS[$action];
            $text = $r->words($action);
            if ($row['actor_type'] === 'system') { // nobody was signed in
                $where = ['account.new_password' => 'Password link', 'account.created' => 'Setup'][$action] ?? $where;
            }
        } else {
            $where = '';
            $text = $r->who() . ' made a change that this page doesn\'t know yet' . (preg_match('/^[a-z_]+(\.[a-z_]+)?$/D', $action) ? ": $action" : '') . '.';
        }
        return ['at' => (string) $row['created_at'], 'text' => $text, 'where' => $where, 'lines' => $r->lines, 'hidden' => $r->hidden + count($r->left)];
    }

    private function words(string $action): string
    {
        [$type, $what] = explode('.', $action);
        $who = $this->who();
        $subject = (int) $this->row['subject_id'];
        switch ($type) {
            case 'signin':
                return 'The system locked sign-in for ' . ($subject > 0 ? $this->member($subject) : 'an unknown account') . ', after too many wrong passwords' . ($this->row['actor_type'] === 'team' ? " while $who was signed in there" : '') . '.';
            case 'account':
                $member = $this->member($subject);
                $system = $this->row['actor_type'] === 'system';
                return match ($what) {
                    'created' => ($system ? 'A team account was made for ' : "$who made a team account for ") . "$member, as " . $this->code('role', $this->names['roles']) . '.',
                    'turned_on' => "$who turned on the account of $member.",
                    'turned_off' => "$who turned off the account of $member.",
                    'role_changed' => "$who changed the role of $member from " . $this->code('from', $this->names['roles'], 'no role') . ' to ' . $this->code('to', $this->names['roles']) . '.',
                    'new_password' => $system ? "A new password was set for $member, with the link sent by email." : "$who set a new password for $member.",
                };
            case 'device':
                return $what === 'registered' ? "$who registered the device " . $this->text('name') . ' for ' . $this->code('type', \Tto\Devices\Devices::TYPES) . '.' : "$who removed the device " . (self::plain($this->names['devices'][$subject] ?? self::MISSING) ?? self::HIDDEN) . '.';
            case 'product':
            case 'category':
            case 'extra':
                $kind = ['product' => '', 'category' => 'the group ', 'extra' => 'the extra '][$type];
                return match ($what) {
                    'created' => "$who added $kind" . $this->text('name') . (isset($this->left['price']) ? ' at ' . $this->pesos('price') : '') . '.',
                    'renamed' => "$who renamed $kind" . $this->text('from') . ' to ' . $this->text('to') . '.',
                    'price_changed' => "$who changed the price of $kind" . $this->text('name') . ' from ' . $this->pesos('from') . ' to ' . $this->pesos('to') . '.',
                    'shown' => "$who showed $kind" . $this->text('name') . ' on the menu again.',
                    'hidden' => "$who hid $kind" . $this->text('name') . ' from the menu.',
                    'text_changed' => "$who changed the text of $kind" . $this->text('name') . '.',
                    'sold_out' => "$who marked " . $this->text('name') . ' as sold out for the day.',
                    'available' => "$who marked " . $this->text('name') . ' as available again.',
                };
            case 'ordering':
                return $what === 'paused' ? "$who paused online ordering." : "$who turned online ordering on again.";
            case 'kitchen':
                $this->pairs(array_map(static fn (array $t): string => $t[0], Preparation::TIMES), static fn (mixed $v): ?string => self::whole($v) === null ? null : $v . ($v === 1 ? ' minute' : ' minutes'));
                return "$who changed the kitchen times.";
            case 'hours':
                $this->pairs(Hours::DAYS, self::hours(...));
                return "$who changed the opening hours.";
            case 'cafe':
                $fields = $this->take('fields');
                $known = is_array($fields) ? array_intersect_key(self::CAFE_FIELDS, array_flip(array_filter($fields, 'is_string'))) : [];
                $this->hidden += is_array($fields) ? count($fields) - count($known) : 1;
                if (isset($this->left['customer_can_cancel'])) {
                    $this->fields(['customer_can_cancel' => ['Customers can cancel an order', self::yes(...)]]);
                }
                return "$who changed the café details" . ($known === [] ? '' : ': ' . implode(', ', $known)) . '.';
            case 'order':
                return $this->orderWords($what, $who);
            case 'payment':
                return $this->paymentWords($what, $who);
            case 'customer':
                if ($what === 'new_password') {
                    return 'A customer changed their password.';
                }
                $reason = $this->take('reason');
                $this->hidden += in_array($reason, ['customer asked', 'inactive'], true) ? 0 : 1;
                return $reason === 'inactive' ? 'The system deleted a customer account that wasn\'t used for a long time.' : ($reason === 'customer asked' ? 'A customer deleted their account.' : 'A customer account was deleted.');
            case 'news':
                if ($what === 'emails_switched') {
                    return "$who switched the café's news and reminder emails " . $this->show('is_on', static fn (mixed $v): ?string => self::yes($v) === null ? null : (self::yes($v) === 'yes' ? 'on' : 'off')) . '.';
                }
                $title = $this->text('title');
                if ($what === 'emailed') {
                    $n = $this->show('customers', self::whole(...));
                    return "$who put the news \"$title\" on the list to email, for $n " . ($n === '1' ? 'customer' : 'customers') . '.';
                }
                return $what === 'ended' ? "$who ended the news \"$title\"." : "$who published the news \"$title\", until " . $this->show('last_day', static fn (mixed $v): ?string => is_string($v) && \Tto\Report\Period::date($v) !== null ? Campaigns::day($v) : null) . '.';
            case 'report':
                $report = $this->code('report', array_map(static fn (array $r): string => $r[0], Export::REPORTS));
                $day = static fn (mixed $v): ?string => is_string($v) && \Tto\Report\Period::date($v) !== null ? Campaigns::day($v) : null;
                [$from, $to] = [$this->show('from', $day), $this->show('to', $day)];
                $rows = $this->show('rows', self::whole(...));
                return "$who downloaded the report \"$report\" for " . ($from === $to ? $from : "$from to $to") . (isset($this->left['branch']) ? ', ' . $this->show('branch', fn (mixed $v): ?string => self::whole($v) === null ? null : self::plain($this->names['branches'][$v] ?? null)) : '')
                    . ", with $rows " . ($rows === '1' ? 'row' : 'rows') . '.';
            default:
                return $this->loyaltyWords($type, $what, $who);
        }
    }

    private function orderWords(string $what, string $who): string
    {
        $order = $this->number('number');
        switch ($what) {
            case 'placed':
                return "$who made order $order at the counter" . ($this->take('customer_id') === null ? '' : ', for a customer with an account') . '.';
            case 'item_removed':
                $text = "$who took " . $this->text('item') . " off order $order. " . $this->reason(Preparation::REMOVAL_REASONS);
                $this->change('Total', 'total_from', 'total_to', self::peso(...));
                return $text;
            case 'item_ready_undone':
                return "$who changed " . $this->text('item') . " in order $order from Ready back to Preparing.";
            default:
                $cancelled = ($this->left['to'] ?? null) === 'cancelled';
                $from = $this->code('from', Status::LABELS);
                $to = $this->code('to', Status::LABELS);
                return $cancelled ? "$who cancelled order $order. It was \"$from\"." . (isset($this->left['reason']) ? ' ' . $this->reason(Status::CANCEL_REASONS) : '') : "$who changed order $order from \"$from\" to \"$to\".";
        }
    }

    private function paymentWords(string $what, string $who): string
    {
        $order = isset($this->left['number']) ? $this->number('number') : self::orderNumber($this->names['payments'][(int) $this->row['subject_id']] ?? null) ?? self::MISSING;
        $methods = PaymentService::METHODS;
        if (($this->left['method'] ?? null) === PaymentService::REWARD && in_array($what, ['recorded', 'voided'], true)) {
            unset($this->left['method']);
            $this->centavos('centavos');
            if ($what === 'recorded') {
                return "$who saved order $order with nothing to pay, because of a reward.";
            }
            $why = $this->take('reason');
            $this->hidden += $why === 'cancelled' ? 0 : 1;
            return "The ₱0 payment of order $order ended, because $who cancelled the order.";
        }
        switch ($what) {
            case 'recorded':
                return "$who recorded a payment of " . $this->centavos('centavos') . " for order $order, by " . $this->code('method', $methods) . '.';
            case 'corrected':
                return "$who corrected how order $order was paid, from " . $this->code('from', $methods) . ' to ' . $this->code('to', $methods) . '.';
            case 'voided':
                return "$who voided the payment of " . $this->centavos('centavos') . " for order $order, by " . $this->code('method', $methods) . '. ' . $this->reason(PaymentService::VOID_REASONS);
            case 'refunded':
                return "$who refunded " . $this->centavos('centavos') . " for order $order, by " . $this->code('method', $methods) . '. ' . $this->reason(PaymentService::REFUND_REASONS);
            case 'request_declined':
                return "$who declined the request about the payment for order $order.";
            default: // requested
                $kind = $this->take('kind');
                $all = $this->take('centavos');
                if ($kind === 'void') {
                    $this->hidden += $all === null ? 0 : 1;
                    return "$who asked a manager to void the payment for order $order. " . $this->reason(PaymentService::VOID_REASONS);
                }
                if ($kind !== 'refund') {
                    $this->hidden += $all === null ? 1 : 2;
                    return "$who asked a manager about the payment for order $order.";
                }
                return "$who asked a manager to refund " . ($all === null ? 'everything' : self::money($all) ?? self::HIDDEN) . " for order $order. " . $this->reason(PaymentService::REFUND_REASONS);
        }
    }

    private function loyaltyWords(string $type, string $what, string $who): string
    {
        $points = static fn (mixed $v): ?string => self::whole($v) === null ? null : LoyaltyService::text((int) $v);
        $count = static fn (mixed $v): ?string => self::whole($v);
        $minimum = ['Smallest order', static fn (mixed $v): ?string => (string) self::whole($v) === '0' ? 'none' : self::peso($v)];
        $groups = ['Menu groups', $this->groups(...)];
        $on = static fn (mixed $v): ?string => self::yes($v) === null ? null : (self::yes($v) === 'yes' ? 'on' : 'off');
        if ($type === 'referral') {
            $this->fields(['is_on' => ['Invitations', $on], 'friend_points' => ['Points for the friend', $points], 'inviter_points' => ['Points for the customer who invites', $points], 'minimum_order' => ['Smallest order', self::peso(...)],
                'days' => ['Days to order', $count], 'monthly_limit' => ['Most rewarded friends in a month', $count]]);
            return "$who changed the rules for invitations.";
        }
        if ($type === 'loyalty' && $what === 'rules_changed') {
            $this->fields(['is_on' => ['Collecting points', $on], 'pesos_per_point' => ['Pesos for 1 point', self::peso(...)], 'minimum_order' => $minimum, 'category_ids' => $groups,
                'expiry_months' => ['Points expire after', static fn (mixed $v): ?string => $v === null ? 'never' : (self::whole($v) === null ? null : "$v months")]]);
            return "$who changed the rules for points.";
        }
        if ($type === 'loyalty' || $type === 'stickers') {
            $sticker = $type === 'stickers';
            $n = $this->take($sticker ? 'stickers' : 'points');
            $total = $this->take($sticker ? 'total' : 'balance');
            $say = $sticker ? static fn (int $v): string => LoyaltyService::stickerText($v) : static fn (int $v): string => LoyaltyService::text($v);
            $known = self::whole($n) !== null;
            $text = "$who " . ($known ? ((int) $n < 0 ? 'removed ' : 'added ') . $say(abs((int) $n)) . ((int) $n < 0 ? ' from' : ($sticker ? ' to' : ' for')) : 'made a correction for') . ' a customer' . ($sticker ? "'s card for " . $this->text('campaign') : '') . '. '
                . $this->reason($sticker ? LoyaltyService::STICKER_REASONS : LoyaltyService::REASONS);
            if ($known && self::whole($total) !== null) {
                $this->lines[] = [$sticker ? 'Stickers in all' : 'Balance', $say((int) $total), $say((int) $total - (int) $n)];
            } else {
                $this->hidden += $known ? 1 : 2;
            }
            return $text;
        }
        if ($what === 'used' || $what === 'returned') {
            $order = self::orderNumber($this->names['orders'][(int) $this->row['subject_id']] ?? null) ?? self::MISSING;
            $card = $this->take('card') !== null; // the card's own number stays out
            $n = $this->take('points');
            $reward = $this->text('reward');
            $n = self::whole($n) === null ? self::HIDDEN : $points($n);
            if ($what === 'used') {
                return "$who used the reward $reward on order $order, for " . ($card ? 'a full sticker card' : $n) . '. It took ' . $this->pesos('pesos') . ' off.';
            }
            return "$who removed the reward $reward from order $order. " . ($card ? 'It had been paid for with a full sticker card.' : ($n === $points(0) ? 'No points went back.' : "$n went back to the customer."));
        }
        if ($type === 'reward') {
            $name = $this->ownName('rewards');
            $this->fields(['name' => ['Name', self::plain(...)], 'kind' => ['Kind', static fn (mixed $v): ?string => is_string($v) ? Rewards::KINDS[$v] ?? null : null], 'points' => ['Price', $points], 'amount' => ['Worth', self::peso(...)],
                'minimum_order' => $minimum, 'category_ids' => $groups, 'is_shown' => ['Customers see it', self::yes(...)]]);
            return $what === 'added' ? "$who added a reward." : "$who changed the reward $name.";
        }
        $day = static fn (mixed $v): ?string => $v === null ? 'not set' : (is_string($v) && \Tto\Report\Period::date($v) !== null ? Campaigns::day($v) : null);
        $dates = ['first_day' => ['First day', $day], 'last_day' => ['Last day', $day], 'reward_last_day' => ['Last day to use a reward', $day]];
        if ($what === 'added' || $what === 'changed') {
            $name = $this->ownName('campaigns');
            $described = $this->take('description');
            if ($what === 'changed' && $described !== null) {
                $this->lines[] = ['Description', 'changed', null];
            }
            $this->fields(['name' => ['Name', self::plain(...)]] + $dates + ['give' => ['How stickers are given', static fn (mixed $v): ?string => is_string($v) ? Campaigns::GIVE[$v] ?? null : null], 'minimum_order' => $minimum,
                'most_per_order' => ['Most stickers per order', $count], 'category_ids' => $groups, 'needed' => ['Stickers for a full card', $count], 'most_cards' => ['Cards each customer can fill', $count],
                'reward_id' => ['Reward for a full card', fn (mixed $v): ?string => self::whole($v) === null ? null : self::plain($this->names['rewards'][(int) $v] ?? null)]]);
            return $what === 'added' ? "$who added a sticker campaign." : "$who changed the sticker campaign $name.";
        }
        $name = $this->text('name');
        if ($what === 'turned_on') {
            $this->fields($dates);
            return "$who turned on the sticker campaign $name.";
        }
        $joined = $this->take('joined');
        $this->hidden += self::whole($joined) === null ? 1 : 0;
        return $what === 'turned_off' ? "$who turned off the sticker campaign $name. Nobody had joined it." : "$who stopped the sticker campaign $name early." . (self::whole($joined) === null ? '' : ' Customers who had joined: ' . self::whole($joined) . '.');
    }

    /** The reward's or campaign's name now. When a record is about the name itself, that is a line of its own. */
    private function ownName(string $of): string
    {
        return self::plain($this->names[$of][(int) $this->row['subject_id']] ?? self::MISSING) ?? self::HIDDEN;
    }

    /** Never a customer's name or number. */
    private function who(): string
    {
        $id = $this->row['actor_id'];
        return match ($this->row['actor_type']) {
            'team' => $id === null ? 'A team member' : ucfirst($this->member((int) $id)),
            'customer' => $id === null && !str_starts_with((string) $this->row['action'], 'reward.') ? 'A guest' : 'A customer', // only customers with an account have rewards
            default => 'The system',
        };
    }

    private function member(int $id): string
    {
        return $this->names['team'][$id] ?? 'a former team member';
    }

    /** Takes a detail off the list of what is still to be shown. */
    private function take(string $key): mixed
    {
        $v = $this->left[$key] ?? null;
        unset($this->left[$key]);
        return $v;
    }

    /** @param callable(mixed): ?string $show null when it isn't what is expected */
    private function show(string $key, callable $show): string
    {
        if (!array_key_exists($key, $this->left)) {
            return self::MISSING;
        }
        return $show($this->take($key)) ?? self::HIDDEN;
    }

    private function text(string $key): string
    {
        return $this->show($key, self::plain(...));
    }

    private function number(string $key): string
    {
        return $this->show($key, self::orderNumber(...));
    }

    private function pesos(string $key): string
    {
        return $this->show($key, self::peso(...));
    }

    private function centavos(string $key): string
    {
        return $this->show($key, self::money(...));
    }

    /** @param array<string,string> $labels the only values it can have */
    private function code(string $key, array $labels, string $none = self::MISSING): string
    {
        return $this->show($key, static fn (mixed $v): ?string => $v === null ? $none : (is_string($v) ? $labels[$v] ?? null : null));
    }

    /** The chosen reason. A typed one is saved as "other". @param array<string,string> $labels */
    private function reason(array $labels): string
    {
        return 'Reason: ' . $this->code('reason', $labels + ['other' => 'Other']) . '.';
    }

    /** Old and new value in two details. @param callable(mixed): ?string $show */
    private function change(string $label, string $from, string $to, callable $show): void
    {
        $was = $this->show($from, $show);
        $now = $this->show($to, $show);
        if ($was !== $now || $was === self::HIDDEN) {
            $this->lines[] = [$label, $now, $was];
        }
    }

    /** The details named here, each with its new value or its old and new one. @param array<string, array{string, callable(mixed): ?string}> $known */
    private function fields(array $known): void
    {
        foreach ($known as $key => [$label, $show]) {
            if (!array_key_exists($key, $this->left)) {
                continue;
            }
            $v = $this->take($key);
            $both = is_array($v) && count($v) === 2 && array_key_exists('from', $v) && array_key_exists('to', $v);
            $this->lines[] = [$label, $show($both ? $v['to'] : $v) ?? self::HIDDEN, $both ? $show($v['from']) ?? self::HIDDEN : null];
        }
    }

    /** "from" and "to" that each hold several values. @param array<int|string,string> $labels @param callable(mixed): ?string $show */
    private function pairs(array $labels, callable $show): void
    {
        $sides = [$this->take('from'), $this->take('to')];
        [$from, $to] = array_map(static fn (mixed $v): array => is_array($v) ? $v : [], $sides);
        $this->hidden += count(array_filter($sides, static fn (mixed $v): bool => !is_array($v))) + count(array_diff_key($from + $to, $labels));
        foreach (array_intersect_key($labels, $from + $to) as $k => $label) {
            $this->lines[] = [$label, array_key_exists($k, $to) ? $show($to[$k]) ?? self::HIDDEN : self::MISSING, array_key_exists($k, $from) ? $show($from[$k]) ?? self::HIDDEN : self::MISSING];
        }
    }

    /** A name that the team typed. Never one that holds an email, a link, a phone number or something secret-looking. */
    private static function plain(mixed $v): ?string
    {
        if (!is_string($v) || $v === '' || mb_strlen($v) > 200 || preg_match('#\S@\S|://|www\.|\$2y\$|[A-Za-z0-9+/_=-]{24}#i', $v)) {
            return null;
        }
        // Seven digits or more, apart from years, can be a phone number
        return preg_match('/\d(?:[\s().\/+-]*\d){6}/', (string) preg_replace('/\b20\d\d\b/', ' ', $v)) ? null : $v;
    }

    private static function orderNumber(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^TTO-\d{4,9}$/D', $v) ? $v : null;
    }

    private static function whole(mixed $v): ?string
    {
        return is_int($v) && abs($v) < 1000000000 ? (string) $v : null;
    }

    private static function peso(mixed $v): ?string
    {
        return self::whole($v) === null ? null : peso((int) $v);
    }

    private static function money(mixed $v): ?string
    {
        return self::whole($v) === null ? null : Money::format((int) $v);
    }

    private static function yes(mixed $v): ?string
    {
        return in_array($v, [true, 1], true) ? 'yes' : (in_array($v, [false, 0], true) ? 'no' : null);
    }

    private static function hours(mixed $v): ?string
    {
        return $v === 'closed' ? 'closed' : (is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d-([01]\d|2[0-3]):[0-5]\d$/D', $v) ? implode(' to ', array_map([Hours::class, 'label'], explode('-', $v))) : null);
    }

    /** Menu groups under today's names. */
    private function groups(mixed $v): ?string
    {
        if (!is_array($v) || array_filter($v, static fn (mixed $id): bool => !is_int($id)) !== []) {
            return null;
        }
        return $v === [] ? 'none' : implode(', ', array_map(fn (int $id): string => self::plain($this->names['groups'][$id] ?? 'a removed group') ?? self::HIDDEN, $v));
    }
}
