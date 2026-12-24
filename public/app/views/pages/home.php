<?php
/**
 * Home (approved design: index). Hours, address and the earliest pickup come from the owner's
 * settings; the featured items and prices come from the menu database.
 * @var list<array<string,mixed>> $favourites @var list<array<string,mixed>> $takeHome
 * @var array $ordering @var array $week @var ?array $flash
 */
defined('TTO_PUBLIC') || exit;
use Tto\Cafe\Details;
use Tto\Cafe\Hours;
use Tto\Menu\Menu;
use Tto\View\View;

$status = \Tto\Cafe\Status::now();
$chipClass = $status['state'] === 'open' ? '' : ' ' . $status['state'];
$lead = \Tto\Settings::int('min_lead_minutes', 15);
if (Details::sameEveryDay($week)) {
    $w = reset($week);
    $hoursFact = [Details::shortTime($w['opens_at']) . ' to ' . Details::shortTime($w['closes_at']), 'Open daily'];
} else {
    $today = Hours::on(\Tto\Clock::now(), $week);
    $hoursFact = $today ? [Details::shortTime($today['opens']->format('H:i')) . ' to ' . Details::shortTime($today['closes']->format('H:i')), 'Open today'] : ['Closed today', 'See the opening hours'];
}
$photo = static fn (array $p): string => $p['photo_path'] ? url((string) $p['photo_path']) : '';
?>
<section class="hero on-dark"><div class="wrap">
<div>
<div data-in class="d0"><span class="status-chip<?= e($chipClass) ?>"><span class="pulse" aria-hidden="true"></span><?= e($status['label']) ?></span></div>
<h1 data-in class="d1"><span class="ln">Your</span><span class="ln">neighbourhood</span><span class="ln">café.</span></h1>
<p class="tagline d2" data-in>Coffee, tea and pastries in Santa Rosa since 2021</p>
<p class="intro d3" data-in>Good coffee, comforting tea and freshly baked pastries, made with care at T'TO. See what's on today and order ahead. Your order will be waiting when you arrive.</p>
<div class="actions d4" data-in><a class="btn light" href="<?= e(url('/order')) ?>"><?= icon('bag') ?>Order for pickup</a><a class="btn outline" href="<?= e(url('/menu')) ?>">See the menu</a></div>
<div class="facts d5" data-in><div><b><?= e($hoursFact[0]) ?></b><?= e($hoursFact[1]) ?></div><div><b><?= (int) $lead ?> minutes</b>Earliest pickup</div><div><b>Cash or GCash</b>Pay at the counter</div></div>
</div>
<div class="arch d2" data-in><img src="<?= e(asset('img/hero/golden-light-coffee-shop-920.jpg')) ?>" srcset="<?= e(asset('img/hero/golden-light-coffee-shop-920.jpg')) ?> 920w, <?= e(asset('img/hero/golden-light-coffee-shop.jpg')) ?> 1400w" sizes="(min-width: 1100px) 460px, 90vw" alt="Inside the café: sunlit tables and the coffee counter" width="460" height="575" fetchpriority="high">
<div class="badge"><img src="<?= e(asset('img/logo/badge-96.png')) ?>" alt="" width="48" height="56">Say hi to Tito</div></div>
</div></section>

<?php if (!empty($flash)): ?><div class="wrap"><div class="notice ok mt" role="status" id="added"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div></div><?php endif; ?>

<section class="section"><div class="wrap">
<div class="section-head"><h2>Order ahead in three steps</h2></div>
<ol class="steps">
<li><h3>Choose</h3><p class="muted">Pick your drinks and pastries, hot or iced, with any extras.</p></li>
<li><h3>Pick a time</h3><p class="muted">Choose when you'll come by, from <?= (int) $lead ?> minutes from now.</p></li>
<li><h3>Collect and pay</h3><p class="muted">Pay at the counter by cash or GCash. We'll show you when it's ready.</p></li>
</ol>
</div></section>

<?php if ($favourites !== []): ?>
<section class="section band"><div class="wrap">
<div class="section-head"><h2>Today's favourites</h2><a class="btn outline sm" href="<?= e(url('/menu')) ?>">Full menu</a></div>
<div class="bento favs">
<?php foreach ($favourites as $i => $p): $big = $i === 0; ?>
<article class="tile<?= $big ? ' big hero-tile' : '' ?><?= (int) $p['is_sold_out'] === 1 ? ' soldout' : '' ?>">
<div class="ph<?= $p['photo_crop'] === 'bottom' ? ' poster' : '' ?>"><?php if ($photo($p) !== ''): ?><img src="<?= e($photo($p)) ?>" alt="<?= e($p['name']) ?>" loading="lazy"><?php endif; ?></div>
<div class="bd"><h3><a class="item-link" href="<?= e(url(Menu::path($p))) ?>"><?= e($p['name']) ?></a></h3><p><?= e($p['description']) ?></p>
<div class="foot"><span class="price"><?= e(peso((int) $p['price'])) ?></span><?= View::partial('partials/add-button', ['p' => $p, 'ordering' => $ordering, 'tone' => $big ? 'light' : 'primary', 'back' => 'home']) ?></div></div>
</article>
<?php endforeach; ?>
</div>
</div></section>
<?php endif; ?>

<?php if ($takeHome !== []): ?>
<section class="section"><div class="wrap split even align-start">
<div><h2>Take T'TO home</h2><p class="lede">Three coffee roasts in 250 g bags, and four teas in boxes of ten bags.</p>
<div class="arch square-arch"><img src="<?= e(asset('img/hero/artisanal-coffee-trio-with-pouring-espresso-800.jpg')) ?>" alt="Espresso pouring into a cup beside iced coffees" loading="lazy"></div></div>
<ul class="board">
<?php foreach ($takeHome as $p): ?>
<li class="item<?= (int) $p['is_sold_out'] === 1 ? ' soldout' : '' ?>"><div class="thumb"><?php if ($p['photo_path']): ?><img src="<?= e(thumb_url((string) $p['photo_path'])) ?>" alt="" loading="lazy" width="88" height="106"><?php endif; ?></div>
<div><div class="top"><h3><a class="item-link" href="<?= e(url(Menu::path($p))) ?>"><?= e($p['name']) ?></a></h3><span class="leader" aria-hidden="true"></span><span class="price"><?= e(peso((int) $p['price'])) ?></span></div>
<p class="desc"><?= e($p['description']) ?></p>
<div class="row"><?= View::partial('partials/add-button', ['p' => $p, 'ordering' => $ordering, 'tone' => 'primary', 'back' => 'home']) ?></div></div></li>
<?php endforeach; ?>
</ul>
</div></section>
<?php endif; ?>

<section class="section band"><div class="wrap split even align-center">
<div><h2>Come say hello</h2>
<p class="lede"><?= e(Details::address()) ?><?php if (Details::areSamples()): ?> <span class="sample">Sample address</span><?php endif; ?></p>
<p><?= e(Details::sameEveryDay($week) ? 'Open daily, ' . Hours::label(reset($week)['opens_at']) . ' to ' . Hours::label(reset($week)['closes_at']) . '.' : Details::hoursLine($week) . '.') ?> Last online order <?= e(Details::lastOnlineOrder($week)) ?>.</p>
<a class="btn primary" href="<?= e(url('/visit')) ?>"><?= icon('pin') ?>Directions and hours</a></div>
<div class="tile lifted"><div class="ph wide"><img src="<?= e(asset('img/hero/cozy-cafe-drinks-in-sunlight-800.jpg')) ?>" alt="Coffee drinks on a sunlit café table" loading="lazy"></div></div>
</div></section>
