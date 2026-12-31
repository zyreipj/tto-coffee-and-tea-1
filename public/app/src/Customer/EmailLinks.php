<?php
declare(strict_types=1);

namespace Tto\Customer;

use Tto\Auth\Users;
use Tto\Db;
use Tto\Mail\Mailer;

defined('TTO_PUBLIC') || exit;

/**
 * The emailed links to finish registering and to choose a new password.
 * - Asking only takes an email address. One email always goes out, whether or not there's an account,
 *   so neither the reply nor its timing reveals who has one.
 * - Nothing about the person is stored, and no password is set, until they open the link. So nobody
 *   can prepare an account on someone else's address.
 * - The token is 256 random bits, only its hash is stored, it works once, and a newer link replaces it.
 */
final class EmailLinks
{
    public const VALID_MINUTES = 60;
    public const MAX_PER_EMAIL_HOUR = 3;
    public const MAX_PER_IP_HOUR = 20;

    /** Email addresses that were typed to sign in or to ask for a link are kept for a day. Also runs when a team member signs in, because the next customer may come much later. */
    public static function removeOld(): void
    {
        Db::pdo()->exec('DELETE FROM customer_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        Db::pdo()->exec('DELETE FROM customer_links WHERE created_at < NOW() - INTERVAL 1 DAY');
    }

    /** @param 'register'|'reset' $purpose @param ?string $code an invitation code, kept with the link because that often opens in another browser */
    public static function request(string $purpose, string $email, string $ip, ?string $code = null): void
    {
        $email = Users::normaliseEmail($email);
        $pdo = Db::pdo();
        self::removeOld();
        $s = $pdo->prepare("SELECT COALESCE(SUM(email = ?), 0) AS by_email, COALESCE(SUM(ip = ?), 0) AS by_ip FROM customer_attempts WHERE kind = 'link' AND attempted_at >= NOW() - INTERVAL 1 HOUR");
        $s->execute([$email, $ip]);
        $n = $s->fetch();
        if ((int) $n['by_email'] >= self::MAX_PER_EMAIL_HOUR || (int) $n['by_ip'] >= self::MAX_PER_IP_HOUR) {
            return;
        }
        $pdo->prepare("INSERT INTO customer_attempts (kind, email, ip) VALUES ('link', ?, ?)")->execute([$email, $ip]);

        $exists = Customers::findByEmail($email) !== null;
        $end = "\n\nIf you didn't ask for this, you can ignore this email.\n\nT'TO Coffee and Tea\n";
        $once = "\n\nThe link works once, for " . self::VALID_MINUTES . ' minutes.' . $end;
        if ($purpose === 'register' && $exists) {
            Mailer::send($email, "You already have a T'TO account", "Hi,\n\nThis email address already has a T'TO account. Sign in here:\n\n" . absolute_url('/account/login') . "\n\nForgot your password? Choose a new one here:\n\n" . absolute_url('/account/forgot') . $end);
        } elseif ($purpose === 'register') {
            Mailer::send($email, "Finish your T'TO account", "Hi,\n\nTo finish creating your T'TO account, open this link:\n\n" . absolute_url('/account/finish/' . self::issue($email, 'register', $code)) . $once);
        } elseif ($exists) {
            Mailer::send($email, "Choose a new T'TO password", "Hi,\n\nTo choose a new password for your T'TO account, open this link:\n\n" . absolute_url('/account/reset/' . self::issue($email, 'reset')) . $once);
        } else {
            Mailer::send($email, "No T'TO account for this email", "Hi,\n\nSomeone asked for a new password, but this email address doesn't have a T'TO account. You can create one here:\n\n" . absolute_url('/account/register') . $end);
        }
    }

    /** The email address a valid, unused link belongs to, or null. Opening the link doesn't use it up. */
    public static function emailFor(string $purpose, string $token): ?string
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $s = Db::pdo()->prepare('SELECT email FROM customer_links WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()');
        $s->execute([hash('sha256', $token), $purpose]);
        $email = $s->fetchColumn();
        return $email === false ? null : (string) $email;
    }

    /** The invitation code that came with a link to register, or null. */
    public static function codeFor(string $token): ?string
    {
        $s = Db::pdo()->prepare("SELECT referral_code FROM customer_links WHERE token_hash = ? AND purpose = 'register'");
        $s->execute([hash('sha256', $token)]);
        return $s->fetchColumn() ?: null;
    }

    /** Uses up the link; false if something else already did. Call it in the transaction that acts on it. */
    public static function claim(string $purpose, string $token): bool
    {
        $s = Db::pdo()->prepare('UPDATE customer_links SET used_at = NOW() WHERE token_hash = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()');
        $s->execute([hash('sha256', $token), $purpose]);
        return $s->rowCount() === 1;
    }

    private static function issue(string $email, string $purpose, ?string $code = null): string
    {
        $token = bin2hex(random_bytes(32));
        Db::tx(static function (\PDO $pdo) use ($email, $purpose, $token, $code): void {
            $pdo->prepare('UPDATE customer_links SET used_at = NOW() WHERE email = ? AND purpose = ? AND used_at IS NULL')->execute([$email, $purpose]);
            $pdo->prepare('INSERT INTO customer_links (email, purpose, referral_code, token_hash, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . self::VALID_MINUTES . ' MINUTE)')
                ->execute([$email, $purpose, $code, hash('sha256', $token)]);
        });
        return $token;
    }
}
