<?php
declare(strict_types=1);

namespace Tto\Customer;

use Tto\Auth\Session;
use Tto\Auth\Users;
use Tto\Db;

defined('TTO_PUBLIC') || exit;

/**
 * Customer sign-in. It shares nothing with team sign-in except the browser session: its own table,
 * its own session keys, its own limits. A customer can never pass a team check, or the reverse.
 */
final class CustomerAuth
{
    public const MAX_FAILS_PER_EMAIL = 5;
    public const MAX_FAILS_PER_IP = 50; // guests on the café's Wi-Fi share one address
    public const WINDOW_MINUTES = 15;

    /** @return array{ok:bool, locked?:bool} */
    public static function attempt(string $email, string $password, string $ip): array
    {
        $email = mb_substr(Users::normaliseEmail($email), 0, 190);
        $c = Customers::findByEmail($email);
        $r = self::verify($email, $c['password_hash'] ?? null, $password, $ip);
        if ($r['ok']) {
            self::signIn((int) $c['id']);
        }
        return $r;
    }

    /** Asks the signed-in customer for their password again, under the same limit as signing in. */
    public static function confirmPassword(string $password, string $ip): bool
    {
        $c = self::user();
        return $c !== null && self::verify((string) $c['email'], Customers::findByEmail((string) $c['email'])['password_hash'] ?? null, $password, $ip)['ok'];
    }

    /** @return array{ok:bool, locked?:bool} */
    private static function verify(string $email, ?string $hash, string $password, string $ip): array
    {
        $pdo = Db::pdo();
        $pdo->exec('DELETE FROM customer_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $s = $pdo->prepare("SELECT COALESCE(SUM(email = ?), 0) AS by_email, COALESCE(SUM(ip = ?), 0) AS by_ip FROM customer_attempts WHERE kind = 'sign_in' AND attempted_at >= NOW() - INTERVAL " . self::WINDOW_MINUTES . ' MINUTE');
        $s->execute([$email, $ip]);
        $n = $s->fetch();
        if ((int) $n['by_email'] >= self::MAX_FAILS_PER_EMAIL || (int) $n['by_ip'] >= self::MAX_FAILS_PER_IP) {
            return ['ok' => false, 'locked' => true];
        }
        // The same work when there's no such account, so timing doesn't reveal it.
        if (password_verify($password, $hash ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)) && $hash !== null) {
            $pdo->prepare("DELETE FROM customer_attempts WHERE kind = 'sign_in' AND email = ?")->execute([$email]);
            return ['ok' => true];
        }
        $pdo->prepare("INSERT INTO customer_attempts (kind, email, ip) VALUES ('sign_in', ?, ?)")->execute([$email, $ip]);
        return ['ok' => false];
    }

    public static function signIn(int $id): void
    {
        Db::pdo()->prepare('UPDATE customers SET last_login_at = NOW(), closing_notice_at = NULL WHERE id = ?')->execute([$id]);
        Session::regenerate();
        Session::put('customer_id', $id);
        Session::put('_cpw', self::fingerprint($id));
        Session::forget('_csrf_token');
    }

    public static function signOut(): void
    {
        Session::forget('customer_id');
        Session::forget('_cpw');
        Session::forget('_csrf_token');
        Session::regenerate();
    }

    /** The signed-in customer, or null: also after the account is deleted or its password changes. */
    public static function user(): ?array
    {
        if (!Session::exists()) {
            return null;
        }
        $id = Session::get('customer_id');
        if (!is_int($id)) {
            return null;
        }
        $f = self::fingerprint($id);
        if ($f === '' || !hash_equals($f, (string) Session::get('_cpw', ''))) {
            Session::forget('customer_id');
            Session::forget('_cpw');
            return null;
        }
        return Customers::find($id);
    }

    private static function fingerprint(int $id): string
    {
        $s = Db::pdo()->prepare('SELECT password_hash FROM customers WHERE id = ?');
        $s->execute([$id]);
        $h = $s->fetchColumn();
        return $h === false ? '' : substr(hash('sha256', 'tto-customer|' . $h), 0, 32);
    }
}
