<?php
/** @var array<string, list<array>> $orders @var string $loadedAt */
defined('TTO_PUBLIC') || exit;
use Tto\Staff\Board;

$cols = \Tto\Order\Status::KITCHEN_LABELS;
?>
<div class="kds-head"><h1>Kitchen</h1><p>View only, as of <?= e($loadedAt) ?>. It doesn't update by itself yet. <a href="<?= e(url('/kds')) ?>">Refresh</a><?php if (\Tto\Auth\Auth::can('orders.manage')): ?> or <a href="<?= e(url('/staff')) ?>">update orders</a><?php endif; ?>.</p></div>
<div class="kds">
<?php foreach ($cols as $status => $label): $list = $orders[$status] ?? []; ?>
<section aria-labelledby="k-<?= e($status) ?>">
<h2 id="k-<?= e($status) ?>"><span class="pill <?= e($status) ?>"><?= e($label) ?></span> <span class="kds-n"><?= count($list) ?><span class="sr"> orders</span></span></h2>
<?php if ($list === []): ?><p class="kds-empty">No orders here.</p><?php endif; ?>
<?php foreach ($list as $o): ?>
<article class="ticket <?= e($status) ?>">
<h3><span><?= e($o['order_number']) ?></span><span><?= icon('clock') ?><?= $o['channel'] === 'pos' ? 'Counter ' : '<span class="sr">Pickup </span>' ?><?= e(Board::when((string) $o['pickup_at'])) ?></span></h3>
<ul><?php foreach ($o['items'] as $it): $d = Board::describe($it); ?><li><b><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?></b><?php if ($d !== ''): ?><span><?= e($d) ?></span><?php endif; ?></li><?php endforeach; ?></ul>
<?php if ((string) $o['note'] !== ''): ?><p class="ticket-note"><?= icon('note') ?><span><?= e($o['note']) ?></span></p><?php endif; ?>
</article>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
</div>
