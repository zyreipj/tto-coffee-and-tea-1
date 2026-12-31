<?php
declare(strict_types=1);

namespace Tto\Payment;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Cafe\Hours;
use Tto\Clock;
use Tto\Db;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Message\Messages;
use Tto\Order\Actor;
use Tto\Order\OrderService;
use Tto\Order\Status;

defined('TTO_PUBLIC') || exit;

/**
 * The only place that records, corrects, voids and refunds payments (docs/phases/PHASE-5.md). The amount always comes from the
 * saved order, never from the browser, and an order has at most one live payment.
 * Nothing here talks to a bank or to GCash: a team member confirms that the money arrived.
 */
final class PaymentService
{
    public const METHODS = ['cash' => 'Cash', 'gcash' => 'GCash'];

    /** Marks the ₱0 payment of an order that a reward paid for completely. Nobody chooses it for an amount. */
    public const REWARD = 'reward';

    /** Payment statuses of an order that can still be paid. */
    public const PAYABLE = ['unpaid', 'voided'];

    /** The café holds money for these. */
    public const HOLDS_MONEY = ['paid', 'partially_refunded'];

    /** Money given back. */
    public const REFUND_REASONS = ['wrong_item' => 'Wrong item', 'quality' => 'Quality problem', 'unavailable' => 'Item not available', 'cancelled' => 'Order cancelled', 'wrong_charge' => 'Charged wrongly', 'other' => 'Other'];

    /** A payment entered by mistake. */
    public const VOID_REASONS = ['wrong_method' => 'Wrong payment method', 'wrong_order' => 'Wrong order', 'not_received' => 'Payment not received', 'other' => 'Other'];

