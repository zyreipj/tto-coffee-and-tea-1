<?php
/** About (approved design: about). Text written by CONSTNTDEV and approved by the client (docs/CONTENT-DRAFTS.md). */
defined('TTO_PUBLIC') || exit;
?>
<section class="hero on-dark"><div class="wrap">
<div>
<h1 data-in class="d0">Meet T'TO</h1>
<p class="tagline d1" data-in>A neighbourhood café in Santa Rosa, Laguna, since 2021</p>
<p class="intro d2" data-in>We serve espresso drinks, matcha, tea and freshly baked pastries to the neighbours, students, workers and families who stop by every day.</p>
<div class="actions d3" data-in><a class="btn light" href="<?= e(url('/order')) ?>"><?= icon('bag') ?>Order for pickup</a><a class="btn outline" href="<?= e(url('/menu')) ?>">See the menu</a></div>
</div>
<div class="arch mascot-arch d1" data-in><img src="<?= e(asset('img/logo/badge-760.jpg')) ?>" alt="Tito, the T'TO mascot, in his black hat with a cup of coffee" width="380" height="443" fetchpriority="high"></div>
</div></section>

<section class="section"><div class="wrap split even align-center">
<div><h2>Say hi to Tito</h2>
<p class="lede">Our moustached uncle in the black hat says it best: come in, slow down, and enjoy something good.</p>
<p>Prefer to order ahead? You can now order online and pick up at the counter. Your order will be waiting when you arrive.</p></div>
<div class="tile lifted"><div class="ph"><img src="<?= e(asset('img/hero/cropped-from-collage/panel-04.jpg')) ?>" alt="The café interior" loading="lazy"></div></div>
</div></section>

<section class="section band"><div class="wrap">
<div class="section-head"><h2>What we serve</h2></div>
<div class="bento three">
<article class="tile"><div class="ph"><img src="<?= e(asset('img/menu/classic-spanish-latte-with-cinnamon-foam.jpg')) ?>" alt="" loading="lazy"></div><div class="bd"><h3>Coffee drinks</h3><p>Spanish latte, macchiato, mocha, cold brew and more.</p></div></article>
<article class="tile"><div class="ph"><img src="<?= e(asset('img/menu/layered-iced-matcha-latte.jpg')) ?>" alt="" loading="lazy"></div><div class="bd"><h3>Matcha and tea</h3><p>Matcha lattes and our Honey Citrus Tea.</p></div></article>
<article class="tile"><div class="ph poster"><img src="<?= e(asset('img/menu/classic-cinnamon-roll-cafe-advertisement.jpg')) ?>" alt="" loading="lazy"></div><div class="bd"><h3>Pastries</h3><p>Croissants, cinnamon rolls, cheesecake and cookies.</p></div></article>
</div>
</div></section>
