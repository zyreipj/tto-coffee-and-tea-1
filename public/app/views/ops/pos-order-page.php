<?php
/** @var array $order @var ?array $payment @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Order\Status;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
use Tto\Staff\Board;
use Tto\View\View;
?>
<?= View::partial('ops/pos-nav', ['posTab' => $posTab, 'flash' => $flash]) ?>
<div class="toolbar"><div><h1 class="h-lg"><?= e($order['order_number']) ?></h1><p class="muted no-mb"><?= $order['channel'] === 'pos' ? 'Counter order' : 'Online order, pickup ' . e(Board::when((string) $order['pickup_at'])) ?><?= $order['customer_name'] !== '' ? ' · ' . e($order['customer_name']) : '' ?></p></div><span class="pill <?= e($order['status']) ?>"><?= e(Status::LABELS[$order['status']]) ?></span></div>
<div class="pos-pay">
<section class="panel" aria-labelledby="sum-h"><h2 id="sum-h" class="h-md">Order</h2>
<?php foreach ($order['items'] as $it): $d = Board::describe($it); ?>
<div class="line"><div><b><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?></b><?php if ($d !== ''): ?><div class="muted small"><?= e($d) ?></div><?php endif; ?></div><span><?= e(peso((int) $it['line_total'])) ?></span></div>
<?php endforeach; ?>
<?php if ($order['note'] !== ''): ?><p class="muted small">Order note: “<?= e($order['note']) ?>”</p><?php endif; ?>
<div class="total"><span>Total</span><span><?= e(peso((int) $order['total'])) ?></span></div>
</section>
<section class="panel" aria-labelledby="pay-h"><h2 id="pay-h" class="h-md">Payment</h2>
<?php if ($payment !== null): ?>
<?php if ($payment['cash_given_centavos'] !== null): ?><p class="pos-change">Change: <?= e(Money::format((int) $payment['change_centavos'])) ?></p><?php endif; ?>
<p>Paid <?= e(Money::format((int) $payment['amount_centavos'])) ?> by <?= e(PaymentService::METHODS[$payment['method']] ?? $payment['method']) ?><?= $payment['cash_given_centavos'] !== null ? ', from ' . e(Money::format((int) $payment['cash_given_centavos'])) : '' ?><br><span class="muted small"><?= e((new DateTimeImmutable((string) $payment['paid_at']))->format('g:i A')) ?>, taken by <?= e((string) $payment['taken_by_name']) ?><?= $payment['reference'] !== null ? ', reference ' . e($payment['reference']) : '' ?></span></p>
<?php else: ?><p>Not paid yet.</p><?php endif; ?>
<div class="actions"><a class="btn primary" href="<?= e(url('/pos')) ?>">New order</a></div>
</section>
</div>
