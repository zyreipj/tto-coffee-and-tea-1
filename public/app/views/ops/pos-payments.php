<?php
/** Today's payments. @var list<array> $payments @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\View\View;
?>
<?= View::partial('ops/pos-nav', ['posTab' => $posTab, 'flash' => $flash]) ?>
<h1 class="h-lg mb">Today's payments</h1>
<?php if ($payments === []): ?><div class="panel empty-state"><?= icon('cash', 'icon icon-lg') ?><p class="muted no-mb">No payments yet today.</p></div>
<?php else: ?><?= View::partial('partials/payment-list', ['payments' => $payments, 'link' => static fn (array $p): string => '/pos/orders/' . (int) $p['order_id']]) ?><?php endif; ?>
