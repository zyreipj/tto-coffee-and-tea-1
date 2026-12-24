<?php
declare(strict_types=1);

namespace Tto;

defined('TTO_PUBLIC') || exit;

/** The café's branch. One today; everything asks here instead of assuming an id. */
final class Branch
{
    public static function currentId(): int
    {
        $id = Db::pdo()->query('SELECT id FROM branches WHERE is_default = 1 AND is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
        if ($id === false) {
            throw new \RuntimeException('No default branch. Run the migrations.');
        }
        return (int) $id;
    }
}
