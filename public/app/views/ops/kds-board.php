<?php
/**
 * The tickets, on the page and again for the polling endpoint.
 * @var string $show @var list<array> $orders @var list<array> $cancelled @var list<array> $done
 */
defined('TTO_PUBLIC') || exit;
use Tto\Ops\Kitchen;
use Tto\Order\Status;
use Tto\Staff\Board;
use Tto\View\View;

$counts = Kitchen::counts($orders);
$counts['open'] = count($orders);
$list = static fn (array $items): string => implode(', ', array_map(static fn (array $i): string => $i['quantity'] . ' × ' . $i['product_name'], $items));
$cols = $show === 'open' ? Status::KITCHEN_LABELS : array_intersect_key(Status::KITCHEN_LABELS, [$show => 1]);
?>
<nav class="kds-tabs" aria-label="Show orders"><?php foreach (Kitchen::VIEWS as $k => $label): ?><a href="<?= e(url('/kds') . ($k === 'open' ? '' : '?show=' . $k)) ?>" data-key="tab-<?= e($k) ?>"<?= $k === $show ? ' aria-current="page"' : '' ?>><?= e($label) ?><?= isset($counts[$k]) ? ' <b>' . (int) $counts[$k] . '</b>' : '' ?></a><?php endforeach; ?></nav>
<?php foreach ($cancelled as $o): ?><p class="kds-stop"><?= icon('alert') ?><span><b><?= e($o['order_number']) ?> cancelled. <?= $o['from_status'] === 'new' ? "Don't make it." : 'Stop making it.' ?></b> <?= e($list($o['items'])) ?> <span class="kds-at">at <?= e(Board::when((string) $o['changed_at'])) ?></span></span></p><?php endforeach; ?>
<?php if ($show === 'done'): ?>
<?php if ($done === []): ?><p class="kds-empty">Nothing finished yet today.</p><?php else: ?><ul class="kds-done"><?php foreach ($done as $o): ?>
<li><b><?= e($o['order_number']) ?></b><span><?= e($list($o['status'] === 'cancelled' ? $o['items'] : array_filter($o['items'], static fn (array $i): bool => $i['prep_status'] !== 'cancelled'))) ?></span><span class="pill <?= $o['status'] === 'cancelled' ? 'cancelled' : 'ready' ?>"><?= e(Status::LABELS[$o['status']]) ?></span><span><?= e(Board::when((string) $o['finished_at'])) ?></span></li>
<?php endforeach; ?></ul><?php endif; ?>
<?php else: ?>
<div class="kds<?= $show === 'open' ? '' : ' kds-one' ?>">
<?php foreach ($cols as $status => $label): $mine = array_filter($orders, static fn (array $o): bool => $o['status'] === $status); ?>
<section aria-labelledby="k-<?= e($status) ?>">
<h2 id="k-<?= e($status) ?>"><span class="pill <?= e($status) ?>"><?= e($label) ?></span> <span class="kds-n"><?= count($mine) ?><span class="sr"> orders</span></span></h2>
<?php if ($mine === []): ?><p class="kds-empty">No orders here.</p><?php endif; ?>
<div class="kds-list"><?php foreach ($mine as $o): ?><?= View::partial('ops/kds-ticket', ['o' => $o, 'show' => $show]) ?><?php endforeach; ?></div>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>
