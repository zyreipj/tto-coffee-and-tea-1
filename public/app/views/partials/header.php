<?php
/** @var string $active */
defined('TTO_PUBLIC') || exit;

$status = \Tto\Cafe\Status::now();
$chipClass = $status['state'] === 'open' ? '' : ' ' . $status['state'];
$cart = \Tto\Order\Cart::count();
$links = [['menu', '/menu', 'Menu'], ['about', '/about', 'About'], ['visit', '/visit', 'Visit us'], ['account', '/account', 'Account']];
$chip = '<span class="status-chip' . e($chipClass) . '"><span class="pulse" aria-hidden="true"></span>' . e($status['label']) . '</span>';
?>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header"><div class="wrap">
<a class="logo" href="<?= e(url('/')) ?>"><img src="<?= e(asset('img/logo/tto-coffee-and-tea-emblem.png')) ?>" alt="T'TO Coffee and Tea" width="132" height="44"></a>
<nav class="nav" aria-label="Main">
<?php foreach ($links as [$key, $href, $label]): ?>
<a href="<?= e(url($href)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
</nav>
<div class="head-actions"><?= $chip ?><a class="cart-btn" href="<?= e(url('/order')) ?>"><?= icon('bag') ?>Order <span class="count" data-count aria-label="<?= $cart ?> items in your order"><?= $cart ?></span></a><button class="menu-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="site-menu" data-menu-toggle><?= icon('menu', 'icon i-open') ?><?= icon('close', 'icon i-close') ?></button></div>
</div>
<nav class="mobile-nav" id="site-menu" aria-label="Main" data-menu hidden><div class="wrap">
<?php foreach ($links as [$key, $href, $label]): ?>
<a href="<?= e(url($href)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
<?php endforeach; ?>
<a href="<?= e(url('/order')) ?>">Order for pickup</a>
<div class="mobile-nav-status"><?= $chip ?></div>
</div></nav>
</header>
