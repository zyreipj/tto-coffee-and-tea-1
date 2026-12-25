<?php
/** @var array $order @var ?array $payment @var ?array $request @var ?string $error @var array $old @var string $key @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Status;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
use Tto\Staff\Board;
use Tto\View\View;
?>
<?= View::partial('ops/pos-nav', ['posTab' => $posTab, 'flash' => $flash]) ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<div class="toolbar"><div><h1 class="h-lg"><?= e($order['order_number']) ?></h1><p class="muted no-mb"><?= $order['channel'] === 'pos' ? 'Counter order' : 'Online order, pickup ' . e(Board::when((string) $order['pickup_at'])) ?><?= $order['customer_name'] !== '' ? ' · ' . e($order['customer_name']) : '' ?></p></div><span class="pill <?= e($order['status']) ?>"><?= e(Status::LABELS[$order['status']]) ?></span></div>
<div class="pos-pay">
<section class="panel" aria-labelledby="sum-h"><h2 id="sum-h" class="h-md">Order</h2>
<?php foreach ($order['items'] as $it): $d = Board::describe($it); ?>
<div class="line"><div><b><?= ($gone = $it['removed_reason'] !== null) ? '<s>' : '' ?><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?><?= $gone ? '</s>' : '' ?></b><?php if ($gone): ?><div class="small"><?= (int) $it['was_refunded'] === 1 ? 'Taken off and refunded' : 'Taken off' ?></div><?php endif; ?><?php if ($d !== ''): ?><div class="muted small"><?= e($d) ?></div><?php endif; ?></div><span><?= $gone && (int) $it['was_charged'] === 0 ? '' : e(peso((int) $it['line_total'])) ?></span></div>
<?php endforeach; ?>
<?php if ($order['note'] !== ''): ?><p class="muted small">Order note: “<?= e($order['note']) ?>”</p><?php endif; ?>
<?= View::partial('partials/reward-line', ['reward' => $order['reward'], 'discount' => (int) $order['discount']]) ?>
<div class="total"><span>Total</span><span><?= e(peso((int) $order['total'])) ?></span></div>
</section>
<section class="panel" aria-labelledby="pay-h"><h2 id="pay-h" class="h-md">Payment</h2>
<?php if ($payment !== null): ?>
<?php if ($payment['cash_given_centavos'] !== null): ?><p class="pos-change">Change: <?= e(Money::format((int) $payment['change_centavos'])) ?></p><?php endif; ?>
<p><?= (int) $payment['amount_centavos'] === 0 ? 'Nothing to pay: a reward covered it' : 'Paid ' . e(Money::format((int) $payment['amount_centavos'])) . ' by ' . e(PaymentService::methodLabel((string) $payment['method'])) ?><?= $payment['cash_given_centavos'] !== null ? ', from ' . e(Money::format((int) $payment['cash_given_centavos'])) : '' ?><br><span class="muted small"><?= e((new DateTimeImmutable((string) $payment['paid_at']))->format('g:i A')) ?>, taken by <?= e((string) $payment['taken_by_name']) ?><?= $payment['reference'] !== null ? ', reference ' . e($payment['reference']) : '' ?></span></p>
<div class="actions"><a class="btn primary" href="<?= e(url('/pos')) ?>">New order</a><a class="btn quiet" href="<?= e(url('/pos/orders/' . (int) $order['id'] . '/receipt')) ?>">Order slip</a></div>
<?php if ((int) $payment['refunded_centavos'] > 0): ?><p class="mt no-mb"><b><?= e(Money::format((int) $payment['refunded_centavos'])) ?> was refunded.</b></p><?php endif; ?>
<?= View::partial('ops/pos-fix', ['order' => $order, 'payment' => $payment, 'request' => $request, 'old' => $old]) ?>
<?php else: ?>
<?php if ($order['payment_status'] === 'voided'): ?><p><b>The earlier payment was voided.</b> Take the right payment now.</p><?php endif; ?>
<form method="post" action="<?= e(url('/pos/orders/' . (int) $order['id'] . '/pay')) ?>" data-once><?= Csrf::field() ?>
<input type="hidden" name="key" value="<?= e($key) ?>"><input type="hidden" name="total" value="<?= (int) $order['total'] ?>">
<?= View::partial('ops/pay-fields', ['total' => (int) $order['total'], 'old' => $old]) ?>
<?php if ($order['status'] === 'ready'): ?><button class="btn primary pos-pay-btn" type="submit" name="pick_up" value="1"><?= $order['total'] == 0 ? 'Nothing to pay, hand it over' : e(peso((int) $order['total'])) . ' received, hand it over' ?></button><?php else: ?><p class="muted small"><?= $order['status'] === 'picked_up' ? 'This order was already handed over.' : "This order isn't ready yet. You can " . ($order['total'] == 0 ? 'save this' : 'take the payment') . " now and hand it over later." ?></p><button class="btn primary pos-pay-btn" type="submit"><?= $order['total'] == 0 ? 'Nothing to pay' : e(peso((int) $order['total'])) . ' received' ?></button><?php endif; ?>
</form>
<?php endif; ?>
</section>
</div>
