<?php
declare(strict_types=1);

namespace Tto\Cafe;

defined('TTO_PUBLIC') || exit;

/** Open, paused or closed state for the header chip, from the owner's hours and the staff pause switch. */
final class Status
{
    /** @return array{state:string,label:string} state is "open", "paused" or "closed" */
    public static function at(\DateTimeImmutable $now): array
    {
        $s = Ordering::state($now);
        return ['state' => $s['state'], 'label' => $s['chip']];
    }

    /** @return array{state:string,label:string} */
    public static function now(): array
    {
        return self::at(\Tto\Clock::now());
    }
}