    public const REFUND_DAYS = 7;
    public const CORRECT_MINUTES = 15;
    public const KEEP_NOTES_DAYS = 30;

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
        if ($amount === 0) {
            return $p['method'] === self::REWARD ? null : 'There is nothing to pay for this order. Tap "Nothing to pay".';
        }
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
     * @param ?int $shown the total in pesos the cashier saw: it goes down when an item is taken off
     * @return array{ok: bool, message: string}
     */
    public static function record(int $orderId, array $p, string $key, int $userId, ?int $deviceId, string $source, bool $pickUp = false, ?int $shown = null): array
    {
        $no = static fn (string $m): array => ['ok' => false, 'message' => $m];
        $branch = Branch::currentId(); // read before the locks
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($orderId, $p, $key, $userId, $deviceId, $source, $pickUp, $shown, $no, $branch): array {
            $s = $pdo->prepare('SELECT order_number, status, total, payment_status FROM orders WHERE id = ? AND branch_id = ? FOR UPDATE');
            $s->execute([$orderId, $branch]);
            $o = $s->fetch();
            if (!$o) {
                return $no('That order no longer exists.');
            }
            LoyaltyService::lockFor($pdo, $orderId);
            Messages::lock($pdo, $orderId);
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
            $used = $pdo->prepare('SELECT 1 FROM payments WHERE idempotency_key = ?');
            $used->execute([$key]);
            if ($used->fetchColumn()) {
                return $no("That form was already used, and its payment was voided. Open $number again."); // an old page sent again
            }
            if ($shown !== null && $shown !== (int) $o['total']) {
                return $no("The total of $number changed to " . peso((int) $o['total']) . '. Take the payment again. Nothing was saved.');
            }
            $amount = (int) $o['total'] * 100;
            if (($problem = self::problem($p, $amount)) !== null) {
                return $no($problem);
            }
            self::save($pdo, $orderId, $number, $amount, $p, $key, $userId, $deviceId, $source);
            $up = $pickUp && $o['status'] === 'ready' && OrderService::changeStatus($orderId, 'ready', 'picked_up', 'team', $userId, $source)['ok'];
            $up || Messages::order($pdo, $orderId); // paid again after a void: the points are back
            $free = $amount === 0; // a reward covered it
            return ['ok' => true, 'message' => $number . ($up ? ($free ? ' is picked up.' : ' is paid and picked up.') : ($free ? ' is saved. Nothing to pay.' : ' is paid.'))];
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
            ->execute([Branch::currentId(), $orderId, $orderId, $p['method'], $amount, $cash ? $p['cash_given'] : null, $cash ? $p['cash_given'] - $amount : null, $p['reference'], $key, $userId, $deviceId, self::now()]);
        $id = (int) $pdo->lastInsertId();
        $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE id = ?")->execute([$orderId]);
        self::event($pdo, $id, 'paid', $amount, $userId, $deviceId, $source);
        Audit::recordAs('team', $userId, 'payment.recorded', 'payment', $id, ['number' => $number, 'centavos' => $amount, 'method' => $p['method'], 'source' => $source]);
        LoyaltyService::settle($pdo, $orderId, new Actor('team', $userId, $source, $deviceId)); // a new payment after a void: already picked up
        return $id;
    }

    /**
     * The cashier who took a payment picked the wrong method: Cash and GCash are swapped. The order
     * stays paid and the amount can't change. Only by that person, the same day, within CORRECT_MINUTES.
     * @return array{ok: bool, message: string}
     */
    public static function correctMethod(int $paymentId, string $to, bool $confirmed, int $userId, ?int $deviceId): array
    {
        return self::change($paymentId, static function (\PDO $pdo, array $p, array $o, int $refunded) use ($to, $confirmed, $userId, $deviceId): string|array {
            if ((int) $p['amount_centavos'] === 0) {
                return 'Nothing was paid for this order, so there is no payment method to correct.';
            }
            if (!isset(self::METHODS[$to])) {
                return 'Choose how the customer paid.';
            }
            if ($to === $p['method']) {
                return 'This payment is already ' . self::METHODS[$to] . '.';
            }
            if ((int) $p['taken_by'] !== $userId) {
                return 'Only the person who took this payment can correct it. Ask a manager.';
            }
            if ($refunded > 0 || !self::canCorrect($p, $userId)) {
                return 'It is too late to correct this here. Ask a manager.';
            }
            if ($to === 'gcash' && !$confirmed) {
                return "Check that the money is in the café's GCash, then tick the box.";
            }
            $pdo->prepare('UPDATE payments SET method = ?, cash_given_centavos = NULL, change_centavos = NULL, reference = NULL WHERE id = ?')->execute([$to, $p['id']]);
            self::event($pdo, (int) $p['id'], 'corrected', (int) $p['amount_centavos'], $userId, $deviceId, 'pos', null, self::METHODS[$p['method']] . ' to ' . self::METHODS[$to]);
            Audit::recordAs('team', $userId, 'payment.corrected', 'payment', (int) $p['id'], ['number' => $o['order_number'], 'from' => $p['method'], 'to' => $to]);
            return ['ok' => true, 'message' => $o['order_number'] . ' is now paid by ' . self::METHODS[$to] . '.'];
        });
    }

    /** Whether this person may still correct the payment's method. @param array<string,mixed> $p */
    public static function canCorrect(array $p, int $userId): bool
    {
        $now = self::now();
        return $p['status'] === 'paid' && (int) $p['taken_by'] === $userId && substr((string) $p['paid_at'], 0, 10) === substr($now, 0, 10)
            && strtotime($now) - strtotime((string) $p['paid_at']) <= self::CORRECT_MINUTES * 60;
    }

    /** Why a payment can't be voided any more, or null. @param array<string,mixed> $p */
    public static function voidProblem(array $p, int $refunded): ?string
    {
        if ($p['status'] !== 'paid') {
            return 'This payment was already voided.';
        }
        if ($refunded > 0) {
            return "Part of this payment was refunded, so it can't be voided.";
        }
        return substr((string) $p['paid_at'], 0, 10) === substr(self::now(), 0, 10) ? null : 'A payment can be voided only on the day it was taken. If money is owed back, refund it.';
    }

    /** Why nothing more can be refunded, or null. @param array<string,mixed> $p */
    public static function refundProblem(array $p, int $refunded): ?string
    {
        if ($p['status'] !== 'paid') {
            return "This payment was voided, so it can't be refunded.";
        }
        if ((int) $p['amount_centavos'] === 0) {
            return 'Nothing was paid, so there is nothing to give back. An open order can be cancelled on the orders screen.';
        }
        if ($refunded >= (int) $p['amount_centavos']) {
            return 'This payment was already refunded in full.';
        }
        $last = (new \DateTimeImmutable(substr((string) $p['paid_at'], 0, 10)))->modify('+' . self::REFUND_DAYS . ' days')->format('Y-m-d');
        return substr(self::now(), 0, 10) <= $last ? null : 'Refunds can be made up to ' . self::REFUND_DAYS . ' days after the payment.';
    }

    /**
     * The payment was entered by mistake. It stays in the list, marked voided, and doesn't count.
     * The order needs a new payment, unless it is cancelled in the same step.
     * @return array{ok: bool, message: string}
     */
    public static function void(int $paymentId, string $reason, string $note, bool $cancelOrder, int $userId): array
    {
        $note = self::cleanNote($note);
        return self::change($paymentId, static function (\PDO $pdo, array $p, array $o, int $refunded) use ($reason, $note, $cancelOrder, $userId): string|array {
            $problem = self::voidProblem($p, $refunded) ?? self::reasonProblem('void', $reason, $note);
            if ($problem !== null) {
                return $problem;
            }
            $pdo->prepare("UPDATE payments SET status = 'voided', live_order_id = NULL WHERE id = ?")->execute([$p['id']]);
            $pdo->prepare("UPDATE orders SET payment_status = 'voided' WHERE id = ?")->execute([$o['id']]);
            self::event($pdo, (int) $p['id'], 'voided', (int) $p['amount_centavos'], $userId, null, 'owner_area', $reason, null, $note);
            Audit::recordAs('team', $userId, 'payment.voided', 'payment', (int) $p['id'], ['number' => $o['order_number'], 'centavos' => (int) $p['amount_centavos'], 'method' => $p['method'], 'reason' => $reason]);
            Requests::close($pdo, (int) $p['id'], 'approved', $userId);
            LoyaltyService::settle($pdo, (int) $o['id'], new Actor('team', $userId, 'owner_area'), 'void:' . $p['id']);
            if ((int) $o['discount'] > 0 && (LoyaltyService::rewardOn((int) $o['id'])['status'] ?? 'used') !== 'used') {
                // Its free item was taken off after paying. The next payment is for the other items only.
                $pdo->prepare('UPDATE orders SET discount = 0 WHERE id = ?')->execute([$o['id']]);
            }
            $cancelOrder ? self::cancelOrder($o, 'void', $reason, $userId) : Messages::order($pdo, (int) $o['id']);
            return ['ok' => true, 'message' => 'The payment is voided. ' . $o['order_number'] . ($cancelOrder ? ' is cancelled.' : ' needs a new payment on the POS.')];
        });
    }

    /**
     * Money given back, all or part, the way it was paid. An order that isn't handed over yet is
     * cancelled when everything is given back.
     * @param ?int $amount centavos @param bool $sent GCash: the money was sent back in the app
     * @return array{ok: bool, message: string}
     */
    public static function refund(int $paymentId, ?int $amount, string $reason, string $note, bool $sent, string $key, int $userId): array
    {
        $note = self::cleanNote($note);
        return self::change($paymentId, static function (\PDO $pdo, array $p, array $o, int $refunded) use ($amount, $reason, $note, $sent, $key, $userId): string|array {
            $same = $pdo->prepare('SELECT 1 FROM refunds WHERE idempotency_key = ? AND payment_id = ?');
            $same->execute([$key, $p['id']]);
            if ($same->fetchColumn()) {
                return ['ok' => true, 'message' => 'The refund is recorded.']; // the same form sent twice
            }
            $left = (int) $p['amount_centavos'] - $refunded;
            $problem = !preg_match('/^[0-9a-f]{32}$/', $key) ? 'Please try again. Nothing was saved.' : self::refundProblem($p, $refunded) ?? self::reasonProblem('refund', $reason, $note);
            if ($problem !== null) {
                return $problem;
            }
            if ($amount === null || $amount < 1 || $amount > $left) {
                return 'Enter an amount up to ' . Money::format($left) . '.';
            }
            if ($p['method'] === 'gcash' && !$sent) {
                return 'Send the money back in the GCash app first, then tick the box.';
            }
            $all = $amount === $left;
            self::giveBack($pdo, $p, $o, $amount, $all, $reason, $note, $key, $userId);
            $cancel = $all && in_array($o['status'], Status::ACTIVE, true);
            $cancel ? self::cancelOrder($o, 'refund', $reason, $userId) : Messages::order($pdo, (int) $o['id'], ['refund']);
            return ['ok' => true, 'message' => self::refundedMessage($p, $amount) . ($cancel ? ' ' . $o['order_number'] . ' is cancelled.' : '')];
        });
    }

    /**
     * One item of a paid, open order is taken off and its price given back, together or not at all. The
     * amount is never typed: it is the item's saved price, less what a reward had paid of it.
     * @param int $version the orders.prep_version the person saw
     * @return array{ok: bool, message: string}
     */
    public static function refundItem(int $paymentId, int $itemId, int $version, string $reason, bool $sent, string $key, int $userId): array
    {
        return self::change($paymentId, static function (\PDO $pdo, array $p, array $o, int $refunded) use ($itemId, $version, $reason, $sent, $key, $userId): string|array {
            $same = $pdo->prepare('SELECT 1 FROM refunds WHERE idempotency_key = ? AND payment_id = ?');
            $same->execute([$key, $p['id']]);
            if ($same->fetchColumn()) {
                return ['ok' => true, 'message' => 'The refund is recorded.']; // the same form sent twice
            }
            $problem = !preg_match('/^[0-9a-f]{32}$/', $key) ? 'Please try again. Nothing was saved.' : self::refundProblem($p, $refunded);
            if ($problem !== null) {
                return $problem;
            }
            $items = OrderService::lockItems($pdo, (int) $o['id']);
            $it = $items[$itemId] ?? null;
            if ($it === null) {
                return 'Choose the item to take off.';
            }
            $used = (int) $o['discount'] > 0 ? LoyaltyService::rewardOn((int) $o['id']) : null;
            if ($it['prep_status'] === 'cancelled') {
                return (int) ($used['returned_payment_id'] ?? 0) === (int) $p['id'] && (int) $used['order_item_id'] === $itemId
                    ? ['ok' => true, 'message' => $it['product_name'] . ' is taken off.'] // the same form sent twice
                    : $it['product_name'] . ' was already taken off ' . $o['order_number'] . '.';
            }
            $cut = Rewards::without($items, $itemId, (int) $o['discount'], $used);
            $amount = ($cut['before'] - $cut['after']) * 100;
            if ($cut['after'] === 0 && $cut['discount'] > 0) {
                return 'The reward pays for everything that would be left, so this item can\'t be taken off alone. Refund the order in full instead: that also cancels it and returns the reward. Then make a new order for the rest.';
            }
            if ($amount > 0 && $amount >= (int) $p['amount_centavos'] - $refunded) {
                return "Too much was already refunded to give back this item's full price. Use Refund instead.";
            }
            if ($amount > 0 && $p['method'] === 'gcash' && !$sent) {
                return 'Send the money back in the GCash app first, then tick the box.';
            }
            $r = OrderService::removeItem((int) $o['id'], $itemId, $version, $reason, $userId, (int) $p['id']); // the last thing that can refuse
            if (!$r['ok']) {
                return $r['message'];
            }
            if ($amount === 0) {
                return ['ok' => true, 'message' => $r['message'] . ' It was free with the reward, so no money goes back.'];
            }
            self::giveBack($pdo, $p, $o, $amount, false, $reason, null, $key, $userId, $r['item']);
            Messages::order($pdo, (int) $o['id'], ['refund']);
            return ['ok' => true, 'message' => $r['message'] . ' ' . self::refundedMessage($p, $amount)];
        });
    }

    /**
     * Saves a refund that was already checked. Call it only from change(). @param array<string,mixed> $p @param array<string,mixed> $o
     * @param array<string,mixed>|null $item the item it was for
     */
    private static function giveBack(\PDO $pdo, array $p, array $o, int $amount, bool $all, string $reason, ?string $note, string $key, int $userId, ?array $item = null): void
    {
        $pdo->prepare('INSERT INTO refunds (payment_id, order_item_id, amount_centavos, method, reason, idempotency_key, refunded_by, refunded_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$p['id'], $item['id'] ?? null, $amount, $p['method'], $reason, $key, $userId, self::now()]);
        $refundId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE orders SET payment_status = ? WHERE id = ?')->execute([$all ? 'refunded' : 'partially_refunded', $o['id']]);
        self::event($pdo, (int) $p['id'], 'refunded', $amount, $userId, null, 'owner_area', $reason, $item === null ? null : mb_substr((string) $item['product_name'], 0, 60), $note);
        Audit::recordAs('team', $userId, 'payment.refunded', 'payment', (int) $p['id'], ['number' => $o['order_number'], 'centavos' => $amount, 'method' => $p['method'], 'reason' => $reason]);
        Requests::close($pdo, (int) $p['id'], 'approved', $userId);
        $by = new Actor('team', $userId, 'owner_area');
        LoyaltyService::settle($pdo, (int) $o['id'], $by, "refund:$refundId");
        if ($all) {
            LoyaltyService::returnReward($pdo, (int) $o['id'], $by);
        }
    }

    /**
     * An order that a reward paid for completely is cancelled: its ₱0 payment no longer counts. Call it only
     * while the order is being cancelled.
     */
    public static function dropNothingPaid(\PDO $pdo, int $orderId, string $number, Actor $by): void
    {
        $s = $pdo->prepare('SELECT p.id FROM payments p JOIN orders o ON o.id = p.live_order_id WHERE o.id = ? AND o.total = 0 AND p.amount_centavos = 0');
        $s->execute([$orderId]);
        $id = (int) $s->fetchColumn();
        if ($id === 0) {
            return;
        }
        $pdo->prepare("UPDATE payments SET status = 'voided', live_order_id = NULL WHERE id = ?")->execute([$id]);
        $pdo->prepare("UPDATE orders SET payment_status = 'voided' WHERE id = ?")->execute([$orderId]);
        self::event($pdo, $id, 'voided', 0, (int) $by->id, $by->deviceId, $by->source, null, 'Order cancelled');
        Audit::recordAs('team', $by->id, 'payment.voided', 'payment', $id, ['number' => $number, 'centavos' => 0, 'method' => self::REWARD, 'reason' => 'cancelled']);
    }

    /** What to call a payment's method: also "Reward", which nobody can choose for an amount. */
    public static function methodLabel(string $method): string
    {
        return (self::METHODS + [self::REWARD => 'Reward'])[$method] ?? $method;
    }

    /** @param array<string,mixed> $p */
    private static function refundedMessage(array $p, int $amount): string
    {
        return Money::format($amount) . ' is refunded' . ($p['method'] === 'cash' ? '. Give the customer the cash, or tell the cashier to.' : ' by GCash.');
    }

    /**
     * What was given back so far. Lock the payment first, and read nothing before that lock: then it is never out of date.
     * Without a lock of its own, because that also stops the refunds of other payments.
     */
    public static function refunded(\PDO $pdo, int $paymentId): int
    {
        $s = $pdo->prepare('SELECT amount_centavos FROM refunds WHERE payment_id = ?');
        $s->execute([$paymentId]);
        return (int) array_sum($s->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function reasonLabel(string $kind, string $reason): string
    {
        return (in_array($kind, ['void', 'voided'], true) ? self::VOID_REASONS : self::REFUND_REASONS)[$reason] ?? $reason;
    }

    public static function reasonProblem(string $kind, string $reason, ?string $note): ?string
    {
        if (!isset(($kind === 'void' ? self::VOID_REASONS : self::REFUND_REASONS)[$reason])) {
            return 'Choose a reason.';
        }
        return $reason === 'other' && mb_strlen((string) $note) < 3 ? 'Write a short note for "Other".' : null;
    }

    public static function cleanNote(string $note): ?string
    {
        $note = mb_substr(trim(preg_replace('/\s+/u', ' ', $note) ?? ''), 0, 200);
        return $note === '' ? null : $note;
    }

    /** Typed notes can contain a customer's name, so they go after 30 days. The chosen reason stays. */
    public static function removeOldNotes(): void
    {
        $old = ' < NOW() - INTERVAL ' . self::KEEP_NOTES_DAYS . ' DAY';
        Db::pdo()->exec('UPDATE payment_events SET note = NULL WHERE note IS NOT NULL AND created_at' . $old);
        Db::pdo()->exec('UPDATE payment_requests SET note = NULL WHERE note IS NOT NULL AND requested_at' . $old);
    }

    /** Now in Manila, as stored. */
    public static function now(): string
    {
        return Clock::now()->setTimezone(Hours::tz())->format('Y-m-d H:i:s');
    }

    /**
     * Locks the order, then its items, payment, points account and message, like every other change, and runs $fn. A string means refused.
     * @param callable(\PDO, array<string,mixed>, array<string,mixed>, int): (string|array{ok: bool, message: string}) $fn
     * @return array{ok: bool, message: string}
     */
    private static function change(int $paymentId, callable $fn): array
    {
        $s = Db::pdo()->prepare('SELECT order_id FROM payments WHERE id = ? AND branch_id = ?'); // never changes
        $s->execute([$paymentId, Branch::currentId()]);
        $orderId = (int) $s->fetchColumn();
        if ($orderId === 0) {
            return ['ok' => false, 'message' => 'That payment does not exist.'];
        }
        return OrderService::retryOnce(static fn (): array => Db::tx(static function (\PDO $pdo) use ($paymentId, $orderId, $fn): array {
            $o = $pdo->prepare('SELECT id, order_number, status, payment_status, total, discount FROM orders WHERE id = ? FOR UPDATE');
            $o->execute([$orderId]);
            $order = $o->fetch();
            LoyaltyService::lockFor($pdo, $orderId);
            $p = $pdo->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE');
            $p->execute([$paymentId]);
            $payment = $p->fetch();
            $refunded = self::refunded($pdo, $paymentId);
            Messages::lock($pdo, $orderId); // the last lock
            $r = $fn($pdo, $payment, $order, $refunded);
            return is_string($r) ? ['ok' => false, 'message' => $r] : $r;
        }));
    }

    /** Customers see the reason on their order page, so it is the chosen one, never the typed note. @param array<string,mixed> $o */
    private static function cancelOrder(array $o, string $kind, string $reason, int $userId): void
    {
        $text = $reason === 'other' ? Status::CANCELLED_BY_CAFE : self::reasonLabel($kind, $reason);
        $r = $o['status'] === 'picked_up'
            ? OrderService::cancelVoided((int) $o['id'], $text, $userId)
            : OrderService::changeStatus((int) $o['id'], (string) $o['status'], 'cancelled', 'team', $userId, 'owner_area', $text);
        if (!$r['ok']) {
            throw new \RuntimeException('The order could not be cancelled: ' . $r['message']); // undoes everything
        }
    }

    private static function event(\PDO $pdo, int $paymentId, string $event, int $amount, int $userId, ?int $deviceId, string $source, ?string $reason = null, ?string $detail = null, ?string $note = null): void
    {
        $pdo->prepare('INSERT INTO payment_events (payment_id, event, amount_centavos, reason, detail, note, actor_id, device_id, source, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$paymentId, $event, $amount, $reason, $detail, $note, $userId, $deviceId, $source, self::now()]);
    }
}
