<?php
/** @var list<array{category: array<string,mixed>, items: list<array<string,mixed>>}> $groups @var list<array<string,mixed>> $extras @var array $ordering */
defined('TTO_PUBLIC') || exit;
use Tto\Menu\Menu;
use Tto\Auth\Csrf;

$extraText = implode(', ', array_map(static fn ($x) => mb_strtolower($x['name']) . ' +' . peso((int) $x['price']), array_filter($extras, static fn ($x) => (int) $x['is_active'] === 1)));
?>
<section class="section tight"><div class="wrap"><h1>Our menu</h1>
<?php if (!empty($flash)): ?><div class="notice ok mb" role="status" id="added"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<?php if (!$ordering['accepting']): ?><div class="notice <?= $ordering['state'] === 'paused' ? 'paused' : 'closed' ?> mb" role="status"><?= icon($ordering['state'] === 'paused' ? 'pause' : 'clock') ?><span><?= e($ordering['message']) ?></span></div><?php endif; ?>
<p class="lede">Everything is available for pickup. Prices in Philippine pesos. Items marked sold out are back tomorrow.</p></div></section>
<nav class="cat-nav" aria-label="Menu sections"><div class="wrap">
<?php foreach ($groups as $i => $g): ?><a href="#<?= e($g['category']['slug']) ?>"<?= $i === 0 ? ' class="on"' : '' ?>><?= e($g['category']['name']) ?></a><?php endforeach; ?>
</div></nav>
<?php foreach ($groups as $i => $g): $c = $g['category']; ?>
<section class="menu-cat<?= $i % 2 === 1 ? ' band' : '' ?>" id="<?= e($c['slug']) ?>"><div class="wrap">
<h2><?= e($c['name']) ?> <span class="count"><?= $c['note'] !== null && $c['note'] !== '' ? e($c['note']) : e(count($g['items']) . ' items') ?></span></h2>
<?php if ($c['slug'] === 'drinks'): ?><p class="muted small">One size. Hot or iced at the same price.<?= $extraText !== '' ? ' Extras for coffee and matcha drinks: ' . e($extraText) . '.' : '' ?></p><?php endif; ?>
<ul class="board two">
<?php foreach ($g['items'] as $p): $sold = (int) $p['is_sold_out'] === 1; ?>
<li class="item<?= $sold ? ' soldout' : '' ?>"><div class="thumb<?= $p['photo_crop'] === 'bottom' ? ' poster' : '' ?>"><?php if ($p['photo_path']): ?><img src="<?= e(url($p['photo_path'])) ?>" alt="" loading="lazy" width="88" height="106"><?php endif; ?></div>
<div><div class="top"><h3><?= e($p['name']) ?></h3><span class="leader" aria-hidden="true"></span><span class="price"><?= e(peso((int) $p['price'])) ?></span></div>
<p class="desc"><?= e($p['description']) ?></p>
<div class="row"><?php $chips = Menu::chips($p); if ($chips): ?><div class="chips"><?php foreach ($chips as $ch): ?><span class="chip"><?= e($ch) ?></span><?php endforeach; ?></div><?php endif; ?>
<?php if ($sold): ?><span class="soldout-tag">Sold out today</span>
<?php elseif (!$ordering['accepting']): ?><button class="btn primary sm" type="button" disabled aria-label="Add <?= e($p['name']) ?>: online ordering is <?= $ordering['state'] === 'paused' ? 'paused' : 'closed' ?>">Add</button>
<?php elseif (count($chips) > 1 || $p['extra_ids'] !== []): ?><a class="btn primary sm" href="<?= e(url('/order') . '?item=' . (int) $p['id']) ?>" aria-label="Choose options and add <?= e($p['name']) ?>">Add</a>
<?php else: ?><form method="post" action="<?= e(url('/cart/add')) ?>" data-ajax-add><?= Csrf::field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="back" value="menu"><button class="btn primary sm add" type="submit" data-add aria-label="Add <?= e($p['name']) ?> to your order"><span class="label">Add</span><span class="done"><?= icon('check') ?>Added</span></button></form>
<?php endif; ?></div></div></li>
<?php endforeach; ?>
</ul></div></section>
<?php endforeach; ?>
