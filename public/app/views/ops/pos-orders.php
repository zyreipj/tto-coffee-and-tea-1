<?php
/** @var list<array> $orders @var string $cursor @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\View\View;
?>
<?= View::partial('ops/pos-nav', ['posTab' => $posTab, 'flash' => $flash]) ?>
<div class="toolbar"><div><h1 class="h-lg">Open orders</h1><p class="muted small no-mb" role="status" data-poll-note>Reload to see changes.</p></div><?php if (\Tto\Auth\Auth::can('orders.manage')): ?><a class="btn quiet sm" href="<?= e(url('/staff')) ?>">Update orders</a><?php endif; ?></div>
<div data-pos-poll="<?= e(url('/pos/orders.json')) ?>" data-cursor="<?= e($cursor) ?>"><?= View::partial('ops/pos-order-list', ['orders' => $orders]) ?></div>
