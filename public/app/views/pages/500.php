<?php /** @var ?string $detail */ defined('TTO_PUBLIC') || exit; ?>
<section class="section"><div class="wrap narrow-center">
<div class="arch badge-arch"><img src="<?= e(asset('img/logo/french-style-coffee-uncle-cafe-badge.png')) ?>" alt=""></div>
<h1>Something went wrong on our side</h1>
<p class="muted">Please try again in a moment. If it keeps happening, call the café: (sample) 0000 000 0000.</p>
<?php if (!empty($detail)): ?><p class="small"><code><?= e($detail) ?></code></p><?php endif; ?>
<div class="actions center"><a class="btn primary" href="<?= e(url('/')) ?>">Home</a></div>
</div></section>
