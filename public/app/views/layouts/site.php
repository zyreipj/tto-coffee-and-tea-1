<?php
/** @var string $content @var string $title @var string $active */
defined('TTO_PUBLIC') || exit;

use Tto\Config;
use Tto\Http\Security;

$title = $title ?? '';
$active = $active ?? '';
$bodyClass = $bodyClass ?? '';
$pageTitle = ($title !== '' && $title !== 'Home') ? $title . " | T'TO Coffee and Tea" : "T'TO Coffee and Tea | Coffee, tea and pastries in Santa Rosa, Laguna";
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (!Config::isProduction()): ?><meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<title><?= e($pageTitle) ?></title>
<meta name="description" content="T'TO Coffee and Tea: coffee, tea and pastries in Santa Rosa, Laguna since 2021. See the menu and order ahead for pickup.">
<meta name="theme-color" content="#2E1708">
<link rel="icon" type="image/png" href="<?= e(asset('img/logo/french-style-coffee-uncle-cafe-badge.png')) ?>">
<link rel="preload" href="<?= e(url('assets/fonts/fraunces-normal-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(url('assets/fonts/source-sans-3-normal-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tto.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<script><?= Security::INLINE_JS_FLAG ?></script>
<script src="<?= e(asset('js/tto.js')) ?>" defer></script>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
</head>
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
<?= \Tto\View\View::partial('partials/header', ['active' => $active]) ?>
<main id="main"><?= $content ?></main>
<?= \Tto\View\View::partial('partials/footer') ?>
</body>
</html>
