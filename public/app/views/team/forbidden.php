<?php defined('TTO_PUBLIC') || exit; ?>
<div class="panel empty-state">
<?= icon('alert', 'icon icon-lg') ?>
<h1 class="h-md">This page is for the café owner</h1>
<p class="muted">Your account can use the order screen, mark items sold out and pause ordering. Ask the owner if you need something changed.</p>
<a class="btn primary" href="<?= e(url('/staff')) ?>">Go to orders</a>
</div>
