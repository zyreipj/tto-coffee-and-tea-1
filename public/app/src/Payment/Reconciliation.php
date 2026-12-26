<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Db;
use Tto\Loyalty\LoyaltyService;
use Tto\Order\Orders;
use Tto\Referral\Referrals;
use Tto\Report\Period;

defined('TTO_PUBLIC') || exit;

/**
 * Compares the orders of a period with their items, payments, rewards, points, stickers and invitations, and says what doesn't match.
 * It only reports. An order belongs to the period when it was made, paid or refunded in it. Orders without a payment
 * status finished before payments were recorded, so only their items are checked.
 */
final class Reconciliation
{
    /** How many problems a screen lists. It also says how many there are. */
    public const LISTED = 50;

    private const AT_ONCE = 500;

    /** @return list<array{number:string, payment_id:?int, text:string}> empty when everything matches */
    public static function forDay(\DateTimeImmutable $day): array
    {
        return self::forPeriod(Period::ofDay($day));
    }

    /** @return list<array{number:string, payment_id:?int, text:string}> every problem, by order; empty when everything matches */
    public static function forPeriod(Period $p): array
    {
        $s = Db::pdo()->prepare('SELECT o.id FROM orders o WHERE ' . Period::ORDERS
            . ' UNION SELECT p.order_id FROM payments p WHERE ' . Period::PAYMENTS
            . ' UNION SELECT p.order_id FROM payments p JOIN refunds r ON r.payment_id = p.id WHERE ' . Period::REFUNDS . ' ORDER BY id');
        $s->execute([...$p->forOrders(), ...$p->forPayments(), ...$p->forPayments()]);
        $out = [];
        foreach (array_chunk($s->fetchAll(\PDO::FETCH_COLUMN), self::AT_ONCE) as $ids) { // a year of orders doesn't fit in memory
            array_push($out, ...self::check(array_map('intval', $ids)));
        }
        return $out;
    }

    /** @param list<int> $ids @return list<array{number:string, payment_id:?int, text:string}> */
    private static function check(array $ids): array
    {
        $s = Db::pdo()->prepare(
            "SELECT o.id, o.order_number, o.status, o.total, o.discount, o.payment_status, p.id AS payment_id, p.amount_centavos, p.status AS state,
                (SELECT COALESCE(SUM(r.amount_centavos), 0) FROM refunds r WHERE r.payment_id = p.id) AS refunded,
                (SELECT COALESCE(SUM(i.line_total), 0) FROM order_items i WHERE i.order_id = o.id AND " . Orders::SOLD . ") AS items,
                (SELECT d.status FROM reward_redemptions d WHERE d.order_id = o.id) AS reward
             FROM orders o LEFT JOIN payments p ON p.live_order_id = o.id
             WHERE o.id IN (" . implode(', ', array_fill(0, count($ids), '?')) . ") AND (o.payment_status IS NOT NULL OR o.status = 'picked_up')
             ORDER BY o.id"
        );
        $s->execute($ids);
        $loyalty = LoyaltyService::given($ids);
        $invitations = Referrals::problems($ids);
        $out = [];
        foreach ($s->fetchAll() as $o) {
            $say = static function (string $text) use (&$out, $o): void {
                $out[] = ['number' => (string) $o['order_number'], 'payment_id' => $o['payment_id'] === null ? null : (int) $o['payment_id'], 'text' => $text];
            };
            $items = (int) $o['items'] - (int) $o['discount'];
            $addsUp = $items === (int) $o['total'] ? null : ((int) $o['discount'] > 0 ? 'Its items minus its reward come to ' : 'Its items come to ') . Money::format($items * 100) . ', but its total is ' . Money::format((int) $o['total'] * 100) . '.';
            if ($o['payment_status'] === null) {
                if ($addsUp !== null) {
                    $say($addsUp);
                }
                continue;
            }
            $paid = $o['payment_id'] !== null && $o['state'] === 'paid';
            $left = (int) $o['amount_centavos'] - (int) $o['refunded'];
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
            if ($addsUp !== null) {
                $say($addsUp);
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
            ['points' => $points, 'stickers' => $stickers] = $loyalty[(int) $o['id']] ?? ['points' => null, 'stickers' => []];
            if ($points !== null && $points['given'] !== $points['should']) {
                $say('It should have given ' . LoyaltyService::text($points['should']) . ', but its records add up to ' . number_format($points['given']) . '.');
            }
            foreach ($stickers as $c) {
                if ($c['given'] !== $c['should']) {
                    $say('It should have given ' . LoyaltyService::stickerText($c['should']) . ' for ' . $c['campaign'] . ', but its records add up to ' . $c['given'] . '.');
                }
            }
            array_map($say, $invitations[(int) $o['id']] ?? []);
        }
        return $out;
    }
}
