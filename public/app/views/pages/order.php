<?php
/**
 * @var array{lines: list<array>, total:int, problems: list<string>} $cart
 * @var ?array $item @var ?string $itemError @var list<array{value:string,label:string}> $slots
 * @var array $ordering (Tto\Cafe\Ordering::state)
 * @var array<string,string> $errors @var array<string,string> $old @var string $checkoutKey @var ?array $flash
 */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Cart;

$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . e($f) . '-err"' : '';
$open = $ordering['accepting'] && $slots !== [];
$tempLabel = ['hot' => 'Hot', 'iced' => 'Iced', 'blended' => 'Blended'];
$describe = static function (array $l) use ($tempLabel): string {
    $bits = [];
    if ($l['temperature']) {
        $bits[] = $tempLabel[$l['temperature']];
    }
    foreach ($l['extras'] as $x) {
        $bits[] = mb_strtolower($x['name']);
    }
    $s = $bits ? ucfirst(implode(', ', $bits)) : '';
    if ($l['note'] !== '') {
        $s .= ($s !== '' ? '. ' : '') . 'Note: “' . $l['note'] . '”';
    }
    return $s;
};
?>
<section class="section tight"><div class="wrap"><h1>Your order</h1>
<?php if ($open): ?>
<div class="notice ok" role="status"><?= icon('clock') ?><span><?= e($ordering['message']) ?></span></div>
<?php elseif ($ordering['state'] === 'paused'): ?>
<div class="notice paused" role="status"><?= icon('pause') ?><span><?= e($ordering['message']) ?></span></div>
<?php else: ?>
<div class="notice closed" role="status"><?= icon('clock') ?><span><?= e($ordering['message']) ?></span></div>
<?php endif; ?>
<?php if (!empty($flash)): ?><div class="notice ok mt" role="status"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>

<div class="split mt-lg">
<?php if ($item !== null): ?>
<div class="panel">
<div class="item-head"><div class="thumb<?= $item['photo_crop'] === 'bottom' ? ' poster' : '' ?>"><?php if ($item['photo_path']): ?><img src="<?= e(thumb_url((string) $item['photo_path'])) ?>" alt="" width="88" height="106"><?php endif; ?></div>
<div class="item-head-text"><h2 class="h-md"><?= e($item['name']) ?></h2><p class="muted small no-mb"><?= e($item['description']) ?></p><span class="price"><?= e(peso((int) $item['price'])) ?></span></div></div>
<hr class="rule">
<?php if ($itemError): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($itemError) ?></span></div><?php endif; ?>
<?php if ((int) $item['is_sold_out'] === 1): ?>
<div class="notice closed" role="status"><?= icon('alert') ?><span><?= e($item['name']) ?> is sold out today. It's back tomorrow.</span></div>
<?php elseif (!$open): ?>
<p class="muted">You can order this when online ordering opens again.</p>
<?php else: ?>
<form method="post" action="<?= e(url('/cart/add')) ?>" class="configure" data-configure data-base="<?= (int) $item['price'] ?>"><?= Csrf::field() ?>
<input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
<?php if (count($item['temps']) > 1): ?>
<fieldset class="plain"><legend class="legend">Hot or iced</legend><div class="seg seg-radio" role="radiogroup">
<?php foreach ($item['temps'] as $i => $t): ?><label><input class="sr-check" type="radio" name="temperature" value="<?= e($t) ?>"<?= $i === 0 ? ' checked' : '' ?>><?= e($tempLabel[$t]) ?></label><?php endforeach; ?>
</div></fieldset>
<?php elseif (count($item['temps']) === 1): ?>
<input type="hidden" name="temperature" value="<?= e($item['temps'][0]) ?>"><p class="small"><span class="chip"><?= e($tempLabel[$item['temps'][0]] . ($item['temps'][0] === 'blended' ? '' : ' only')) ?></span></p>
<?php endif; ?>
<?php if ($item['extras']): ?>
<fieldset class="plain"><legend class="legend">Extras <span class="muted small">(optional)</span></legend><div class="toggles">
<?php foreach ($item['extras'] as $x): ?><label class="tg"><input class="sr-check" type="checkbox" name="extras[]" value="<?= (int) $x['id'] ?>" data-price="<?= (int) $x['price'] ?>"><span class="box"><?= icon('check') ?></span><?= e($x['name']) ?> +<?= e(peso((int) $x['price'])) ?></label><?php endforeach; ?>
</div></fieldset>
<?php endif; ?>
<div class="field"><label for="note1">Note for this item <span class="muted small">(optional)</span></label><input id="note1" name="note" maxlength="<?= Cart::MAX_NOTE ?>" placeholder="Less ice, please"></div>
<div class="add-row"><div class="qty" data-qty><button type="button" aria-label="One less" data-step="-1"><?= icon('minus') ?></button><label class="sr" for="qty1">Quantity</label><input id="qty1" name="quantity" type="number" inputmode="numeric" min="1" max="<?= Cart::MAX_QTY ?>" value="1"><button type="button" aria-label="One more" data-step="1"><?= icon('plus') ?></button></div>
<button class="btn primary" type="submit"><span data-add-label>Add to order, <?= e(peso((int) $item['price'])) ?></span></button></div>
</form>
<?php endif; ?>
<p class="mt small"><a href="<?= e(url('/menu')) ?>">Back to the menu</a></p>
</div>
<?php elseif ($cart['lines'] === []): ?>
<div class="panel">
<h2 class="h-md">Add from the menu</h2>
<p class="muted">Choose drinks and pastries on the menu. Drinks let you pick hot or iced and extras.</p>
<a class="btn outline" href="<?= e(url('/menu')) ?>">See the menu</a>
</div>
<?php endif; ?>

