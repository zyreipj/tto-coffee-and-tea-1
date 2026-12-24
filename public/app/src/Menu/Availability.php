<?php
declare(strict_types=1);

namespace Tto\Menu;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Clock;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * "Sold out today", per branch. The mark is a date, compared with today in Manila whenever the menu
 * is read, so it ends at midnight without a scheduled job.
 */
final class Availability
{
    /** Join for a query on products p; IS_SOLD_OUT then says whether the item is sold out today. */
    public static function join(): string
    {
        // Both values come from the app, never from a request.
        return sprintf("LEFT JOIN product_availability pa ON pa.product_id = p.id AND pa.branch_id = %d AND pa.sold_out_on = '%s'", Branch::currentId(), self::today());
    }

    public const IS_SOLD_OUT = '(pa.product_id IS NOT NULL) AS is_sold_out';

    public static function setSoldOut(int $productId, bool $soldOut): void
    {
        Db::tx(static function (\PDO $pdo) use ($productId, $soldOut): void {
            $s = $pdo->prepare('SELECT name FROM products WHERE id = ? FOR UPDATE');
            $s->execute([$productId]);
            $name = $s->fetchColumn();
            if ($name === false || self::isSoldOut($productId) === $soldOut) {
                return;
            }
            if ($soldOut) {
                $pdo->prepare('REPLACE INTO product_availability (product_id, branch_id, sold_out_on) VALUES (?, ?, ?)')->execute([$productId, Branch::currentId(), self::today()]);
            } else {
                $pdo->prepare('DELETE FROM product_availability WHERE product_id = ? AND branch_id = ?')->execute([$productId, Branch::currentId()]);
            }
            $pdo->prepare('UPDATE products SET is_sold_out = ? WHERE id = ?')->execute([$soldOut ? 1 : 0, $productId]); // for the earlier code
            Audit::record($soldOut ? 'product.sold_out' : 'product.available', 'product', $productId, ['name' => $name]);
        });
    }

    private static function isSoldOut(int $productId): bool
    {
        $s = Db::pdo()->prepare('SELECT 1 FROM product_availability WHERE product_id = ? AND branch_id = ? AND sold_out_on = ?');
        $s->execute([$productId, Branch::currentId(), self::today()]);
        return $s->fetchColumn() !== false;
    }

    private static function today(): string
    {
        return Clock::now()->setTimezone(new \DateTimeZone('Asia/Manila'))->format('Y-m-d');
    }
}
