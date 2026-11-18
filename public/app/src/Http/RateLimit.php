<?php
declare(strict_types=1);

namespace Tto\Http;

use Tto\Config;

defined('TTO_PUBLIC') || exit;

/**
 * A per-visitor-address limit for public routes that have no other limit
 * (pre-launch security check, 19 Nov 2026: /cart/add, /cart/update and the order status check).
 * It works with or without a session: one small counter file per address and route in the
 * server's temporary folder (or RATE_LIMIT_DIR), so no database writes and no migration.
 */
final class RateLimit
{
    /** Requests a second per visitor address, for each limited route. Generous for people, not for scripts. */
    public const PER_SECOND = 10;

    /** Tests turn it off, except the test of the limit itself (many test requests share one address). */
    public static bool $enabled = true;

    /** True if this request may go ahead; false once the address has used up this second's allowance. */
    public static function allow(string $route, string $ip, int $max = self::PER_SECOND): bool
    {
        if (!self::$enabled) {
            return true;
        }
        $dir = self::dir();
        if ($dir === null) {
            return true; // never break the site because the counter can't be stored
        }
        $file = $dir . '/rl-' . hash('sha256', $route . '|' . $ip);
        $h = @fopen($file, 'c+');
        if ($h === false) {
            return true;
        }
        try {
            flock($h, LOCK_EX);
            [$second, $count] = array_map('intval', explode(' ', (string) stream_get_contents($h)) + [0, 0]);
            $now = time();
            $count = $second === $now ? $count + 1 : 1;
            ftruncate($h, 0);
            rewind($h);
            fwrite($h, $now . ' ' . $count);
            fflush($h);
            flock($h, LOCK_UN);
        } finally {
            fclose($h);
        }
        if (random_int(1, 500) === 1) {
            self::prune($dir);
        }
        return $count <= $max;
    }

    /** The reply when the limit is reached: JSON for scripts on the page, plain text otherwise. */
    public static function tooMany(bool $json): Response
    {
        $msg = 'Too many requests. Wait a second.';
        $res = $json ? Response::json(['ok' => false, 'error' => $msg], 429) : Response::text($msg, 429);
        $res->headers['Retry-After'] = '1';
        return $res;
    }

    private static function dir(): ?string
    {
        $dir = (string) Config::get('RATE_LIMIT_DIR', '');
        if ($dir === '') {
            // On the server: next to config.php, outside public_html (Hostinger doesn't let the site
            // write to the shared temporary folder). Locally: the system's temporary folder.
            $server = Config::defaultServerFile();
            $dir = is_file($server)
                ? dirname($server) . '/rate-limit'
                : rtrim(sys_get_temp_dir(), '/\\') . '/tto-rate-limit';
        }
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            error_log('[tto] rate limit off: cannot create ' . $dir);
            return null;
        }
        if (!is_writable($dir)) {
            error_log('[tto] rate limit off: cannot write to ' . $dir);
            return null;
        }
        return $dir;
    }

    /** Counters older than ten minutes are no longer needed. */
    private static function prune(string $dir): void
    {
        foreach (glob($dir . '/rl-*') ?: [] as $f) {
            if (@filemtime($f) < time() - 600) {
                @unlink($f);
            }
        }
    }
}
