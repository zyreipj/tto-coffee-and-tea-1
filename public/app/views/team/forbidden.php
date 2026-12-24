<?php defined('TTO_PUBLIC') || exit; ?>
<div class="panel empty-state">
<?= icon('alert', 'icon icon-lg') ?>
<h1 class="h-md">Your role can't open this page</h1>
<p class="muted">Ask the owner if you need it for your work.</p>
<a class="btn primary" href="<?= e(url(\Tto\Auth\Auth::home())) ?>">Go to your screen</a>
</div>
