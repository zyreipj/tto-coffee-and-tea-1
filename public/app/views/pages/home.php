<?php
defined('TTO_PUBLIC') || exit;
$status = \Tto\Cafe\Status::now();
$chipClass = $status['state'] === 'open' ? '' : ' ' . $status['state'];
?>
<section class="hero on-dark"><div class="wrap">
<div>
<div data-in class="d0"><span class="status-chip<?= e($chipClass) ?>"><span class="pulse" aria-hidden="true"></span><?= e($status['label']) ?></span></div>
<h1 data-in class="d1"><span class="ln">Your</span><span class="ln">neighbourhood</span><span class="ln">café.</span></h1>
<p class="tagline d2" data-in>Coffee, tea and pastries in Santa Rosa since 2021</p>
<p class="intro d3" data-in>Good coffee, comforting tea and freshly baked pastries, made with care at T'TO. See what's on today and order ahead. Your order will be waiting when you arrive.</p>
<div class="actions d4" data-in><a class="btn light" href="<?= e(url('/order')) ?>"><?= icon('bag') ?>Order for pickup</a><a class="btn outline" href="<?= e(url('/menu')) ?>">See the menu</a></div>
<div class="facts d5" data-in><div><b>7 AM to 9 PM</b>Open daily</div><div><b>15 minutes</b>Earliest pickup</div><div><b>Cash or GCash</b>Pay at the counter</div></div>
</div>
<div class="arch d2" data-in><img src="<?= e(asset('img/hero/golden-light-coffee-shop.jpg')) ?>" alt="Inside the café: sunlit tables and the coffee counter" width="460" height="575">
<div class="badge"><img src="<?= e(asset('img/logo/french-style-coffee-uncle-cafe-badge.png')) ?>" alt="">Say hi to Tito</div></div>
</div></section>
