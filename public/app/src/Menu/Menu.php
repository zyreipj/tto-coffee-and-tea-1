<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** The menu in the database: categories, products, extras. Pages read it only from here. */
final class Menu
{
    /** @return list<array<string,mixed>> */
    public static function categories(): array
    {
        return Db::pdo()->query('SELECT * FROM categories ORDER BY sort_order, id')->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public static function extras(): array
    {
        return Db::pdo()->query('SELECT * FROM extras ORDER BY sort_order, id')->fetchAll();
    }

    /**
     * Products grouped by category, in menu order.
     * @return list<array{category: array<string,mixed>, items: list<array<string,mixed>>}>
     */
    public static function grouped(bool $onlyShown): array
    {
        $where = $onlyShown ? 'WHERE p.is_active = 1 AND c.is_active = 1' : '';
        // Customers see only extras that are offered now; the editor needs the hidden ones too.
        $extras = $onlyShown ? '(product_extras pe JOIN extras x ON x.id = pe.extra_id AND x.is_active = 1)' : 'product_extras pe';
        $rows = Db::pdo()->query(
            'SELECT p.*, ' . Availability::IS_SOLD_OUT . ", GROUP_CONCAT(pe.extra_id ORDER BY pe.extra_id) AS extra_ids
             FROM products p JOIN categories c ON c.id = p.category_id " . Availability::join() . "
             LEFT JOIN $extras ON pe.product_id = p.id
             $where GROUP BY p.id ORDER BY p.sort_order, p.id"
        )->fetchAll();
        $byCat = [];
        foreach ($rows as $r) {
            $r['extra_ids'] = $r['extra_ids'] === null ? [] : array_map('intval', explode(',', (string) $r['extra_ids']));
            $byCat[(int) $r['category_id']][] = $r;
        }
        $out = [];
        foreach (self::categories() as $c) {
            $items = $byCat[(int) $c['id']] ?? [];
            if ($onlyShown && $items === []) {
                continue;
            }
            $out[] = ['category' => $c, 'items' => $items];
        }
        return $out;
    }

    /**
     * One item. is_shown is 1 only when both the item and its group are on the menu, and
     * is_sold_out is about today. @return array<string,mixed>|null
     */
    public static function product(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT p.*, ' . Availability::IS_SOLD_OUT . ', (p.is_active = 1 AND c.is_active = 1) AS is_shown
            FROM products p JOIN categories c ON c.id = p.category_id ' . Availability::join() . ' WHERE p.id = ?');
        $s->execute([$id]);
        $p = $s->fetch();
        if (!$p) {
            return null;
        }
        $e = Db::pdo()->prepare('SELECT extra_id FROM product_extras WHERE product_id = ? ORDER BY extra_id');
        $e->execute([$id]);
        $p['extra_ids'] = array_map('intval', $e->fetchAll(\PDO::FETCH_COLUMN));
        return $p;
    }

    /** The item's own page, such as /menu/4-cafe-americano. The number finds it, so old links survive a rename. */
    public static function path(array $p): string
    {
        return '/menu/' . (int) $p['id'] . rtrim('-' . slug((string) $p['name']), '-');
    }

    /** @return list<array<string,mixed>> the extras customers can add to this item now */
    public static function extrasOf(array $p): array
    {
        return array_values(array_filter(self::extras(), static fn ($x) => (int) $x['is_active'] === 1 && in_array((int) $x['id'], $p['extra_ids'], true)));
    }

    /** Temperature chips for the menu, e.g. ['Hot', 'Iced'] or ['Iced only'] or ['Blended']. @return list<string> */
    public static function chips(array $p): array
    {
        $t = [];
        if ((int) $p['allows_hot']) {
            $t[] = 'Hot';
        }
        if ((int) $p['allows_iced']) {
            $t[] = 'Iced';
        }
        if ((int) $p['allows_blended']) {
            $t[] = 'Blended';
        }
        if (count($t) === 1 && $t[0] !== 'Blended') {
            $t[0] .= ' only';
        }
        return $t;
    }

    /**
     * Validates editor input. @param array<string,mixed> $in @return array{data: array<string,mixed>, errors: array<string,string>}
     */
    public static function validate(array $in, ?int $id = null): array
    {
        $errors = [];
        $name = trim((string) ($in['name'] ?? ''));
        $desc = trim((string) ($in['description'] ?? ''));
        $priceRaw = trim((string) ($in['price'] ?? ''));
        $catId = (int) ($in['category_id'] ?? 0);

        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters.';
        } else {
            $s = Db::pdo()->prepare('SELECT id FROM products WHERE name = ? AND id <> ?');
            $s->execute([$name, $id ?? 0]);
            if ($s->fetch()) {
                $errors['name'] = 'Another item already has this name.';
            }
        }
        if (mb_strlen($desc) > 300) {
            $errors['description'] = 'Keep the description to 300 characters.';
        }
        if (!preg_match('/^\d{1,6}$/', $priceRaw) || (int) $priceRaw < 1 || (int) $priceRaw > 100000) {
            $errors['price'] = 'Enter the price in whole pesos, like 165.';
        }
        $cats = array_map('intval', array_column(self::categories(), 'id'));
        if (!in_array($catId, $cats, true)) {
            $errors['category_id'] = 'Choose a group.';
        }
        $extraIds = array_map('intval', array_column(self::extras(), 'id'));
        $chosen = array_values(array_intersect($extraIds, array_map('intval', (array) ($in['extras'] ?? []))));

        return ['errors' => $errors, 'data' => [
            'name' => $name,
            'description' => $desc,
            'price' => (int) $priceRaw,
            'category_id' => $catId,
            'allows_hot' => !empty($in['allows_hot']) ? 1 : 0,
            'allows_iced' => !empty($in['allows_iced']) ? 1 : 0,
            'allows_blended' => !empty($in['allows_blended']) ? 1 : 0,
            'is_active' => !empty($in['is_active']) ? 1 : 0,
            'extra_ids' => $chosen,
        ]];
    }

