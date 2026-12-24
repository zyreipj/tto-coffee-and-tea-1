<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Extras such as oat milk. Each item says which ones it offers. Extras are never deleted. */
final class Extras
{
    /** @return list<array<string,mixed>> */
    public static function all(): array
    {
        return Db::pdo()->query('SELECT x.*, (SELECT COUNT(*) FROM product_extras pe WHERE pe.extra_id = x.id) AS items FROM extras x ORDER BY x.sort_order, x.id')->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM extras WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /** @param array<string,mixed> $in @return array{data: array<string,mixed>, errors: array<string,string>} */
    public static function validate(array $in, ?int $id): array
    {
        $price = trim((string) ($in['price'] ?? ''));
        $d = ['name' => trim((string) ($in['name'] ?? '')), 'price' => $price, 'is_active' => !empty($in['is_active']) ? 1 : 0];
        $errors = [];
        if ($d['name'] === '' || mb_strlen($d['name']) > 60) {
            $errors['name'] = 'Enter a name of up to 60 characters.';
        } else {
            $s = Db::pdo()->prepare('SELECT 1 FROM extras WHERE name = ? AND id <> ?');
            $s->execute([$d['name'], $id ?? 0]);
            if ($s->fetchColumn()) {
                $errors['name'] = 'Another extra already has this name.';
            }
        }
        if (!preg_match('/^\d{1,5}$/', $price) || (int) $price < 1) {
            $errors['price'] = 'Enter the price in whole pesos, like 30.';
        }
        return ['data' => $d, 'errors' => $errors];
    }

    /** @param array<string,mixed> $d */
    public static function save(array $d, ?int $id): int
    {
        return Db::tx(static function (\PDO $pdo) use ($d, $id): int {
            $before = $id === null ? null : self::find($id);
            $vals = [$d['name'], (int) $d['price'], $d['is_active']];
            if ($id === null) {
                $pdo->prepare('INSERT INTO extras (name, price, is_active, sort_order) SELECT ?, ?, ?, COALESCE(MAX(sort_order), 0) + 1 FROM extras')->execute($vals);
                $id = (int) $pdo->lastInsertId();
            } else {
                $pdo->prepare('UPDATE extras SET name = ?, price = ?, is_active = ? WHERE id = ?')->execute([...$vals, $id]);
            }
            MenuList::record('extra', $id, $before, $d);
            return $id;
        });
    }
}
