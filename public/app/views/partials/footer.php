<?php defined('TTO_PUBLIC') || exit; ?>
<footer class="site-footer"><div class="wrap">
<p class="big">See you at the counter.</p>
<div class="cols">
<div><h4>T'TO Coffee and Tea</h4><p class="small">Your neighbourhood café in Santa Rosa, Laguna since 2021. Order ahead for pickup and pay when you collect.</p></div>
<div><h4>Visit</h4><p class="small">Sample St., Brgy. Sample<br>Santa Rosa, Laguna <span class="sample">Sample</span><br>Daily, 7:00 AM to 9:00 PM</p></div>
<div><h4>Explore</h4><p class="small"><a href="<?= e(url('/menu')) ?>">Menu</a><br><a href="<?= e(url('/order')) ?>">Order for pickup</a><br><a href="<?= e(url('/about')) ?>">About</a><br><a href="<?= e(url('/visit')) ?>">Visit us</a></p></div>
</div>
<div class="fine">© <?= e(date('Y')) ?> T'TO Coffee and Tea. Concept project / demonstration business. Café details shown are samples.</div>
</div></footer>
