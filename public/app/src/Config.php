<?php
declare(strict_types=1);

namespace Tto;

defined('TTO_PUBLIC') || exit;

/**
 * Settings come from one place, never from the repository:
 *  - on the server: a PHP file outside public_html that returns an array
 *    (default: <domain folder>/private/tto-coffee-and-tea-1/config.php, see docs/DEPLOYMENT.md);
 *  - locally: the git-ignored .env file in the repository root (see .env.example).
 * Setting names: DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, APP_ENV, APP_URL, APP_TIMEZONE, SESSION_NAME, REFERRAL_KEY.
 */
final class Config
{
    /** @var array<string, string> */
    private static array $values = [];
    private static string $source = 'defaults';

    public static function load(?string $serverFile = null, ?string $envFile = null): void
    {
        self::$values = [];
        self::$source = 'defaults';

        $serverFile ??= self::defaultServerFile();
        $envFile ??= dirname(TTO_PUBLIC) . '/.env';

        if ($serverFile !== '' && is_file($serverFile)) {
            $data = require $serverFile;
            if (is_array($data)) {
                foreach ($data as $k => $v) {
                    self::$values[(string) $k] = (string) $v;
                }
                self::$source = 'server';
            }
        } elseif (is_file($envFile)) {
            self::$values = self::parseEnv((string) file_get_contents($envFile));
            self::$source = 'env';
        }
    }

    public static function defaultServerFile(): string
    {
        return self::domainDir(TTO_PUBLIC) . '/private/tto-coffee-and-tea-1/config.php';
    }

    /**
     * The domain folder above public_html, whether the site is public_html itself (production:
     * domains/ttocoffeeandtea.constntdev.com/public_html) or a folder inside it (staging:
     * domains/dev.constntdev.com/public_html/tto-coffee-and-tea-1). Locally there's no public_html:
     * two levels up, as before.
     */
    public static function domainDir(string $publicDir): string
    {
        $p = rtrim(str_replace('\\', '/', $publicDir), '/');
        for ($i = 0; $i < 3 && $p !== '' && $p !== dirname($p); $i++) {
            if (basename($p) === 'public_html') {
                return dirname($p);
            }
            $p = dirname($p);
        }
        return dirname($publicDir, 2);
    }

    /** @return array<string, string> */
    public static function parseEnv(string $text): array
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode('=', $line, 2));
            if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '') {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::$values[$key] ?? $default;
    }

    /** Tests only: override one setting for this process. */
    public static function set(string $key, string $value): void
    {
        self::$values[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return isset(self::$values[$key]) && self::$values[$key] !== '';
    }

    /** Where the settings came from: server, env or defaults (never the values). */
    public static function source(): string
    {
        return self::$source;
    }

    public static function env(): string
    {
        return strtolower((string) self::get('APP_ENV', 'staging'));
    }

    public static function isProduction(): bool
    {
        return self::env() === 'production';
    }

    /**
     * Search engines may index the site only in production with SEARCH_INDEXING=on. Off by default:
     * T'TO is a fictional café, so the live site stays out of search (Owner decision, 19 Nov 2026).
     */
    public static function allowsIndexing(): bool
    {
        return self::isProduction() && strtolower((string) self::get('SEARCH_INDEXING', 'off')) === 'on';
    }

    public static function isLocal(): bool
    {
        return self::env() === 'local';
    }
}
