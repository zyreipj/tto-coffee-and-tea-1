<?php
/** Full-screen layout for tablets at the counter and in the kitchen. @var string $content @var string $title @var string $surface */
defined('TTO_PUBLIC') || exit;

use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Http\Security;

$user = Auth::user();
$links = array_filter([['pos', '/pos', 'POS', 'pos.use'], ['kds', '/kds', 'Kitchen', 'kds.use'], ['orders', '/staff', 'Orders', 'orders.manage'], ['admin', '/admin', 'Overview', 'reports.view']],
    static fn (array $l): bool => Auth::can($l[3]));
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | T'TO café team</title>
<meta name="theme-color" content="#2E1708">
<link rel="icon" type="image/png" href="<?= e(asset('img/logo/favicon-64.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(asset('img/app/apple-180.png')) ?>">
<link rel="manifest" href="<?= e(url($surface . '.webmanifest')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tto.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/ops.css')) ?>">
<script><?= Security::INLINE_JS_FLAG ?></script>
<script src="<?= e(asset('js/net.js')) ?>" defer></script>
<script src="<?= e(asset('js/ops.js')) ?>" defer></script>
<?php foreach ($scripts ?? [] as $src): ?><script src="<?= e(asset($src)) ?>" defer></script>
<?php endforeach; ?><script src="<?= e(asset('js/pwa.js')) ?>" defer></script>
</head>
<body class="ops ops-<?= e($surface) ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="ops-bar on-dark">
<span class="ops-name"><?= icon('cup') ?> T'TO <?= $surface === 'kds' ? 'Kitchen' : 'POS' ?></span>
<nav aria-label="Team screens"><?php foreach ($links as [$key, $href, $label]): ?><a href="<?= e(url($href)) ?>"<?= $key === $surface ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
<form method="post" action="<?= e(url('/team/logout')) ?>" data-confirm="sign-out"><?= Csrf::field() ?><span class="ops-who"><?= e($user['name'] ?? '') ?></span><button type="submit" class="link-btn">Sign out</button></form>
</header>
<p class="ops-offline" role="status" data-offline<?= $surface === 'pos' ? ' data-ask="' . e(url('/pos/orders.json')) . '"' : '' ?> hidden><?= icon('alert') ?><span>No connection. What you see may be out of date.</span></p>
<main id="main" class="ops-main"><?= $content ?></main>
<dialog class="dlg" id="sign-out" aria-labelledby="sign-out-h">
<h2 id="sign-out-h" class="h-md">Sign out of this tablet?</h2>
<p class="muted">The next person will need to sign in with their own account.</p>
<div class="actions"><button type="button" class="btn primary sm" data-yes>Sign out</button><button type="button" class="btn quiet sm" data-no>Stay signed in</button></div>
</dialog>
</body>
</html>
