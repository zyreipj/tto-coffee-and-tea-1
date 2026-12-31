<?php
declare(strict_types=1);

namespace Tto\Auth;

use Tto\Db;
use Tto\Mail\Mailer;

defined('TTO_PUBLIC') || exit;

/**
 * The owner resets a forgotten password by email (change request, 19 Nov 2026; docs/SECURITY.md, P6).
 * - Only an active owner account gets an email. Staff still get a new password from the owner.
 * - The reply is the same whatever email is entered, so the form doesn't reveal accounts.
 * - The link holds a random 256-bit token; only its SHA-256 hash is stored. It works once, for
 *   30 minutes, and a newer link replaces older ones.
 * - Limits: 3 requests an hour per email and 10 an hour per visitor address; over them, nothing is sent.
 * - Setting the new password signs out every session of that account (the password fingerprint)
 *   and clears its failed sign-in attempts.
 */
final class PasswordReset
{
    public const VALID_MINUTES = 30;
    public const MAX_PER_EMAIL_HOUR = 3;
    public const MAX_PER_IP_HOUR = 10;

    /** Requests are kept for a day. Also runs when a team member signs in. */
    public static function removeOld(): void
    {
        Db::pdo()->exec('DELETE FROM password_resets WHERE created_at < NOW() - INTERVAL 1 DAY');
    }

    /** Records the request and emails a link when the email is an active owner's and the limits allow. */
    public static function request(string $email, string $ip): void
    {
        $email = Users::normaliseEmail($email);
        $pdo = Db::pdo();
        self::removeOld();

        $s = $pdo->prepare(
            'SELECT SUM(email = ?) AS by_email, SUM(ip = ?) AS by_ip
             FROM password_resets WHERE created_at >= NOW() - INTERVAL 1 HOUR'
        );
        $s->execute([$email, $ip]);
        $r = $s->fetch() ?: [];
        $limited = (int) ($r['by_email'] ?? 0) >= self::MAX_PER_EMAIL_HOUR || (int) ($r['by_ip'] ?? 0) >= self::MAX_PER_IP_HOUR;

        $user = $email !== '' && mb_strlen($email) <= 190 ? Users::findByEmailWithHash($email) : null;
        $eligible = !$limited && $user !== null && $user['role'] === 'owner' && (int) $user['is_active'] === 1;

        $token = null;
        if ($eligible) {
            // A new link replaces any earlier unused one.
            $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([(int) $user['id']]);
            $token = bin2hex(random_bytes(32));
        }
        $pdo->prepare(
            'INSERT INTO password_resets (email, ip, user_id, token_hash, expires_at)
             VALUES (?, ?, ?, ?, ' . ($token ? 'NOW() + INTERVAL ' . self::VALID_MINUTES . ' MINUTE' : 'NULL') . ')'
        )->execute([mb_substr($email, 0, 190), $ip, $eligible ? (int) $user['id'] : null, $token ? hash('sha256', $token) : null]);

        if ($token !== null) {
            Mailer::send($email, "Reset your T'TO team password", self::emailText((string) $user['name'], $token));
        }
    }

    /** The owner account a valid, unused, unexpired token belongs to, or null. */
    public static function userFor(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $s = Db::pdo()->prepare(
            "SELECT u.id, u.name, u.email FROM password_resets r JOIN users u ON u.id = r.user_id
             WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW()
               AND u.role = 'owner' AND u.is_active = 1"
        );
        $s->execute([hash('sha256', $token)]);
        return $s->fetch() ?: null;
    }

    /** Sets the new password and uses up the link. False when the link is no longer valid. */
    public static function complete(string $token, string $password): bool
    {
        $user = self::userFor($token);
        if ($user === null) {
            return false;
        }
        $pdo = Db::pdo();
        // Mark it used first, and only if nothing else did: the same link can't be used twice at once.
        $s = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL');
        $s->execute([hash('sha256', $token)]);
        if ($s->rowCount() !== 1) {
            return false;
        }
        Users::setPassword((int) $user['id'], $password);
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([(int) $user['id']]);
        $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND succeeded = 0')->execute([Users::normaliseEmail((string) $user['email'])]);
        return true;
    }

    private static function emailText(string $name, string $token): string
    {
        $first = trim(explode(' ', trim($name))[0] ?? '');
        return ($first !== '' ? "Hi $first,\n\n" : "Hi,\n\n")
            . "Someone asked to reset the password for your T'TO team account. To choose a new password, open this link:\n\n"
            . absolute_url('/team/reset/' . $token) . "\n\n"
            . 'The link works once, for ' . self::VALID_MINUTES . " minutes.\n\n"
            . "If you didn't ask for this, you can ignore this email. Your password stays the same.\n\n"
            . "T'TO Coffee and Tea\n";
    }
}
