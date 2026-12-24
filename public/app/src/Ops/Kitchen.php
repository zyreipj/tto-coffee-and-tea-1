<?php
declare(strict_types=1);

namespace Tto\Ops;

use Tto\Branch;
use Tto\Cafe\Hours;
use Tto\Clock;
use Tto\Db;
use Tto\Order\Preparation;
use Tto\Order\Status;

defined('TTO_PUBLIC') || exit;

/**
 * What the kitchen screen reads (docs/phases/PHASE-6.md). Its queries never select a customer's name,
 * phone or account, a price, a payment, or a cancel reason, so none of them can reach the page.
 */
final class Kitchen
{
    public const VIEWS = ['open' => 'All open', 'new' => 'New', 'preparing' => 'Preparing', 'ready' => 'Ready', 'done' => 'Finished today'];
    public const SHOW_CANCELLED_MINUTES = 15;
    public const DONE_LIMIT = 50;

    /** Open orders, earliest pickup first, with their items, minutes and wait label. @return list<array<string,mixed>> */
    public static function open(): array
    {
        $s = Db::pdo()->prepare("SELECT id, order_number, status, prep_version, channel, note, pickup_at, created_at FROM orders WHERE branch_id = ? AND status IN ('new', 'preparing', 'ready') ORDER BY pickup_at, id");
        $s->execute([Branch::currentId()]);
        $now = Clock::now();
        $times = Preparation::times();
        return self::withItems(array_map(static fn (array $o): array => $o + ['minutes' => Preparation::minutes($o, $now), 'wait' => Preparation::wait($o, $now, $times)], $s->fetchAll()));
    }

    /** Orders cancelled a short while ago, before they were picked up, so nobody keeps making them. @return list<array<string,mixed>> */
    public static function cancelled(): array
    {
        $s = Db::pdo()->prepare(
            "SELECT o.id, o.order_number, h.from_status, h.changed_at FROM order_status_history h JOIN orders o ON o.id = h.order_id
             WHERE o.branch_id = ? AND h.to_status = 'cancelled' AND h.from_status IN ('new', 'preparing', 'ready') AND h.changed_at >= NOW() - INTERVAL " . self::SHOW_CANCELLED_MINUTES . ' MINUTE ORDER BY h.id DESC'
        );
        $s->execute([Branch::currentId()]);
        return self::withItems($s->fetchAll());
    }

    /** Today's picked up and cancelled orders, latest first. @return list<array<string,mixed>> */
    public static function done(): array
    {
        $s = Db::pdo()->prepare(
            "SELECT o.id, o.order_number, o.status, o.channel, MAX(h.changed_at) AS finished_at FROM order_status_history h JOIN orders o ON o.id = h.order_id
             WHERE o.branch_id = ? AND o.status IN ('picked_up', 'cancelled') AND h.to_status = o.status AND h.changed_at >= ?
             GROUP BY o.id, o.order_number, o.status, o.channel ORDER BY MAX(h.id) DESC LIMIT " . self::DONE_LIMIT
        );
        $s->execute([Branch::currentId(), self::today()]);
        return self::withItems($s->fetchAll());
    }

    /**
     * Changes when anything on the screen changes, including the minutes shown. It is built from each
     * order's own status and version, so two changes saved in any order are both noticed.
     */
    public static function cursor(): string
    {
        $pdo = Db::pdo();
        $s = $pdo->prepare("SELECT id, status, prep_version FROM orders WHERE branch_id = ? AND status IN ('new', 'preparing', 'ready') ORDER BY id");
        $s->execute([Branch::currentId()]);
        $open = $s->fetchAll(\PDO::FETCH_NUM);
        $gone = $pdo->query("SELECT id FROM order_status_history WHERE to_status = 'cancelled' AND changed_at >= NOW() - INTERVAL " . self::SHOW_CANCELLED_MINUTES . ' MINUTE ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN);
        $done = $pdo->prepare("SELECT COUNT(*) FROM order_status_history WHERE to_status IN ('picked_up', 'cancelled') AND changed_at >= ?");
        $done->execute([self::today()]);
        $minute = $open === [] ? 0 : intdiv(Clock::now()->getTimestamp(), 60);
        return substr(hash('sha256', (string) json_encode([$open, $gone, $done->fetchColumn(), $minute, self::today(), Preparation::times()])), 0, 20);
    }

    /** @param list<array<string,mixed>> $orders @return array<string,int> */
    public static function counts(array $orders): array
    {
        return array_replace(array_fill_keys(Status::ACTIVE, 0), array_count_values(array_column($orders, 'status')));
    }

    private static function today(): string
    {
        return Clock::now()->setTimezone(Hours::tz())->format('Y-m-d 00:00:00');
    }

    /** @param list<array<string,mixed>> $orders @return list<array<string,mixed>> each with 'items' */
    private static function withItems(array $orders): array
    {
        if ($orders === []) {
            return [];
        }
        $in = implode(',', array_map('intval', array_column($orders, 'id')));
        $extras = [];
        foreach (Db::pdo()->query("SELECT x.order_item_id, x.extra_name FROM order_item_extras x JOIN order_items i ON i.id = x.order_item_id WHERE i.order_id IN ($in)")->fetchAll() as $x) {
            $extras[$x['order_item_id']][] = ['extra_name' => $x['extra_name']];
        }
        $items = [];
        foreach (Db::pdo()->query("SELECT id, order_id, product_name, temperature, quantity, note, prep_status, prep_version FROM order_items WHERE order_id IN ($in) ORDER BY id")->fetchAll() as $i) {
            $items[$i['order_id']][] = $i + ['extras' => $extras[$i['id']] ?? []];
        }
        return array_map(static fn (array $o): array => $o + ['items' => $items[$o['id']] ?? []], $orders);
    }
}
