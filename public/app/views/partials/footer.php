<?php defined('TTO_PUBLIC') || exit;
use Tto\Cafe\Details;
$addr = Details::addressLines(); ?>
<footer class="site-footer"><div class="wrap">
<p class="big">See you at the counter.</p>
<div class="cols">
<div><h2 class="foot-h">T'TO Coffee and Tea</h2><p class="small">Your neighbourhood café in Santa Rosa, Laguna since 2021. Order ahead for pickup and pay when you collect.</p></div>
<div><h2 class="foot-h">Visit</h2><p class="small"><?= e($addr[0]) ?><?php if (isset($addr[1])): ?><br><?= e($addr[1]) ?><?php endif; ?><?php if (Details::areSamples()): ?> <span class="sample">Sample</span><?php endif; ?><br><?= e(Details::hoursLine()) ?><?php foreach (Details::socialLinks() as $label => $link): ?><br><a href="<?= e($link) ?>" rel="noopener" target="_blank"><?= e($label) ?><span class="sr"> (opens in a new tab)</span></a><?php endforeach; ?></p></div>
<div><h2 class="foot-h">Explore</h2><p class="small"><a href="<?= e(url('/menu')) ?>">Menu</a><br><a href="<?= e(url('/order')) ?>">Order for pickup</a><br><a href="<?= e(url('/about')) ?>">About</a><br><a href="<?= e(url('/visit')) ?>">Visit us</a><br><a href="<?= e(url('/account')) ?>">Your account</a><br><a href="<?= e(url('/privacy')) ?>">Privacy</a><br><a href="<?= e(url('/terms')) ?>">Terms</a><br><a href="<?= e(url('/order-policy')) ?>">Order policy</a></p></div>
</div>
<div class="fine">© <?= e(date('Y')) ?> T'TO Coffee and Tea. Concept project / demonstration business.<?php if (Details::areSamples()): ?> Café details shown are samples.<?php endif; ?></div>
</div></footer>
