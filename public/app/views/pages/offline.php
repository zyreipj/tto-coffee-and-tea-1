<?php
/** Stored on the device by the service worker, so it holds nothing about the visitor, prices or opening hours. */
defined('TTO_PUBLIC') || exit; ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>No connection | T'TO Coffee and Tea</title>
<meta name="theme-color" content="#2E1708">
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tto.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
</head>
<body>
<main id="main" class="section"><div class="wrap narrow-center">
<div class="arch badge-arch"><img src="<?= e(asset('img/logo/badge.webp')) ?>" alt=""></div>
<h1>You're offline</h1>
<p class="muted">This page needs a connection. Check your Wi-Fi or mobile data, then reload. If you were sending an order, check its status before sending it again.</p>
<div class="actions center"><a class="btn primary" href="">Reload</a></div>
</div></main>
</body>
</html>
