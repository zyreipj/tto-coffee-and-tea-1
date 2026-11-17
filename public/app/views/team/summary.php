<?php
/**
 * @var DateTimeImmutable $day @var DateTimeImmutable $today @var ?string $notice
 * @var array{placed:int, picked_up:int, sales:int, average:int, cancelled:int, open:int, top:list<array>, cancelled_orders:list<array>} $s
 */
defined('TTO_PUBLIC') || exit;

$isToday = $day->format('Y-m-d') === $today->format('Y-m-d');
$prev = $day->modify('-1 day')->format('Y-m-d');
$next = $day->modify('+1 day');
$heading = $isToday ? 'Today, ' . $day->format('l j F Y') : $day->format('l j F Y');
$maxQty = max([1, ...array_column($s['top'], 'qty')]);
$width = static fn (int $qty): int => (int) (round($qty / $maxQty * 20) * 5); // width classes in 5% steps (no inline styles: CSP)
?>
<div class="toolbar summary-head"><div><h1>Daily summary</h1><p class="muted small no-mb"><?= e($heading) ?></p></div>
<form class="day-form" method="get" action="<?= e(url('/admin/summary')) ?>">
<div class="field no-mb"><label for="day" class="xs">Day</label><input id="day" type="date" name="day" value="<?= e($day->format('Y-m-d')) ?>" max="<?= e($today->format('Y-m-d')) ?>"></div>
<button class="btn quiet sm" type="submit">Show</button>
</form></div>
<p class="day-nav small"><a href="<?= e(url('/admin/summary') . '?day=' . $prev) ?>">Previous day</a><?php if (!$isToday): ?> · <a href="<?= e(url('/admin/summary') . '?day=' . $next->format('Y-m-d')) ?>">Next day</a> · <a href="<?= e(url('/admin/summary')) ?>">Today</a><?php endif; ?></p>
<?php if ($notice): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($notice) ?></span></div><?php endif; ?>

<div class="kpis">
<div class="kpi lead"><span class="small">Sales (picked up)</span><b><?= e(peso($s['sales'])) ?></b></div>
<div class="kpi"><span class="muted small">Orders</span><b><?= (int) $s['placed'] ?></b></div>
<div class="kpi"><span class="muted small">Average order</span><b><?= e(peso($s['average'])) ?></b></div>
<div class="kpi"><span class="muted small">Cancelled</span><b><?= (int) $s['cancelled'] ?></b></div>
</div>
<p class="muted xs mt"><?= (int) $s['picked_up'] ?> picked up<?php if ($s['open'] > 0): ?>, <?= (int) $s['open'] ?> still open (not counted in sales until picked up)<?php endif; ?>. Orders doesn't include cancelled ones. Average order is sales divided by picked-up orders.</p>

<div class="panel mt-lg"><h2 class="h-md">Top items</h2>
<?php if ($s['top'] === []): ?>
<p class="muted no-mb">No picked-up orders <?= $isToday ? 'yet today' : 'on this day' ?>.</p>
<?php else: ?>
<div class="bars">
<?php foreach ($s['top'] as $i => $t): ?>
<div class="bar"><span><?= e($t['name']) ?></span><span class="b" aria-hidden="true"><i class="w-<?= $width($t['qty']) ?> bd<?= min($i, 7) ?>"></i></span><span class="num"><b><?= (int) $t['qty'] ?></b> · <?= e(peso($t['amount'])) ?></span></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>

<div class="panel mt-lg"><h2 class="h-md">Cancelled orders</h2>
<?php if ($s['cancelled_orders'] === []): ?>
<p class="muted no-mb">None <?= $isToday ? 'today' : 'on this day' ?>.</p>
<?php else: ?>
<ul class="cancel-list">
<?php foreach ($s['cancelled_orders'] as $c): ?>
<li><div class="cl-top"><b><?= e((string) $c['order_number']) ?></b><span class="muted small">placed <?= e((new DateTimeImmutable((string) $c['created_at']))->format('g:i A')) ?></span><span class="num"><?= e(peso((int) $c['total'])) ?></span></div><div class="muted small"><?= e((string) ($c['cancelled_reason'] ?? '')) ?></div></li>
<?php endforeach; ?>
</ul>
<p class="muted xs mt no-mb">Cancelled orders aren't counted in sales.</p>
<?php endif; ?>
</div>
<p class="muted xs mt">Sales count orders marked picked up. Payment is taken at the counter, so this is an order summary, not an accounting record. Days run midnight to midnight, Manila time.</p>
