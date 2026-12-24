<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Menu groups. A hidden group hides all its items. Groups are never deleted. */
final class Categories
{
    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return Db::pdo()->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS items FROM categories c ORDER BY c.sort_order, c.id')->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM categories WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** @param array<string,mixed> $in @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validate(array $in, ?int $id): array
    {
        $d = [
            'name' => trim((string) ($in['name'] ?? '')),
            'note' => trim((string) ($in['note'] ?? '')),
            'intro' => trim((string) ($in['intro'] ?? '')),
            'is_active' => !empty($in['is_active']) ? 1 : 0,
        ];
        $errors = [];
        if ($d['name'] === '' || mb_strlen($d['name']) > 60) {
            $errors['name'] = 'Enter a name of up to 60 characters.';
        } else {
            $s = Db::pdo()->prepare('SELECT 1 FROM categories WHERE name = ? AND id <> ?');
            $s->execute([$d['name'], $id ?? 0]);
            if ($s->fetchColumn()) {
                $errors['name'] = 'Another group already has this name.';
            }
        }
        if (mb_strlen($d['note']) > 60) {
            $errors['note'] = 'Keep the note to 60 characters.';
        }
        if (mb_strlen($d['intro']) > 200) {
            $errors['intro'] = 'Keep the intro to 200 characters.';
        }
        return ['data' => $d, 'errors' => $errors];
    }

    /** @param array<string,mixed> $d */
    public static function save(array $d, ?int $id): int
    {
        return Db::tx(static function (\PDO $pdo) use ($d, $id): int {
            $before = $id === null ? null : self::find($id);
            $vals = [$d['name'], $d['note'] === '' ? null : $d['note'], $d['intro'], $d['is_active']];
            if ($id === null) {
                $pdo->prepare('INSERT INTO categories (name, note, intro, is_active, slug, sort_order) SELECT ?, ?, ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM categories')
                    ->execute([...$vals, self::newSlug($d['name'])]);
                $id = (int) $pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE categories SET name = ?, note = ?, intro = ?, is_active = ? WHERE id = ?')->execute([...$vals, $id]);
            }
            MenuList::record('category', $id, $before, $d);
            return $id;
        });
    }

    /** The section's name in links (/menu#drinks). It never changes, so shared links keep working. */
    private static function newSlug(string $name): string
    {
        $base = substr(slug($name), 0, 30) ?: 'group';
        $taken = array_merge(['main', 'added'], array_column(self::all(), 'slug')); // ids the page already uses
        $slug = $base;
        for ($n = 2; in_array($slug, $taken, true); $n++) {
            $slug = "$base-$n";
        }
        return $slug;
    }
}
