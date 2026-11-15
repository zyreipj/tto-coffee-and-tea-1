<?php
declare(strict_types=1);

use Tto\Config;
use Tto\Http\Response;
use Tto\Http\Router;
use Tto\Team\TeamController as Team;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * Routes (docs/API.md, P5). Team routes declare their roles; App checks them on the server.
 * Links to pages that don't exist yet show the approved "Page not found" page.
 */
return static function (Router $r): void {
    $staff = ['owner', 'staff'];
    $owner = ['owner'];

    // Customers
    $r->get('/', static fn () => View::render('pages/home', ['title' => 'Home', 'active' => 'home']));
    $r->get('/robots.txt', static fn () => Response::text(
        Config::isProduction() ? "User-agent: *\nAllow: /\n" : "User-agent: *\nDisallow: /\n"
    ));

    // Team sign-in
    $r->get('/team/login', [Team::class, 'loginForm']);
    $r->post('/team/login', [Team::class, 'login']);
    $r->post('/team/logout', [Team::class, 'logout']);

    // Staff and owner
    $r->get('/staff', [Team::class, 'orders'], $staff);

    // Owner only
    $r->get('/admin/team', [Team::class, 'team'], $owner);
    $r->post('/admin/team', [Team::class, 'create'], $owner);
    $r->post('/admin/team/{id}/active', [Team::class, 'setActive'], $owner);
    $r->post('/admin/team/{id}/password', [Team::class, 'setPassword'], $owner);
};
