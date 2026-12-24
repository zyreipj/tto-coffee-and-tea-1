<?php
declare(strict_types=1);

namespace Tto\Payment;

defined('TTO_PUBLIC') || exit;

/** Centavos in and out. Never floats. */
final class Money
{
    public const MAX_PESOS = 1000000;

    /** "500", "1,000" or "500.50" as centavos; null when it isn't an amount. */
    public static function parse(string $raw): ?int
    {
        $raw = str_replace([',', ' ', '₱'], '', $raw);
        if (!preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $raw, $m) || (int) $m[1] > self::MAX_PESOS) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /** "₱1,234", or "₱1,234.50" when there are centavos. */
    public static function format(int $centavos): string
    {
        $abs = abs($centavos);
        return ($centavos < 0 ? '−' : '') . '₱' . number_format(intdiv($abs, 100)) . ($abs % 100 ? '.' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT) : '');
    }
}
