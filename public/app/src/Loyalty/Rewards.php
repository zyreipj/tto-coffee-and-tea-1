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
 * The rewards customers can use points or a full sticker card for, and what one takes off an order
 * (docs/modules/LOYALTY.md). Amounts are whole pesos. LoyaltyService takes and returns the points and cards.
 */
final class Rewards
{
    public const KINDS = ['money_off' => 'Money off', 'free_item' => 'Free item'];
    public const GONE = "This reward isn't offered any more.";
    public const NOT_ENOUGH = "There aren't enough points for this reward.";

    /** A reward's value: fixed once it was used, while a customer has a code for it, or once someone collects stickers for it. */
    private const VALUE = ['kind', 'points', 'amount', 'minimum_order', 'category_ids'];

    private static function select(): string
    {
        return 'SELECT r.*, (EXISTS (SELECT 1 FROM reward_redemptions u WHERE u.reward_id = r.id) OR EXISTS (SELECT 1 FROM reward_codes c WHERE c.reward_id = r.id AND c.expires_at >= ' . Db::pdo()->quote(PaymentService::now()) . ')
            OR EXISTS (SELECT 1 FROM sticker_campaigns k JOIN campaign_enrollments e ON e.campaign_id = k.id WHERE k.reward_id = r.id)) AS is_used FROM loyalty_rewards r ';
    }

    /** @return list<array<string,mixed>> the cheapest first, hidden ones last */
    public static function all(): array
    {
        return array_map([self::class, 'read'], Db::pdo()->query(self::select() . 'ORDER BY r.is_shown DESC, r.points, r.id')->fetchAll());
    }

    /** @return list<array<string,mixed>> the ones customers can choose */
    public static function shown(): array
    {
        return array_values(array_filter(self::all(), static fn (array $r): bool => $r['is_shown'] === 1));
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare(self::select() . 'WHERE r.id = ?');
        $s->execute([$id]);
        $r = $s->fetch();
        return $r ? self::read($r) : null;
    }

    /** The reward a customer asked for: one that costs points, or with $card the reward of their own full card. @return array<string,mixed>|null */
    public static function pick(int $id, ?int $card, int $customerId): ?array
    {
        return $card === null ? self::find($id) : Campaigns::cardReward($card, $customerId);
    }

    /** Keeps the reward from changing until the transaction ends. Lock it before the points account. */
    public static function lock(\PDO $pdo, int $id): void
    {
        $s = $pdo->prepare('SELECT id FROM loyalty_rewards WHERE id = ? LOCK IN SHARE MODE');
        $s->execute([$id]);
        $s->fetchAll();
    }

    /** @param array<string,mixed> $r @return array<string,mixed> */
    private static function read(array $r): array
    {
        foreach (['id', 'points', 'amount', 'minimum_order', 'is_shown', 'is_used'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['category_ids'] = $r['category_ids'] === '' ? [] : array_map('intval', explode(',', (string) $r['category_ids']));
        return $r;
    }

    /** What the customer gets, in plain words. @param array<string,mixed> $r */
    public static function describe(array $r): string
    {
        return $r['kind'] === 'money_off'
            ? peso($r['amount']) . ' off an order of ' . peso($r['minimum_order']) . ' or more.'
            : 'One item from ' . Rules::groupNames($r) . ', up to ' . peso($r['amount']) . '. Extras and anything above that are paid.';
    }

    /**
     * A priced order with this reward on it: its "total" is what is left to pay, and a reward that can't be
     * used is one of its "problems", so the order can't be sent until it's removed.
     * @param array{lines: list<array<string,mixed>>, subtotal:int, total:int, problems: list<string>} $priced from Cart::price()
     * @param array<string,mixed>|null $r from pick(); null when it doesn't exist
     * @param int $points what the customer can use now @param ?string $problem another reason it can't be used
     * @return array<string,mixed> with 'discount' and 'reward'
     */
    public static function apply(array $priced, ?array $r, int $points, ?string $problem = null): array
    {
        if ($r === null || $r['is_shown'] !== 1) {
            $problem = isset($r['card']) ? Campaigns::CARD_GONE : self::GONE;
        } elseif ($points < $r['points']) {
            $problem ??= self::NOT_ENOUGH;
        }
        $off = $problem === null ? self::off($r, $priced) : ['discount' => 0, 'key' => null, 'problem' => $problem];
        $priced['reward'] = $off + ['id' => $r['id'] ?? 0, 'card' => $r['card'] ?? null, 'name' => $r['name'] ?? 'Reward'] + array_intersect_key($r ?? [], array_flip(self::VALUE));
        $priced['discount'] = $off['discount'];
        $priced['total'] = $priced['subtotal'] - $off['discount'];
        if ($off['problem'] !== null) {
            $priced['problems'][] = $off['problem'];
        }
        return $priced;
    }

    /** apply() for a page: with the points the customer has now. @param array<string,mixed> $priced @return array<string,mixed> */
    public static function preview(array $priced, int $rewardId, ?int $card, int $customerId, ?string $problem = null): array
    {
        return self::apply($priced, self::pick($rewardId, $card, $customerId), max(0, LoyaltyService::balance($customerId)['balance']), $problem);
    }

    /**
     * What it takes off these items. A free item is the one worth most to the customer.
     * @param array<string,mixed> $r @param array<string,mixed> $priced
     * @return array{discount:int, key:?string, problem:?string} key is the free item's line
     */
    private static function off(array $r, array $priced): array
    {
        if ($r['kind'] === 'money_off') {
            $short = $r['minimum_order'] - $priced['subtotal'];
            return ['discount' => $short > 0 ? 0 : $r['amount'], 'key' => null, 'problem' => $short > 0 ? "{$r['name']} needs an order of " . peso($r['minimum_order']) . ' or more. Add ' . peso($short) . ' more, or remove the reward.' : null];
        }
        $best = ['discount' => 0, 'key' => null, 'problem' => "{$r['name']} needs an item from " . Rules::groupNames($r) . ' in the order. Add one, or remove the reward.'];
        foreach ($priced['lines'] as $l) {
            $worth = min((int) $l['base_price'], $r['amount']);
            if ($l['problem'] === null && in_array((int) $l['category_id'], $r['category_ids'], true) && $worth > $best['discount']) {
                $best = ['discount' => $worth, 'key' => (string) $l['key'], 'problem' => null];
            }
        }
        return $best;
    }

    /** What a reward costs: "300 points" or "a full sticker card". @param array<string,mixed> $r with 'points'; only a card costs none */
    public static function price(array $r): string
    {
        return (int) $r['points'] === 0 ? 'a full sticker card' : LoyaltyService::text((int) $r['points']);
    }

    /** What the page showed for a reward; sent back with the form, and only ever compared. @param array<string,mixed> $priced */
    public static function shownValue(array $priced): ?string
    {
        $r = $priced['reward'] ?? null;
        return $r === null || $r['problem'] !== null ? null : $r['id'] . ':' . $r['points'] . ':' . $r['discount'];
    }

    /**
     * What the order costs with and without one item. The reward stays, but is never more than the items
     * that are left, so the amount never goes up. Without the free item itself, the reward ends.
     * @param array<array<string,mixed>> $items every item of the order, by id @param array<string,mixed>|null $used from LoyaltyService::rewardOn()
     * @return array{before:int, after:int, discount:int, ends:bool}
     */
    public static function without(array $items, int $itemId, int $discount, ?array $used): array
    {
        $sum = (int) array_sum(array_map(static fn (array $i): int => $i['prep_status'] === 'cancelled' ? 0 : (int) $i['line_total'], $items));
        $off = $used !== null && $used['status'] === 'used' ? min($discount, $sum) : 0;
        $left = $sum - (int) $items[$itemId]['line_total'];
        $ends = $off > 0 && (int) $used['order_item_id'] === $itemId;
        $still = $ends ? 0 : min($off, $left);
        return ['before' => $sum - $off, 'after' => $left - $still, 'discount' => $still, 'ends' => $ends];
    }

    /** @param array<string,mixed> $in @param array<string,mixed>|null $was the reward being changed @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validate(array $in, ?array $was): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim(preg_replace('/\s+/u', ' ', $in[$k]) ?? '') : '';
        $number = static fn (string $k, int $max): ?int => preg_match('/^\d{1,6}$/', $text($k)) && (int) $text($k) >= 1 && (int) $text($k) <= $max ? (int) $text($k) : null;
        $errors = [];
        $name = $text('name');
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = 'Enter a name of up to 60 characters.';
        }
        $data = ['name' => $name, 'is_shown' => $text('is_shown') === '1' ? 1 : 0];
        foreach (self::all() as $r) {
            if ($r['id'] !== ($was['id'] ?? null) && $data['is_shown'] === 1 && $r['is_shown'] === 1 && mb_strtolower($r['name']) === mb_strtolower($name)) {
                $errors['name'] = 'Customers already see a reward with that name. Choose another one.';
            }
        }
        if (($was['is_used'] ?? 0) === 1) {
            return ['errors' => $errors, 'data' => $data + array_intersect_key($was, array_flip(self::VALUE))]; // only the name and whether it's shown
        }
        $kind = $text('kind');
        if (!isset(self::KINDS[$kind])) {
            $errors['kind'] = 'Choose what the customer gets.';
        }
        $points = $number('points', 100000);
        if ($points === null) {
            $errors['points'] = 'Enter whole points from 1 to 100,000.';
        }
        $amount = $number('amount', 100000);
        if ($amount === null) {
            $errors['amount'] = 'Enter whole pesos from 1 to 100,000, like 50.';
        }
        $minimum = $number('minimum_order', 100000);
        if ($kind === 'money_off' && ($minimum === null || $amount !== null && $minimum <= $amount)) {
            $errors['minimum_order'] = 'Enter whole pesos, more than the money off, so there is always something to pay.';
        }
        $groups = array_values(array_intersect(array_map('intval', array_column(Menu::categories(), 'id')), array_map('intval', array_filter((array) ($in['groups'] ?? []), 'is_scalar'))));
        sort($groups);
        if ($kind === 'free_item' && $groups === []) {
            $errors['groups'] = 'Choose at least one menu group.';
        }
        return ['errors' => $errors, 'data' => $data + [
            'kind' => $kind, 'points' => $points ?? $text('points'), 'amount' => $amount ?? $text('amount'),
            'minimum_order' => $kind === 'free_item' ? 0 : ($minimum ?? $text('minimum_order')), 'category_ids' => $kind === 'money_off' ? [] : $groups,
        ]];
    }

    /** @param array<string,mixed> $d from validate(), without errors @param ?int $id null for a new one @return array{ok: bool, message: string} */
    public static function save(array $d, ?int $id, int $userId): array
    {
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($d, $id, $userId): array {
            if ($id !== null) {
                $pdo->query("SELECT id FROM loyalty_rewards WHERE id = $id FOR UPDATE")->fetchAll();
            }
            $was = $id === null ? null : self::find($id);
            if ($id !== null && $was === null) {
                return ['ok' => false, 'message' => 'That reward no longer exists.'];
            }
            $changed = array_filter(array_keys($d), static fn (string $k): bool => $d[$k] !== ($was[$k] ?? null));
            if ($changed === []) {
                return ['ok' => true, 'message' => 'Nothing changed.'];
            }
            if ($was !== null && $was['is_used'] === 1 && array_intersect($changed, self::VALUE) !== []) {
                return ['ok' => false, 'message' => 'A customer used this reward meanwhile, so its value can\'t change. Hide it and add a new one. Nothing was saved.'];
            }
            $row = [$d['name'], $d['kind'], $d['points'], $d['amount'], $d['minimum_order'], implode(',', $d['category_ids']), $d['is_shown']];
            if ($was === null) {
                $pdo->prepare('INSERT INTO loyalty_rewards (name, kind, points, amount, minimum_order, category_ids, is_shown, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([...$row, $userId, PaymentService::now()]);
                $id = (int) $pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE loyalty_rewards SET name = ?, kind = ?, points = ?, amount = ?, minimum_order = ?, category_ids = ?, is_shown = ? WHERE id = ?')->execute([...$row, $id]);
            }
            $details = [];
            foreach ($changed as $k) {
                $details[$k] = $was === null ? $d[$k] : ['from' => $was[$k], 'to' => $d[$k]];
            }
            Audit::recordAs('team', $userId, $was === null ? 'reward.added' : 'reward.changed', 'loyalty_reward', $id, $details);
            return ['ok' => true, 'message' => ($was === null ? 'Added ' : 'Saved ') . $d['name'] . '.' . ($d['is_shown'] === 1 ? '' : ' Customers don\'t see it.')];
        }));
    }
}
