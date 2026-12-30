<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Auth\Session;
use Tto\Db;
use Tto\Loyalty\Rewards;

defined('TTO_PUBLIC') || exit;

/**
 * The visitor's cart, kept in the session. It stores only choices (item, temperature, extras,
 * quantity, note); names and prices always come from the database when the cart is shown or
 * the order is placed, so nothing sent from the browser can change a price. The order being built
 * at the counter is kept apart from the visitor's own (COUNTER).
 */
final class Cart
{
    public const VISITOR = 'cart';
    public const COUNTER = 'pos_cart';
    public const MAX_QTY = 20;   // per line (P7)
    public const MAX_LINES = 30; // per order (P7)
    public const MAX_NOTE = 120;
    public const CHANGED_MESSAGE = "We haven't sent your order yet, because it changed while this page was open. Check the total, then send it again.";

    /** @return array<string, array{product_id:int, temperature:?string, extra_ids:list<int>, quantity:int, note:string}> */
    public static function lines(string $cart = self::VISITOR): array
    {
        if (!Session::exists()) {
            return []; // no session yet: don't start one just to show an empty cart
        }
        $l = Session::get($cart, []);
        return is_array($l) ? $l : [];
    }

    public static function count(): int
    {
        return array_sum(array_map(static fn ($l) => (int) $l['quantity'], self::lines()));
    }

    public static function clear(): void
    {
        Session::forget(self::VISITOR);
    }

    /** The counter order and what belongs to it: after paying, and whenever the person at the tablet changes. */
    public static function clearCounter(): void
    {
        array_map([Session::class, 'forget'], [self::COUNTER, 'pos_customer', 'pos_reward', 'pos_key']);
    }

    /**
     * The browser may send the same tap twice by itself when a connection drops. `$tap` is a number
     * the page makes for every tap: the second one is answered like the first, and adds nothing.
     * @param callable(): ?string $add
     */
    public static function once(string $tap, callable $add): ?string
    {
        if (!preg_match('/^[0-9a-f]{16}$/', $tap)) {
            return $add(); // without scripts there is no number
        }
        $done = (array) Session::get('add_once', []);
        if (in_array($tap, $done, true)) {
            return null;
        }
        $error = $add();
        if ($error === null) {
            Session::put('add_once', array_slice([...$done, $tap], -10));
        }
        return $error;
    }

    /**
     * Adds a line after checking it against the menu. Same item with the same choices adds up.
     * @param list<int> $extraIds
     * @return string|null an error for the person, or null when added
     */
    public static function add(int $productId, ?string $temperature, array $extraIds, int $quantity, string $note, string $cart = self::VISITOR): ?string
    {
        $p = self::product($productId);
        if ($p === null || (int) $p['is_shown'] !== 1) {
            return "That item isn't on the menu.";
        }
        if ((int) $p['is_sold_out'] === 1) {
            return $p['name'] . ' is sold out today.';
        }
        $temps = self::temperatures($p);
        if ($temps) {
            if (count($temps) === 1 && ($temperature === null || $temperature === '')) {
                $temperature = $temps[0]; // only one way to serve it: no choice needed
            }
            if (!in_array($temperature, $temps, true)) {
                return 'Choose ' . implode(' or ', array_map('ucfirst', $temps)) . ' for ' . $p['name'] . '.';
            }
        } else {
            $temperature = null;
        }
        $allowed = self::allowedExtraIds($productId);
        $extraIds = array_values(array_unique(array_map('intval', $extraIds)));
        sort($extraIds);
        foreach ($extraIds as $x) {
            if (!in_array($x, $allowed, true)) {
                return 'That extra isn\'t available for ' . $p['name'] . '.';
            }
        }
        $note = mb_substr(trim(preg_replace('/\s+/', ' ', $note) ?? ''), 0, self::MAX_NOTE);
        $quantity = max(1, min(self::MAX_QTY, $quantity));

        $lines = self::lines($cart);
        $key = hash('sha1', $productId . '|' . $temperature . '|' . implode(',', $extraIds) . '|' . mb_strtolower($note));
        if (isset($lines[$key])) {
            $lines[$key]['quantity'] = min(self::MAX_QTY, $lines[$key]['quantity'] + $quantity);
        } else {
            if (count($lines) >= self::MAX_LINES) {
                return 'Your order already has ' . self::MAX_LINES . ' different items. Send this order first.';
            }
            $lines[$key] = ['product_id' => $productId, 'temperature' => $temperature, 'extra_ids' => $extraIds, 'quantity' => $quantity, 'note' => $note];
        }
        Session::put($cart, $lines);
        return null;
    }

    public static function setQuantity(string $key, int $quantity, string $cart = self::VISITOR): void
    {
        $lines = self::lines($cart);
        if (!isset($lines[$key])) {
            return;
        }
        if ($quantity <= 0) {
            unset($lines[$key]);
        } else {
            $lines[$key]['quantity'] = min(self::MAX_QTY, $quantity);
        }
        Session::put($cart, $lines);
    }

    /**
     * The cart priced from the database. Lines whose item is gone, hidden or sold out are kept
     * but flagged, so the person sees why and can remove them.
     * @return array{lines: list<array<string,mixed>>, total:int, problems: list<string>}
     */
    public static function priced(): array
    {
        return self::price(self::lines());
    }

