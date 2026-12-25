<?php
/** @var array $cart @var ?array $customer @var string $key @var ?string $error @var list<string> $changes @var array $old @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Rewards;
use Tto\Order\Cart;
use Tto\View\View;
$text = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
?>
<?= View::partial('ops/pos-nav', ['posTab' => $posTab, 'flash' => $flash]) ?>
<div class="toolbar"><h1 class="h-lg">Take payment</h1><a class="btn quiet sm" href="<?= e(url('/pos')) ?>">Back to the order</a></div>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><div><b><?= e($error) ?></b><?php if ($changes): ?><ul class="changes"><?php foreach ($changes as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>The total is now <?= e(peso((int) $cart['total'])) ?>.<?php endif; ?></div></div><?php endif; ?>
<div class="pos-pay">
<section class="panel" aria-labelledby="sum-h"><h2 id="sum-h" class="h-md">Order</h2>
<?php foreach ($cart['lines'] as $l): $bits = array_merge($l['temperature'] ? [$l['temperature']] : [], array_map(static fn ($x) => mb_strtolower((string) $x['name']), $l['extras'])); ?>
<div class="line<?= $l['problem'] ? ' line-problem' : '' ?>"><div><b><?= (int) $l['quantity'] ?> × <?= e($l['name']) ?></b><?php if ($bits): ?><div class="muted small"><?= e(ucfirst(implode(', ', $bits))) ?></div><?php endif; ?><?php if ($l['note'] !== ''): ?><div class="muted small">Note: “<?= e($l['note']) ?>”</div><?php endif; ?><?php if ($l['problem']): ?><div class="err-msg"><?= e($l['problem']) ?></div><?php endif; ?></div><span><?= e(peso((int) $l['line_total'])) ?></span></div>
<?php endforeach; ?>
<?= View::partial('partials/reward-line', ['reward' => $cart['reward'], 'discount' => (int) $cart['discount'], 'remove' => '/pos/reward', 'from' => 'pay']) ?>
<div class="total"><span>Total</span><span><?= e(peso((int) $cart['total'])) ?></span></div>
<div class="mt-lg"><h2 class="h-md">Customer account</h2>
<?php if ($customer !== null): ?><p><b><?= e($customer['name']) ?></b><br><span class="muted small"><?= e($customer['email']) ?></span></p>
<form method="post" action="<?= e(url('/pos/customer')) ?>"><?= Csrf::field() ?><input type="hidden" name="remove" value="1"><button class="btn quiet sm" type="submit">Remove from this order</button></form>
<?php else: ?><form method="post" action="<?= e(url('/pos/customer')) ?>"><?= Csrf::field() ?><div class="field"><label for="find">Email or mobile number</label><input id="find" name="find" autocomplete="off" maxlength="190" required aria-describedby="find-help"><span class="muted small" id="find-help">Only if the customer asks. Type all of it. The order then shows in their account<?= \Tto\Loyalty\Rules::current()['is_on'] === 1 ? ' and collects points' : '' ?>.</span></div><button class="btn quiet sm" type="submit">Find account</button></form><?php endif; ?></div>
<?php if ($cart['reward'] === null): ?><div class="mt-lg"><h2 class="h-md">Reward code</h2>
<form method="post" action="<?= e(url('/pos/reward')) ?>"><?= Csrf::field() ?><div class="field"><label for="code">Code from the customer's Rewards page</label><input id="code" name="code" inputmode="numeric" autocomplete="off" maxlength="9" required aria-describedby="code-help"><span class="muted small" id="code-help">6 numbers. It adds the customer's account and the reward to this order.</span></div><button class="btn quiet sm" type="submit">Use code</button></form></div><?php endif; ?>
</section>
<section class="panel" aria-labelledby="pay-h"><h2 id="pay-h" class="h-md">Payment</h2>
<?php if ($cart['problems']): ?><p class="no-mb"><?= ($cart['reward']['problem'] ?? null) !== null && count($cart['problems']) === 1 ? 'Remove the reward, or go back and change the order.' : 'Go back and change the order first.' ?></p><?php else: ?>
<form method="post" action="<?= e(url('/pos/pay')) ?>" data-once><?= Csrf::field() ?>
<input type="hidden" name="key" value="<?= e($key) ?>">
<?php foreach ($cart['lines'] as $l): ?><input type="hidden" name="shown[<?= e((string) $l['key']) ?>]" value="<?= e(Cart::shownValue($l)) ?>"><?php endforeach; ?>
<?php if (($shownReward = Rewards::shownValue($cart)) !== null): ?><input type="hidden" name="shown[reward]" value="<?= e($shownReward) ?>"><?php endif; ?>
<?= View::partial('ops/pay-fields', ['total' => (int) $cart['total'], 'old' => $old]) ?>
<div class="field"><label for="name">Name to call out <span class="muted small">(optional)</span></label><input id="name" name="name" autocomplete="off" maxlength="60" value="<?= e($text('name') !== '' ? $text('name') : (string) ($customer['name'] ?? '')) ?>"></div>
<div class="field"><label for="note">Order note <span class="muted small">(optional)</span></label><input id="note" name="note" autocomplete="off" maxlength="200" value="<?= e($text('note')) ?>"></div>
<div class="field"><label class="check"><input type="checkbox" name="hand_over" value="1"<?= $text('hand_over') === '1' ? ' checked' : '' ?>><span><b>Hand over now.</b> Nothing to prepare, so it doesn't go to the kitchen.</span></label></div>
<button class="btn primary pos-pay-btn" type="submit"><?= $cart['total'] === 0 ? 'Nothing to pay, save order' : e(peso((int) $cart['total'])) . ' received, save order' ?></button>
</form><?php endif; ?>
</section>
</div>
