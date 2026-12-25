<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Branch;
use Tto\Db;
use Tto\Order\Orders;

defined('TTO_PUBLIC') || exit;

/** Reading payments. PaymentService records them. */
final class Payments
{
    public const LIST_LIMIT = 300;

    private const SELECT = 'SELECT p.*, (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id) AS refunded_centavos, u.name AS taken_by_name, d.name AS device_name, o.order_number, o.channel, o.status AS order_status, o.total AS order_total, o.discount AS order_discount, o.prep_version AS order_version
        FROM payments p JOIN orders o ON o.id = p.order_id LEFT JOIN users u ON u.id = p.taken_by LEFT JOIN devices d ON d.id = p.device_id ';

    /** The payment that stands for an order, or null. @return array<string,mixed>|null */
    public static function forOrder(int $orderId): ?array
    {
        $s = Db::pdo()->prepare(self::SELECT . 'WHERE p.live_order_id = ?');
        $s->execute([$orderId]);
        return $s->fetch() ?: null;
    }

    /** @return array<string,mixed>|null with 'events' */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare(self::SELECT . 'WHERE p.id = ? AND p.branch_id = ?');
        $s->execute([$id, Branch::currentId()]);
        $p = $s->fetch();
        if (!$p) {
            return null;
        }
        $e = Db::pdo()->prepare('SELECT e.*, u.name AS actor_name FROM payment_events e LEFT JOIN users u ON u.id = e.actor_id WHERE e.payment_id = ? ORDER BY e.id');
        $e->execute([$id]);
        return $p + ['events' => $e->fetchAll()];
    }

    /**
     * Newest first: one day's payments, or, with an order number, that order's on any day.
     * @return list<array<string,mixed>>
     */
    public static function list(\DateTimeImmutable $day, string $number = '', string $method = '', string $state = ''): array
    {
        $where = ['p.branch_id = ?'];
        $args = [Branch::currentId()];
        if ($number !== '') {
            $where[] = 'o.order_number = ?';
            $args[] = self::orderNumber($number) ?? '';
        } else {
            $where[] = 'p.paid_at >= ? AND p.paid_at < ?';
            array_push($args, $day->format('Y-m-d 00:00:00'), $day->modify('+1 day')->format('Y-m-d 00:00:00'));
        }
        if (isset(PaymentService::METHODS[$method]) || $method === PaymentService::REWARD) {
            $where[] = 'p.method = ?';
            $args[] = $method;
        }
        $where[] = ['voided' => "p.status = 'voided'", 'refunded' => 'EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id)', 'paid' => "p.status = 'paid' AND NOT EXISTS (SELECT 1 FROM refunds r WHERE r.payment_id = p.id)"][$state] ?? '1 = 1';
        $s = Db::pdo()->prepare(self::SELECT . 'WHERE ' . implode(' AND ', $where) . ' ORDER BY p.paid_at DESC, p.id DESC LIMIT ' . self::LIST_LIMIT);
        $s->execute($args);
        return $s->fetchAll();
    }

    /** Refunds given on a day, for payments of any day. @return list<array<string,mixed>> */
    public static function refundsOn(\DateTimeImmutable $day): array
    {
        $s = Db::pdo()->prepare('SELECT r.*, p.paid_at, o.order_number, u.name AS refunded_by_name FROM refunds r JOIN payments p ON p.id = r.payment_id JOIN orders o ON o.id = p.order_id JOIN users u ON u.id = r.refunded_by
            WHERE p.branch_id = ? AND r.refunded_at >= ? AND r.refunded_at < ? ORDER BY r.id DESC');
        $s->execute([Branch::currentId(), $day->format('Y-m-d 00:00:00'), $day->modify('+1 day')->format('Y-m-d 00:00:00')]);
        return $s->fetchAll();
    }

    /** "TTO-0012", "tto 12" or "12" as the stored order number, or null. */
    public static function orderNumber(string $text): ?string
    {
        return preg_match('/^(?:TTO[\s\-]*)?0*(\d{1,9})$/i', trim($text), $m) ? 'TTO-' . str_pad($m[1], 4, '0', STR_PAD_LEFT) : null;
    }

    /**
     * What a receipt shows: the order as it was saved, and its payment. Never the menu.
     * @return array{order: array<string,mixed>, payment: array<string,mixed>}|null
     */
    public static function receipt(int $orderId): ?array
    {
        $payment = self::forOrder($orderId);
        if ($payment === null) {
            return null;
        }
        $s = Db::pdo()->prepare('SELECT id, order_number, note, total, discount FROM orders WHERE id = ?');
        $s->execute([$orderId]);
        // An item taken off before paying was never charged. One taken off later was, and its refund is shown.
        $items = array_values(array_filter(Orders::items($orderId), static fn (array $i): bool => $i['removed_reason'] === null || (int) $i['was_charged'] === 1));
        $o = $s->fetch();
        return ['order' => $o + ['items' => $items, 'reward' => Orders::reward($o)], 'payment' => $payment];
    }

    /** What to call an order's payment status on team screens. @param ?int $total the order's, in pesos */
    public static function label(?string $status, ?int $total = null): string
    {
        if ($total === 0 && in_array($status, PaymentService::PAYABLE, true)) {
            return 'Nothing to pay';
        }
        return ['unpaid' => 'To pay', 'voided' => 'To pay', 'paid' => 'Paid', 'partially_refunded' => 'Partly refunded', 'refunded' => 'Refunded'][$status] ?? 'Payment not recorded';
    }
}
