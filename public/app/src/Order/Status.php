<?php
declare(strict_types=1);

namespace Tto\Order;

defined('TTO_PUBLIC') || exit;

/** The order statuses, their names, and the only changes allowed (docs/phases/PHASE-4.md). */
final class Status
{
    public const ACTIVE = ['new', 'preparing', 'ready'];

    /** What a person can ask for; anything else is refused. An order also goes from ready back to preparing when the kitchen undoes an item. */
    public const TRANSITIONS = [
        'new' => ['preparing', 'cancelled'],
        'preparing' => ['ready', 'cancelled'],
        'ready' => ['picked_up', 'cancelled'],
    ];

    /** On the team's order screen. */
    public const LABELS = ['new' => 'New', 'preparing' => 'Being prepared', 'ready' => 'Ready for pickup', 'picked_up' => 'Picked up', 'cancelled' => 'Cancelled'];

    /** Short headings on the kitchen screen. */
    public const KITCHEN_LABELS = ['new' => 'New', 'preparing' => 'Preparing', 'ready' => 'Ready'];

    /** In the customer's account. */
    public const CUSTOMER_LABELS = ['new' => 'Received', 'preparing' => 'Preparing', 'ready' => 'Ready for pickup', 'picked_up' => 'Picked up', 'cancelled' => 'Cancelled'];

    public const CANCEL_REASONS = [
        'customer' => 'The customer asked to cancel',
        'unavailable' => 'An item ran out',
        'no_show' => 'Not picked up',
    ];

    /** Shown instead of a typed reason that isn't for customers. */
    public const CANCELLED_BY_CAFE = 'Cancelled by the café';

    /** What stays of a typed reason after 30 days. */
    public const REASON_REMOVED = 'Other';

    /** Every cancel reason that nobody typed. @return list<string> */
    public static function chosenReasons(): array
    {
        return array_values(array_unique([...array_values(self::CANCEL_REASONS), ...array_values(\Tto\Payment\PaymentService::REFUND_REASONS), ...array_values(\Tto\Payment\PaymentService::VOID_REASONS),
            self::CANCELLED_BY_CAFE, OrderService::CANCELLED_ONLINE, self::REASON_REMOVED]));
    }

    /** @param ?string $by from Orders::cancelledBy() */
    public static function forCustomer(string $status, ?string $by): string
    {
        $who = ['customer' => 'Cancelled by you', 'team' => 'Cancelled by the café'];
        return $status === 'cancelled' && isset($who[$by]) ? $who[$by] : (self::CUSTOMER_LABELS[$status] ?? $status);
    }

    public static function canChange(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }
}
