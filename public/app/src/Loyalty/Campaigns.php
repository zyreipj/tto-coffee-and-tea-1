<?php
declare(strict_types=1);

namespace Tto\Loyalty;

use Tto\Audit\Audit;
use Tto\Db;
use Tto\Menu\Menu;
use Tto\Order\OrderService;
use Tto\Payment\PaymentService;

defined('TTO_PUBLIC') || exit;

/**
 * Sticker campaigns: their settings, how many stickers an order is worth, and what a customer's cards look
 * like (docs/modules/LOYALTY.md). LoyaltyService gives and takes the stickers and the rewards of full cards.
 * Days are Manila days, and the last day counts to its end.
 */
final class Campaigns
{
    /** Filled in when a campaign without dates is turned on. */
    public const RUN_DAYS = 30;
    public const USE_DAYS = 30;

    public const MAX_NEEDED = 30;
    public const MAX_PER_ORDER = 20;
    public const MAX_CARDS = 20;

    public const GIVE = ['per_item' => 'One for each item', 'per_order' => 'One for each order'];
    public const STATES = ['off' => 'Off', 'coming' => 'Starts later', 'running' => 'Running', 'ended' => 'Ended', 'stopped' => 'Stopped'];
    public const CARD_GONE = "This card's reward can't be used. It was already used, taken back or is past its last day.";

    /** Fixed once someone joined. */
    private const RULES = ['first_day', 'give', 'minimum_order', 'most_per_order', 'category_ids', 'needed', 'most_cards', 'reward_id'];

    private static function select(string $more = ''): string
    {
        return 'SELECT c.*, ' . $more . '(SELECT COUNT(*) FROM campaign_enrollments n WHERE n.campaign_id = c.id) AS joined FROM sticker_campaigns c ';
    }

    /** @return list<array<string,mixed>> newest first */
    public static function all(): array
    {
        return array_map([self::class, 'read'], Db::pdo()->query(self::select() . 'ORDER BY c.id DESC')->fetchAll());
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare(self::select() . 'WHERE c.id = ?');
        $s->execute([$id]);
        $c = $s->fetch();
        return $c ? self::read($c) : null;
    }

    /** Keeps the campaign from changing until the transaction ends. Lock its reward first, then this, then the points account. */
    public static function lock(\PDO $pdo, int $id): void
    {
        $s = $pdo->prepare('SELECT id FROM sticker_campaigns WHERE id = ? LOCK IN SHARE MODE');
        $s->execute([$id]);
        $s->fetchAll();
    }

    /** @param array<string,mixed> $c @return array<string,mixed> with 'state' */
    private static function read(array $c): array
    {
        foreach (['id', 'is_on', 'minimum_order', 'most_per_order', 'needed', 'most_cards', 'reward_id', 'joined'] as $k) {
            $c[$k] = (int) $c[$k];
        }
        $c['category_ids'] = $c['category_ids'] === '' ? [] : array_map('intval', explode(',', (string) $c['category_ids']));
        $c['state'] = match (true) {
            $c['is_on'] !== 1 => 'off',
            $c['stopped_at'] !== null => 'stopped',
            self::today() > $c['last_day'] => 'ended',
            self::today() < $c['first_day'] => 'coming',
            default => 'running',
        };
        return $c;
    }

    public static function today(): string
    {
        return substr(PaymentService::now(), 0, 10);
    }

    /** How stickers are collected, in plain words. @param array<string,mixed> $c */
    public static function describe(array $c): string
    {
        $groups = Rules::groupNames($c);
        return $c['give'] === 'per_item'
            ? "1 sticker for each item from $groups, at most {$c['most_per_order']} per order."
            : '1 sticker for each order' . ($c['minimum_order'] > 0 ? ' of ' . peso($c['minimum_order']) . ' or more' : '') . " with an item from $groups.";
    }

    /**
     * The stickers these items are worth. A free item gives none, because nobody paid for it, and an order
     * nobody paid for gives none.
     * @param array<string,mixed> $c @param array<array<string,mixed>> $lines items still on the order
     * @param int $kept centavos the café keeps for the whole order @param int|string|null $free the "key" of the line with the free item
     */
    public static function stickers(array $c, array $lines, int $kept, int|string|null $free): int
    {
        if ($kept <= 0) {
            return 0;
        }
        $items = 0;
        foreach ($lines as $l) {
            if (in_array((int) $l['category_id'], $c['category_ids'], true)) {
                $items += (int) $l['quantity'] - ($free !== null && (string) $l['key'] === (string) $free ? 1 : 0);
            }
        }
        if ($c['give'] === 'per_order') {
            return $items > 0 && $kept >= $c['minimum_order'] * 100 ? 1 : 0;
        }
        return min($items, $c['most_per_order']);
    }

