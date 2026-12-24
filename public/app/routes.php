<?php
declare(strict_types=1);

use Tto\Config;
use Tto\Http\Response;
use Tto\Http\Router;
use Tto\Menu\MenuController as Menu;
use Tto\Order\OrderController as Order;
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
    $r->get('/', [\Tto\Pages\PagesController::class, 'home']);
    $r->get('/about', [\Tto\Pages\PagesController::class, 'about']);
    $r->get('/visit', [\Tto\Pages\PagesController::class, 'visit']);
    $r->get('/menu', [Menu::class, 'publicMenu']);
    $r->get('/order', [Order::class, 'show']);
    $r->post('/order', [Order::class, 'place']);
    $r->post('/cart/add', [Order::class, 'add']);
    $r->post('/cart/update', [Order::class, 'update']);
    $r->get('/order/{token}', [Order::class, 'page']);
    $r->get('/order/{token}/status.json', [Order::class, 'statusJson']);
    $r->get('/account', [\Tto\Account\AccountController::class, 'home']);
    // App shell (docs/phases/PHASE-1.md)
    $r->get('/{app}.webmanifest', [\Tto\Pwa\PwaController::class, 'manifest']);
    $r->get('/sw.js', [\Tto\Pwa\PwaController::class, 'serviceWorker']);
    $r->get('/offline', [\Tto\Pwa\PwaController::class, 'offline']);
    // Search basics: staging is never indexed, and production only with SEARCH_INDEXING=on (off for T'TO,
    // a fictional café: Owner decision 19 Nov 2026). When it's on, the public pages are indexed, and order links,
    // team screens and the cart are not (they're private or change per visitor).
    $r->get('/robots.txt', static fn () => Response::text(
        Config::allowsIndexing()
            ? "User-agent: *\nAllow: /\nDisallow: /order/\nDisallow: /cart/\nDisallow: /team/\nDisallow: /staff\nDisallow: /admin/\nDisallow: /admin$\nDisallow: /pos\nDisallow: /kds\nDisallow: /account\n\nSitemap: " . absolute_url('/sitemap.xml') . "\n"
            : "User-agent: *\nDisallow: /\n"
    ));
    $r->get('/sitemap.xml', [\Tto\Pages\PagesController::class, 'sitemap']);

    // Team sign-in
    $r->get('/team/login', [Team::class, 'loginForm']);
    $r->post('/team/login', [Team::class, 'login']);
    $r->post('/team/logout', [Team::class, 'logout']);
    // The owner's forgotten password, by email (change request, 19 Nov 2026)
    $r->get('/team/forgot', [Team::class, 'forgotForm']);
    $r->post('/team/forgot', [Team::class, 'forgot']);
    $r->get('/team/reset/{token}', [Team::class, 'resetForm']);
    $r->post('/team/reset/{token}', [Team::class, 'reset']);

    // One-time setup (404 unless config.php has SETUP_KEY; Owner decision 15 Nov 2026)
    $r->get('/team/setup', [\Tto\Team\SetupController::class, 'form']);
    $r->post('/team/setup', [\Tto\Team\SetupController::class, 'run']);

    // Staff and owner
    $r->get('/staff', [\Tto\Staff\StaffController::class, 'board'], $staff);
    $r->get('/staff/orders.json', [\Tto\Staff\StaffController::class, 'poll'], $staff);
    $r->post('/staff/orders/{id}/status', [\Tto\Staff\StaffController::class, 'status'], $staff);
    $r->post('/staff/products/{id}/sold-out', [\Tto\Staff\StaffController::class, 'soldOut'], $staff);
    $r->post('/staff/ordering', [\Tto\Cafe\CafeController::class, 'setOrdering'], $staff);
    $r->get('/pos', [\Tto\Ops\OpsController::class, 'pos'], $staff);
    $r->get('/kds', [\Tto\Ops\OpsController::class, 'kds'], $staff);

    // Owner only
    $r->get('/admin', [\Tto\Ops\OpsController::class, 'overview'], $owner);
    $r->get('/admin/menu', [Menu::class, 'editor'], $owner);
    $r->post('/admin/menu', [Menu::class, 'create'], $owner);
    $r->post('/admin/menu/{id}', [Menu::class, 'update'], $owner);
    $r->post('/admin/menu/{id}/sold-out', [Menu::class, 'soldOut'], $owner);
    $r->get('/admin/hours', [\Tto\Cafe\CafeController::class, 'hours'], $owner);
    $r->post('/admin/hours', [\Tto\Cafe\CafeController::class, 'saveHours'], $owner);
    $r->get('/admin/summary', [\Tto\Order\SummaryController::class, 'show'], $owner);
    $r->get('/admin/team', [Team::class, 'team'], $owner);
    $r->post('/admin/team', [Team::class, 'create'], $owner);
    $r->post('/admin/team/{id}/active', [Team::class, 'setActive'], $owner);
    $r->post('/admin/team/{id}/password', [Team::class, 'setPassword'], $owner);
};
