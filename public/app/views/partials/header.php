<?php
/** @var string $active */
defined('TTO_PUBLIC') || exit;

$status = \Tto\Cafe\Status::now();
$chipClass = $status['state'] === 'open' ? '' : ' ' . $status['state'];
$cart = \Tto\Order\Cart::count();
$links = [['menu', '/menu', 'Menu'], ['about', '/about', 'About'], ['visit', '/visit', 'Visit us'], ['account', '/account', 'Account']];
$unread = \Tto\Message\Messages::forMenu(); // null: no customer is signed in
if ($unread !== null) {
    $links[] = ['messages', '/account/messages', 'Messages'];
}
$badge = static fn (string $key): string => $key === 'messages' && $unread > 0 ? ' <span class="count">' . min($unread, 99) . '<span class="sr"> unread</span></span>' : '';
$chip = '<span class="status-chip' . e($chipClass) . '"><span class="pulse" aria-hidden="true"></span>' . e($status['label']) . '</span>';
?>
<a class="skip" href="#main">Skip to content</a>
<header class="site-header<?= $unread !== null ? ' member' : '' ?>"><div class="wrap">
<a class="logo" href="<?= e(url('/')) ?>"><img src="<?= e(asset('img/logo/tto-coffee-and-tea-emblem.png')) ?>" alt="T'TO Coffee and Tea" width="132" height="44"></a>
<nav class="nav" aria-label="Main">
<?php foreach ($links as [$key, $href, $label]): ?>
<a href="<?= e(url($href)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) . $badge($key) ?></a>
<?php endforeach; ?>
</nav>
<div class="head-actions"><?= $chip ?><a class="cart-btn" href="<?= e(url('/order')) ?>"><?= icon('bag') ?>Order <span class="count" data-count aria-label="<?= $cart ?> items in your order"><?= $cart ?></span></a><button class="menu-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="site-menu" data-menu-toggle<?= $unread > 0 ? ' data-unread' : '' ?>><?= icon('menu', 'icon i-open') ?><?= icon('close', 'icon i-close') ?></button></div>
</div>
<nav class="mobile-nav" id="site-menu" aria-label="Main" data-menu hidden><div class="wrap">
<?php foreach ($links as [$key, $href, $label]): ?>
<a href="<?= e(url($href)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= e($label) . $badge($key) ?></a>
<?php endforeach; ?>
<a href="<?= e(url('/order')) ?>">Order for pickup</a>
<div class="mobile-nav-status"><?= $chip ?></div>
</div></nav>
</header>
