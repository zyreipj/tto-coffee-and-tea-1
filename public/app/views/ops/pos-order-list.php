<?php
/** @var list<array> $orders */
defined('TTO_PUBLIC') || exit;
use Tto\Order\Preparation;
use Tto\Order\Status;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\Staff\Board;
?>
<?php if ($orders === []): ?><div class="panel empty-state"><?= icon('cup', 'icon icon-lg') ?><p class="muted no-mb">No open orders.</p></div>
<?php else: ?><ul class="pos-list"><?php foreach ($orders as $o): $counter = $o['channel'] === 'pos'; $items = implode(', ', array_map(static fn ($i) => $i['quantity'] . ' × ' . $i['product_name'], array_filter($o['items'], static fn ($i) => $i['prep_status'] !== 'cancelled'))); ?>
<li><a href="<?= e(url('/pos/orders/' . (int) $o['id'])) ?>"><b><?= e($o['order_number']) ?></b><span><?= e(trim(($counter ? 'Counter' : 'Online, pickup ' . Board::when((string) $o['pickup_at'])) . ($o['customer_name'] !== '' ? ' · ' . $o['customer_name'] : ''))) ?><br><span class="muted small"><?= e($items) ?></span></span>
<span class="pos-list-end"><span class="pill <?= e($o['status']) ?>"><?= e(Status::LABELS[$o['status']]) ?></span> <?php if ($o['status'] === 'preparing' && ($prep = Preparation::progressText($o['items'])) !== null): ?><span class="small"><?= e($prep) ?></span> <?php endif; ?><span class="pill <?= in_array($o['payment_status'], PaymentService::HOLDS_MONEY, true) ? 'ready' : 'unpaid' ?>"><?= e(Payments::label($o['payment_status'] ?? 'unpaid', (int) $o['total'])) ?></span> <b><?= e(peso((int) $o['total'])) ?></b></span></a></li>
<?php endforeach; ?></ul><?php endif; ?>
