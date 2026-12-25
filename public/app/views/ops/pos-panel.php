<?php
/** The order being built, or one item's choices. Also sent on its own to ops.js. @var array $cart @var ?array $item @var ?string $error */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Cart;
use Tto\View\View;
?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if ($item !== null): $temps = Cart::temperatures($item); ?>
<h2 id="pos-order-h" class="h-md" tabindex="-1"><?= e($item['name']) ?> <span class="muted small"><?= e(peso((int) $item['price'])) ?></span></h2>
<form method="post" action="<?= e(url('/pos/cart/add')) ?>" data-pos-form><?= Csrf::field() ?>
<input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
<?php if (count($temps) > 1): ?><fieldset class="plain mb"><legend class="legend"><?= e(ucfirst(implode(' or ', $temps))) ?></legend><div class="seg seg-radio"><?php foreach ($temps as $t): ?><label><input class="sr-check" type="radio" name="temperature" value="<?= e($t) ?>" required><?= e(ucfirst($t)) ?></label><?php endforeach; ?></div></fieldset><?php endif; ?>
<?php if ($item['extras']): ?><fieldset class="plain mb"><legend class="legend">Extras</legend><div class="toggles"><?php foreach ($item['extras'] as $x): ?><label class="tg"><input class="sr-check" type="checkbox" name="extras[]" value="<?= (int) $x['id'] ?>"><span class="box"><?= icon('check') ?></span><?= e($x['name']) ?> +<?= e(peso((int) $x['price'])) ?></label><?php endforeach; ?></div></fieldset><?php endif; ?>
<div class="field"><label for="pos-qty">Quantity</label><input id="pos-qty" name="quantity" type="number" inputmode="numeric" min="1" max="<?= Cart::MAX_QTY ?>" value="1"></div>
<div class="field"><label for="pos-note">Note <span class="muted small">(optional)</span></label><input id="pos-note" name="note" maxlength="<?= Cart::MAX_NOTE ?>" autocomplete="off"></div>
<div class="actions"><button class="btn primary" type="submit">Add to order</button><a class="btn quiet" href="<?= e(url('/pos')) ?>" data-pos-item>Back</a></div>
</form>
<?php else: ?>
<h2 id="pos-order-h" class="h-md">Current order</h2>
<?php if ($cart['lines'] === []): ?><div class="empty-state"><?= icon('bag', 'icon icon-lg') ?><p class="muted no-mb">Tap an item to start.</p></div>
<?php else: ?>
<?php foreach ($cart['lines'] as $l): $bits = array_merge($l['temperature'] ? [$l['temperature']] : [], array_map(static fn ($x) => mb_strtolower((string) $x['name']), $l['extras'])); ?>
<div class="line<?= $l['problem'] ? ' line-problem' : '' ?>"><div><b><?= e($l['name']) ?></b>
<?php if ($bits): ?><div class="muted small"><?= e(ucfirst(implode(', ', $bits))) ?></div><?php endif; ?><?php if ($l['note'] !== ''): ?><div class="muted small">Note: “<?= e($l['note']) ?>”</div><?php endif; ?><?php if ($l['problem']): ?><div class="err-msg"><?= e($l['problem']) ?></div><?php endif; ?>
<div class="pos-qty"><?php foreach ([[-1, 'minus', $l['quantity'] === 1 ? 'Remove' : 'One less'], [1, 'plus', 'One more']] as $i => [$by, $ic, $say]): ?><?php if ($i === 1): ?><span><span class="sr">Quantity </span><?= (int) $l['quantity'] ?></span><?php endif; ?><form method="post" action="<?= e(url('/pos/cart/update')) ?>" data-pos-form><?= Csrf::field() ?><input type="hidden" name="key" value="<?= e((string) $l['key']) ?>"><input type="hidden" name="quantity" value="<?= (int) $l['quantity'] + $by ?>"><button type="submit" aria-label="<?= e($say . ': ' . $l['name']) ?>"<?= $by === 1 && $l['quantity'] >= Cart::MAX_QTY ? ' disabled' : '' ?>><?= icon($ic) ?></button></form><?php endforeach; ?></div></div>
<span><?= e(peso((int) $l['line_total'])) ?></span></div>
<?php endforeach; ?>
<?= View::partial('partials/reward-line', ['reward' => $cart['reward'], 'discount' => (int) $cart['discount'], 'remove' => '/pos/reward', 'from' => 'panel']) ?>
<div class="total"><span>Total</span><span><?= e(peso((int) $cart['total'])) ?></span></div>
<div class="actions mt"><?php if ($cart['problems'] === []): ?><a class="btn primary pos-pay-btn" href="<?= e(url('/pos/pay')) ?>"><?= $cart['total'] === 0 ? 'Nothing to pay' : 'Pay ' . e(peso((int) $cart['total'])) ?></a><?php endif; ?>
<form method="post" action="<?= e(url('/pos/cart/clear')) ?>" data-pos-form><?= Csrf::field() ?><button class="btn quiet sm" type="submit">Clear order</button></form></div>
<?php endif; ?>
<?php endif; ?>
