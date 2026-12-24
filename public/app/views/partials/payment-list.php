<?php
/** @var list<array> $payments @var callable $link payment => path */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
?>
<ul class="pos-list"><?php foreach ($payments as $p): $t = new DateTimeImmutable((string) $p['paid_at']); ?>
<li><a href="<?= e(url($link($p))) ?>"><b><?= e($p['order_number']) ?></b><span><?= e(PaymentService::METHODS[$p['method']] ?? $p['method']) ?> · <?= $p['channel'] === 'pos' ? 'Counter' : 'Online order' ?><br><span class="muted small"><?= e($t->format('j M, g:i A')) ?>, taken by <?= e((string) $p['taken_by_name']) ?></span></span><span class="pos-list-end"><?php if ($p['status'] !== 'paid'): ?><span class="pill cancelled"><?= e(ucfirst((string) $p['status'])) ?></span> <?php endif; ?><?php if ((int) $p['refunded_centavos'] > 0): ?><span class="pill unpaid"><?= e(Money::format((int) $p['refunded_centavos'])) ?> refunded</span> <?php endif; ?><b><?= e(Money::format((int) $p['amount_centavos'])) ?></b></span></a></li>
<?php endforeach; ?></ul>
