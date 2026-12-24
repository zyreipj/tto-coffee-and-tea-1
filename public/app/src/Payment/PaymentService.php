<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Cafe\Hours;
use Tto\Clock;
use Tto\Db;
use Tto\Order\OrderService;
use Tto\Order\Status;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that records payments (docs/phases/PHASE-5.md). The amount always comes from the
 * saved order, never from the browser, and an order has at most one live payment.
 * Nothing here talks to a bank or to GCash: a team member confirms that the money arrived.
 */
final class PaymentService
{
    public const METHODS = ['cash' => 'Cash', 'gcash' => 'GCash'];

    /** Payment statuses of an order that can still be paid. */
    public const PAYABLE = ['unpaid', 'voided'];

    /** The café holds money for these. */
    public const HOLDS_MONEY = ['paid', 'partially_refunded'];

    /**
     * Reads the payment part of a form.
     * @param array<string,mixed> $in
     * @return array{method:string, cash_given:?int, cash_raw:string, reference:?string, confirmed:bool}
     */
    public static function fromForm(array $in): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $method = $text('method');
        $reference = trim(preg_replace('/\s+/', ' ', $text('reference')) ?? '');
        return [
            'method' => $method,
            'cash_given' => $method === 'cash' ? Money::parse($text('cash_given')) : null,
            'cash_raw' => $text('cash_given'),
            'reference' => $method === 'gcash' && $reference !== '' ? $reference : null,
            'confirmed' => $text('confirmed') === '1',
        ];
    }

    /** What's wrong with the payment for this amount, or null. @param array<string,mixed> $p from fromForm() */
    public static function problem(array $p, int $amount): ?string
    {
        if (!isset(self::METHODS[$p['method']])) {
            return 'Choose how the customer paid.';
        }
        if ($p['method'] === 'cash') {
            if ($p['cash_given'] === null) {
                return 'Enter the cash the customer gave, like 500.';
            }
            if ($p['cash_given'] < $amount) {
                return 'The cash is ' . Money::format($amount - $p['cash_given']) . ' short of ' . Money::format($amount) . '.';
            }
            return null;
        }
        if (!$p['confirmed']) {
            return "Check that the money is in the café's GCash, then tick the box.";
        }
        if ($p['reference'] !== null && !preg_match('/^[A-Za-z0-9 \-]{4,40}$/', $p['reference'])) {
            return 'The reference number can have 4 to 40 letters and numbers. You can also leave it empty.';
        }
        return null;
    }

    /**
     * Records the payment of an order that already exists, such as an online order at pickup. The order
     * is locked first, so two tablets can't both take its payment and it can't be cancelled meanwhile.
     * @param array<string,mixed> $p from fromForm()
     * @param bool $pickUp also hand over an order that is ready
     * @return array{ok: bool, message: string}
     */
    public static function record(int $orderId, array $p, string $key, int $userId, ?int $deviceId, string $source, bool $pickUp = false): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($orderId, $p, $key, $userId, $deviceId, $source, $pickUp, $no): array {
            $s = $pdo->prepare('SELECT order_number, status, total, payment_status FROM orders WHERE id = ? AND branch_id = ? FOR UPDATE');
            $s->execute([$orderId, Branch::currentId()]);
            $o = $s->fetch();
            if (!$o) {
                return $no('That order no longer exists.');
            }
            $number = (string) $o['order_number'];
            if (in_array($o['payment_status'], self::HOLDS_MONEY, true)) {
                $was = Payments::forOrder($orderId);
                if ($was !== null && $was['idempotency_key'] === $key) {
                    return ['ok' => true, 'message' => "$number is paid."]; // the same form sent twice
                }
                return $no("$number was already paid" . ($was !== null ? ' at ' . (new \DateTimeImmutable((string) $was['paid_at']))->format('g:i A') . ', taken by ' . $was['taken_by_name'] : '') . ". Don't take the money again.");
            }
            if ($o['status'] === 'cancelled') {
                return $no("$number is cancelled. Don't take a payment for it.");
            }
            // Finished before payments were recorded: never marked paid afterwards.
            if ($o['payment_status'] === null && !in_array($o['status'], Status::ACTIVE, true) || $o['payment_status'] !== null && !in_array($o['payment_status'], self::PAYABLE, true)) {
                return $no("A payment can't be recorded for $number.");
            }
            $amount = (int) $o['total'] * 100;
            if (($problem = self::problem($p, $amount)) !== null) {
                return $no($problem);
            }
            self::save($pdo, $orderId, $number, $amount, $p, $key, $userId, $deviceId, $source);
            $up = $pickUp && $o['status'] === 'ready' && OrderService::changeStatus($orderId, 'ready', 'picked_up', 'team', $userId, $source)['ok'];
            return ['ok' => true, 'message' => $number . ($up ? ' is paid and picked up.' : ' is paid.')];
        }));
    }

    /**
     * Saves the payment of an order. Call it only in a transaction that made the order or holds its lock.
     * @param array<string,mixed> $p from fromForm(), already checked with problem()
     */
    public static function save(\PDO $pdo, int $orderId, string $number, int $amount, array $p, string $key, int $userId, ?int $deviceId, string $source): int
    {
        if (!$pdo->inTransaction() || self::problem($p, $amount) !== null) {
            throw new \LogicException('A payment is checked first and saved with its order.');
        }
        $cash = $p['method'] === 'cash';
        $pdo->prepare('INSERT INTO payments (branch_id, order_id, live_order_id, method, amount_centavos, cash_given_centavos, change_centavos, reference, status, idempotency_key, taken_by, device_id, paid_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'paid\', ?, ?, ?, ?)')
            ->execute([Branch::currentId(), $orderId, $orderId, $p['method'], $amount, $cash ? $p['cash_given'] : null, $cash ? $p['cash_given'] - $amount : null, $p['reference'], $key, $userId, $deviceId,
                Clock::now()->setTimezone(Hours::tz())->format('Y-m-d H:i:s')]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE id = ?")->execute([$orderId]);
        $pdo->prepare("INSERT INTO payment_events (payment_id, event, amount_centavos, actor_id, device_id, source) VALUES (?, 'paid', ?, ?, ?, ?)")
            ->execute([$id, $amount, $userId, $deviceId, $source]);
        Audit::recordAs('team', $userId, 'payment.recorded', 'payment', $id, ['number' => $number, 'centavos' => $amount, 'method' => $p['method'], 'source' => $source]);
        return $id;
    }
}
