<?php
declare(strict_types=1);

namespace Tto\Auth;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Team accounts (table users). Passwords are stored only as password_hash() hashes. */
final class Users
{
    public const MIN_PASSWORD = 12; // docs/SECURITY.md, P6

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        $s = Db::pdo()->prepare('SELECT id, name, email, role, is_active, created_at, last_login_at FROM users WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    /**
     * A fingerprint of the stored password hash, kept in the session at sign-in. When the password
     * changes (the owner sets a new one), older sessions no longer match and are signed out.
     */
    public static function passwordFingerprint(int $id): string
    {
        $s = Db::pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $s->execute([$id]);
        $h = $s->fetchColumn();
        return $h === false ? '' : substr(hash('sha256', 'tto-session|' . $h), 0, 32);
    }

    /** @return array<string,mixed>|null includes password_hash */
    public static function findByEmailWithHash(string $email): ?array
    {
        $s = Db::pdo()->prepare('SELECT * FROM users WHERE email = ?');
        $s->execute([self::normaliseEmail($email)]);
        return $s->fetch() ?: null;
    }

    /** @return list<array<string,mixed>> owner first, then by name */
    public static function all(): array
    {
        return Db::pdo()->query("SELECT u.id, u.name, u.email, u.role, u.is_active, u.created_at, u.last_login_at, r.code AS role_code, r.name AS role_name, r.summary AS role_summary
             FROM users u LEFT JOIN user_roles ur ON ur.user_id = u.id AND ur.branch_id = " . Branch::currentId() . "
             LEFT JOIN roles r ON r.id = ur.role_id
             ORDER BY u.role = 'owner' DESC, u.name")->fetchAll();
    }

    public static function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Checks the fields for a new account. @return array<string,string> field => message (empty when valid)
     */
    public static function validate(string $name, string $email, string $password, string $role): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter a name of up to 100 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
            $errors['email'] = 'Enter an email address, like name@example.com.';
        } elseif (self::findByEmailWithHash($email) !== null) {
            $errors['email'] = 'There is already an account with this email.';
        }
        if ($pe = self::passwordProblem($password)) {
            $errors['password'] = $pe;
        }
        if (!isset(Roles::all()[Roles::code($role)])) {
            $errors['role'] = 'Choose a role.';
        }
        return $errors;
    }

    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_PASSWORD) {
            return 'Use at least ' . self::MIN_PASSWORD . ' characters.';
        }
        if (strlen($password) > 200) {
            return 'Use at most 200 characters.';
        }
        return null;
    }

    public static function create(string $name, string $email, string $password, string $role): int
    {
        $role = Roles::code($role);
        return Db::tx(static function (\PDO $pdo) use ($name, $email, $password, $role): int {
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')
                ->execute([trim($name), self::normaliseEmail($email), password_hash($password, PASSWORD_DEFAULT), Roles::legacy($role)]);
            $id = (int) $pdo->lastInsertId();
            Roles::assign($id, $role);
            Audit::record('account.created', 'user', $id, ['role' => $role]);
            return $id;
        });
    }

    public static function setActive(int $id, bool $active): void
    {
        Db::tx(static function (\PDO $pdo) use ($id, $active): void {
            $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
            Audit::record($active ? 'account.turned_on' : 'account.turned_off', 'user', $id);
        });
    }

    public static function setPassword(int $id, string $password): void
    {
        Db::tx(static function (\PDO $pdo) use ($id, $password): void {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            Audit::record('account.new_password', 'user', $id);
        });
    }

    public static function touchLogin(int $id, string $newHash = ''): void
    {
        if ($newHash !== '') {
            Db::pdo()->prepare('UPDATE users SET last_login_at = NOW(), password_hash = ? WHERE id = ?')->execute([$newHash, $id]);
            return;
        }
        Db::pdo()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$id]);
    }
}
