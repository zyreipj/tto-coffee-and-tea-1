<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Reading payments. PaymentService records them. */
final class Payments
{
    /** The payment that stands for an order, or null. @return array<string,mixed>|null */
    public static function forOrder(int $orderId): ?array
    {
        $s = Db::pdo()->prepare('SELECT p.*, u.name AS taken_by_name FROM payments p LEFT JOIN users u ON u.id = p.taken_by WHERE p.live_order_id = ?');
        $s->execute([$orderId]);
        return $s->fetch() ?: null;
    }

    /** What to call an order's payment status on team screens. */
    public static function label(?string $status): string
    {
        return ['unpaid' => 'To pay', 'voided' => 'To pay', 'paid' => 'Paid', 'partially_refunded' => 'Partly refunded', 'refunded' => 'Refunded'][$status] ?? 'Payment not recorded';
    }
}
