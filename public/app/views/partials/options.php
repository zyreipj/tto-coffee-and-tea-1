<?php
/**
 * The choices for one item, and Add to order.
 * @var array<string,mixed> $p product row @var list<string> $temps @var list<array<string,mixed>> $extras offered now
 */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Cart;

$tempLabel = ['hot' => 'Hot', 'iced' => 'Iced', 'blended' => 'Blended'];
?>
<form method="post" action="<?= e(url('/cart/add')) ?>" class="configure" data-configure data-base="<?= (int) $p['price'] ?>"><?= Csrf::field() ?>
<input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
<?php if (count($temps) > 1): ?>
<fieldset class="plain"><legend class="legend"><?= e(ucfirst(implode(' or ', $temps))) ?></legend><div class="seg seg-radio" role="radiogroup">
<?php foreach ($temps as $i => $t): ?><label><input class="sr-check" type="radio" name="temperature" value="<?= e($t) ?>"<?= $i === 0 ? ' checked' : '' ?>><?= e($tempLabel[$t]) ?></label><?php endforeach; ?>
</div></fieldset>
<?php elseif (count($temps) === 1): ?>
<input type="hidden" name="temperature" value="<?= e($temps[0]) ?>">
<?php endif; ?>
<?php if ($extras): ?>
<fieldset class="plain"><legend class="legend">Extras <span class="muted small">(optional)</span></legend><div class="toggles">
<?php foreach ($extras as $x): ?><label class="tg"><input class="sr-check" type="checkbox" name="extras[]" value="<?= (int) $x['id'] ?>" data-price="<?= (int) $x['price'] ?>"><span class="box"><?= icon('check') ?></span><?= e($x['name']) ?> +<?= e(peso((int) $x['price'])) ?></label><?php endforeach; ?>
</div></fieldset>
<?php endif; ?>
<div class="field"><label for="note1">Note for this item <span class="muted small">(optional)</span></label><input id="note1" name="note" maxlength="<?= Cart::MAX_NOTE ?>"<?= $temps ? ' placeholder="Less ice, please"' : '' ?>></div>
<div class="add-row"><div class="qty" data-qty><button type="button" aria-label="One less" data-step="-1"><?= icon('minus') ?></button><label class="sr" for="qty1">Quantity</label><input id="qty1" name="quantity" type="number" inputmode="numeric" min="1" max="<?= Cart::MAX_QTY ?>" value="1"><button type="button" aria-label="One more" data-step="1"><?= icon('plus') ?></button></div>
<button class="btn primary" type="submit"><span data-add-label>Add to order, <?= e(peso((int) $p['price'])) ?></span></button></div>
</form>
