<?php
declare(strict_types=1);

namespace Tto\Mail;

use Tto\Config;

defined('TTO_PUBLIC') || exit;

/**
 * Plain-text email through Hostinger's SMTP server over TLS (port 465), with no library.
 * Used for password reset links, customer account links, account closing notices and the optional emails of Deliveries.
 * Settings by name (config.php on the server): MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS, MAIL_FROM.
 * Nothing is sent and nothing secret is logged when they're missing.
 */
final class Mailer
{
    /** Tests: when an array, messages are collected here instead of sent. */
    public static ?array $outbox = null;

    /** Tests: opens the connection to an imitated mail server. @var ?\Closure(int): (resource|false) */
    public static ?\Closure $connect = null;

    /** The most time one email may take, however slowly the mail server answers. */
    public const SECONDS = 20;

    public static function configured(): bool
    {
        foreach (['MAIL_HOST', 'MAIL_USER', 'MAIL_PASS', 'MAIL_FROM'] as $k) {
            if (!Config::has($k)) {
                return false;
            }
        }
        return true;
    }

    /** Whether an email can go anywhere: to the mail server, or locally to a folder. */
    public static function available(): bool
    {
        return self::$outbox !== null || self::configured() || self::toFolder();
    }

    /** Local development only: emails go to a git-ignored folder instead. */
    private static function toFolder(): bool
    {
        return Config::isLocal() && PHP_SAPI !== 'cli';
    }

    /** True when the server accepted the message. Never throws. */
    public static function send(string $to, string $subject, string $text): bool
    {
        return self::deliver($to, $subject, $text) === 'sent';
    }

