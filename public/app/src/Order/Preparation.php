<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Cafe\Hours;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * Preparing the items of an order (docs/phases/PHASE-6.md): the item statuses, the changes allowed,
 * how the order's status follows from its items, and the waiting-time labels. OrderService saves them.
 */
final class Preparation
{
    /** An empty status means the order finished before items had one. */
    public const LABELS = ['queued' => 'To do', 'preparing' => 'Preparing', 'ready' => 'Ready', 'cancelled' => 'Cancelled'];

    /** One tap per item. "ready" to "preparing" is the undo. Cancelling goes through OrderService only. */
    public const TRANSITIONS = ['queued' => ['preparing'], 'preparing' => ['ready'], 'ready' => ['preparing']];

    /** Why one item is taken off an order. The keys are also refund reasons (PaymentService::REFUND_REASONS). */
    public const REMOVAL_REASONS = ['unavailable' => 'It ran out', 'cancelled' => "The customer doesn't want it any more", 'wrong_item' => 'It was the wrong item'];

    /** Setting => [label, default]. Demo settings, edited on Opening hours. */
    public const TIMES = [
        'kitchen_waiting_minutes' => ['Counter orders are "Waiting long" after', 10],
        'kitchen_late_minutes' => ['Counter orders are "Late" after', 15],
        'kitchen_due_soon_minutes' => ['Online orders are "Due soon" before pickup', 10],
    ];

    /**
     * The order's status, from the statuses of its items. Cancelled items don't count.
     * @param list<?string> $items @return ?string null when no item counts
     */
    public static function orderStatus(array $items): ?string
    {
        $active = array_values(array_filter($items, static fn (?string $s): bool => $s !== null && $s !== 'cancelled'));
        if ($active === []) {
            return null;
        }
        return match (array_values(array_unique($active))) {
            ['queued'] => 'new',
            ['ready'] => 'ready',
            default => 'preparing',
        };
    }

    /** @param list<array<string,mixed>> $items @return array{ready:int, total:int} without cancelled items */
    public static function progress(array $items): array
    {
        $active = array_filter(array_column($items, 'prep_status'), static fn (?string $s): bool => $s !== 'cancelled');
        return ['ready' => count(array_keys($active, 'ready', true)), 'total' => count($active)];
    }

    /** "1 of 3 ready", or null when there is nothing to tell. @param list<array<string,mixed>> $items */
    public static function progressText(array $items): ?string
    {
        $p = self::progress($items);
        return $p['total'] > 1 ? "{$p['ready']} of {$p['total']} ready" : null;
    }

    /** Whether one item can be taken off: the order is open and another item stays. @param list<array<string,mixed>> $items */
    public static function canRemove(string $orderStatus, array $items): bool
    {
        return in_array($orderStatus, Status::ACTIVE, true) && self::progress($items)['total'] > 1;
    }

    /** @return array<string,int> */
    public static function times(): array
    {
        return array_combine(array_keys(self::TIMES), array_map(static fn (string $k, array $t): int => Settings::int($k, $t[1]), array_keys(self::TIMES), self::TIMES));
    }

    /**
     * @param array<string,mixed> $in the form; missing fields keep their value
     * @return array{times: array<string,int>, error: ?string}
     */
    public static function validateTimes(array $in): array
    {
        $times = self::times();
        foreach ($times as $k => $_) {
            if (!isset($in[$k])) {
                continue;
            }
            if (!is_string($in[$k]) || !preg_match('/^\s*\d{1,3}\s*$/', $in[$k]) || (int) $in[$k] < 1 || (int) $in[$k] > 120) {
                return ['times' => $times, 'error' => 'Kitchen times are whole minutes from 1 to 120.'];
            }
            $times[$k] = (int) $in[$k];
        }
        return ['times' => $times, 'error' => $times['kitchen_late_minutes'] > $times['kitchen_waiting_minutes'] ? null : '"Late" must be more minutes than "Waiting long".'];
    }

    /** Whole minutes since the order was received. @param array<string,mixed> $o */
    public static function minutes(array $o, \DateTimeImmutable $now): int
    {
        return max(0, intdiv($now->getTimestamp() - (new \DateTimeImmutable((string) $o['created_at'], Hours::tz()))->getTimestamp(), 60));
    }

    /**
     * What to say about an order the kitchen still has to finish. Counter orders wait from when they
     * were made; online orders are measured against their pickup time.
     * @param array<string,mixed> $o @param array<string,int> $times
     * @return array{0:string,1:string}|null css class and label
     */
    public static function wait(array $o, \DateTimeImmutable $now, array $times): ?array
    {
        if (!in_array($o['status'], ['new', 'preparing'], true)) {
            return null;
        }
        if ($o['channel'] === 'pos') {
            $m = self::minutes($o, $now);
            return $m >= $times['kitchen_late_minutes'] ? ['late', 'Late'] : ($m >= $times['kitchen_waiting_minutes'] ? ['soon', 'Waiting long'] : null);
        }
        $left = (new \DateTimeImmutable((string) $o['pickup_at'], Hours::tz()))->getTimestamp() - $now->getTimestamp();
        return $left < 0 ? ['late', 'Late'] : ($left <= $times['kitchen_due_soon_minutes'] * 60 ? ['soon', 'Due soon'] : null);
    }
}
