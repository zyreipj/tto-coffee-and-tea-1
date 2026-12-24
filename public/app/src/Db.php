<?php
declare(strict_types=1);

namespace Tto;

use PDO;

defined('TTO_PUBLIC') || exit;

/** One PDO connection, opened on first use. Prepared statements only. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function isConfigured(): bool
    {
        return Config::has('DB_NAME') && Config::has('DB_USER');
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }
        if (!self::isConfigured()) {
            throw new \RuntimeException('The database settings are missing (DB_NAME, DB_USER).');
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Config::get('DB_HOST', '127.0.0.1'),
            (int) Config::get('DB_PORT', '3306'),
            Config::get('DB_NAME'),
        );
        self::$pdo = new PDO($dsn, (string) Config::get('DB_USER'), (string) Config::get('DB_PASS', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        self::$pdo->exec("SET time_zone = '+08:00', NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        return self::$pdo;
    }

    /**
     * Runs $fn in a transaction; inside another one, it simply joins it.
     * @template T @param callable(PDO):T $fn @return T
     */
    public static function tx(callable $fn): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) {
            return $fn($pdo);
        }
        $pdo->beginTransaction();
        try {
            $r = $fn($pdo);
            $pdo->commit();
            return $r;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { // the database may have undone it already, after a deadlock
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function reset(): void
    {
        self::$pdo = null;
    }
}
