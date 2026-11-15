<?php
declare(strict_types=1);

use Tto\Config;
use Tto\Http\Response;
use Tto\Http\Router;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * Routes. The foundation has the home page and the shared layout; "Build the pages" and the
 * ordering tasks add the rest (docs/API.md, P5). Links to pages that don't exist yet show the
 * approved "Page not found" page.
 */
return static function (Router $r): void {
    $r->get('/', static fn () => View::render('pages/home', ['title' => 'Home', 'active' => 'home']));

    $r->get('/robots.txt', static fn () => Response::text(
        Config::isProduction() ? "User-agent: *\nAllow: /\n" : "User-agent: *\nDisallow: /\n"
    ));
};
