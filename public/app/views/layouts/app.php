<?php
/** @var string $content @var string $title */
defined('TTO_PUBLIC') || exit;

use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Http\Security;

$title = $title ?? 'Team';
$tab = $tab ?? '';
$user = Auth::user();
$tabs = [
    ['overview', '/admin', 'Overview', 'reports.view'], ['orders', '/staff', 'Orders', 'orders.manage'],
    ['pos', '/pos', 'POS', 'pos.use'], ['kds', '/kds', 'Kitchen', 'kds.use'], ['menu', '/admin/menu', 'Menu', 'menu.manage'],
    ['hours', '/admin/hours', 'Opening hours', 'hours.manage'], ['cafe', '/admin/cafe', 'Café details', 'cafe.manage'], ['summary', '/admin/summary', 'Daily summary', 'reports.view'], ['reports', '/admin/reports', 'Reports', 'reports.view'], ['payments', '/admin/payments', 'Payments', 'payments.view'],
    ['loyalty', '/admin/loyalty', 'Points', 'loyalty.manage'], ['news', '/admin/news', 'News', 'news.manage'], ['devices', '/admin/devices', 'Devices', 'devices.manage'], ['team', '/admin/team', 'Team', 'team.manage'], ['activity', '/admin/activity', 'Activity', 'activity.view'],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | T'TO café team</title>
<meta name="theme-color" content="#2E1708">
<link rel="icon" type="image/png" href="<?= e(asset('img/logo/favicon-64.png')) ?>">
<link rel="preload" href="<?= e(url('assets/fonts/source-sans-3-normal-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tto.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<?php if ($tab === 'payments'): ?><link rel="stylesheet" href="<?= e(asset('css/ops.css')) ?>">
<?php endif; ?>
<script><?= Security::INLINE_JS_FLAG ?></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="app">
<?php if ($user !== null): ?>
<header class="app-bar"><div class="wrap">
<a href="<?= e(url(Auth::home())) ?>"><?= icon('cup') ?> T'TO café team</a>
<form class="who" method="post" action="<?= e(url('/team/logout')) ?>"><span class="who-name"><?= e($user['name']) ?> (<?= e(strtolower(\Tto\Auth\Roles::of((int) $user['id'])['name'] ?? 'no role')) ?>) ·</span><?= Csrf::field() ?><button type="submit" class="link-btn">Sign out<span class="sr"> <?= e($user['name']) ?></span></button></form>
</div></header>
<nav class="app-nav" aria-label="Team"><div class="wrap">
<?php foreach ($tabs as [$key, $href, $label, $permission]): if (!Auth::can($permission)) { continue; } ?>
<a href="<?= e(url($href)) ?>"<?= $tab === $key ? ' class="on" aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</div></nav>
<main id="main" class="wrap app-main"><?= $content ?></main>
<?php else: ?>
<main id="main"><?= $content ?></main>
<?php endif; ?>
</div>
<?php foreach (($scripts ?? []) as $src): ?><script src="<?= e(asset($src)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
