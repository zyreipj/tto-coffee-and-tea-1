<?php
/** @var array $orders @var array $ordering @var list<array> $products @var string $cursor @var ?array $flash */
defined('TTO_PUBLIC') || exit;
?>
<div class="toolbar staff-head"><div><h1>Orders</h1>
<p class="muted small no-mb" id="board-status" data-board-status>New orders appear here on their own.</p></div>
<button class="btn quiet sm sound-btn" type="button" data-sound aria-pressed="false" hidden><?= icon('bell') ?><span data-sound-label>Turn on sound for new orders</span></button>
</div>
<?php if (!empty($flash)): ?><div class="notice <?= ($flash['kind'] ?? 'ok') === 'error' ? 'error' : 'ok' ?> mb" role="<?= ($flash['kind'] ?? 'ok') === 'error' ? 'alert' : 'status' ?>"><?= icon(($flash['kind'] ?? 'ok') === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="sr" aria-live="polite" data-board-live></div>
<div data-board data-cursor="<?= e($cursor) ?>" data-poll="<?= e(url('/staff/orders.json')) ?>">
<?= \Tto\View\View::partial('team/board', ['orders' => $orders, 'ordering' => $ordering, 'products' => $products, 'cancelled' => $cancelled]) ?>
</div>
