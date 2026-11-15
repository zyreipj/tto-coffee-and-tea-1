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

/** URL of a file in public/assets with a cache-busting version from its modified time. */
function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = TTO_PUBLIC . '/assets/' . $path;
    $v = is_file($file) ? (string) filemtime($file) : '0';
    return url('assets/' . $path) . '?v=' . $v;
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
