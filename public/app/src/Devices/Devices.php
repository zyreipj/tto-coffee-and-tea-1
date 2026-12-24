<?php
declare(strict_types=1);

namespace Tto\Devices;

use Tto\Audit\Audit;
use Tto\Branch;
use Tto\Config;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * Registered POS and kitchen devices. The browser holds a random 256-bit token in an HttpOnly
 * cookie (one per screen type); the database holds only its SHA-256 hash. The device is checked on
 * every request, so revoking takes effect on the next one. It never replaces signing in.
 */
final class Devices
{
    public const TYPES = ['pos' => 'POS', 'kds' => 'Kitchen'];
    private const COOKIE_DAYS = 400; // the longest browsers allow; renewed while the device is in use
    private const SEEN_EVERY_MINUTES = 5;

    /** @var array<string,string> tests: the browser's cookies */
    public static array $testCookies = [];

    /** The active device of this type on this browser, or null. @return array<string,mixed>|null */
    public static function current(string $type): ?array
    {
        $token = self::cookie($type);
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $s = Db::pdo()->prepare(
            'SELECT id, branch_id, type, name, (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL ' . self::SEEN_EVERY_MINUTES . ' MINUTE) AS stale
             FROM devices WHERE token_hash = ? AND type = ? AND branch_id = ? AND revoked_at IS NULL'
        );
        $s->execute([hash('sha256', $token), $type, Branch::currentId()]);
        $d = $s->fetch() ?: null;
        if ($d !== null && (int) $d['stale'] === 1) {
            Db::pdo()->prepare('UPDATE devices SET last_seen_at = NOW() WHERE id = ?')->execute([(int) $d['id']]);
            self::setCookie($type, $token);
        }
        return $d;
    }

    /** @return array<string,string> field => message */
    public static function validate(string $name, string $type): array
    {
        $errors = [];
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = 'Enter a name of up to 60 characters, like Counter tablet.';
        }
        if (!isset(self::TYPES[$type])) {
            $errors['type'] = 'Choose POS or Kitchen.';
        }
        return $errors;
    }

    /** Registers this browser. If it already was that type of device, the earlier registration ends. */
    public static function register(string $name, string $type, int $userId): int
    {
        $token = bin2hex(random_bytes(32));
        $id = Db::tx(static function (\PDO $pdo) use ($name, $type, $userId, $token): int {
            if ($old = self::current($type)) {
                self::revoke((int) $old['id'], $userId);
            }
            $pdo->prepare('INSERT INTO devices (branch_id, type, name, token_hash, registered_by) VALUES (?, ?, ?, ?, ?)')
                ->execute([Branch::currentId(), $type, $name, hash('sha256', $token), $userId]);
            $id = (int) $pdo->lastInsertId();
            Audit::record('device.registered', 'device', $id, ['name' => $name, 'type' => $type]);
            return $id;
        });
        self::setCookie($type, $token);
        return $id;
    }

    /** False when there's no such active device. */
    public static function revoke(int $id, int $userId): bool
    {
        return Db::tx(static function (\PDO $pdo) use ($id, $userId): bool {
            $s = $pdo->prepare('UPDATE devices SET revoked_at = NOW(), revoked_by = ? WHERE id = ? AND branch_id = ? AND revoked_at IS NULL');
            $s->execute([$userId, $id, Branch::currentId()]);
            if ($s->rowCount() !== 1) {
                return false;
            }
            Audit::record('device.revoked', 'device', $id);
            return true;
        });
    }

    /** @return list<array<string,mixed>> active first, newest first */
    public static function all(): array
    {
        $s = Db::pdo()->prepare(
            'SELECT d.id, d.type, d.name, d.registered_at, d.last_seen_at, d.revoked_at, u.name AS registered_by_name
             FROM devices d LEFT JOIN users u ON u.id = d.registered_by WHERE d.branch_id = ?
             ORDER BY d.revoked_at IS NOT NULL, d.id DESC LIMIT 100'
        );
        $s->execute([Branch::currentId()]);
        return $s->fetchAll();
    }

    private static function cookieName(string $type): string
    {
        // __Host- cookies must be Secure, which local http can't be.
        return (Config::isLocal() ? '' : '__Host-') . 'tto_device_' . $type;
    }

    private static function cookie(string $type): string
    {
        $jar = PHP_SAPI === 'cli' ? self::$testCookies : $_COOKIE;
        $v = $jar[self::cookieName($type)] ?? '';
        return is_string($v) ? $v : '';
    }

    private static function setCookie(string $type, string $token): void
    {
        if (PHP_SAPI === 'cli') {
            self::$testCookies[self::cookieName($type)] = $token;
            return;
        }
        setcookie(self::cookieName($type), $token, [
            'expires' => time() + self::COOKIE_DAYS * 86400,
            'path' => '/',
            'secure' => !Config::isLocal(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
