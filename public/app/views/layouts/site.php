<?php
/** @var string $content @var string $title @var string $active */
defined('TTO_PUBLIC') || exit;

use Tto\Config;
use Tto\Http\Security;

$title = $title ?? '';
$active = $active ?? '';
$bodyClass = $bodyClass ?? '';
$cartCount = \Tto\Order\Cart::count();
$showBar = $cartCount > 0 && $active !== 'order';
if ($showBar) {
    $bodyClass = trim($bodyClass . ' has-order-bar');
}
$pageTitle = ($title !== '' && $title !== 'Home') ? $title . " | T'TO Coffee and Tea" : "T'TO Coffee and Tea | Coffee, tea and pastries in Santa Rosa, Laguna";
// Search and sharing (Build the form and the search basics): every page has its own description;
// private pages (order links, not found) are never indexed, even in production.
$description = $description ?? "T'TO Coffee and Tea: coffee, tea and pastries in Santa Rosa, Laguna since 2021. See the menu and order ahead for pickup.";
$noindex = ($noindex ?? false) || !Config::allowsIndexing();
$canonical = $canonical ?? null; // site path, e.g. '/menu'; set only on public pages
$shareImage = absolute_url('assets/img/share/tto-share.jpg');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($noindex): ?><meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($description) ?>">
<?php if ($canonical !== null): ?><link rel="canonical" href="<?= e(absolute_url($canonical)) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="T'TO Coffee and Tea">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<?php if ($canonical !== null): ?><meta property="og:url" content="<?= e(absolute_url($canonical)) ?>">
<?php endif; ?>
<meta property="og:image" content="<?= e($shareImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="T'TO Coffee and Tea: the café's sunlit counter and the Tito badge logo">
<meta property="og:locale" content="en_PH">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#2E1708">
<link rel="icon" type="image/png" href="<?= e(asset('img/logo/favicon-64.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(asset('img/app/apple-180.png')) ?>">
<link rel="manifest" href="<?= e(url('/tto.webmanifest')) ?>">
<link rel="preload" href="<?= e(url('assets/fonts/fraunces-normal-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(url('assets/fonts/source-sans-3-normal-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tto.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<script><?= Security::INLINE_JS_FLAG ?></script>
<script src="<?= e(asset('js/tto.js')) ?>" defer></script>
<script src="<?= e(asset('js/net.js')) ?>" defer></script>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<script src="<?= e(asset('js/pwa.js')) ?>" defer></script>
<?php foreach ($scripts ?? [] as $s): ?><script src="<?= e(asset($s)) ?>" defer></script>
<?php endforeach; ?></head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
<?= \Tto\View\View::partial('partials/header', ['active' => $active]) ?>
<main id="main"><?= $content ?></main>
<?= \Tto\View\View::partial('partials/footer') ?>
<?php if ($showBar): ?><a class="order-bar" href="<?= e(url('/order')) ?>"><span><b data-count-text><?= $cartCount ?> item<?= $cartCount === 1 ? '' : 's' ?></b> in your order</span><span class="go">View order</span></a><?php endif; ?>
</body>
</html>
