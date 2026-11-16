<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Cafe\Status;

defined('TTO_PUBLIC') || exit;

/**
 * Pickup times (docs/DEVELOPMENT-RULES.md): same day only, in 15-minute steps, from now + 15 minutes
 * rounded up to the next quarter hour, until closing time. Online ordering stops 30 minutes before
 * closing. Hours are the agreed sample hours until "Build opening hours and the pause-ordering switch".
 */
final class Pickup
{
    public const LEAD_MINUTES = 15;
    public const STEP_MINUTES = 15;
    public const LAST_ORDER_BEFORE_CLOSE = 30;

    /** @return list<array{value:string, label:string}> value is 'Y-m-d H:i' (Manila) */
    public static function slots(\DateTimeImmutable $now): array
    {
        $tz = new \DateTimeZone('Asia/Manila');
        $now = $now->setTimezone($tz);
        $day = $now->format('Y-m-d');
        $opens = new \DateTimeImmutable("$day " . Status::OPENS, $tz);
        $closes = new \DateTimeImmutable("$day " . Status::CLOSES, $tz);
        $lastOrder = $closes->modify('-' . self::LAST_ORDER_BEFORE_CLOSE . ' minutes');
        if ($now < $opens || $now >= $lastOrder) {
            return [];
        }
        // Manila is a whole number of hours from UTC, so rounding the timestamp gives local quarter hours.
        $step = self::STEP_MINUTES * 60;
        $earliestTs = $now->getTimestamp() + self::LEAD_MINUTES * 60;
        $t = (new \DateTimeImmutable('@' . (int) (ceil($earliestTs / $step) * $step)))->setTimezone($tz);
        $out = [];
        while ($t <= $closes) {
            $out[] = ['value' => $t->format('Y-m-d H:i'), 'label' => 'Today, ' . $t->format('g:i A') . ($out === [] ? ' (earliest)' : '')];
            $t = $t->modify('+' . self::STEP_MINUTES . ' minutes');
        }
        return $out;
    }

    public static function isOffered(string $value, \DateTimeImmutable $now): bool
    {
        return in_array($value, array_column(self::slots($now), 'value'), true);
    }
}
