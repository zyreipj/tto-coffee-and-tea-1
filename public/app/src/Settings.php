<?php
declare(strict_types=1);

namespace Tto;

defined('TTO_PUBLIC') || exit;

/** Café-wide settings in the `settings` table (values are text). */
final class Settings
{
    public static function get(string $name, string $default = ''): string
    {
        try {
            $s = Db::pdo()->prepare('SELECT value FROM settings WHERE name = ?');
            $s->execute([$name]);
            $v = $s->fetchColumn();
        } catch (\Throwable) {
            return $default; // no database (e.g. while showing the error page): use the default
        }
        return $v === false ? $default : (string) $v;
    }

    public static function int(string $name, int $default): int
    {
        $v = self::get($name, (string) $default);
        return ctype_digit($v) ? (int) $v : $default;
    }

    public static function set(string $name, string $value, ?int $userId): void
    {
        $s = Db::pdo()->prepare('INSERT INTO settings (name, value, updated_by) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)');
        $s->execute([$name, $value, $userId]);
    }
}
