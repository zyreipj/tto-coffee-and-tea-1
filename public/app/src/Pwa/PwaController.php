<?php
declare(strict_types=1);

namespace Tto\Pwa;

use Tto\Http\Request;
use Tto\Http\Response;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * The installable app shell (docs/phases/PHASE-1.md): one manifest per surface, one service worker
 * and one offline page. Sent by PHP rather than as files so .htaccess and the CDN don't keep an old
 * service worker for a week. Nothing here reads the session or the database.
 */
final class PwaController
{
    /** key => [name, short name, start address, scope, display orientation] */
    public const APPS = [
        'tto' => ["T'TO Coffee and Tea", "T'TO", '/', '/', 'any'],
        'pos' => ["T'TO POS", "T'TO POS", '/pos', '/pos', 'landscape'],
        'kds' => ["T'TO Kitchen", "T'TO Kitchen", '/kds', '/kds', 'landscape'],
    ];

    /** Files the offline page needs. The service worker stores these and nothing else. */
    private const SHELL = ['css/fonts.css', 'css/tto.css', 'css/site.css', 'img/logo/badge.webp'];

    public static function manifest(Request $req, array $params): Response
    {
        $app = self::APPS[$params['app'] ?? ''] ?? null;
        if ($app === null) {
            return \Tto\App::notFound();
        }
        [$name, $short, $start, $scope, $orientation] = $app;
        $icon = static fn (string $file, string $size, string $purpose): array => ['src' => asset("img/app/$file.png"), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose];
        $res = Response::json([
            'id' => $start,
            'name' => $name,
            'short_name' => $short,
            'start_url' => $start,
            'scope' => $scope,
            'display' => 'standalone',
            'orientation' => $orientation,
            'lang' => 'en',
            'background_color' => '#FFFAF1',
            'theme_color' => '#2E1708',
            'icons' => [$icon('icon-192', '192x192', 'any'), $icon('icon-512', '512x512', 'any'), $icon('maskable-512', '512x512', 'maskable')],
        ]);
        $res->headers = ['Content-Type' => 'application/manifest+json; charset=utf-8', 'Cache-Control' => 'no-cache'];
        return $res;
    }

    public static function serviceWorker(Request $req): Response
    {
        $files = array_map('asset', self::SHELL);
        $shell = array_merge([url('/offline')], $files);
        // A new version whenever a shell file or the offline page changes.
        $version = substr(hash('sha256', implode('|', $files) . self::offlineHtml()), 0, 12);
        $js = "'use strict';\n"
            . 'const CACHE = ' . json_encode('tto-shell-' . $version) . ";\n"
            . 'const SHELL = ' . json_encode($shell, JSON_UNESCAPED_SLASHES) . ";\n"
            . (string) file_get_contents(__DIR__ . '/service-worker.js');
        return new Response($js, 200, ['Content-Type' => 'text/javascript; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    public static function offline(Request $req): Response
    {
        return Response::html(self::offlineHtml());
    }

    private static function offlineHtml(): string
    {
        return View::render('pages/offline', [], null);
    }
}
