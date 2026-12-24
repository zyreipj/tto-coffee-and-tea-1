<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * Compares a day's orders with their payments and says what doesn't match. It only reports.
 * Orders without a payment status finished before payments were recorded, so they aren't checked.
 */
final class Reconciliation
{
    /** @return list<array{number:string, payment_id:?int, text:string}> empty when everything matches */
    public static function forDay(\DateTimeImmutable $day): array
    {
        $from = $day->format('Y-m-d 00:00:00');
        $to = $day->modify('+1 day')->format('Y-m-d 00:00:00');
        $s = Db::pdo()->prepare(
            "SELECT o.id, o.order_number, o.status, o.total, o.payment_status, p.id AS payment_id, p.amount_centavos, p.status AS state
             FROM orders o LEFT JOIN payments p ON p.live_order_id = o.id
             WHERE o.payment_status IS NOT NULL
               AND ((o.created_at >= ? AND o.created_at < ?) OR o.id IN (SELECT order_id FROM payments WHERE paid_at >= ? AND paid_at < ?))
             ORDER BY o.id"
        );
        $s->execute([$from, $to, $from, $to]);
        $out = [];
        foreach ($s->fetchAll() as $o) {
            $paid = $o['payment_id'] !== null && $o['state'] === 'paid';
            $say = static function (string $text) use (&$out, $o): void {
                $out[] = ['number' => (string) $o['order_number'], 'payment_id' => $o['payment_id'] === null ? null : (int) $o['payment_id'], 'text' => $text];
            };
            if ($paid && (int) $o['amount_centavos'] !== (int) $o['total'] * 100) {
                $say('The payment is ' . Money::format((int) $o['amount_centavos']) . ', but the order is ' . Money::format((int) $o['total'] * 100) . '.');
            }
            if (!$paid && $o['status'] === 'picked_up') {
                $say('Picked up, but no payment is recorded.');
            }
            if ($paid && $o['status'] === 'cancelled') {
                $say('Cancelled, but still paid.');
            }
            if ($paid !== in_array($o['payment_status'], PaymentService::HOLDS_MONEY, true)) {
                $say('The order says "' . Payments::label((string) $o['payment_status']) . '", but its payment record says otherwise.');
            }
        }
        return $out;
    }
}
