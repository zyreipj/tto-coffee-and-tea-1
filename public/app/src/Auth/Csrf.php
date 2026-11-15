<?php
declare(strict_types=1);

namespace Tto\Auth;

defined('TTO_PUBLIC') || exit;

/** One token per session, required on every POST (App checks it before any handler runs). */
final class Csrf
{
    public const FIELD = '_csrf';

    public static function token(): string
    {
        $t = Session::get('_csrf_token');
        if (!is_string($t) || strlen($t) !== 64) {
            $t = bin2hex(random_bytes(32));
            Session::put('_csrf_token', $t);
        }
        return $t;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD . '" value="' . e(self::token()) . '">';
    }

    /** @param array<string,mixed> $post */
    public static function valid(array $post): bool
    {
        $sent = $post[self::FIELD] ?? '';
        $known = Session::get('_csrf_token');
        return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
    }
}
