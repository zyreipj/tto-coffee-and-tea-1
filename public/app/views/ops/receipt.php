<?php
/** Built only from the saved order and its payment. @var array $order @var array $payment @var string $back */
defined('TTO_PUBLIC') || exit;
use Tto\Cafe\Details;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
?>
<div class="receipt-tools"><a class="btn quiet sm" href="<?= e(url($back)) ?>">Back</a><button class="btn primary sm" type="button" data-print hidden>Print</button></div>
<article class="receipt">
<h1>T'TO Coffee and Tea</h1>
<?php if (!Details::areSamples()): ?><p><?= e(Details::address()) ?><br><?= e(Details::phone()) ?></p><?php endif; ?>
<p><b>Order slip</b><br>Not an official receipt</p>
<p class="receipt-row"><b><?= e($order['order_number']) ?></b><span><?= e((new DateTimeImmutable((string) $payment['paid_at']))->format('j M Y, g:i A')) ?></span></p>
<ul>
<?php foreach ($order['items'] as $it): $bits = array_merge($it['temperature'] ? [$it['temperature']] : [], array_map(static fn ($x) => mb_strtolower((string) $x['extra_name']) . ' +' . peso((int) $x['extra_price']), $it['extras'])); ?>
<li><div class="receipt-row"><span><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?></span><span><?= e(peso((int) $it['line_total'])) ?></span></div><?php if ($bits): ?><small><?= e(ucfirst(implode(', ', $bits))) ?></small><?php endif; ?><?php if ((int) $it['quantity'] > 1): ?><small><?= e(peso((int) $it['unit_price'])) ?> each</small><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php if ((int) $order['discount'] > 0): ?><p class="receipt-row"><span>Reward: <?= e($order['reward']['name'] ?? 'taken off') ?></span><span><?= e('−' . peso((int) $order['discount'])) ?></span></p><?php endif; ?>
<p class="receipt-row receipt-total"><b>Total</b><b><?= e(peso((int) $order['total'])) ?></b></p>
<?php if ($payment['cash_given_centavos'] !== null): ?>
<p class="receipt-row"><span>Cash</span><span><?= e(Money::format((int) $payment['cash_given_centavos'])) ?></span></p>
<p class="receipt-row"><span>Change</span><span><?= e(Money::format((int) $payment['change_centavos'])) ?></span></p>
<?php elseif ((int) $payment['amount_centavos'] === 0): ?><p>Nothing to pay</p>
<?php else: ?><p class="receipt-row"><span>Paid by <?= e(PaymentService::methodLabel((string) $payment['method'])) ?></span><span><?= e(Money::format((int) $payment['amount_centavos'])) ?></span></p><?php endif; ?>
<?php if ((int) $payment['refunded_centavos'] > 0): ?><p class="receipt-row"><span>Refunded</span><span><?= e(Money::format(-(int) $payment['refunded_centavos'])) ?></span></p><?php endif; ?>
<p>Thank you!</p>
</article>