    /**
     * @param array<string,array<string,mixed>> $cart lines as stored by add()
     * @return array{lines: list<array<string,mixed>>, subtotal:int, discount:int, reward:?array<string,mixed>, total:int, problems: list<string>}
     */
    public static function price(array $cart): array
    {
        $out = [];
        $total = 0;
        $problems = [];
        $extras = [];
        foreach (Db::pdo()->query('SELECT id, name, price, is_active FROM extras')->fetchAll() as $x) {
            $extras[(int) $x['id']] = $x;
        }
        foreach ($cart as $key => $l) {
            $p = self::product((int) $l['product_id']);
            $problem = null;
            if ($p === null || (int) $p['is_shown'] !== 1) {
                $problem = 'This item is no longer on the menu. Remove it to send your order.';
            } elseif ((int) $p['is_sold_out'] === 1) {
                $problem = $p['name'] . ' is sold out now. Remove it to send your order.';
            } elseif ($l['temperature'] !== null && !in_array($l['temperature'], self::temperatures($p), true)) {
                $problem = $p['name'] . ' is no longer served ' . $l['temperature'] . '. Remove it and add it again.';
            }
            $allowed = $p ? self::allowedExtraIds((int) $p['id']) : [];
            $lineExtras = [];
            $unit = $p ? (int) $p['price'] : 0;
            foreach ($l['extra_ids'] as $x) {
                if (!isset($extras[$x]) || (int) $extras[$x]['is_active'] !== 1 || !in_array($x, $allowed, true)) {
                    $problem ??= 'An extra on ' . ($p['name'] ?? 'this item') . ' is no longer available. Remove it and add it again.';
                    continue;
                }
                $lineExtras[] = ['id' => $x, 'name' => $extras[$x]['name'], 'price' => (int) $extras[$x]['price']];
                $unit += (int) $extras[$x]['price'];
            }
            $lineTotal = $unit * (int) $l['quantity'];
            if ($problem === null) {
                $total += $lineTotal;
            } else {
                $problems[] = $problem;
            }
            $out[] = [
                'key' => $key,
                'product_id' => (int) $l['product_id'],
                'category_id' => $p ? (int) $p['category_id'] : null,
                'name' => $p['name'] ?? 'Item no longer available',
                'base_price' => $p ? (int) $p['price'] : 0,
                'temperature' => $l['temperature'],
                'extras' => $lineExtras,
                'quantity' => (int) $l['quantity'],
                'note' => (string) $l['note'],
                'unit_price' => $unit,
                'line_total' => $lineTotal,
                'problem' => $problem,
            ];
        }
        return ['lines' => $out, 'subtotal' => $total, 'discount' => 0, 'reward' => null, 'total' => $total, 'problems' => $problems]; // Rewards::apply() adds a reward
    }

    /** What the order page showed for a line; sent back with the form, and only ever compared. */
    public static function shownValue(array $pricedLine): string
    {
        return $pricedLine['quantity'] . 'x' . $pricedLine['unit_price'];
    }

    /**
     * What differs between the order now and what the page showed, in words. Empty when nothing does.
     * @param array{lines: list<array<string,mixed>>} $priced @param mixed $shown line key => shownValue(), from the browser
     * @return list<string>
     */
    public static function changes(array $priced, mixed $shown): array
    {
        if (!is_array($shown) || $shown === []) {
            return ['Check the items and the total.'];
        }
        $out = [];
        $wasReward = $shown['reward'] ?? null;
        unset($shown['reward']);
        $reward = Rewards::shownValue($priced);
        if ($reward !== $wasReward) {
            $out[] = $reward === null ? "The reward isn't on this order any more." : $priced['reward']['name'] . ' now takes ' . peso($priced['discount']) . ' off this order, for ' . Rewards::price($priced['reward']) . '.';
        }
        foreach ($priced['lines'] as $l) {
            $was = $shown[$l['key']] ?? null;
            unset($shown[$l['key']]);
            if ($l['problem'] !== null) {
                continue; // it has its own message
            }
            if (!is_string($was) || !preg_match('/^(\d{1,2})x(\d{1,6})$/', $was, $m)) {
                $out[] = $l['name'] . ' was added to your order.';
                continue;
            }
            if ((int) $m[2] !== $l['unit_price']) {
                $with = $l['extras'] ? ' with ' . mb_strtolower(implode(' and ', array_column($l['extras'], 'name'))) : '';
                $out[] = $l['name'] . $with . ' is now ' . peso($l['unit_price']) . ' (was ' . peso((int) $m[2]) . ').';
            }
            if ((int) $m[1] !== $l['quantity']) {
                $out[] = $l['name'] . ': the quantity is now ' . $l['quantity'] . ' (was ' . (int) $m[1] . ').';
            }
        }
        if ($shown !== []) {
            $out[] = count($shown) === 1 ? 'An item was removed from your order.' : count($shown) . ' items were removed from your order.';
        }
        return array_values(array_unique($out));
    }

    /** @return array<string,mixed>|null */
    public static function product(int $id): ?array
    {
        return \Tto\Menu\Menu::product($id);
    }

    /** @return list<string> e.g. ['hot','iced'] */
    public static function temperatures(array $p): array
    {
        $t = [];
        foreach (['hot', 'iced', 'blended'] as $k) {
            if ((int) $p['allows_' . $k] === 1) {
                $t[] = $k;
            }
        }
        return $t;
    }

    /** @return list<int> */
    public static function allowedExtraIds(int $productId): array
    {
        $s = Db::pdo()->prepare('SELECT pe.extra_id FROM product_extras pe JOIN extras x ON x.id = pe.extra_id AND x.is_active = 1 WHERE pe.product_id = ?');
        $s->execute([$productId]);
        return array_map('intval', $s->fetchAll(\PDO::FETCH_COLUMN));
    }
}
