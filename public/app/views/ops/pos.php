<?php
/** @var list<array> $groups */
defined('TTO_PUBLIC') || exit;
?>
<div class="pos">
<section aria-labelledby="pos-h">
<h1 id="pos-h" class="sr">POS</h1>
<nav class="pos-cats" aria-label="Menu groups"><?php foreach ($groups as $g): ?><a href="#g-<?= (int) $g['category']['id'] ?>"><?= e($g['category']['name']) ?></a><?php endforeach; ?></nav>
<?php if ($groups === []): ?><div class="panel empty-state"><?= icon('cup', 'icon icon-lg') ?><h2 class="h-md">Nothing on the menu</h2><p class="muted no-mb">Items the owner shows on the menu appear here.</p></div><?php endif; ?>
<?php foreach ($groups as $g): ?>
<h2 class="h-md pos-group" id="g-<?= (int) $g['category']['id'] ?>"><?= e($g['category']['name']) ?></h2>
<ul class="pos-grid">
<?php foreach ($g['items'] as $p): $sold = (int) $p['is_sold_out'] === 1; ?>
<li class="pos-item<?= $sold ? ' is-sold' : '' ?>"><b><?= e($p['name']) ?></b><span><?= e(peso((int) $p['price'])) ?><?php if ($sold): ?> <span class="pill cancelled">Sold out</span><?php endif; ?></span></li>
<?php endforeach; ?>
</ul>
<?php endforeach; ?>
</section>
<aside class="panel pos-order" aria-labelledby="pos-order-h">
<h2 id="pos-order-h" class="h-md">Current order</h2>
<div class="empty-state"><?= icon('bag', 'icon icon-lg') ?><p><b>Counter sales aren't ready yet.</b></p><p class="muted small">This screen shows today's menu and prices. Taking orders and payments here comes in a later phase.</p><a class="btn quiet sm" href="<?= e(url('/staff')) ?>">Go to online orders</a></div>
</aside>
</div>
