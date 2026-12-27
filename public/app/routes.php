<?php
declare(strict_types=1);

use Tto\Account\AccountController as Account;
use Tto\Config;
use Tto\Http\Response;
use Tto\Http\Router;
use Tto\Menu\ListController as MenuLists;
use Tto\Menu\MenuController as Menu;
use Tto\Ops\KitchenController as Kitchen;
use Tto\Ops\PosController as Pos;
use Tto\Order\OrderController as Order;
use Tto\Team\TeamController as Team;
use Tto\View\View;

defined('TTO_PUBLIC') || exit;

/**
 * Routes (docs/API.md, P5). Team routes name the permission they need, and POS and
 * kitchen routes also a registered device; App checks them on the server.
 * Links to pages that don't exist yet show the approved "Page not found" page.
 */
return static function (Router $r): void {
    // Customers
    $r->get('/', [\Tto\Pages\PagesController::class, 'home']);
    $r->get('/about', [\Tto\Pages\PagesController::class, 'about']);
    $r->get('/visit', [\Tto\Pages\PagesController::class, 'visit']);
    $r->get('/menu', [Menu::class, 'publicMenu']);
    $r->get('/menu/{item}', [Menu::class, 'item']);
    $r->get('/terms', [\Tto\Pages\PagesController::class, 'terms']);
    $r->get('/order-policy', [\Tto\Pages\PagesController::class, 'orderPolicy']);
    $r->get('/order', [Order::class, 'show']);
    $r->post('/order', [Order::class, 'place']);
    $r->post('/cart/add', [Order::class, 'add']);
    $r->post('/cart/update', [Order::class, 'update']);
    $r->get('/order/{token}', [Order::class, 'page']);
    $r->post('/order/{token}/cancel', [Order::class, 'cancel']);
    $r->get('/order/{token}/status.json', [Order::class, 'statusJson']);
    // Customer accounts (docs/phases/PHASE-2.md); customer() routes need a signed-in customer
    $r->get('/account', [Account::class, 'home']);
    $r->get('/account/login', [Account::class, 'loginForm']);
    $r->post('/account/login', [Account::class, 'login']);
    $r->post('/account/logout', [Account::class, 'logout']);
    $r->get('/account/register', [Account::class, 'registerForm']);
    $r->post('/account/register', [Account::class, 'register']);
    $r->get('/account/finish/{token}', [Account::class, 'finishForm']);
    $r->post('/account/finish/{token}', [Account::class, 'finish']);
    $r->get('/account/forgot', [Account::class, 'forgotForm']);
    $r->post('/account/forgot', [Account::class, 'forgot']);
    $r->get('/account/reset/{token}', [Account::class, 'resetForm']);
    $r->post('/account/reset/{token}', [Account::class, 'reset']);
    $r->customer('GET', '/account/details', [Account::class, 'details']);
    $r->customer('GET', '/account/rewards', [\Tto\Account\RewardsController::class, 'show']);
    $r->customer('POST', '/account/rewards/use', [Order::class, 'chooseReward']);
    $r->customer('POST', '/account/rewards/join', [\Tto\Account\RewardsController::class, 'join']);
    $r->customer('POST', '/account/rewards/code', [\Tto\Account\RewardsController::class, 'openCode']);
    $r->customer('GET', '/account/messages', [\Tto\Account\MessagesController::class, 'show']);
    $r->customer('POST', '/account/messages/choices', [\Tto\Account\MessagesController::class, 'choices']);
    $r->customer('GET', '/account/invite', [\Tto\Referral\ReferralController::class, 'show']);
    $r->customer('POST', '/account/invite', [\Tto\Referral\ReferralController::class, 'makeLink']);
    $r->get('/stop-emails/{token}', [\Tto\Account\StopEmailsController::class, 'show']); // from an email, without signing in
    $r->post('/stop-emails/{token}', [\Tto\Account\StopEmailsController::class, 'stop']);
    $r->get('/invite/{code}', [\Tto\Referral\ReferralController::class, 'offer']);
    $r->customer('POST', '/account/details', [Account::class, 'saveDetails']);
    $r->customer('POST', '/account/password', [Account::class, 'changePassword']);
    $r->customer('POST', '/account/delete', [Account::class, 'delete']);
    $r->get('/privacy', [Account::class, 'privacy']);
    // App shell (docs/phases/PHASE-1.md)
    $r->get('/{app}.webmanifest', [\Tto\Pwa\PwaController::class, 'manifest']);
    $r->get('/sw.js', [\Tto\Pwa\PwaController::class, 'serviceWorker']);
    $r->get('/offline', [\Tto\Pwa\PwaController::class, 'offline']);
    // Search basics: staging is never indexed, and production only with SEARCH_INDEXING=on (off for T'TO,
    // a fictional café: Owner decision 19 Nov 2026). When it's on, the public pages are indexed, and order links,
    // team screens and the cart are not (they're private or change per visitor).
    $r->get('/robots.txt', static fn () => Response::text(
        Config::allowsIndexing()
            ? "User-agent: *\nAllow: /\nDisallow: /order/\nDisallow: /cart/\nDisallow: /team/\nDisallow: /staff\nDisallow: /admin/\nDisallow: /admin$\nDisallow: /pos\nDisallow: /kds\nDisallow: /account\nDisallow: /invite/\nDisallow: /stop-emails/\n\nSitemap: " . absolute_url('/sitemap.xml') . "\n"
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
    $r->get('/staff', [\Tto\Staff\StaffController::class, 'board'], 'orders.manage');
    $r->get('/staff/orders.json', [\Tto\Staff\StaffController::class, 'poll'], 'orders.manage');
    $r->post('/staff/orders/{id}/status', [\Tto\Staff\StaffController::class, 'status'], 'orders.manage');
    $r->post('/staff/orders/{id}/remove-item', [\Tto\Staff\StaffController::class, 'removeItem'], 'orders.manage');
    $r->post('/staff/products/{id}/sold-out', [\Tto\Staff\StaffController::class, 'soldOut'], 'orders.manage');
    $r->post('/staff/ordering', [\Tto\Cafe\CafeController::class, 'setOrdering'], 'orders.manage');
    $r->get('/pos', [Pos::class, 'sell'], 'pos.use', 'pos');
    $r->post('/pos/cart/add', [Pos::class, 'add'], 'pos.use', 'pos');
    $r->post('/pos/cart/update', [Pos::class, 'update'], 'pos.use', 'pos');
    $r->post('/pos/cart/clear', [Pos::class, 'clear'], 'pos.use', 'pos');
    $r->post('/pos/customer', [Pos::class, 'attach'], 'pos.use', 'pos');
    $r->post('/pos/reward', [Pos::class, 'reward'], 'pos.use', 'pos');
    $r->get('/pos/pay', [Pos::class, 'payForm'], 'pos.use', 'pos');
    $r->post('/pos/pay', [Pos::class, 'pay'], 'pos.use', 'pos');
    $r->get('/pos/orders', [Pos::class, 'orders'], 'pos.use', 'pos');
    $r->get('/pos/orders.json', [Pos::class, 'poll'], 'pos.use', 'pos');
    $r->get('/pos/orders/{id}', [Pos::class, 'order'], 'pos.use', 'pos');
    $r->post('/pos/orders/{id}/pay', [Pos::class, 'payOrder'], 'pos.use', 'pos');
    $r->post('/pos/orders/{id}/correct', [Pos::class, 'correct'], 'pos.use', 'pos');
    $r->post('/pos/orders/{id}/ask', [Pos::class, 'ask'], 'pos.use', 'pos');
    $r->get('/pos/orders/{id}/receipt', [Pos::class, 'receipt'], 'pos.use', 'pos');
    $r->get('/pos/payments', [Pos::class, 'payments'], 'pos.use', 'pos');
    $r->get('/kds', [Kitchen::class, 'show'], 'kds.use', 'kds');
    $r->get('/kds/orders.json', [Kitchen::class, 'poll'], 'kds.use', 'kds');
    $r->post('/kds/items/{id}/status', [Kitchen::class, 'item'], 'kds.use', 'kds');
    $r->post('/kds/orders/{id}/status', [Kitchen::class, 'order'], 'kds.use', 'kds');

    // Owner and manager
    $r->get('/admin', [\Tto\Ops\OpsController::class, 'overview'], 'reports.view');
    $r->get('/admin/menu', [Menu::class, 'editor'], 'menu.manage');
    $r->post('/admin/menu', [Menu::class, 'create'], 'menu.manage');
    $r->post('/admin/menu/{id}', [Menu::class, 'update'], 'menu.manage');
    $r->post('/admin/menu/{id}/sold-out', [Menu::class, 'soldOut'], 'menu.manage');
    $r->post('/admin/menu/{id}/move', [Menu::class, 'move'], 'menu.manage');
    $r->get('/admin/groups', [MenuLists::class, 'groups'], 'menu.manage');
    $r->post('/admin/groups', [MenuLists::class, 'saveGroup'], 'menu.manage');
    $r->post('/admin/groups/{id}', [MenuLists::class, 'saveGroup'], 'menu.manage');
    $r->post('/admin/groups/{id}/move', [MenuLists::class, 'moveGroup'], 'menu.manage');
    $r->get('/admin/extras', [MenuLists::class, 'extras'], 'menu.manage');
    $r->post('/admin/extras', [MenuLists::class, 'saveExtra'], 'menu.manage');
    $r->post('/admin/extras/{id}', [MenuLists::class, 'saveExtra'], 'menu.manage');
    $r->post('/admin/extras/{id}/move', [MenuLists::class, 'moveExtra'], 'menu.manage');
    $r->get('/admin/hours', [\Tto\Cafe\CafeController::class, 'hours'], 'hours.manage');
    $r->post('/admin/hours', [\Tto\Cafe\CafeController::class, 'saveHours'], 'hours.manage');
    $r->get('/admin/summary', [\Tto\Order\SummaryController::class, 'show'], 'reports.view');
    $r->get('/admin/reports', [\Tto\Report\ReportController::class, 'sales'], 'reports.view');
    $r->get('/admin/reports/items', [\Tto\Report\ReportController::class, 'items'], 'reports.view');
    $r->get('/admin/reports/preparation', [\Tto\Report\ReportController::class, 'preparation'], 'reports.view');
    $r->get('/admin/reports/loyalty', [\Tto\Report\ReportController::class, 'loyalty'], 'reports.view');
    $r->get('/admin/reports/messages', [\Tto\Report\ReportController::class, 'messages'], 'reports.view');
    $r->post('/admin/reports/export', [\Tto\Report\ReportController::class, 'export'], 'reports.export'); // a POST, so a link from elsewhere can't start one
    $r->get('/admin/payments', [\Tto\Payment\PaymentController::class, 'index'], 'payments.view');
    $r->get('/admin/payments/{id}', [\Tto\Payment\PaymentController::class, 'show'], 'payments.view');
    $r->post('/admin/payments/{id}/refund', [\Tto\Payment\PaymentController::class, 'refund'], 'payments.refund');
    $r->post('/admin/payments/{id}/remove-item', [\Tto\Payment\PaymentController::class, 'removeItem'], 'payments.refund');
    $r->post('/admin/payments/{id}/decline', [\Tto\Payment\PaymentController::class, 'decline'], 'payments.refund');
    $r->post('/admin/payments/{id}/void', [\Tto\Payment\PaymentController::class, 'void'], 'payments.void');
    $r->get('/admin/payments/{id}/receipt', [\Tto\Payment\PaymentController::class, 'receipt'], 'payments.view');
    $r->get('/admin/loyalty', [\Tto\Loyalty\LoyaltyController::class, 'rules'], 'loyalty.manage');
    $r->post('/admin/loyalty/rules', [\Tto\Loyalty\LoyaltyController::class, 'saveRules'], 'loyalty.manage');
    $r->get('/admin/loyalty/rewards', [\Tto\Loyalty\LoyaltyController::class, 'rewards'], 'loyalty.manage');
    $r->post('/admin/loyalty/rewards', [\Tto\Loyalty\LoyaltyController::class, 'saveReward'], 'loyalty.manage');
    $r->post('/admin/loyalty/rewards/{id}', [\Tto\Loyalty\LoyaltyController::class, 'saveReward'], 'loyalty.manage');
    $r->get('/admin/loyalty/invitations', [\Tto\Referral\ReferralController::class, 'rules'], 'loyalty.manage');
    $r->post('/admin/loyalty/invitations', [\Tto\Referral\ReferralController::class, 'saveRules'], 'loyalty.manage');
    $r->get('/admin/loyalty/campaigns', [\Tto\Loyalty\LoyaltyController::class, 'campaigns'], 'loyalty.manage');
    $r->post('/admin/loyalty/campaigns', [\Tto\Loyalty\LoyaltyController::class, 'saveCampaign'], 'loyalty.manage');
    $r->post('/admin/loyalty/campaigns/{id}', [\Tto\Loyalty\LoyaltyController::class, 'saveCampaign'], 'loyalty.manage');
    $r->post('/admin/loyalty/campaigns/{id}/on', [\Tto\Loyalty\LoyaltyController::class, 'turnOnCampaign'], 'loyalty.manage');
    $r->post('/admin/loyalty/campaigns/{id}/stop', [\Tto\Loyalty\LoyaltyController::class, 'stopCampaign'], 'loyalty.manage');
    $r->get('/admin/loyalty/account', [\Tto\Loyalty\LoyaltyController::class, 'account'], 'loyalty.adjust');
    $r->post('/admin/loyalty/find', [\Tto\Loyalty\LoyaltyController::class, 'find'], 'loyalty.adjust');
    $r->post('/admin/loyalty/correct', [\Tto\Loyalty\LoyaltyController::class, 'correct'], 'loyalty.adjust');
    $r->get('/admin/devices', [\Tto\Devices\DeviceController::class, 'index'], 'devices.manage');
    $r->post('/admin/devices', [\Tto\Devices\DeviceController::class, 'register'], 'devices.manage');
    $r->post('/admin/devices/{id}/revoke', [\Tto\Devices\DeviceController::class, 'revoke'], 'devices.manage');

    // Owner only
    $r->get('/admin/cafe', [\Tto\Cafe\CafeController::class, 'details'], 'cafe.manage');
    $r->post('/admin/cafe', [\Tto\Cafe\CafeController::class, 'saveDetails'], 'cafe.manage');
    $r->get('/admin/activity', [\Tto\Audit\ActivityController::class, 'show'], 'activity.view'); // read-only: there is no other activity route
    $r->get('/admin/news', [\Tto\News\NewsController::class, 'index'], 'news.manage');
    $r->post('/admin/news', [\Tto\News\NewsController::class, 'publish'], 'news.manage');
    $r->post('/admin/news/emails', [\Tto\News\NewsController::class, 'switchEmails'], 'news.manage');
    $r->get('/admin/news/{id}', [\Tto\News\NewsController::class, 'show'], 'news.manage');
    $r->post('/admin/news/{id}/end', [\Tto\News\NewsController::class, 'end'], 'news.manage');
    $r->post('/admin/news/{id}/email', [\Tto\News\NewsController::class, 'email'], 'news.manage');
    $r->post('/admin/news/{id}/send', [\Tto\News\NewsController::class, 'send'], 'news.manage');
    $r->get('/admin/team', [Team::class, 'team'], 'team.manage');
    $r->post('/admin/team', [Team::class, 'create'], 'team.manage');
    $r->post('/admin/team/{id}/active', [Team::class, 'setActive'], 'team.manage');
    $r->post('/admin/team/{id}/role', [Team::class, 'setRole'], 'team.manage');
    $r->post('/admin/team/{id}/password', [Team::class, 'setPassword'], 'team.manage');
};
