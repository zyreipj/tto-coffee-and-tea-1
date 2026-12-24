<?php
declare(strict_types=1);

namespace Tto\Cafe;

use Tto\Settings;

defined('TTO_PUBLIC') || exit;

/**
 * Café details for the public pages, from `settings` and the owner's opening hours, so the home,
 * visit and footer text always match what the owner set. The address and phone are the agreed
 * sample details for this demonstration project and are labelled "Sample" (docs/CONTENT.md).
 */
final class Details
{
    public static function address(): string
    {
        return Settings::get('cafe_address', 'Sample St., Brgy. Sample, Santa Rosa, Laguna');
    }

    /** ["Sample St., Brgy. Sample", "Santa Rosa, Laguna"]: street part and town part. */
    public static function addressLines(): array
    {
        $parts = array_map('trim', explode(',', self::address()));
        $town = implode(', ', array_slice($parts, -2));
        $street = implode(', ', array_slice($parts, 0, -2));
        return $street !== '' ? [$street, $town] : [$town];
    }

    public static function phone(): string
    {
        return Settings::get('cafe_phone', '(sample) 0000 000 0000');
    }

    /** Setting => name and site. Each shows only when the owner fills it in. */
    public const SOCIAL = [
        'cafe_facebook' => ['Facebook', 'facebook.com'],
        'cafe_instagram' => ['Instagram', 'instagram.com'],
        'cafe_tiktok' => ['TikTok', 'tiktok.com'],
    ];

    /** @return array<string,string> name => link, only the ones filled in */
    public static function socialLinks(): array
    {
        $out = [];
        foreach (self::SOCIAL as $key => [$label, $host]) {
            $link = Settings::get($key);
            if (self::isLinkTo($link, $host)) {
                $out[$label] = $link;
            }
        }
        return $out;
    }

    /** @return array<string,string> every setting on the café details screen */
    public static function values(): array
    {
        $v = ['cafe_address' => self::address(), 'cafe_phone' => self::phone(), 'cafe_details_are_samples' => self::areSamples() ? '1' : '0', 'customer_can_cancel' => \Tto\Order\OrderService::customersCanCancel() ? '1' : '0'];
        foreach (array_keys(self::SOCIAL) as $key) {
            $v[$key] = Settings::get($key);
        }
        return $v;
    }

    /** @param array<string,mixed> $in @return array{data: array<string,string>, errors: array<string,string>} */
    public static function validate(array $in): array
    {
        $text = static fn (string $k): string => is_string($in[$k] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $in[$k])) : '';
        $d = ['cafe_address' => $text('cafe_address'), 'cafe_phone' => $text('cafe_phone'), 'cafe_details_are_samples' => !empty($in['cafe_details_are_samples']) ? '1' : '0', 'customer_can_cancel' => !empty($in['customer_can_cancel']) ? '1' : '0'];
        $errors = [];
        if ($d['cafe_address'] === '' || mb_strlen($d['cafe_address']) > 160) {
            $errors['cafe_address'] = 'Enter an address of up to 160 characters.';
        }
        if ($d['cafe_phone'] === '' || mb_strlen($d['cafe_phone']) > 40) {
            $errors['cafe_phone'] = 'Enter a phone number of up to 40 characters.';
        }
        foreach (self::SOCIAL as $key => [$label, $host]) {
            $d[$key] = $text($key);
            if ($d[$key] !== '' && !self::isLinkTo($d[$key], $host)) {
                $errors[$key] = "Enter the full $label link, starting with https://www.$host/.";
            }
        }
        return ['data' => $d, 'errors' => $errors];
    }

    /** An https link to that site or its subdomain, and nothing else (no javascript:, no look-alike). */
    private static function isLinkTo(string $link, string $host): bool
    {
        $u = parse_url($link);
        return strlen($link) <= 200 && filter_var($link, FILTER_VALIDATE_URL) !== false && is_array($u)
            && ($u['scheme'] ?? '') === 'https' && !isset($u['user']) && !isset($u['port'])
            && preg_match('/^([a-z0-9-]+\.)*' . preg_quote($host, '/') . '$/', strtolower($u['host'] ?? '')) === 1;
    }

    public static function areSamples(): bool
    {
        return Settings::get('cafe_details_are_samples', '1') === '1';
    }

    /** "7 AM" / "7:30 AM" */
    public static function shortTime(string $hhmm): string
    {
        $t = new \DateTimeImmutable('2000-01-01 ' . $hhmm);
        return $t->format('i') === '00' ? $t->format('g A') : $t->format('g:i A');
    }

    /**
     * Consecutive days with the same hours grouped: [["Monday to Sunday", "7:00 AM to 9:00 PM"], ...].
     * @return list<array{0:string,1:string}>
     */
    public static function hourRows(?array $week = null): array
    {
        $week ??= Hours::week();
        $rows = [];
        $start = null;
        $prevKey = null;
        $prevDay = null;
        foreach (Hours::DAYS as $d => $name) {
            $w = $week[$d];
            $key = $w['is_open'] ? $w['opens_at'] . '-' . $w['closes_at'] : 'closed';
            if ($key !== $prevKey) {
                if ($prevKey !== null) {
                    $rows[] = [$start === $prevDay ? $start : "$start to $prevDay", self::hoursText($week, $prevKey)];
                }
                $start = $name;
            }
            $prevKey = $key;
            $prevDay = $name;
        }
        $rows[] = [$start === $prevDay ? $start : "$start to $prevDay", self::hoursText($week, $prevKey)];
        return $rows;
    }

    /** True when every day is open with the same hours. */
    public static function sameEveryDay(?array $week = null): bool
    {
        $week ??= Hours::week();
        $keys = array_unique(array_map(static fn ($w) => $w['is_open'] ? $w['opens_at'] . '-' . $w['closes_at'] : 'closed', $week));
        return count($keys) === 1 && reset($week)['is_open'];
    }

    /** "8:30 PM" when the last online order is the same every open day, else "30 minutes before closing". */
    public static function lastOnlineOrder(?array $week = null): string
    {
        $week ??= Hours::week();
        $mins = Settings::int('last_order_minutes_before_close', 30);
        $closes = array_unique(array_map(static fn ($w) => $w['closes_at'], array_filter($week, static fn ($w) => $w['is_open'])));
        if (count($closes) === 1) {
            return (new \DateTimeImmutable('2000-01-01 ' . reset($closes)))->modify("-$mins minutes")->format('g:i A');
        }
        return "$mins minutes before closing";
    }

    /** One line for the footer and home: "Daily, 7:00 AM to 9:00 PM" or the grouped rows joined. */
    public static function hoursLine(?array $week = null): string
    {
        $week ??= Hours::week();
        if (self::sameEveryDay($week)) {
            $w = reset($week);
            return 'Daily, ' . Hours::label($w['opens_at']) . ' to ' . Hours::label($w['closes_at']);
        }
        return implode('; ', array_map(static fn ($r) => $r[0] . ': ' . $r[1], self::hourRows($week)));
    }

    private static function hoursText(array $week, string $key): string
    {
        if ($key === 'closed') {
            return 'Closed';
        }
        [$o, $c] = explode('-', $key);
        return Hours::label($o) . ' to ' . Hours::label($c);
    }
}
