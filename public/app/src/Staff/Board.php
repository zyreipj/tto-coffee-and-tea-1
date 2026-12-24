<?php
declare(strict_types=1);

namespace Tto\Staff;

use Tto\Db;
use Tto\Menu\Availability;
use Tto\Order\Orders;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * The staff order screen: new and active orders, the allowed status changes (docs/API.md) and a
 * small change cursor, so the polling endpoint sends the board only when something changed.
 */
final class Board
{
    public const ACTIVE = ['new', 'preparing', 'ready'];
    /** Allowed status changes. Anything else is refused. */
    public const TRANSITIONS = [
        'new' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['picked_up', 'cancelled'],
    ];
    public const LABELS = ['new' => 'New', 'preparing' => 'Being prepared', 'ready' => 'Ready for pickup', 'picked_up' => 'Picked up', 'cancelled' => 'Cancelled'];
    public const CANCEL_REASONS = [
        'customer' => 'The customer asked to cancel',
        'unavailable' => 'An item ran out',
        'no_show' => 'Not picked up',
    ];

    /**
     * New, preparing and ready orders, earliest pickup first, each with its items and its latest change.
     * @return array<string, list<array<string,mixed>>> keyed by status
     */
    public static function active(): array
    {
        $out = array_fill_keys(self::ACTIVE, []);
        $rows = Db::pdo()->query(
            "SELECT o.*, h.changed_at AS last_changed_at, u.name AS last_changed_by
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

    /**
     * Changes when anything on the board changes: a new order or status change (history), the pause
     * switch, sold-out items, or ordering opening/closing.
     */
    public static function cursor(): string
    {
        $pdo = Db::pdo();
        $hist = (string) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM order_status_history')->fetchColumn();
        $sold = implode(',', array_column(array_filter(self::products(), static fn ($p) => (int) $p['is_sold_out'] === 1), 'id'));
        $state = \Tto\Cafe\Ordering::state(\Tto\Clock::now());
        return substr(hash('sha256', implode('|', [$hist, Settings::get('ordering_paused', '0'), $sold, $state['state'], $state['accepting'] ? 1 : 0])), 0, 20);
    }

    /**
     * Moves an order on. Only allowed changes; only if the order is still in the status the person
     * saw ($from), so two devices can't move it twice. Recorded with time and staff member.
     * @return array{ok: bool, message: string, order?: array<string,mixed>}
     */
    public static function changeStatus(int $orderId, string $from, string $to, int $userId, string $reason = ''): array
    {
        $pdo = Db::pdo();
        $s = $pdo->prepare('SELECT id, order_number, status FROM orders WHERE id = ?');
        $s->execute([$orderId]);
        $o = $s->fetch();
        if (!$o) {
            return ['ok' => false, 'message' => 'That order no longer exists.'];
        }
        if (!in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            return ['ok' => false, 'message' => 'That change isn\'t allowed. Orders go new, being prepared, ready, picked up, or are cancelled.'];
        }
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        if ($to === 'cancelled' && (mb_strlen($reason) < 3 || mb_strlen($reason) > 200)) {
            return ['ok' => false, 'message' => 'Give a reason for cancelling ' . $o['order_number'] . '.'];
        }
        $pdo->beginTransaction();
        try {
            $u = $pdo->prepare('UPDATE orders SET status = ?, cancelled_reason = ? WHERE id = ? AND status = ?');
            $u->execute([$to, $to === 'cancelled' ? $reason : null, $orderId, $from]);
            if ($u->rowCount() !== 1) {
                $pdo->rollBack();
                $s->execute([$orderId]);
                $now = $s->fetch();
                return ['ok' => false, 'message' => $o['order_number'] . ' was already changed to "' . self::LABELS[$now['status']] . '" on another screen.'];
            }
            $pdo->prepare('INSERT INTO order_status_history (order_id, from_status, to_status, changed_by, reason) VALUES (?, ?, ?, ?, ?)')
                ->execute([$orderId, $from, $to, $userId, $to === 'cancelled' ? $reason : null]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        $done = ['preparing' => ' is being prepared.', 'ready' => ' is ready for pickup.', 'picked_up' => ' is picked up.', 'cancelled' => ' is cancelled.'];
        return ['ok' => true, 'message' => $o['order_number'] . $done[$to]];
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
