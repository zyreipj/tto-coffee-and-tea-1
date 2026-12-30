<?php
/** @var list<array> $groups @var ?array $item @var array $cart @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Cart;
use Tto\View\View;
?>
<?= View::partial('ops/pos-nav', ['posTab' => $posTab, 'flash' => $flash]) ?>
<div class="pos">
<section aria-labelledby="pos-h">
<h1 id="pos-h" class="sr">POS</h1>
<?php if ($groups === []): ?><div class="panel empty-state"><?= icon('cup', 'icon icon-lg') ?><h2 class="h-md">Nothing on the menu</h2><p class="muted no-mb">Items the owner shows on the menu appear here.</p></div><?php else: ?>
<div class="field pos-search" data-pos-search hidden><label for="pos-q">Find an item</label><input id="pos-q" type="search" autocomplete="off"></div>
<nav class="pos-cats" aria-label="Menu groups"><?php foreach ($groups as $g): ?><a href="#g-<?= (int) $g['category']['id'] ?>"><?= e($g['category']['name']) ?></a><?php endforeach; ?></nav>
<p class="muted" data-pos-none role="status" hidden>No item has that name.</p>
<?php endif; ?>
<?php foreach ($groups as $g): ?>
<div data-pos-group>
<h2 class="h-md pos-group" id="g-<?= (int) $g['category']['id'] ?>"><?= e($g['category']['name']) ?></h2>
<ul class="pos-grid">
<?php foreach ($g['items'] as $p): $id = (int) $p['id']; $sold = (int) $p['is_sold_out'] === 1; $inner = '<b>' . e($p['name']) . '</b><span>' . e(peso((int) $p['price'])) . ($sold ? ' <span class="pill cancelled">Sold out</span>' : '') . '</span>'; ?>
<li class="pos-item<?= $sold ? ' is-sold' : '' ?>" data-name="<?= e(slug((string) $p['name'])) ?>">
<?php if ($sold): ?><div class="pos-tap"><?= $inner ?></div>
<?php elseif ($p['extra_ids'] !== [] || count(Cart::temperatures($p)) > 1): ?><a class="pos-tap" href="<?= e(url('/pos') . '?item=' . $id) ?>#pos-order" data-pos-item><?= $inner ?></a>
<?php else: ?><form method="post" action="<?= e(url('/pos/cart/add')) ?>" data-pos-form><?= Csrf::field() ?><input type="hidden" name="product_id" value="<?= $id ?>"><button class="pos-tap" type="submit"><?= $inner ?></button></form>
<?php endif; ?></li>
<?php endforeach; ?>
</ul>
</div>
<?php endforeach; ?>
</section>
<aside class="panel pos-order" id="pos-order" aria-labelledby="pos-order-h" data-pos-panel="<?= e(url('/pos')) ?>"><?= View::partial('ops/pos-panel', ['cart' => $cart, 'item' => $item, 'error' => null]) ?></aside>
</div>
<p class="sr" role="status" data-pos-say></p>
