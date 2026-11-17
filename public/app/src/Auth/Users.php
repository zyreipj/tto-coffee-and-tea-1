<?php
declare(strict_types=1);

namespace Tto\Auth;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/** Team accounts (table users). Passwords are stored only as password_hash() hashes. */
final class Users
{
    public const MIN_PASSWORD = 12; // docs/SECURITY.md, P6
    public const ROLES = ['owner', 'staff'];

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
        return Db::pdo()->query("SELECT id, name, email, role, is_active, created_at, last_login_at FROM users ORDER BY role = 'owner' DESC, name")->fetchAll();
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
        if (!in_array($role, self::ROLES, true)) {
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
        $s = Db::pdo()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $s->execute([trim($name), self::normaliseEmail($email), password_hash($password, PASSWORD_DEFAULT), $role]);
        return (int) Db::pdo()->lastInsertId();
    }

    public static function setActive(int $id, bool $active): void
    {
        Db::pdo()->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active ? 1 : 0, $id]);
    }

    public static function setPassword(int $id, string $password): void
    {
        Db::pdo()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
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
