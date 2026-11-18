<?php
declare(strict_types=1);

namespace Tto\Http;

use Tto\Config;

defined('TTO_PUBLIC') || exit;

/** Security headers for every PHP response (static files get theirs from .htaccess). */
final class Security
{
    /**
     * The one inline script in the layout: adds the "js" class before first paint so the
     * hero's load sequence doesn't flash. Allowed by its hash, not by 'unsafe-inline'.
     */
    public const INLINE_JS_FLAG = "document.documentElement.classList.add('js')";

    /** @return array<string,string> */
    public static function headers(): array
    {
        $hash = base64_encode(hash('sha256', self::INLINE_JS_FLAG, true));
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'sha256-{$hash}'",
            "style-src 'self'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "form-action 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'none'",
        ]);
        $h = [
            'Content-Security-Policy' => $csp,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'DENY',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ];
        if (!Config::allowsIndexing()) {
            $h['X-Robots-Tag'] = 'noindex, nofollow';
        }
        if (!Config::isLocal()) {
            $h['Strict-Transport-Security'] = 'max-age=31536000';
        }
        return $h;
    }
}
