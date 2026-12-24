<?php
/** @var list<array{category: array<string,mixed>, items: list<array<string,mixed>>}> $groups @var list<array<string,mixed>> $extras @var array $ordering */
defined('TTO_PUBLIC') || exit;
use Tto\Menu\Menu;
use Tto\Auth\Csrf;

// "Extras for most items: oat milk +₱30." Only extras that an item in this group offers.
$extrasIn = static function (array $items) use ($extras): string {
    $offered = array_unique(array_merge([], ...array_column($items, 'extra_ids')));
    $with = count(array_filter($items, static fn ($p) => $p['extra_ids'] !== []));
    $list = array_map(static fn ($x) => mb_strtolower($x['name']) . ' +' . peso((int) $x['price']), array_filter($extras, static fn ($x) => in_array((int) $x['id'], $offered, true)));
    return $list === [] ? '' : ($with === count($items) ? 'Extras: ' : 'Extras for some items: ') . implode(', ', $list) . '.';
};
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
<?php $extraText = $extrasIn($g['items']); if ($c['intro'] !== '' || $extraText !== ''): ?><p class="muted small"><?= e(trim($c['intro'] . ($extraText !== '' ? ' ' . $extraText : ''))) ?></p><?php endif; ?>
<ul class="board two">
<?php foreach ($g['items'] as $p): $sold = (int) $p['is_sold_out'] === 1; ?>
<li class="item<?= $sold ? ' soldout' : '' ?>"><div class="thumb<?= $p['photo_crop'] === 'bottom' ? ' poster' : '' ?>"><?php if ($p['photo_path']): ?><img src="<?= e(thumb_url((string) $p['photo_path'])) ?>" alt="" loading="lazy" width="88" height="106"><?php endif; ?></div>
<div><div class="top"><h3><a class="item-link" href="<?= e(url(Menu::path($p))) ?>"><?= e($p['name']) ?></a></h3><span class="leader" aria-hidden="true"></span><span class="price"><?= e(peso((int) $p['price'])) ?></span></div>
<p class="desc"><?= e($p['description']) ?></p>
<div class="row"><?php $chips = Menu::chips($p); if ($chips): ?><div class="chips"><?php foreach ($chips as $ch): ?><span class="chip"><?= e($ch) ?></span><?php endforeach; ?></div><?php endif; ?>
<?= \Tto\View\View::partial('partials/add-button', ['p' => $p, 'ordering' => $ordering, 'tone' => 'primary', 'back' => 'menu']) ?></div></div></li>
<?php endforeach; ?>
</ul></div></section>
<?php endforeach; ?>
