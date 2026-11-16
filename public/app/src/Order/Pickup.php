<?php
declare(strict_types=1);

namespace Tto\Order;

use Tto\Cafe\Hours;
use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * Pickup times (docs/DEVELOPMENT-RULES.md): same day only, in 15-minute steps, from now + 15 minutes
 * rounded up to the next quarter hour, until today's closing time from the owner's opening hours.
 * No times are offered outside the online ordering window (opening until 30 minutes before closing).
 * Whether staff have paused ordering is checked separately (Tto\Cafe\Ordering).
 */
final class Pickup
{
    public const STEP_MINUTES = 15;

    /** @return list<array{value:string, label:string}> value is 'Y-m-d H:i' (Manila) */
    public static function slots(\DateTimeImmutable $now): array
    {
        $tz = Hours::tz();
        $now = $now->setTimezone($tz);
        $today = Hours::on($now);
        if ($today === null) {
            return [];
        }
        $lastOrder = $today['closes']->modify('-' . Settings::int('last_order_minutes_before_close', 30) . ' minutes');
        if ($now < $today['opens'] || $now >= $lastOrder) {
            return [];
        }
        // Manila is a whole number of hours from UTC, so rounding the timestamp gives local quarter hours.
        $step = self::STEP_MINUTES * 60;
        $earliestTs = $now->getTimestamp() + Settings::int('min_lead_minutes', 15) * 60;
        $t = (new \DateTimeImmutable('@' . (int) (ceil($earliestTs / $step) * $step)))->setTimezone($tz);
        $out = [];
        while ($t <= $today['closes']) {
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
