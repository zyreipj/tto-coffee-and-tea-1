<?php
declare(strict_types=1);

namespace Tto;

defined('TTO_PUBLIC') || exit;

/** The current time in Manila. Tests can fix it, so time-dependent rules are testable at any hour. */
final class Clock
{
    private static ?\DateTimeImmutable $fixed = null;

    public static function now(): \DateTimeImmutable
    {
        if (self::$fixed !== null) {
            return self::$fixed;
        }
        $tz = new \DateTimeZone('Asia/Manila');
        // Local development only: APP_FAKE_NOW="2026-12-01 08:02" lets the ordering flow be tried at any hour.
        $fake = Config::isLocal() ? (string) Config::get('APP_FAKE_NOW', '') : '';
        if ($fake !== '' && ($t = \DateTimeImmutable::createFromFormat('Y-m-d H:i', $fake, $tz))) {
            return $t;
        }
        return new \DateTimeImmutable('now', $tz);
    }

    /** Tests only. */
    public static function fix(?\DateTimeImmutable $at): void
    {
        self::$fixed = $at;
    }
}