    /**
     * Sends one email and says what is known about it. Never throws.
     * @param ?string $stopLink a page to stop this kind of email, for the button that some mail programs show
     * @return 'sent'|'refused'|'later'|'unknown' sent: the server took it, which doesn't mean it arrived. refused: it never will take it.
     *   later: it surely didn't take it, but could another time. unknown: the connection broke when the server may already have had it.
     */
    public static function deliver(string $to, string $subject, string $text, ?string $stopLink = null, int $seconds = self::SECONDS): string
    {
        if (preg_match('/[\r\n]/', $to . $subject . $stopLink)) {
            return 'refused'; // no header injection
        }
        if (self::$outbox !== null) {
            self::$outbox[] = ['to' => $to, 'subject' => $subject, 'text' => $text, 'stop' => $stopLink];
            return 'sent';
        }
        if (!self::configured()) {
            if (self::toFolder()) {
                $dir = dirname(TTO_PUBLIC) . '/.local-mail';
                is_dir($dir) || mkdir($dir, 0700);
                return file_put_contents($dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.txt', "To: $to\nSubject: $subject\n\n$text") !== false ? 'sent' : 'later';
            }
            error_log('[tto] email not sent: MAIL_* settings are missing');
            return 'later';
        }
        $given = false; // whether the server may have the whole email
        try {
            self::smtp($to, $subject, $text, $stopLink, microtime(true) + $seconds, $given);
            return 'sent';
        } catch (\Throwable $e) {
            error_log('[tto] email not sent: ' . $e->getMessage());
            // Only a refusal of this address or this email is about this email. A 4xx reply means "not now".
            return $given ? 'unknown' : ($e->getCode() === self::REFUSED ? 'refused' : 'later');
        }
    }

    private const REFUSED = 5;

    /** Returns when the server took the email. @param bool $given set while the server may have it without having said so */
    private static function smtp(string $to, string $subject, string $text, ?string $stopLink, float $until, bool &$given): void
    {
        $host = (string) Config::get('MAIL_HOST');
        $port = (int) Config::get('MAIL_PORT', '465');
        $from = (string) Config::get('MAIL_FROM');
        $wait = max(1, min(15, (int) ceil($until - microtime(true))));
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $errno = 0;
        $s = self::$connect !== null ? (self::$connect)($wait) : @stream_socket_client("ssl://$host:$port", $errno, $errstr, $wait, STREAM_CLIENT_CONNECT, $ctx);
        if ($s === false) {
            throw new \RuntimeException("can't connect to the mail server ($errno)");
        }
        try {
            self::expect($s, 220, $until);
            self::cmd($s, 'EHLO ' . (parse_url((string) Config::get('APP_URL', ''), PHP_URL_HOST) ?: 'localhost'), 250, $until);
            self::cmd($s, 'AUTH LOGIN', 334, $until);
            self::cmd($s, base64_encode((string) Config::get('MAIL_USER')), 334, $until);
            self::cmd($s, base64_encode((string) Config::get('MAIL_PASS')), 235, $until, 'login refused');
            self::cmd($s, 'MAIL FROM:<' . $from . '>', 250, $until);
            self::cmd($s, 'RCPT TO:<' . $to . '>', 250, $until, 'address refused', true);
            self::cmd($s, 'DATA', 354, $until);
            $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $text));
            $headers = [
                'Date: ' . date(DATE_RFC2822),
                "From: T'TO Coffee and Tea <$from>",
                "To: <$to>",
                'Subject: ' . self::encoded($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (substr(strrchr($from, '@') ?: '@localhost', 1)) . '>',
                ...($stopLink === null ? [] : ["List-Unsubscribe: <$stopLink>"]),
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            $given = true;
            self::write($s, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", (string) $body) . "\r\n.\r\n", $until);
            $code = self::reply($s, $until);
            if ($code >= 400 && $code < 600) {
                $given = false; // the server said it didn't take it
                throw new \RuntimeException("email refused ($code)", $code >= 500 ? self::REFUSED : 0);
            }
            if ($code !== 250) {
                throw new \RuntimeException("the connection broke before the server answered ($code)");
            }
            $given = false;
            @fwrite($s, "QUIT\r\n");
        } finally {
            fclose($s);
        }
    }

    /** A header with any letters, in pieces of at most 75 characters. */
    private static function encoded(string $text): string
    {
        $pieces = [''];
        foreach (mb_str_split($text) as $letter) {
            if (strlen(end($pieces) . $letter) > 45) {
                $pieces[] = '';
            }
            $pieces[count($pieces) - 1] .= $letter;
        }
        return implode("\r\n ", array_map(static fn (string $p): string => '=?UTF-8?B?' . base64_encode($p) . '?=', $pieces));
    }

    /** @param resource $s @param bool $own whether a refusal is about this email's address */
    private static function cmd($s, string $line, int $code, float $until, string $what = '', bool $own = false): void
    {
        self::write($s, $line . "\r\n", $until);
        self::expect($s, $code, $until, $what, $own);
    }

    /** @param resource $s */
    private static function write($s, string $text, float $until): void
    {
        self::wait($s, $until);
        for ($at = 0; $at < strlen($text); $at += $n) {
            $n = @fwrite($s, substr($text, $at));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('the connection broke');
            }
        }
    }

    /** @param resource $s */
    private static function expect($s, int $code, float $until, string $what = '', bool $own = false): void
    {
        $got = self::reply($s, $until);
        if ($got !== $code) {
            // The server's reply code only, never what was sent (it may hold credentials).
            throw new \RuntimeException(($what ?: 'unexpected reply') . " ($got)", $own && $got >= 500 && $got < 600 ? self::REFUSED : 0);
        }
    }

    /** The code of the server's next answer; 0 when there is none in time. @param resource $s */
    private static function reply($s, float $until): int
    {
        do {
            self::wait($s, $until);
            $line = @fgets($s, 1024);
        } while ($line !== false && strlen($line) >= 4 && $line[3] === '-');
        return $line !== false && preg_match('/^\d{3}(?=[ \r\n])/', $line) ? (int) $line : 0;
    }

    /** Gives the next step only the time that is left. @param resource $s */
    private static function wait($s, float $until): void
    {
        $left = $until - microtime(true);
        if ($left <= 0) {
            throw new \RuntimeException('the mail server is too slow');
        }
        stream_set_timeout($s, (int) $left, (int) (fmod($left, 1) * 1000000));
    }
}