    /**
     * The campaigns an order placed now by this account gives stickers for: joined, running, and with a card
     * that isn't full yet. @return list<array<string,mixed>>
     */
    public static function collecting(int $accountId): array
    {
        $s = Db::pdo()->prepare(self::select() . "JOIN campaign_enrollments e ON e.campaign_id = c.id
            WHERE e.account_id = ? AND (SELECT COUNT(*) FROM sticker_rewards w WHERE w.enrollment_id = e.id AND w.status IN ('ready', 'used')) < c.most_cards ORDER BY c.id");
        $s->execute([$accountId]);
        return array_values(array_filter(array_map([self::class, 'read'], $s->fetchAll()), static fn (array $c): bool => $c['state'] === 'running'));
    }

    /** The campaigns this customer could still join. @return list<array<string,mixed>> */
    public static function joinable(int $customerId): array
    {
        $s = Db::pdo()->prepare('SELECT e.campaign_id FROM campaign_enrollments e JOIN loyalty_accounts a ON a.id = e.account_id WHERE a.customer_id = ?');
        $s->execute([$customerId]);
        $joined = array_map('intval', $s->fetchAll(\PDO::FETCH_COLUMN));
        return array_values(array_filter(self::all(), static fn (array $c): bool => in_array($c['state'], ['running', 'coming'], true) && !in_array($c['id'], $joined, true)));
    }

    /**
     * The cards of a customer, newest campaign first. Each campaign has
     * 'enrollment_id', 'stickers' (all of them), 'rewards' (from full cards, with the order they were used on),
     * 'on_card' (stickers on the card being filled; below zero when some were taken back after a reward was
     * used; null when every card is full), and 'usable' (today is not past the rewards' last day).
     * @param bool $all also campaigns whose rewards can't be used any more
     * @return list<array<string,mixed>>
     */
    public static function cards(int $customerId, bool $all = false): array
    {
        $s = Db::pdo()->prepare(self::select('e.id AS enrollment_id, e.stickers, ') . 'JOIN campaign_enrollments e ON e.campaign_id = c.id JOIN loyalty_accounts a ON a.id = e.account_id WHERE a.customer_id = ? ORDER BY c.id DESC');
        $s->execute([$customerId]);
        $r = Db::pdo()->prepare("SELECT w.id, w.card_number, w.status, o.order_number, o.public_token FROM sticker_rewards w
            LEFT JOIN reward_redemptions d ON d.live_sticker_reward_id = w.id LEFT JOIN orders o ON o.id = d.order_id WHERE w.enrollment_id = ? ORDER BY w.card_number");
        $out = [];
        foreach (array_map([self::class, 'read'], $s->fetchAll()) as $c) {
            $usable = self::today() <= $c['reward_last_day'];
            if (!$all && !$usable) {
                continue;
            }
            $r->execute([$c['enrollment_id']]);
            $rewards = $r->fetchAll();
            $full = count(array_filter($rewards, static fn (array $w): bool => in_array($w['status'], ['ready', 'used'], true)));
            $out[] = ['enrollment_id' => (int) $c['enrollment_id'], 'stickers' => (int) $c['stickers']] + $c + ['rewards' => $rewards, 'usable' => $usable,
                'on_card' => $full >= $c['most_cards'] ? null : (int) $c['stickers'] - $full * $c['needed'], 'reward' => Rewards::find($c['reward_id'])];
        }
        return $out;
    }

    /** The full cards a customer can use a reward of now. @return list<array{id:int, campaign:string, reward:array<string,mixed>, last_day:string}> */
    public static function ready(int $customerId): array
    {
        $out = [];
        foreach (self::cards($customerId) as $c) {
            foreach ($c['rewards'] as $w) {
                if ($w['status'] === 'ready') {
                    $out[] = ['id' => (int) $w['id'], 'campaign' => (string) $c['name'], 'reward' => $c['reward'], 'last_day' => (string) $c['reward_last_day']];
                }
            }
        }
        return $out;
    }

    /** What a customer loses with their account: "5 stickers", "1 unused card reward". @return list<string> */
    public static function lostWith(int $customerId): array
    {
        $rewards = count(self::ready($customerId));
        $stickers = 0;
        foreach (self::cards($customerId) as $c) {
            $stickers += in_array($c['state'], ['running', 'coming'], true) ? max(0, (int) $c['on_card']) : 0;
        }
        return [...($stickers > 0 ? [LoyaltyService::stickerText($stickers)] : []), ...($rewards > 0 ? [$rewards . ' unused card reward' . ($rewards === 1 ? '' : 's')] : [])];
    }

    /**
     * The reward of a full card, in the form Rewards::apply() takes: it costs no points, and 'is_shown' says
     * whether this customer can use it now.
     * @return array<string,mixed>
     */
    public static function cardReward(int $cardId, int $customerId): array
    {
        $s = Db::pdo()->prepare('SELECT w.status, c.reward_id, c.name, c.reward_last_day FROM sticker_rewards w JOIN campaign_enrollments e ON e.id = w.enrollment_id JOIN sticker_campaigns c ON c.id = e.campaign_id JOIN loyalty_accounts a ON a.id = e.account_id WHERE w.id = ? AND a.customer_id = ?');
        $s->execute([$cardId, $customerId]);
        $w = $s->fetch();
        $r = $w ? Rewards::find((int) $w['reward_id']) : null;
        if ($r === null) {
            return ['id' => 0, 'card' => $cardId, 'name' => 'Sticker card', 'points' => 0, 'is_shown' => 0];
        }
        return ['card' => $cardId, 'points' => 0, 'is_shown' => $w['status'] === 'ready' && self::today() <= $w['reward_last_day'] ? 1 : 0] + $r;
    }

    /** @param array<string,mixed> $in @param array<string,mixed>|null $was the campaign being changed @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validate(array $in, ?array $was): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim(preg_replace('/\s+/u', ' ', $in[$k]) ?? '') : '';
        $number = static fn (string $k, int $min, int $max): ?int => preg_match('/^\d{1,6}$/', $text($k)) && (int) $text($k) >= $min && (int) $text($k) <= $max ? (int) $text($k) : null;
        $errors = [];
        $name = $text('name');
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = 'Enter a name of up to 60 characters.';
        }
        foreach (self::all() as $c) {
            if ($c['id'] !== ($was['id'] ?? null) && !in_array($c['state'], ['ended', 'stopped'], true) && mb_strtolower($c['name']) === mb_strtolower($name)) {
                $errors['name'] = 'Another campaign has that name. Choose another one.';
            }
        }
        if (mb_strlen($text('description')) > 200) {
            $errors['description'] = 'Keep the description to 200 characters.';
        }
        $data = ['name' => $name, 'description' => $text('description')];
        foreach (['first_day', 'last_day', 'reward_last_day'] as $k) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $text($k));
            if ($text($k) !== '' && (!$d || $d->format('Y-m-d') !== $text($k) || $d->format('Y') > '2099')) {
                $errors[$k] = 'Enter a date, like 2027-01-31.';
            }
            $data[$k] = $text($k) === '' ? null : $text($k);
        }
        if (($was['joined'] ?? 0) > 0) {
            $data = array_intersect_key($was, array_flip(self::RULES)) + $data; // only the texts and later dates
        }
        if (($was['state'] ?? '') === 'stopped') {
            $data['last_day'] = $was['last_day'];
        }
        if (array_intersect_key($errors, ['first_day' => 1, 'last_day' => 1, 'reward_last_day' => 1]) === []) {
            $errors += self::dateErrors($data, $was);
        }
        if (($was['joined'] ?? 0) > 0) {
            return ['errors' => $errors, 'data' => $data];
        }
        $give = $text('give');
        if (!isset(self::GIVE[$give])) {
            $errors['give'] = 'Choose how stickers are given.';
        }
        $minimum = $text('minimum_order') === '' ? 0 : $number('minimum_order', 0, 100000);
        if ($give === 'per_order' && $minimum === null) {
            $errors['minimum_order'] = 'Enter whole pesos, or leave it empty.';
        }
        $most = $number('most_per_order', 1, self::MAX_PER_ORDER);
        if ($give === 'per_item' && $most === null) {
            $errors['most_per_order'] = 'Enter 1 to ' . self::MAX_PER_ORDER . '.';
        }
        $needed = $number('needed', 2, self::MAX_NEEDED);
        if ($needed === null) {
            $errors['needed'] = 'Enter 2 to ' . self::MAX_NEEDED . ' stickers.';
        }
        $cards = $number('most_cards', 1, self::MAX_CARDS);
        if ($cards === null) {
            $errors['most_cards'] = 'Enter 1 to ' . self::MAX_CARDS . ' cards.';
        }
        $groups = array_values(array_intersect(array_map('intval', array_column(Menu::categories(), 'id')), array_map('intval', array_filter((array) ($in['groups'] ?? []), 'is_scalar'))));
        sort($groups);
        if ($groups === []) {
            $errors['groups'] = 'Choose at least one menu group.';
        }
        $reward = $number('reward_id', 1, 999999);
        if ($reward === null || Rewards::find($reward) === null) {
            $errors['reward_id'] = 'Choose the reward for a full card.';
        }
        return ['errors' => $errors, 'data' => $data + [
            'give' => $give, 'minimum_order' => $give === 'per_item' ? 0 : ($minimum ?? $text('minimum_order')), 'most_per_order' => $give === 'per_order' ? 1 : ($most ?? $text('most_per_order')),
            'category_ids' => $groups, 'needed' => $needed ?? $text('needed'), 'most_cards' => $cards ?? $text('most_cards'), 'reward_id' => $reward ?? 0,
        ]];
    }

    /** What is wrong with the three dates. @param array<string,mixed> $d @param array<string,mixed>|null $was @return array<string,string> */
    private static function dateErrors(array $d, ?array $was): array
    {
        [$first, $last, $use] = [$d['first_day'], $d['last_day'], $d['reward_last_day']];
        if ($first === null && $last === null && $use === null && ($was['is_on'] ?? 0) !== 1) {
            return [];
        }
        $out = [];
        foreach (['first_day' => $first, 'last_day' => $last, 'reward_last_day' => $use] as $k => $v) {
            if ($v === null) {
                $out[$k] = ($was['is_on'] ?? 0) === 1 ? 'Enter a date.' : 'Enter all three dates, or none.';
            }
        }
        if ($out !== []) {
            return $out;
        }
        if (($was['joined'] ?? 0) > 0) {
            foreach (['last_day' => $last, 'reward_last_day' => $use] as $k => $v) {
                if ($v < $was[$k]) {
                    $out[$k] = 'Customers already joined, so this day can only move later than ' . self::day((string) $was[$k]) . '.';
                }
            }
        }
        if ($last < $first) {
            $out['last_day'] ??= "The last day can't be before the first day.";
        }
        if ($use < $last) {
            $out['reward_last_day'] ??= "Rewards must be usable until the campaign's last day or later.";
        }
        return $out;
    }

    /** "31 January 2027" */
    public static function day(string $day): string
    {
        return (new \DateTimeImmutable($day))->format('j F Y');
    }

    /** @param array<string,mixed> $d from validate(), without errors @param ?int $id null for a new one, which starts switched off @return array{ok: bool, message: string} */
    public static function save(array $d, ?int $id, int $userId): array
    {
        return self::change($id, static function (\PDO $pdo, ?array $was) use ($d, $id, $userId): array {
            $changed = array_values(array_filter(array_keys($d), static fn (string $k): bool => $d[$k] !== ($was[$k] ?? null)));
            if ($was !== null && $changed === []) {
                return ['ok' => true, 'message' => 'Nothing changed.'];
            }
            // Checked again now that nobody can join meanwhile
            if ($was !== null && $was['joined'] > 0 && array_intersect($changed, self::RULES) !== [] || self::dateErrors($d, $was) !== [] || ($was['state'] ?? '') === 'stopped' && in_array('last_day', $changed, true)) {
                return ['ok' => false, 'message' => 'The campaign changed meanwhile: a customer joined, or it was changed on another screen. Check it, then save again. Nothing was saved.'];
            }
            $row = ['category_ids' => implode(',', $d['category_ids'])] + $d;
            if ($was === null) {
                $row += ['created_by' => $userId, 'created_at' => PaymentService::now()];
                $pdo->prepare('INSERT INTO sticker_campaigns (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
                $id = (int) $pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE sticker_campaigns SET ' . implode(' = ?, ', array_keys($row)) . ' = ? WHERE id = ?')->execute([...array_values($row), $id]);
            }
            $details = [];
            foreach ($changed as $k) {
                $details[$k] = $was === null ? $d[$k] : ['from' => $was[$k], 'to' => $d[$k]];
            }
            Audit::recordAs('team', $userId, $was === null ? 'campaign.added' : 'campaign.changed', 'sticker_campaign', $id, $details);
            return ['ok' => true, 'message' => $was === null ? 'Added ' . $d['name'] . '. It is switched off, so customers don\'t see it yet.' : 'Saved ' . $d['name'] . '.'];
        });
    }

    /** Customers can join from now on. Empty dates are filled in, starting today. @return array{ok: bool, message: string} */
    public static function turnOn(int $id, int $userId): array
    {
        return self::change($id, static function (\PDO $pdo, array $c) use ($id, $userId): array {
            if ($c['state'] !== 'off') {
                return ['ok' => true, 'message' => $c['name'] . ' was already turned on.'];
            }
            $first = $c['first_day'] ?? self::today();
            $last = $c['last_day'] ?? self::plus($first, self::RUN_DAYS - 1);
            $use = $c['reward_last_day'] ?? self::plus($last, self::USE_DAYS);
            if ($last < self::today()) {
                return ['ok' => false, 'message' => 'The last day of ' . $c['name'] . ' has passed. Change its dates first.'];
            }
            $pdo->prepare('UPDATE sticker_campaigns SET is_on = 1, first_day = ?, last_day = ?, reward_last_day = ? WHERE id = ?')->execute([$first, $last, $use, $id]);
            Audit::recordAs('team', $userId, 'campaign.turned_on', 'sticker_campaign', $id, ['name' => $c['name'], 'first_day' => $first, 'last_day' => $last, 'reward_last_day' => $use]);
            return ['ok' => true, 'message' => $c['name'] . ' is on. Customers can join it. It runs from ' . self::day($first) . ' to ' . self::day($last) . ', and rewards can be used until ' . self::day($use) . '.'];
        });
    }

    /**
     * Ends collecting early, for good. Orders already placed still give their stickers, and rewards stay
     * valid until their last day. When nobody joined yet, it is only switched off again.
     * @return array{ok: bool, message: string}
     */
    public static function stop(int $id, int $userId): array
    {
        return self::change($id, static function (\PDO $pdo, array $c) use ($id, $userId): array {
            if (!in_array($c['state'], ['running', 'coming'], true)) {
                return ['ok' => true, 'message' => $c['name'] . " isn't running."];
            }
            $off = $c['joined'] === 0;
            $pdo->prepare($off ? 'UPDATE sticker_campaigns SET is_on = 0 WHERE id = ?' : 'UPDATE sticker_campaigns SET stopped_at = ? WHERE id = ?')->execute($off ? [$id] : [PaymentService::now(), $id]);
            Audit::recordAs('team', $userId, $off ? 'campaign.turned_off' : 'campaign.stopped', 'sticker_campaign', $id, ['name' => $c['name'], 'joined' => $c['joined']]);
            return ['ok' => true, 'message' => $c['name'] . ($off ? ' is switched off. Nobody had joined it.' : ' is stopped. New orders give no stickers. Rewards from full cards can be used until ' . self::day((string) $c['reward_last_day']) . '.')];
        });
    }

    /**
     * Locks the campaign, so nobody can join meanwhile, and runs $fn with it.
     * @param callable(\PDO, ?array<string,mixed>): array{ok: bool, message: string} $fn @return array{ok: bool, message: string}
     */
    private static function change(?int $id, callable $fn): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($id, $fn): array {
            if ($id === null) {
                return $fn($pdo, null);
            }
            $pdo->query("SELECT id FROM sticker_campaigns WHERE id = $id FOR UPDATE")->fetchAll();
            $c = self::find($id);
            return $c === null ? ['ok' => false, 'message' => 'That campaign no longer exists.'] : $fn($pdo, $c);
        }));
    }

    private static function plus(string $day, int $days): string
    {
        return (new \DateTimeImmutable($day))->modify("+$days days")->format('Y-m-d');
    }
}
