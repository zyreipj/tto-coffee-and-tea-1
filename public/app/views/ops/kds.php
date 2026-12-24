<?php
/** @var string $cursor @var string $show @var list<array> $orders @var list<array> $cancelled @var list<array> $done @var string $time @var ?array $flash */
defined('TTO_PUBLIC') || exit;
?>
<div class="kds-head"><h1>Kitchen</h1><p data-kds-status>As of <?= e($time) ?>. <a href="<?= e(url('/kds') . ($show === 'open' ? '' : '?show=' . $show)) ?>">Refresh</a></p>
<button class="btn quiet sm sound-btn" type="button" data-sound="tto-kitchen-sound" aria-pressed="false" hidden><?= icon('bell') ?><span data-sound-label>Turn on sound for new orders</span></button></div>
<div class="notice <?= ($flash['kind'] ?? 'ok') === 'error' ? 'error' : 'ok' ?> mb" data-kds-notice role="status"<?= $flash === null ? ' hidden' : '' ?>><span><?= e($flash['message'] ?? '') ?></span></div>
<div class="sr" aria-live="polite" data-kds-live></div>
<div data-kds data-poll="<?= e(url('/kds/orders.json') . '?show=' . $show) ?>" data-cursor="<?= e($cursor) ?>" data-time="<?= e($time) ?>">
<?= \Tto\View\View::partial('ops/kds-board', ['show' => $show, 'orders' => $orders, 'cancelled' => $cancelled, 'done' => $done]) ?>
</div>
