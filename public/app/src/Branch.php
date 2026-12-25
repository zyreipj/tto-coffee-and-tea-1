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

    /** The active branches where this person has a permission, the default one first. @return array<int,string> names by id */
    public static function allowing(int $userId, string $permission): array
    {
        $s = Db::pdo()->prepare('SELECT b.id, b.name FROM branches b JOIN user_roles ur ON ur.branch_id = b.id JOIN role_permissions rp ON rp.role_id = ur.role_id
            WHERE b.is_active = 1 AND ur.user_id = ? AND rp.permission_code = ? ORDER BY b.is_default DESC, b.name, b.id');
        $s->execute([$userId, $permission]);
        return $s->fetchAll(\PDO::FETCH_KEY_PAIR);
    }
}