    /** @param array<string,mixed> $d */
    public static function save(array $d, ?int $id, ?string $photoPath): int
    {
        return Db::tx(static function (\PDO $pdo) use ($d, $id, $photoPath): int {
            $cols = ['category_id', 'name', 'description', 'price', 'allows_hot', 'allows_iced', 'allows_blended', 'is_active'];
            $vals = array_map(static fn ($c) => $d[$c], $cols);
            if ($photoPath !== null) {
                $cols[] = 'photo_path';
                $vals[] = $photoPath;
                $cols[] = 'photo_crop';
                $vals[] = 'center';
            }
            $before = $id === null ? null : self::product($id);
            if ($before === null || (int) $before['category_id'] !== (int) $d['category_id']) { // new here: goes last
                $cols[] = 'sort_order';
                $vals[] = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM products WHERE category_id = ' . (int) $d['category_id'])->fetchColumn();
            }
            if ($id === null) {
                $pdo->prepare('INSERT INTO products (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute($vals);
                $id = (int) $pdo->lastInsertId();
            } else {
                $set = implode(',', array_map(static fn ($c) => "$c = ?", $cols));
                $vals[] = $id;
                $pdo->prepare("UPDATE products SET $set WHERE id = ?")->execute($vals);
            }
            $pdo->prepare('DELETE FROM product_extras WHERE product_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO product_extras (product_id, extra_id) VALUES (?, ?)');
            foreach ($d['extra_ids'] as $x) {
                $ins->execute([$id, $x]);
            }
            MenuList::record('product', $id, $before, $d);
            return $id;
        });
    }

    public static function setSoldOut(int $id, bool $soldOut): void
    {
        Availability::setSoldOut($id, $soldOut);
    }
}
