<?php
declare(strict_types=1);

namespace Tto\Cafe;

defined('TTO_PUBLIC') || exit;

/**
 * Open/closed state for the header chip.
 * Foundation version: uses the agreed sample hours (Monday to Sunday 7:00 AM to 9:00 PM).
 * "Build opening hours and the pause-ordering switch" replaces these with the owner's hours
 * from the database and adds the paused state.
 */
final class Status
{
    public const OPENS = '07:00';
    public const CLOSES = '21:00';

    /** @return array{state:string,label:string} state is "open" or "closed" */
    public static function at(\DateTimeImmutable $now): array
    {
        $tz = new \DateTimeZone('Asia/Manila');
        $now = $now->setTimezone($tz);
        $opens = new \DateTimeImmutable($now->format('Y-m-d') . ' ' . self::OPENS, $tz);
        $closes = new \DateTimeImmutable($now->format('Y-m-d') . ' ' . self::CLOSES, $tz);

        if ($now >= $opens && $now < $closes) {
            return ['state' => 'open', 'label' => 'Open until ' . $closes->format('g:i A')];
        }
        return ['state' => 'closed', 'label' => 'Closed, opens ' . $opens->format('g:i A')];
    }

    /** @return array{state:string,label:string} */
    public static function now(): array
    {
        return self::at(new \DateTimeImmutable('now'));
    }
}
