<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** A cashier asks for a void or refund. Nothing changes until a manager or the owner does it. */
final class Requests
{
    private const SELECT = 'SELECT q.*, u.name AS requested_by_name, d.name AS decided_by_name, o.order_number
        FROM payment_requests q JOIN payments p ON p.id = q.payment_id JOIN orders o ON o.id = p.order_id
        JOIN users u ON u.id = q.requested_by LEFT JOIN users d ON d.id = q.decided_by ';

    /** @param ?int $amount centavos, or null for everything that is left @return array{ok: bool, message: string} */
    public static function ask(int $paymentId, string $kind, string $reason, ?int $amount, string $note, int $userId, ?int $deviceId): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        if (!in_array($kind, ['void', 'refund'], true)) {
            return $no('Choose a reason.');
        }
        $note = PaymentService::cleanNote($note);
        if (($problem = PaymentService::reasonProblem($kind, $reason, $note)) !== null) {
            return $no($problem);
        }
        $branch = Branch::currentId(); // read before the lock, or what is read after it could be out of date
        return \Tto\Order\OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($paymentId, $kind, $reason, $amount, $note, $userId, $deviceId, $no, $branch): array {
            $s = $pdo->prepare('SELECT * FROM payments WHERE id = ? AND branch_id = ? FOR UPDATE');
            $s->execute([$paymentId, $branch]);
            $p = $s->fetch();
            $left = $p ? (int) $p['amount_centavos'] - PaymentService::refunded($pdo, $paymentId) : 0;
            if (!$p || $p['status'] !== 'paid' || $left <= 0 && (int) $p['amount_centavos'] > 0) {
                return $no('This payment was already voided or refunded.');
            }
            if ($kind === 'refund' && $left === 0) {
                return $no('Nothing was paid for this order, so there is nothing to give back.');
            }
            if ($kind === 'refund' && $amount !== null && ($amount < 1 || $amount > $left)) {
                return $no('The amount can be up to ' . Money::format($left) . '.');
            }
            if (self::openFor($paymentId) !== null) {
                return $no('A manager was already asked about this payment.');
            }
            $pdo->prepare('INSERT INTO payment_requests (payment_id, open_payment_id, kind, amount_centavos, reason, note, requested_by, device_id, requested_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$paymentId, $paymentId, $kind, $kind === 'refund' ? $amount : null, $reason, $note, $userId, $deviceId, PaymentService::now()]);
            Audit::recordAs('team', $userId, 'payment.requested', 'payment', $paymentId, ['kind' => $kind, 'reason' => $reason, 'centavos' => $kind === 'refund' ? $amount : null]);
            return ['ok' => true, 'message' => 'Your request is saved. Call or text a manager now: the system sends no alert.'];
        }));
    }

    /** @return array{ok: bool, message: string} */
    public static function decline(int $paymentId, int $userId): array
    {
        return Db::tx(static function (\PDO $pdo) use ($paymentId, $userId): array {
            if (Payments::find($paymentId) === null || !self::close($pdo, $paymentId, 'declined', $userId)) { // find() knows only this café's payments
                return ['ok' => false, 'message' => 'That request was already answered.'];
            }
            Audit::recordAs('team', $userId, 'payment.request_declined', 'payment', $paymentId);
            return ['ok' => true, 'message' => 'The request is declined. The payment stays as it is.'];
        });
    }

    /** Closes the open request, if there is one. Also called when the payment is voided or refunded. */
    public static function close(\PDO $pdo, int $paymentId, string $status, int $userId): bool
    {
        $u = $pdo->prepare('UPDATE payment_requests SET status = ?, open_payment_id = NULL, decided_by = ?, decided_at = ? WHERE open_payment_id = ?');
        $u->execute([$status, $userId, PaymentService::now(), $paymentId]);
        return $u->rowCount() === 1;
    }

    /** @return array<string,mixed>|null */
    public static function openFor(int $paymentId): ?array
    {
        $s = Db::pdo()->prepare(self::SELECT . 'WHERE q.open_payment_id = ?');
        $s->execute([$paymentId]);
        return $s->fetch() ?: null;
    }

    /** The latest request about a payment, answered or not. @return array<string,mixed>|null */
    public static function latestFor(int $paymentId): ?array
    {
        $s = Db::pdo()->prepare(self::SELECT . 'WHERE q.payment_id = ? ORDER BY q.id DESC LIMIT 1');
        $s->execute([$paymentId]);
        return $s->fetch() ?: null;
    }

    /** Every request still waiting, oldest first. @return list<array<string,mixed>> */
    public static function open(): array
    {
        $s = Db::pdo()->prepare(self::SELECT . 'WHERE q.open_payment_id IS NOT NULL AND p.branch_id = ? ORDER BY q.id');
        $s->execute([Branch::currentId()]);
        return $s->fetchAll();
    }

    /** "Refund ₱95: Quality problem" @param array<string,mixed> $q */
    public static function describe(array $q): string
    {
        $what = $q['kind'] === 'void' ? 'Void' : 'Refund ' . ($q['amount_centavos'] !== null ? Money::format((int) $q['amount_centavos']) : 'in full');
        return $what . ': ' . PaymentService::reasonLabel((string) $q['kind'], (string) $q['reason']);
    }
}
