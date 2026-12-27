<?php
declare(strict_types=1);

namespace Tto\Auth;

use Tto\Config;

defined('TTO_PUBLIC') || exit;

/**
 * PHP session with the cookie settings from docs/SECURITY.md: Secure (outside local http),
 * HttpOnly, SameSite=Lax, strict mode. On the command line (tests) it's a plain array.
 */
final class Session
{
    private static bool $started = false;

    /** @return array{lifetime:int,path:string,domain:string,secure:bool,httponly:bool,samesite:string} */
    public static function cookieParams(): array
    {
        return [
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => !Config::isLocal(),
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    public static function start(): void
    {
        if (self::$started) {
            return;
        }
        self::$started = true;
        if (PHP_SAPI === 'cli') {
            $_SESSION ??= [];
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.gc_maxlifetime', '43200'); // 12 hours: a long counter shift
        session_name((string) Config::get('SESSION_NAME', 'tto_session'));
        session_set_cookie_params(self::cookieParams());
        session_start();
    }

    /** True when this visitor already has a session (so reading it doesn't create one and set a cookie). */
    public static function exists(): bool
    {
        if (self::$started || PHP_SAPI === 'cli') {
            return true;
        }
        return isset($_COOKIE[(string) Config::get('SESSION_NAME', 'tto_session')]);
    }

    /** New session id after sign-in or sign-out (prevents session fixation). */
    public static function regenerate(): void
    {
        self::start();
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        self::start();
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        self::start();
        unset($_SESSION[$key]);
    }

    /** One-time message shown on the next page. */
    public static function flash(string $message, string $kind = 'ok'): void
    {
        self::put('_flash', ['message' => $message, 'kind' => $kind]);
    }

    /** @return array{message:string,kind:string}|null */
    public static function takeFlash(): ?array
    {
        $f = self::get('_flash');
        self::forget('_flash');
        return is_array($f) ? $f : null;
    }

    /** Saves the session and lets go of it, so this person's other pages don't wait for a long request. The next use opens it again. */
    public static function release(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
            self::$started = false;
        }
    }

    /** Tests only: forget everything. */
    public static function reset(): void
    {
        $_SESSION = [];
        self::$started = PHP_SAPI === 'cli';
    }
}
