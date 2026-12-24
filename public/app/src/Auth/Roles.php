<?php
declare(strict_types=1);

namespace Tto\Auth;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Team roles and what each may do (tables roles, permissions, role_permissions, user_roles). */
final class Roles
{
    /** @return array<string, array<string,mixed>> by code */
    public static function all(): array
    {
        $out = [];
        foreach (Db::pdo()->query('SELECT id, code, name, summary FROM roles ORDER BY sort_order')->fetchAll() as $r) {
            $out[(string) $r['code']] = $r;
        }
        return $out;
    }

    /** Roles the owner can give. The owner account itself is created at setup and can't be handed out. */
    public static function assignable(): array
    {
        return array_diff_key(self::all(), ['owner' => 1]);
    }

    /** "staff" is the name used before DineFlow; it means Cashier (decision D8). */
    public static function code(string $role): string
    {
        return $role === 'staff' ? 'cashier' : $role;
    }

    /** The value kept in users.role, so the earlier code still works on this database. */
    public static function legacy(string $code): string
    {
        return $code === 'owner' ? 'owner' : 'staff';
    }

    /** @return list<string> Empty when the person has no role or the tables aren't there yet: nothing is allowed. */
    public static function permissionsOf(int $userId): array
    {
        try {
            $s = Db::pdo()->prepare('SELECT rp.permission_code FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id WHERE ur.user_id = ? AND ur.branch_id = ?');
            $s->execute([$userId, Branch::currentId()]);
            return array_map('strval', $s->fetchAll(\PDO::FETCH_COLUMN));
        } catch (\Throwable $e) {
            error_log('[tto] permissions not read: ' . $e->getMessage());
            return [];
        }
    }

    /** @return array<string,mixed>|null the person's role */
    public static function of(int $userId): ?array
    {
        $s = Db::pdo()->prepare('SELECT r.id, r.code, r.name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND ur.branch_id = ?');
        $s->execute([$userId, Branch::currentId()]);
        return $s->fetch() ?: null;
    }

    public static function assign(int $userId, string $code): void
    {
        $role = self::all()[$code] ?? throw new \InvalidArgumentException('Unknown role.');
        Db::pdo()->prepare('INSERT INTO user_roles (user_id, branch_id, role_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE role_id = VALUES(role_id)')
            ->execute([$userId, Branch::currentId(), (int) $role['id']]);
    }

    /** Changes a team member's role and records it. */
    public static function change(int $userId, string $code): void
    {
        Db::tx(static function (\PDO $pdo) use ($userId, $code): void {
            $from = self::of($userId)['code'] ?? null;
            if ($from === $code) {
                return;
            }
            self::assign($userId, $code);
            $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([self::legacy($code), $userId]);
            Audit::record('account.role_changed', 'user', $userId, ['from' => $from, 'to' => $code]);
        });
    }
}
