<?php
declare(strict_types=1);

namespace Tto\Mail;

use Tto\Config;

defined('TTO_PUBLIC') || exit;

/**
 * Plain-text email through Hostinger's SMTP server over TLS (port 465), with no library.
 * Used for password reset links, customer account links and account closing notices.
 * Settings by name (config.php on the server): MAIL_HOST, MAIL_PORT, MAIL_USER, MAIL_PASS, MAIL_FROM.
 * Nothing is sent and nothing secret is logged when they're missing.
 */
final class Mailer
{
    /** Tests: when an array, messages are collected here instead of sent. */
    public static ?array $outbox = null;

    public static function configured(): bool
    {
        foreach (['MAIL_HOST', 'MAIL_USER', 'MAIL_PASS', 'MAIL_FROM'] as $k) {
            if (!Config::has($k)) {
                return false;
            }
        }
        return true;
    }

    /** True when the server accepted the message. Never throws. */
    public static function send(string $to, string $subject, string $text): bool
    {
        if (preg_match('/[\r\n]/', $to . $subject)) {
            return false; // no header injection
        }
        if (self::$outbox !== null) {
            self::$outbox[] = ['to' => $to, 'subject' => $subject, 'text' => $text];
            return true;
        }
        if (!self::configured()) {
            if (Config::isLocal() && PHP_SAPI !== 'cli') {
                // Local development only: read the email in this git-ignored folder instead.
                $dir = dirname(TTO_PUBLIC) . '/.local-mail';
                is_dir($dir) || mkdir($dir, 0700);
                return file_put_contents($dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.txt', "To: $to\nSubject: $subject\n\n$text") !== false;
            }
            error_log('[tto] email not sent: MAIL_* settings are missing');
            return false;
        }
        try {
            return self::smtp($to, $subject, $text);
        } catch (\Throwable $e) {
            error_log('[tto] email not sent: ' . $e->getMessage());
            return false;
        }
    }

    private static function smtp(string $to, string $subject, string $text): bool
    {
        $host = (string) Config::get('MAIL_HOST');
        $port = (int) Config::get('MAIL_PORT', '465');
        $from = (string) Config::get('MAIL_FROM');
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $s = @stream_socket_client("ssl://$host:$port", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if ($s === false) {
            throw new \RuntimeException("can't connect to the mail server ($errno)");
        }
        stream_set_timeout($s, 15);
        try {
            self::expect($s, 220);
            self::cmd($s, 'EHLO ' . (parse_url((string) Config::get('APP_URL', ''), PHP_URL_HOST) ?: 'localhost'), 250);
            self::cmd($s, 'AUTH LOGIN', 334);
            self::cmd($s, base64_encode((string) Config::get('MAIL_USER')), 334);
            self::cmd($s, base64_encode((string) Config::get('MAIL_PASS')), 235, 'login refused');
            self::cmd($s, 'MAIL FROM:<' . $from . '>', 250);
            self::cmd($s, 'RCPT TO:<' . $to . '>', 250);
            self::cmd($s, 'DATA', 354);
            $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $text));
            $headers = [
                'Date: ' . date(DATE_RFC2822),
                "From: T'TO Coffee and Tea <$from>",
                "To: <$to>",
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (substr(strrchr($from, '@') ?: '@localhost', 1)) . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];
            self::cmd($s, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", (string) $body) . "\r\n.", 250);
            fwrite($s, "QUIT\r\n");
            return true;
        } finally {
            fclose($s);
        }
    }

    /** @param resource $s */
    private static function cmd($s, string $line, int $code, string $what = ''): void
    {
        fwrite($s, $line . "\r\n");
        self::expect($s, $code, $what);
    }

    /** @param resource $s */
    private static function expect($s, int $code, string $what = ''): void
    {
        $reply = '';
        while (($line = fgets($s, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ((int) substr($reply, 0, 3) !== $code) {
            // The server's reply code only, never what was sent (it may hold credentials).
            throw new \RuntimeException(($what ?: 'unexpected reply') . ' (' . substr($reply, 0, 3) . ')');
        }
    }
}
