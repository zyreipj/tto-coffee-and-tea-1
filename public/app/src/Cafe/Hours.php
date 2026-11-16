<?php
declare(strict_types=1);

namespace Tto\Cafe;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** The owner's opening hours, one row per weekday, in Manila time. */
final class Hours
{
    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
    /** The agreed sample hours, used only if the database can't be read. */
    private const FALLBACK = ['opens_at' => '07:00', 'closes_at' => '21:00', 'is_open' => true];

    public static function tz(): \DateTimeZone
    {
        return new \DateTimeZone('Asia/Manila');
    }

    /** @return array<int, array{weekday:int, opens_at:string, closes_at:string, is_open:bool}> keyed 1 (Monday) to 7 */
    public static function week(): array
    {
        $rows = [];
        try {
            foreach (Db::pdo()->query('SELECT weekday, opens_at, closes_at, is_open FROM opening_hours')->fetchAll() as $r) {
                $rows[(int) $r['weekday']] = ['weekday' => (int) $r['weekday'], 'opens_at' => substr((string) $r['opens_at'], 0, 5), 'closes_at' => substr((string) $r['closes_at'], 0, 5), 'is_open' => (int) $r['is_open'] === 1];
            }
        } catch (\Throwable) {
            $rows = [];
        }
        $out = [];
        foreach (self::DAYS as $d => $_) {
            $out[$d] = $rows[$d] ?? ['weekday' => $d] + self::FALLBACK;
        }
        return $out;
    }

    /**
     * Opening and closing time on the date of $at (Manila), or null when closed that day.
     * @return array{opens: \DateTimeImmutable, closes: \DateTimeImmutable}|null
     */
    public static function on(\DateTimeImmutable $at, ?array $week = null): ?array
    {
        $at = $at->setTimezone(self::tz());
        $row = ($week ?? self::week())[(int) $at->format('N')];
        if (!$row['is_open']) {
            return null;
        }
        $day = $at->format('Y-m-d');
        return [
            'opens' => new \DateTimeImmutable("$day {$row['opens_at']}", self::tz()),
            'closes' => new \DateTimeImmutable("$day {$row['closes_at']}", self::tz()),
        ];
    }

    /**
     * Checks the editor form. Each day: open (checkbox), opens and closes as HH:MM (24-hour, from
     * <input type="time">). Closing must be at least an hour after opening, on the same day.
     * @param array<string,mixed> $in
     * @return array{rows: array<int, array{weekday:int, opens_at:string, closes_at:string, is_open:bool}>, errors: array<int,string>}
     */
    public static function validate(array $in): array
    {
        $rows = [];
        $errors = [];
        $current = self::week();
        foreach (self::DAYS as $d => $name) {
            $open = isset($in['open'][$d]) && $in['open'][$d] === '1';
            $o = is_string($in['opens'][$d] ?? null) ? trim($in['opens'][$d]) : '';
            $c = is_string($in['closes'][$d] ?? null) ? trim($in['closes'][$d]) : '';
            $valid = static fn (string $t): bool => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
            if (!$open) {
                // A closed day keeps its times (if they're valid) so reopening it later is one tick.
                $rows[$d] = ['weekday' => $d, 'opens_at' => $valid($o) ? $o : $current[$d]['opens_at'], 'closes_at' => $valid($c) ? $c : $current[$d]['closes_at'], 'is_open' => false];
                continue;
            }
            if (!$valid($o) || !$valid($c)) {
                $errors[$d] = "Enter an opening and a closing time for $name.";
            } elseif (self::minutes($c) - self::minutes($o) < 60) {
                $errors[$d] = "$name closes before it opens, or is open for less than an hour. Closing must be later the same day.";
            }
            $rows[$d] = ['weekday' => $d, 'opens_at' => $o, 'closes_at' => $c, 'is_open' => true];
        }
        return ['rows' => $rows, 'errors' => $errors];
    }

    /** @param array<int, array{weekday:int, opens_at:string, closes_at:string, is_open:bool}> $rows */
    public static function save(array $rows, int $userId): void
    {
        $s = Db::pdo()->prepare('INSERT INTO opening_hours (weekday, opens_at, closes_at, is_open, updated_by) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE opens_at = VALUES(opens_at), closes_at = VALUES(closes_at), is_open = VALUES(is_open), updated_by = VALUES(updated_by)');
        foreach ($rows as $r) {
            $s->execute([$r['weekday'], $r['opens_at'] . ':00', $r['closes_at'] . ':00', $r['is_open'] ? 1 : 0, $userId]);
        }
    }

    /** "07:00" -> "7:00 AM" */
    public static function label(string $hhmm): string
    {
        return (new \DateTimeImmutable('2000-01-01 ' . $hhmm))->format('g:i A');
    }

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return $h * 60 + $m;
    }
}