<aside class="panel" aria-labelledby="sum-h">
<div class="sum-head"><h2 id="sum-h" class="h-md">Summary</h2><?php if ($cart['lines'] !== []): ?><a class="small" href="<?= e(url('/menu')) ?>">Add more</a><?php endif; ?></div>
<?php if ($cart['lines'] === []): ?>
<p class="muted">Your order is empty.</p>
<?php else: ?>
<?php foreach ($cart['lines'] as $l): ?>
<div class="line<?= $l['problem'] ? ' line-problem' : '' ?>"><div><b><?= e($l['name']) ?></b><?php $d = $describe($l); if ($d !== ''): ?><div class="muted xs"><?= e($d) ?></div><?php endif; ?>
<?php if ($l['problem']): ?><div class="err-msg"><?= icon('alert') ?><?= e($l['problem']) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('/cart/update')) ?>" class="line-qty"><?= Csrf::field() ?><input type="hidden" name="key" value="<?= e($l['key']) ?>">
<button class="mini-step" type="submit" name="quantity" value="<?= (int) $l['quantity'] - 1 ?>" aria-label="One less <?= e($l['name']) ?>"><?= icon('minus') ?></button><span class="q"><?= (int) $l['quantity'] ?> ×</span><button class="mini-step" type="submit" name="quantity" value="<?= min(Cart::MAX_QTY, (int) $l['quantity'] + 1) ?>" aria-label="One more <?= e($l['name']) ?>"><?= icon('plus') ?></button><button class="link-muted" type="submit" name="quantity" value="0">Remove</button></form>
</div><span><?= e(peso((int) $l['line_total'])) ?></span></div>
<?php endforeach; ?>
<div class="total"><span>Total</span><span><?= e(peso((int) $cart['total'])) ?></span></div>
<p class="muted xs mt cash-line"><?= icon('cash') ?>Pay when you pick up: cash or GCash.</p>
<?php endif; ?>

<?php if ($cart['lines'] !== [] && $open): ?>
<hr class="rule">
<?php if (isset($errors['form'])): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('/order')) ?>" novalidate data-checkout><?= Csrf::field() ?>
<input type="hidden" name="checkout_key" value="<?= e($checkoutKey) ?>">
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="nm">Your name</label><input id="nm" name="name" value="<?= e($old['name'] ?? '') ?>" autocomplete="name" maxlength="60"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['phone']) ? ' err' : '' ?>"><label for="ph">Mobile number</label><input id="ph" name="phone" value="<?= e($old['phone_raw'] ?? '') ?>" inputmode="tel" autocomplete="tel" placeholder="0917 123 4567"<?= $aria('phone') ?> required><?= $err('phone') ?></div>
<div class="field<?= isset($errors['pickup']) ? ' err' : '' ?>"><label for="tm">Pickup time</label><select id="tm" name="pickup"<?= $aria('pickup') ?>>
<?php foreach ($slots as $s): ?><option value="<?= e($s['value']) ?>"<?= ($old['pickup'] ?? '') === $s['value'] ? ' selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?>
</select><?= $err('pickup') ?></div>
<div class="field<?= isset($errors['note']) ? ' err' : '' ?>"><label for="on">Note for the café <span class="muted small">(optional)</span></label><textarea id="on" name="note" maxlength="200"<?= $aria('note') ?>><?= e($old['note'] ?? '') ?></textarea><?= $err('note') ?></div>
<p class="hint">We use your name and phone number only to prepare your order and contact you about it. <a href="<?= e(url('/privacy')) ?>">Privacy</a></p>
<p class="hint"><?php if ($signedIn): ?>This order will be saved to your account.<?php else: ?>Have an account? <a href="<?= e(url('/account/login?next=/order')) ?>">Sign in</a> to save this order to it.<?php endif; ?></p>
<button class="btn primary block" type="submit" data-send>Send order</button>
</form>
<?php endif; ?>
</aside>
</div></div></section>
