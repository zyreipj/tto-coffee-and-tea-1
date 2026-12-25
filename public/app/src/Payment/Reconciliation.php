<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Db;
use Tto\Loyalty\LoyaltyService;
use Tto\Order\Orders;

defined('TTO_PUBLIC') || exit;

/**
 * Compares a day's orders with their payments, rewards, points and stickers, and says what doesn't match. It only reports.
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
            "SELECT o.id, o.order_number, o.status, o.total, o.discount, o.payment_status, p.id AS payment_id, p.amount_centavos, p.status AS state,
                (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id) AS refunded,
                (SELECT SUM(i.line_total) FROM order_items i WHERE i.order_id = o.id AND NOT (EXISTS (SELECT 1 FROM order_item_events e WHERE e.order_item_id = i.id AND e.reason IS NOT NULL) AND NOT " . Orders::WAS_CHARGED . ")) AS items,
                (SELECT d.status FROM reward_redemptions d WHERE d.order_id = o.id) AS reward
             FROM orders o LEFT JOIN payments p ON p.live_order_id = o.id
             WHERE o.payment_status IS NOT NULL
               AND ((o.created_at >= ? AND o.created_at < ?) OR o.id IN (SELECT order_id FROM payments WHERE paid_at >= ? AND paid_at < ?)
                 OR o.id IN (SELECT p2.order_id FROM payments p2 JOIN refunds r2 ON r2.payment_id = p2.id WHERE r2.refunded_at >= ? AND r2.refunded_at < ?))
             ORDER BY o.id"
        );
        $s->execute([$from, $to, $from, $to, $from, $to]);
        $out = [];
        foreach ($s->fetchAll() as $o) {
            $paid = $o['payment_id'] !== null && $o['state'] === 'paid';
            $left = (int) $o['amount_centavos'] - (int) $o['refunded'];
            $say = static function (string $text) use (&$out, $o): void {
                $out[] = ['number' => (string) $o['order_number'], 'payment_id' => $o['payment_id'] === null ? null : (int) $o['payment_id'], 'text' => $text];
            };
            if ($paid && (int) $o['amount_centavos'] !== (int) $o['total'] * 100) {
                $say('The payment is ' . Money::format((int) $o['amount_centavos']) . ', but the order is ' . Money::format((int) $o['total'] * 100) . '.');
            }
            if (!$paid && $o['status'] === 'picked_up') {
                $say('Picked up, but no payment is recorded.');
            }
            if ($paid && $left < 0) {
                $say('Refunds add up to ' . Money::format((int) $o['refunded']) . ', more than the payment.');
            }
            if ($paid && $left > 0 && $o['status'] === 'cancelled') {
                $say('Cancelled, but still paid.');
            }
            $should = !$paid ? PaymentService::PAYABLE : [(int) $o['refunded'] === 0 ? 'paid' : ($left > 0 ? 'partially_refunded' : 'refunded')];
            if (!in_array($o['payment_status'], $should, true)) {
                $say('The order says "' . Payments::label((string) $o['payment_status']) . '", but its payment record says otherwise.');
            }
            if ($o['items'] !== null && (int) $o['items'] - (int) $o['discount'] !== (int) $o['total']) {
                $say('Its items minus its reward come to ' . Money::format(((int) $o['items'] - (int) $o['discount']) * 100) . ', but its total is ' . Money::format((int) $o['total'] * 100) . '.');
            }
            if ((int) $o['discount'] > 0 && $o['reward'] === null) {
                $say(Money::format((int) $o['discount'] * 100) . ' was taken off, but no reward is recorded.');
            }
            if ($o['reward'] === 'used' && (int) $o['discount'] === 0) {
                $say('A reward was used, but nothing was taken off.');
            }
            if ($o['reward'] === 'used' && ($o['status'] === 'cancelled' || $o['payment_status'] === 'refunded')) {
                $say('Cancelled or refunded in full, but its reward was not returned.');
            }
            $points = LoyaltyService::order((int) $o['id']);
            if ($points !== null && $points['given'] !== $points['should']) {
                $say('It should have given ' . LoyaltyService::text($points['should']) . ', but its records add up to ' . number_format($points['given']) . '.');
            }
            foreach (LoyaltyService::stickersFrom((int) $o['id']) as $s) {
                if ($s['given'] !== $s['should']) {
                    $say('It should have given ' . LoyaltyService::stickerText($s['should']) . ' for ' . $s['campaign'] . ', but its records add up to ' . $s['given'] . '.');
                }
            }
        }
        return $out;
    }
}
