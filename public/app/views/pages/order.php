<?php
/**
 * @var array{lines: list<array>, total:int, problems: list<string>} $cart
 * @var ?array<string,mixed> $sent the order this visitor sent a moment ago, while the cart is empty
 * @var list<string> $changes what changed since the page the customer sent
 * @var ?string $itemError why an item that is no longer on the menu couldn't be added @var list<array{value:string,label:string}> $slots
 * @var array $ordering (Tto\Cafe\Ordering::state)
 * @var array<string,string> $errors @var array<string,string> $old @var string $checkoutKey @var ?array $flash @var int $points this order would give a signed-in customer
 * @var list<array{campaign:string, coming:int}> $stickers this order would give @var list<array> $cards full sticker cards to use, while no reward is on the order
 * @var list<array> $rewards the ones this customer has enough points for, while none is on the order
 */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\Order\Cart;
use Tto\View\View;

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
<?php if ($itemError): ?><div class="notice error mt" role="alert"><?= icon('alert') ?><span><?= e($itemError) ?></span></div><?php endif; ?>
<?php if (!empty($flash)): $bad = $flash['kind'] === 'error'; ?><div class="notice <?= $bad ? 'error' : 'ok' ?> mt" role="status"><?= icon($bad ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<?php if ($sent !== null): ?><div class="notice ok mt" role="status"><?= icon('check') ?><span>Your order <?= e((string) $sent['order_number']) ?> was sent at <?= e((new DateTimeImmutable((string) $sent['created_at']))->format('g:i A')) ?>. <a href="<?= e(url('/order/' . $sent['public_token'])) ?>">See your order</a></span></div><?php endif; ?>

<div class="split mt-lg">
<?php if ($cart['lines'] === []): ?>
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
<?= View::partial('partials/reward-line', ['reward' => $cart['reward'], 'discount' => (int) $cart['discount'], 'remove' => '/account/rewards/use']) ?>
<div class="total"><span>Total</span><span><?= e(peso((int) $cart['total'])) ?></span></div>
<p class="muted xs mt cash-line"><?= icon('cash') ?><?= $cart['total'] === 0 ? 'Nothing to pay. Your reward covers this order.' : 'Pay when you pick up: cash or GCash.' ?></p>
<?php if ($rewards !== [] || $cards !== []): ?><div class="use-rewards"><h3 class="small no-mb"><?= $cards === [] ? 'Use your points' : 'Use a reward' ?></h3>
<?php foreach ($cards as $c): ?><form method="post" action="<?= e(url('/account/rewards/use')) ?>"><?= Csrf::field() ?><input type="hidden" name="card" value="<?= $c['id'] ?>"><span><b><?= e($c['reward']['name']) ?></b> <span class="muted small">Your full card, <?= e($c['campaign']) ?>. <?= e(Rewards::describe($c['reward'])) ?></span></span><button class="btn quiet sm" type="submit">Use<span class="sr"> <?= e($c['reward']['name']) ?> from your full card, <?= e($c['campaign']) ?></span></button></form>
<?php endforeach; ?>
<?php foreach ($rewards as $r): ?><form method="post" action="<?= e(url('/account/rewards/use')) ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><span><b><?= e($r['name']) ?></b> <span class="muted small"><?= e(LoyaltyService::text($r['points'])) ?>. <?= e(Rewards::describe($r)) ?></span></span><button class="btn quiet sm" type="submit">Use<span class="sr"> <?= e($r['name']) ?></span></button></form>
<?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>

<?php if ($cart['lines'] !== [] && $open): ?>
<hr class="rule">
<?php if (isset($errors['form'])): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div><?php endif; ?>
<?php if ($changes): ?><div class="notice paused mb"<?= isset($errors['form']) ? '' : ' role="alert"' ?>><?= icon('note') ?><div><b>What changed</b><ul class="changes"><?php foreach ($changes as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>The total is now <?= e(peso((int) $cart['total'])) ?>.</div></div><?php endif; ?>
<form method="post" action="<?= e(url('/order')) ?>" novalidate data-checkout><?= Csrf::field() ?>
<input type="hidden" name="checkout_key" value="<?= e($checkoutKey) ?>">
<?php if ($signedIn): ?><input type="hidden" name="account" value="1"><?php endif; ?>
<?php foreach ($cart['lines'] as $l): ?><input type="hidden" name="shown[<?= e($l['key']) ?>]" value="<?= e(Cart::shownValue($l)) ?>"><?php endforeach; ?>
<?php if (($shownReward = Rewards::shownValue($cart)) !== null): ?><input type="hidden" name="shown[reward]" value="<?= e($shownReward) ?>"><?php endif; ?>

<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="nm">Your name</label><input id="nm" name="name" value="<?= e($old['name'] ?? '') ?>" autocomplete="name" maxlength="60"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['phone']) ? ' err' : '' ?>"><label for="ph">Mobile number</label><input id="ph" name="phone" value="<?= e($old['phone_raw'] ?? '') ?>" inputmode="tel" autocomplete="tel" placeholder="0917 123 4567"<?= $aria('phone') ?> required><?= $err('phone') ?></div>
<div class="field<?= isset($errors['pickup']) ? ' err' : '' ?>"><label for="tm">Pickup time</label><select id="tm" name="pickup"<?= $aria('pickup') ?>>
<?php foreach ($slots as $s): ?><option value="<?= e($s['value']) ?>"<?= ($old['pickup'] ?? '') === $s['value'] ? ' selected' : '' ?>><?= e($s['label']) ?></option><?php endforeach; ?>
</select><?= $err('pickup') ?></div>
<div class="field<?= isset($errors['note']) ? ' err' : '' ?>"><label for="on">Note for the café <span class="muted small">(optional)</span></label><textarea id="on" name="note" maxlength="200"<?= $aria('note') ?>><?= e($old['note'] ?? '') ?></textarea><?= $err('note') ?></div>
<p class="hint">We use your name and phone number only to prepare your order and contact you about it. <a href="<?= e(url('/privacy')) ?>">Privacy</a></p>
<p class="hint"><?php if ($signedIn): ?>This order will be saved to your account.<?php $gives = $points > 0 ? ['<b>' . e(LoyaltyService::text($points)) . '</b>'] : []; foreach ($stickers as $s) { if ($s['coming'] > 0) { $gives[] = '<b>' . e(LoyaltyService::stickerText($s['coming'])) . '</b> for ' . e($s['campaign']); } } ?><?php if ($gives !== []): ?> You'll collect <?= \Tto\Loyalty\Rules::listed($gives) ?> when it's paid and picked up.<?php endif; ?><?php else: ?>Have an account? <a href="<?= e(url('/account/login?next=/order')) ?>">Sign in</a> to save this order to it.<?php endif; ?></p>
<button class="btn primary block" type="submit" data-send>Send order</button>
</form>
<?php endif; ?>
</aside>
</div></div></section>
