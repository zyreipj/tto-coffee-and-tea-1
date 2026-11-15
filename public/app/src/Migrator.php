<?php
declare(strict_types=1);

namespace Tto;

use PDO;

defined('TTO_PUBLIC') || exit;

/**
 * Applies numbered SQL files (0001_name.sql, 0002_name.sql, ...) in order and records them in
 * schema_migrations. Each file may hold several statements separated by ";" at line end.
 * Back up the database before running migrations on staging or production (docs/DATABASE.md).
 */
final class Migrator
{
    public function __construct(private PDO $pdo, private string $dir)
    {
    }

    public function ensureTable(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(100) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return list<string> file names, sorted */
    public function available(): array
    {
        $files = glob($this->dir . '/[0-9][0-9][0-9][0-9]_*.sql') ?: [];
        $names = array_map('basename', $files);
        sort($names, SORT_STRING);
        return $names;
    }

    /** @return list<string> Read-only: an empty list when nothing has been applied yet (no table is created). */
    public function applied(): array
    {
        $exists = $this->pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'schema_migrations'")->fetchColumn();
        if (!(int) $exists) {
            return [];
        }
        return $this->pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_diff($this->available(), $this->applied()));
    }

    /** @return list<string> the migrations applied now */
    public function migrate(): array
    {
        $this->ensureTable();
        $done = [];
        foreach ($this->pending() as $name) {
            $sql = (string) file_get_contents($this->dir . '/' . $name);
            foreach (self::split($sql) as $statement) {
                $this->pdo->exec($statement);
            }
            $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
            $stmt->execute([$name]);
            $done[] = $name;
        }
        return $done;
    }

    /** @return list<string> */
    public static function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
        $parts = preg_split('/;\s*$/m', $sql) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }
}
