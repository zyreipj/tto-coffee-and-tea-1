<?php
declare(strict_types=1);

defined('TTO_PUBLIC') || exit;

/** Escape for HTML text and attribute values. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Site-relative URL (the site runs at the root of its own address). */
function url(string $path = '/'): string
{
    return '/' . ltrim($path, '/');
}

/**
 * Full URL for links that leave the site (sharing tags, sitemap). Uses APP_URL from the config;
 * never the request's Host header, which a visitor controls.
 */
function absolute_url(string $path = '/'): string
{
    $base = rtrim((string) \Tto\Config::get('APP_URL', 'https://tto-coffee-and-tea-1.dev.constntdev.com'), '/');
    return $base . url($path);
}

/** URL of a file in public/assets with a cache-busting version from its modified time. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = TTO_PUBLIC . '/assets/' . $path;
    $v = is_file($file) ? (string) filemtime($file) : '0';
    return url('assets/' . $path) . '?v=' . $v;
}

/**
 * The small copy of a menu photo for the round thumbnails (320 px wide; Test the site, speed fix).
 * Seed photos have theirs in assets/img/menu/thumb/, uploads in uploads/menu/thumb/. Falls back to
 * the full photo when no thumbnail exists.
 */
function thumb_url(string $photoPath): string
{
    $thumb = preg_replace('#^(assets/img/menu|uploads/menu)/([^/]+)$#', '$1/thumb/$2', $photoPath);
    return url(is_string($thumb) && $thumb !== $photoPath && is_file(TTO_PUBLIC . '/' . $thumb) ? $thumb : $photoPath);
}

/** A name as part of a link: "Café Americano" -> "cafe-americano". Empty when nothing usable is left. */
function slug(string $name): string
{
    $s = strtr(mb_strtolower($name), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', "'" => '', '’' => '']);
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
}

/** Peso amount, whole pesos: 1234 -> ₱1,234 */
function peso(int $amount): string
{
    return '₱' . number_format($amount);
}

/** Inline SVG icon from the approved set (decorative, aria-hidden). */
function icon(string $name, string $class = 'icon'): string
{
    return \Tto\View\Icons::svg($name, $class);
}
