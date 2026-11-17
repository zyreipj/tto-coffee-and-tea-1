<?php
declare(strict_types=1);

namespace Tto\Auth;

use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * Team sign-in. Customers never sign in.
 * Rate limit: after 5 failed attempts for the same email (or 20 from the same address) within
 * 15 minutes, sign-in is refused until the window passes, even with the right password.
 */
final class Auth
{
    public const MAX_FAILS_PER_EMAIL = 5;
    public const MAX_FAILS_PER_IP = 20;
    public const WINDOW_MINUTES = 15;

    /** @var array<string,mixed>|null|false false = not loaded yet */
    private static array|null|false $user = false;

    /**
     * @return array{ok:bool, error?:string, locked_minutes?:int}
     */
    public static function attempt(string $email, string $password, string $ip): array
    {
        $email = Users::normaliseEmail($email);
        $pdo = Db::pdo();
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');

        if ($mins = self::lockedMinutes($email, $ip)) {
            return ['ok' => false, 'error' => 'locked', 'locked_minutes' => $mins];
        }

        $row = Users::findByEmailWithHash($email);
        // Verify against a dummy hash when there's no such user, so timing doesn't reveal accounts.
        $hash = $row['password_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $okPassword = password_verify($password, (string) $hash);
        $ok = $row !== null && $okPassword && (int) $row['is_active'] === 1;

        $pdo->prepare('INSERT INTO login_attempts (email, ip, succeeded) VALUES (?, ?, ?)')->execute([$email, $ip, $ok ? 1 : 0]);

        if (!$ok) {
            return ['ok' => false, 'error' => 'invalid'];
        }

        $newHash = password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT) ? password_hash($password, PASSWORD_DEFAULT) : '';
        Users::touchLogin((int) $row['id'], $newHash);
        Session::regenerate();
        Session::put('user_id', (int) $row['id']);
        Session::put('_pw', Users::passwordFingerprint((int) $row['id']));
        try {
            \Tto\Order\Orders::removeOldCustomerDetails(); // P4: runs when a team member signs in
        } catch (\Throwable $e) {
            error_log('[tto] customer details cleanup failed: ' . $e->getMessage()); // never blocks signing in
        }
        Session::forget('_csrf_token'); // fresh token for the signed-in session
        self::$user = false;
        return ['ok' => true];
    }

    public static function lockedMinutes(string $email, string $ip): int
    {
        $s = Db::pdo()->prepare(
            'SELECT
                SUM(email = ? AND succeeded = 0) AS email_fails,
                SUM(ip = ? AND succeeded = 0) AS ip_fails,
                MIN(CASE WHEN email = ? AND succeeded = 0 THEN attempted_at END) AS first_email_fail,
                MIN(CASE WHEN ip = ? AND succeeded = 0 THEN attempted_at END) AS first_ip_fail
             FROM login_attempts WHERE attempted_at >= NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE'
        );
        $s->execute([$email, $ip, $email, $ip]);
        $r = $s->fetch() ?: [];
        $first = null;
        if ((int) ($r['email_fails'] ?? 0) >= self::MAX_FAILS_PER_EMAIL) {
            $first = $r['first_email_fail'];
        } elseif ((int) ($r['ip_fails'] ?? 0) >= self::MAX_FAILS_PER_IP) {
            $first = $r['first_ip_fail'];
        }
        if ($first === null) {
            return 0;
        }
        $until = strtotime((string) $first) + self::WINDOW_MINUTES * 60;
        return max(1, (int) ceil(($until - time()) / 60));
    }

    /** The signed-in, still-active team member, or null. Re-read every request so disabling takes effect at once. */
    public static function user(): ?array
    {
        if (self::$user !== false) {
            return self::$user;
        }
        $id = Session::get('user_id');
        $u = is_int($id) ? Users::find($id) : null;
        // Signed out if the account was turned off or its password changed since signing in.
        if ($u !== null && ((int) $u['is_active'] !== 1 || !hash_equals(Users::passwordFingerprint((int) $u['id']), (string) Session::get('_pw', '')))) {
            Session::forget('user_id');
            Session::forget('_pw');
            $u = null;
        }
        return self::$user = $u;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** @param list<string> $roles */
    public static function hasRole(array $roles): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'], $roles, true);
    }

    public static function isOwner(): bool
    {
        return self::hasRole(['owner']);
    }

    public static function logout(): void
    {
        Session::forget('user_id');
        Session::forget('_pw');
        Session::forget('_csrf_token');
        Session::regenerate();
        self::$user = false;
    }

    /** Tests only. */
    public static function reset(): void
    {
        self::$user = false;
    }
}
