<?php
/**
 * The customer's order page, reached only with the unguessable link (docs/SECURITY.md): first name,
 * items, pickup time and status. No phone number, surname or order note. It refreshes itself by
 * polling /order/{token}/status.json every 10 seconds while the tab is visible (site.js).
 * @var ?array $points from LoyaltyService::order() @var list<array> $stickers from LoyaltyService::stickersFrom()
 * @var array<string,mixed> $order @var bool $canCancel @var ?array $flash
 */
defined('TTO_PUBLIC') || exit;

$tz = new DateTimeZone('Asia/Manila');
$removed = !empty($order['personal_data_removed_at']);
$first = $removed ? '' : (explode(' ', trim((string) $order['customer_name']))[0] ?? '');
$hi = static fn (string $withName, string $without): string => $first !== '' ? sprintf($withName, $first) : $without;
$pickup = new DateTimeImmutable((string) $order['pickup_at'], $tz);
$created = new DateTimeImmutable((string) $order['created_at'], $tz);
$today = \Tto\Clock::now()->setTimezone($tz)->format('Y-m-d');
$pickupWhen = ($pickup->format('Y-m-d') === $today ? 'today at ' : $pickup->format('l, j M') . ' at ') . $pickup->format('g:i A');
$tempLabel = ['hot' => 'Hot', 'iced' => 'Iced', 'blended' => 'Blended'];
$status = (string) $order['status'];
$isPaid = in_array($order['payment_status'] ?? null, \Tto\Payment\PaymentService::HOLDS_MONEY, true);
$refunded = ($order['payment_status'] ?? null) === 'refunded';
$free = (int) $order['total'] === 0; // a reward covers all of it
$reason = (string) ($order['cancelled_reason'] ?? '');
$steps = ['new' => 0, 'preparing' => 1, 'ready' => 2, 'picked_up' => 3];
$step = $steps[$status] ?? 0;
$final = in_array($status, ['picked_up', 'cancelled'], true);
$headline = match ($status) {
    'preparing' => $hi("Thanks, %s! We're preparing your order.", "We're preparing your order."),
    'ready' => $hi('Your order is ready for pickup, %s.', 'Your order is ready for pickup.'),
    'picked_up' => $hi('Enjoy, %s! Your order was picked up.', 'Enjoy! Your order was picked up.'),
    'cancelled' => ['customer' => 'You cancelled this order.', 'team' => 'The café cancelled this order.'][$order['cancelled_by'] ?? ''] ?? 'This order was cancelled.',
    default => $hi("Thanks, %s! We've got your order.", "Thanks! We've got your order."),
};
$sub = match ($status) {
    'ready' => 'Come to the counter and give your order number.' . ($isPaid ? ($free ? '' : ' It\'s already paid.') : ($free ? ' There\'s nothing to pay.' : ' Pay when you pick up: cash or GCash.')),
    'picked_up' => 'Thanks for ordering from T\'TO. See you again soon.',
    'cancelled' => ($refunded ? 'Your payment was given back.' : 'You don\'t need to pay anything.') . ' If you have questions, call the café.',
    default => (($order['channel'] ?? 'website') === 'pos' ? 'Ordered at the counter' : 'Pickup ' . $pickupWhen) . '. Keep this page open; it updates by itself.',
};
$stepLabel = ['received', 'being prepared', 'ready for pickup', 'picked up'][$step];
?>
<section class="section tight"><div class="wrap narrow">
<?php if (!empty($flash)): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="alert"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="status-hero on-dark" data-order-status="<?= e($status) ?>" data-status-url="<?= e(url('/order/' . $order['public_token'] . '/status.json')) ?>" data-updated="<?= e((string) ($order['updated_at'] ?? '')) ?>"<?= $final ? ' data-final' : '' ?>>
<div aria-live="polite" aria-atomic="true" data-status-live>
<p class="small muted-on-dark">Order <?= e((string) $order['order_number']) ?></p>
<h1><?= e($headline) ?></h1>
<p class="on-dark-text no-mb"><?= e($sub) ?></p>
<?php if ($status === 'cancelled' && ($order['cancelled_by'] ?? '') !== 'customer' && !in_array($reason, ['', \Tto\Order\Status::REASON_REMOVED, \Tto\Order\Status::CANCELLED_BY_CAFE], true)): ?><p class="on-dark-text mt no-mb">Reason: <?= e($reason) ?></p><?php endif; ?>
</div>
<?php if ($status !== 'cancelled'): ?>
<div class="progress" role="img" aria-label="<?= $status === 'picked_up' ? 'All steps done: picked up' : 'Step ' . ($step + 1) . ' of 3: ' . e($stepLabel) ?>">
<?php for ($i = 0; $i < 3; $i++): ?><span class="seg-bar<?= $step > $i ? '' : ($step === $i ? ' now' : ' todo') ?>"><i></i></span><?php endfor; ?>
</div>
<div class="steps-labels"><span<?= $step === 0 ? ' class="now"' : '' ?>>Received, <?= e($created->format('g:i A')) ?></span><span<?= $step === 1 ? ' class="now"' : '' ?>>Being prepared</span><span<?= $step === 2 ? ' class="now"' : '' ?>><?= $status === 'picked_up' ? 'Picked up' : 'Ready for pickup' ?></span></div>
<?php endif; ?>
<noscript><p class="on-dark-text xs mt no-mb">Reload this page to see the latest status.</p></noscript>
</div>
<?php if (!$final): // shown by sound.js; site.js keeps the button while the page updates itself ?><div class="order-sound" data-sound-box hidden><button class="btn quiet sm sound-btn" type="button" data-sound="tto-order-sound" data-off="Turn on a sound for when it's ready" data-on="Sound on for when it's ready" aria-pressed="false" aria-describedby="sound-hint" hidden><?= icon('bell') ?><span data-sound-label>Turn on a sound for when it's ready</span></button><p class="muted small no-mb" id="sound-hint">It only plays while this page is open on your screen, not when your phone is locked.</p></div><?php endif; ?>
<div class="panel mt-lg"><h2 class="h-md">Your order</h2>
<?php foreach ($order['items'] as $it): ?>
<?php $bits = []; if ($it['temperature']) { $bits[] = $tempLabel[$it['temperature']]; } foreach ($it['extras'] as $x) { $bits[] = mb_strtolower($x['extra_name']); } $d = $bits ? ucfirst(implode(', ', $bits)) : ''; if ($it['note'] !== '') { $d .= ($d !== '' ? '. ' : '') . 'Note: “' . $it['note'] . '”'; } ?>
<div class="line"><div><b><?= ($gone = $it['removed_reason'] !== null) ? '<s>' : '' ?><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?><?= $gone ? '</s>' : '' ?></b><?php if ($gone): ?><div class="small"><?= $it['removed_reason'] === 'unavailable' ? 'Not available' : 'Taken off your order' ?><?= (int) $it['was_refunded'] === 1 ? ', refunded' : '' ?></div><?php endif; ?><?php if ($d !== ''): ?><div class="muted xs"><?= e($d) ?></div><?php endif; ?></div><span><?= $gone && (int) $it['was_charged'] === 0 ? '' : e(peso((int) $it['line_total'])) ?></span></div>
<?php endforeach; ?>
<?= \Tto\View\View::partial('partials/reward-line', ['reward' => $order['reward'], 'discount' => (int) $order['discount']]) ?>
<div class="total"><span><?= $refunded ? 'Refunded' : ($status === 'cancelled' ? 'Total (not charged)' : ($isPaid ? 'Paid' : ($status === 'picked_up' ? 'Total' : 'To pay at pickup'))) ?></span><span><?= e(peso((int) $order['total'])) ?></span></div>
<?php if (($order['payment_status'] ?? null) === 'partially_refunded'): ?><p class="muted small">Part of this payment was given back.</p><?php endif; ?>
<?php if (!$final && !$isPaid && !$free): ?><p class="muted xs mt cash-line"><?= icon('cash') ?>Cash or GCash at the counter.</p><?php endif; ?>
<?php
$k = $status === 'picked_up' ? 'given' : 'coming';
$gives = $points !== null && $points[$k] > 0 ? [\Tto\Loyalty\LoyaltyService::text($points[$k])] : [];
foreach ($stickers as $s) {
    if ($s[$k] > 0) {
        $gives[] = \Tto\Loyalty\LoyaltyService::stickerText($s[$k]) . ' for ' . $s['campaign'];
    }
}
?>
<?php if ($gives !== [] && $status !== 'cancelled'): ?><p class="small mt no-mb"><?= $status === 'picked_up' ? 'You collected ' : 'You\'ll collect ' ?><?= e(\Tto\Loyalty\Rules::listed($gives)) ?><?= $status === 'picked_up' ? ' with this order.' : ' when this order is paid and picked up.' ?></p><?php endif; ?>
<?php if ($final && ($order['channel'] ?? 'website') !== 'pos'): ?><p class="muted xs no-mb">Pickup was <?= e($pickupWhen) ?>.</p><?php endif; ?>
</div>
<?php if ($canCancel): ?>
<details class="cancel-order mt"><summary class="btn quiet sm">Cancel order</summary>
<form class="panel" method="post" action="<?= e(url('/order/' . $order['public_token'] . '/cancel')) ?>"><?= \Tto\Auth\Csrf::field() ?>
<p><b>Cancel order <?= e((string) $order['order_number']) ?>?</b> You can't undo this. You can cancel until the café starts preparing it.</p>
<button class="btn danger sm" type="submit">Yes, cancel my order</button>
</form></details>
<?php endif; ?>
<p class="muted small mt cash-line"><?= icon('phone') ?>Need to change something? Call the café: <?= e(\Tto\Settings::get('cafe_phone', '(sample) 0000 000 0000')) ?>.</p>
</div></section>
