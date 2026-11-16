<?php
declare(strict_types=1);

namespace Tto\Cafe;

use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * Whether online orders are accepted right now, and what to tell customers and staff.
 * Used by the header chip, the menu, the order page and, on the server, by adding to the
 * order and by checkout. All times are Manila time.
 *
 * Online orders are accepted from opening time until `last_order_minutes_before_close`
 * (30) before closing, on open days, unless staff have paused ordering.
 */
final class Ordering
{
    public const PAUSED_MESSAGE = "We're busy right now and have paused online orders for a few minutes. Please check back shortly.";

    /**
     * @return array{
     *   state: string, accepting: bool, cafe_open: bool, paused: bool,
     *   chip: string, message: string, last_order: ?\DateTimeImmutable, closes: ?\DateTimeImmutable, reopens: ?string
     * } state is "open", "paused" or "closed" (for the chip)
     */
    public static function state(\DateTimeImmutable $now): array
    {
        $tz = Hours::tz();
        $now = $now->setTimezone($tz);
        $week = Hours::week();
        $today = Hours::on($now, $week);
        $paused = Settings::get('ordering_paused', '0') === '1';
        $lastMinutes = Settings::int('last_order_minutes_before_close', 30);

        $cafeOpen = $today !== null && $now >= $today['opens'] && $now < $today['closes'];
        $lastOrder = $today ? $today['closes']->modify("-$lastMinutes minutes") : null;
        $inWindow = $today !== null && $now >= $today['opens'] && $now < $lastOrder;
        $next = self::nextOpening($now, $week);
        $reopens = $next ? self::when($next, $now) : null;
        $reopenSentence = $reopens ? "We open again $reopens." : 'We have no opening hours set at the moment.';

        if ($inWindow && !$paused) {
            return ['state' => 'open', 'accepting' => true, 'cafe_open' => true, 'paused' => false,
                'chip' => 'Open until ' . $today['closes']->format('g:i A'),
                'message' => "We're taking orders until " . $lastOrder->format('g:i A') . '. Earliest pickup is ' . Settings::int('min_lead_minutes', 15) . ' minutes from now.',
                'last_order' => $lastOrder, 'closes' => $today['closes'], 'reopens' => $reopens];
        }
        if ($inWindow && $paused) {
            return ['state' => 'paused', 'accepting' => false, 'cafe_open' => true, 'paused' => true,
                'chip' => 'Ordering paused', 'message' => self::PAUSED_MESSAGE,
                'last_order' => $lastOrder, 'closes' => $today['closes'], 'reopens' => $reopens];
        }
        if ($cafeOpen) {
            // The last half hour before closing: the café is open, online orders have stopped.
            return ['state' => 'open', 'accepting' => false, 'cafe_open' => true, 'paused' => $paused,
                'chip' => 'Open until ' . $today['closes']->format('g:i A'),
                'message' => 'Online orders stop ' . $lastMinutes . ' minutes before closing. You can still order at the counter until ' . $today['closes']->format('g:i A') . ". $reopenSentence",
                'last_order' => $lastOrder, 'closes' => $today['closes'], 'reopens' => $reopens];
        }
        return ['state' => 'closed', 'accepting' => false, 'cafe_open' => false, 'paused' => $paused,
            'chip' => $next ? 'Closed, opens ' . self::chipWhen($next, $now) : 'Closed',
            'message' => "Online ordering is closed right now. $reopenSentence You can still browse the menu.",
            'last_order' => null, 'closes' => null, 'reopens' => $reopens];
    }

    public static function isOrderingOpen(\DateTimeImmutable $now): bool
    {
        return self::state($now)['accepting'];
    }

    public static function setPaused(bool $paused, int $userId): void
    {
        Settings::set('ordering_paused', $paused ? '1' : '0', $userId);
    }

    /** The next opening time after $now, within the coming week; null if every day is closed. */
    public static function nextOpening(\DateTimeImmutable $now, ?array $week = null): ?\DateTimeImmutable
    {
        $week ??= Hours::week();
        for ($d = 0; $d <= 7; $d++) {
            $day = Hours::on($now->modify("+$d days"), $week);
            if ($day !== null && $day['opens'] > $now) {
                return $day['opens'];
            }
        }
        return null;
    }

    /** "at 7:00 AM" today, "tomorrow at 7:00 AM", or "on Thursday at 7:00 AM". */
    private static function when(\DateTimeImmutable $t, \DateTimeImmutable $now): string
    {
        $days = self::daysBetween($now, $t);
        $time = $t->format('g:i A');
        return match (true) {
            $days === 0 => "at $time",
            $days === 1 => "tomorrow at $time",
            default => 'on ' . $t->format('l') . " at $time",
        };
    }

    /** For the short header chip: "7:00 AM" (today or tomorrow) or "Thu 7:00 AM". */
    private static function chipWhen(\DateTimeImmutable $t, \DateTimeImmutable $now): string
    {
        return self::daysBetween($now, $t) <= 1 ? $t->format('g:i A') : $t->format('D g:i A');
    }

    private static function daysBetween(\DateTimeImmutable $a, \DateTimeImmutable $b): int
    {
        $tz = Hours::tz();
        return (int) (new \DateTimeImmutable($a->setTimezone($tz)->format('Y-m-d'), $tz))->diff(new \DateTimeImmutable($b->setTimezone($tz)->format('Y-m-d'), $tz))->days;
    }
}
