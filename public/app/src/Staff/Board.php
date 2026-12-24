<?php
declare(strict_types=1);

namespace Tto\Staff;

use Tto\Db;
use Tto\Menu\Availability;
use Tto\Order\Orders;
use Tto\Order\Status;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * The staff order screen: new and active orders and a small change cursor, so the polling endpoint sends the board only when something changed.
 */
final class Board
{
    /**
     * New, preparing and ready orders, earliest pickup first, each with its items and its latest change.
     * @return array<string, list<array<string,mixed>>> keyed by status
     */
    public static function active(): array
    {
        $out = array_fill_keys(Status::ACTIVE, []);
        $rows = Db::pdo()->query(
            "SELECT o.*, (SELECT p.id FROM payments p WHERE p.live_order_id = o.id) AS payment_id, h.changed_at AS last_changed_at, u.name AS last_changed_by
             FROM orders o
             LEFT JOIN order_status_history h ON h.id = (SELECT MAX(id) FROM order_status_history WHERE order_id = o.id)
             LEFT JOIN users u ON u.id = h.changed_by
             WHERE o.status IN ('new', 'preparing', 'ready')
             ORDER BY o.pickup_at, o.id"
        )->fetchAll();
        foreach ($rows as $o) {
            $o['items'] = Orders::items((int) $o['id']);
            $out[$o['status']][] = $o;
        }
        return $out;
    }

    public const SHOW_CANCELLED_MINUTES = 15;

    /** Orders customers cancelled online a short while ago, so they don't just vanish from the screen. @return list<array<string,mixed>> */
    public static function cancelledByCustomers(): array
    {
        return Db::pdo()->query(
            "SELECT h.id, h.changed_at, o.order_number, o.customer_name FROM order_status_history h JOIN orders o ON o.id = h.order_id
             WHERE h.to_status = 'cancelled' AND h.actor_type = 'customer' AND h.changed_at >= NOW() - INTERVAL " . self::SHOW_CANCELLED_MINUTES . ' MINUTE ORDER BY h.id DESC'
        )->fetchAll();
    }

    /**
     * Changes when anything on the board or the POS's open orders changes: an order, its items or payment, the
     * pause switch, sold-out items, or ordering opening/closing. It is built from each order's own status and
     * version, not from the newest record, so two changes saved in any order are both noticed.
     */
    public static function cursor(): string
    {
        $pdo = Db::pdo();
        $orders = (string) json_encode($pdo->query("SELECT o.id, o.status, o.prep_version, o.payment_status, (SELECT p.id FROM payments p WHERE p.live_order_id = o.id) FROM orders o
            WHERE o.status IN ('new', 'preparing', 'ready') OR (o.status = 'picked_up' AND o.payment_status = 'voided') ORDER BY o.id")->fetchAll(\PDO::FETCH_NUM));
        $sold = implode(',', array_column(array_filter(self::products(), static fn ($p) => (int) $p['is_sold_out'] === 1), 'id'));
        $state = \Tto\Cafe\Ordering::state(\Tto\Clock::now());
        return substr(hash('sha256', implode('|', [$orders, implode(',', array_column(self::cancelledByCustomers(), 'id')), Settings::get('ordering_paused', '0'), $sold, $state['state'], $state['accepting'] ? 1 : 0])), 0, 20);
    }

    /** "Iced, oat milk, extra shot. Note: “Less ice”" */
    public static function describe(array $item): string
    {
        $bits = [];
        if ($item['temperature']) {
            $bits[] = ucfirst((string) $item['temperature']);
        }
        foreach ($item['extras'] as $x) {
            $bits[] = mb_strtolower((string) $x['extra_name']);
        }
        $s = $bits ? ucfirst(implode(', ', $bits)) : '';
        if ((string) $item['note'] !== '') {
            $s .= ($s !== '' ? '. ' : '') . 'Note: “' . $item['note'] . '”';
        }
        return $s;
    }

    /** Pickup time: "8:40 AM" today, "Mon 8:40 AM" another day. */
    public static function when(string $datetime): string
    {
        $tz = new \DateTimeZone('Asia/Manila');
        $t = new \DateTimeImmutable($datetime, $tz);
        return $t->format('Y-m-d') === \Tto\Clock::now()->setTimezone($tz)->format('Y-m-d') ? $t->format('g:i A') : $t->format('D g:i A');
    }

    /** @return list<array<string,mixed>> menu items shown to customers, for the sold-out panel */
    public static function products(): array
    {
        return Db::pdo()->query('SELECT p.id, p.name, ' . Availability::IS_SOLD_OUT . ' FROM products p JOIN categories c ON c.id = p.category_id ' . Availability::join() . ' WHERE p.is_active = 1 AND c.is_active = 1 ORDER BY c.sort_order, c.id, p.sort_order, p.id')->fetchAll();
    }
}
