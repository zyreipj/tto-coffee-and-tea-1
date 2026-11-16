<?php
/** @var array<string,mixed> $order */
defined('TTO_PUBLIC') || exit;

$first = explode(' ', trim((string) $order['customer_name']))[0] ?? '';
$pickup = new DateTimeImmutable((string) $order['pickup_at'], new DateTimeZone('Asia/Manila'));
$created = new DateTimeImmutable((string) $order['created_at'], new DateTimeZone('Asia/Manila'));
$tempLabel = ['hot' => 'Hot', 'iced' => 'Iced', 'blended' => 'Blended'];
$steps = ['new' => 0, 'preparing' => 1, 'ready' => 2, 'picked_up' => 3, 'cancelled' => -1];
$step = $steps[$order['status']] ?? 0;
$headline = match ($order['status']) {
    'preparing' => "Thanks, $first! We're preparing your order.",
    'ready' => "Your order is ready for pickup, $first.",
    'picked_up' => "Enjoy, $first! Your order was picked up.",
    'cancelled' => 'This order was cancelled.',
    default => "Thanks, $first! We've got your order.",
};
?>
<section class="section tight"><div class="wrap narrow">
<div class="status-hero on-dark" aria-live="polite"><p class="small muted-on-dark">Order <?= e((string) $order['order_number']) ?></p>
<h1><?= e($headline) ?></h1>
<p class="on-dark-text no-mb">Pickup today at <b><?= e($pickup->format('g:i A')) ?></b>. Keep this page; you can open it again from this link.</p>
<?php if ($order['status'] !== 'cancelled'): ?>
<div class="progress" role="img" aria-label="Step <?= min(3, $step + 1) ?> of 3: <?= e(['received', 'being prepared', 'ready for pickup', 'picked up'][$step] ?? 'received') ?>">
<span class="seg-bar<?= $step >= 1 ? '' : ($step === 0 ? ' now' : ' todo') ?>"><i></i></span><span class="seg-bar<?= $step >= 2 ? '' : ($step === 1 ? ' now' : ' todo') ?>"><i></i></span><span class="seg-bar<?= $step >= 3 ? '' : ($step === 2 ? ' now' : ' todo') ?>"><i></i></span></div>
<div class="steps-labels"><span<?= $step === 0 ? ' class="now"' : '' ?>>Received, <?= e($created->format('g:i A')) ?></span><span<?= $step === 1 ? ' class="now"' : '' ?>>Being prepared</span><span<?= $step === 2 ? ' class="now"' : '' ?>>Ready for pickup</span></div>
<?php endif; ?>
</div>
<div class="panel mt-lg"><h2 class="h-md">Your order</h2>
<?php foreach ($order['items'] as $it): ?>
<?php $bits = []; if ($it['temperature']) { $bits[] = $tempLabel[$it['temperature']]; } foreach ($it['extras'] as $x) { $bits[] = mb_strtolower($x['extra_name']); } $d = $bits ? ucfirst(implode(', ', $bits)) : ''; if ($it['note'] !== '') { $d .= ($d !== '' ? '. ' : '') . 'Note: “' . $it['note'] . '”'; } ?>
<div class="line"><div><b><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?></b><?php if ($d !== ''): ?><div class="muted xs"><?= e($d) ?></div><?php endif; ?></div><span><?= e(peso((int) $it['line_total'])) ?></span></div>
<?php endforeach; ?>
<div class="total"><span>To pay at pickup</span><span><?= e(peso((int) $order['total'])) ?></span></div>
<p class="muted xs mt cash-line"><?= icon('cash') ?>Cash or GCash at the counter.</p>
</div>
<p class="muted small mt cash-line"><?= icon('phone') ?>Need to change something? Call the café: (sample) 0000 000 0000.</p>
</div></section>
