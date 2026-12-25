<?php
/**
 * @var DateTimeImmutable $day @var DateTimeImmutable $today @var ?string $notice
 * @var \Tto\Report\Period $period the same day @var array<int,string> $branches @var bool $link whether figures may link to their payments
 * @var array<string,mixed> $s from Summary::forDay(), amounts in centavos @var list<array> $issues from Reconciliation @var list<array> $requests
 */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;

$isToday = $day->format('Y-m-d') === $today->format('Y-m-d');
$prev = $day->modify('-1 day')->format('Y-m-d');
$next = $day->modify('+1 day');
$more = $period->branchQuery() === [] ? '' : '&' . http_build_query($period->branchQuery()); // stay on the same branch
$heading = $isToday ? 'Today, ' . $day->format('l j F Y') : $day->format('l j F Y');
$maxQty = max([1, ...array_column($s['top'], 'qty')]);
$width = static fn (int $qty): int => (int) (round($qty / $maxQty * 20) * 5); // width classes in 5% steps (no inline styles: CSP)
?>
<div class="toolbar summary-head"><div><h1>Daily summary</h1><p class="muted small no-mb"><?= e($heading) ?></p></div>
<form class="day-form" method="get" action="<?= e(url('/admin/summary')) ?>">
<div class="field no-mb"><label for="day" class="xs">Day</label><input id="day" type="date" name="day" value="<?= e($day->format('Y-m-d')) ?>" max="<?= e($today->format('Y-m-d')) ?>"></div>
<?= \Tto\View\View::partial('partials/branch-choice', ['branches' => $branches, 'branch' => $period->branch]) ?>
<button class="btn quiet sm" type="submit">Show</button>
</form></div>
<p class="day-nav small"><a href="<?= e(url('/admin/summary') . '?day=' . $prev . $more) ?>">Previous day</a><?php if (!$isToday): ?> · <a href="<?= e(url('/admin/summary') . '?day=' . $next->format('Y-m-d') . $more) ?>">Next day</a> · <a href="<?= e(url('/admin/summary') . '?day=' . $today->format('Y-m-d') . $more) ?>">Today</a><?php endif; ?></p>
<?php if ($notice): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($notice) ?></span></div><?php endif; ?>

<?= \Tto\View\View::partial('partials/request-list', ['requests' => $requests]) ?>
<div class="kpis">
<div class="kpi lead"><span class="small">Net sales</span><b><?= e(Money::format($s['net'])) ?></b></div>
<div class="kpi"><span class="muted small">Orders</span><b><?= (int) $s['placed'] ?></b></div>
<div class="kpi"><span class="muted small">Average order</span><b><?= e(Money::format($s['average'])) ?></b></div>
<div class="kpi"><span class="muted small">Cancelled</span><b><?= (int) $s['cancelled'] ?></b></div>
</div>
<p class="muted xs mt"><?= (int) $s['paid'] ?> paid<?php if ($s['to_pay'] > 0): ?>, <?= (int) $s['to_pay'] ?> still to be paid (not counted in sales)<?php endif; ?><?php if ($s['open'] > 0): ?>, <?= (int) $s['open'] ?> still open<?php endif; ?><?php if ($s['free'] > 0): ?>, <?= (int) $s['free'] ?> with nothing to pay because a reward covered it<?php endif; ?>. Orders doesn't include cancelled ones. Average order is sales before refunds, divided by paid orders<?= $s['free'] > 0 ? ', without the ones with nothing to pay' : '' ?>.</p>

<div class="panel mt-lg"><h2 class="h-md">Payments</h2>
<?php foreach ([...array_map(static fn ($k) => [PaymentService::METHODS[$k] ?? $k, $s['by_method'][$k]], array_keys($s['by_method'])), ['Counter orders', $s['by_channel']['pos']], ['Online orders', $s['by_channel']['website']]] as [$label, $amount]): ?><div class="line"><span><?= e($label) ?></span><b class="num"><?= e(Money::format($amount)) ?></b></div>
<?php endforeach; ?>
<?php if ($s['unrecorded_orders'] > 0): ?><div class="line"><span>Before payments were recorded</span><b class="num"><?= e(Money::format($s['unrecorded'])) ?></b></div><?php endif; ?>
<?php if ($s['discounts'] > 0): ?><div class="line"><span>Gross sales<br><span class="muted small">At menu prices</span></span><b class="num"><?= e(Money::format($s['gross'])) ?></b></div>
<div class="line"><span>Discounts<br><span class="muted small">Given as rewards, from points and full sticker cards. Not in sales, and not a refund</span></span><b class="num"><?= e(Money::format(-$s['discounts'])) ?></b></div><?php endif; ?>
<div class="line"><b>Sales</b><b class="num"><?= e(Money::format($s['sales'])) ?></b></div>
<?php foreach ($s['refunds_by_method'] as $k => $amount): if ($amount > 0): ?><div class="line"><span>Refunds, <?= e(PaymentService::METHODS[$k] ?? $k) ?></span><b class="num"><?= e(Money::format(-$amount)) ?></b></div><?php endif; endforeach; ?>
<div class="line"><b>Net sales</b><b class="num"><?= e(Money::format($s['net'])) ?></b></div>
<p class="muted small">Cash from sales should be <?= e(Money::format($s['by_method']['cash'] - $s['refunds_by_method']['cash'])) ?>, without the change you started the day with. GCash should be <?= e(Money::format($s['by_method']['gcash'] - $s['refunds_by_method']['gcash'])) ?>: compare it with the café's GCash app every day.</p>
<p class="small"><?= $s['corrections'] === 1 ? '1 payment method was corrected' : (int) $s['corrections'] . ' payment methods were corrected' ?> by cashiers, and <?= $s['voids'] === 1 ? '1 payment was voided' : (int) $s['voids'] . ' payments were voided' ?>.</p>
<?= \Tto\View\View::partial('partials/mismatches', ['issues' => $issues, 'link' => $link]) ?>
<?php if ($link): ?><p class="mt no-mb"><a href="<?= e(url('/admin/payments') . '?day=' . $day->format('Y-m-d')) ?>">See this day's payments</a></p><?php endif; ?>
</div>

<div class="panel mt-lg"><h2 class="h-md">Top items</h2>
<?php if ($s['top'] === []): ?>
<p class="muted no-mb">No paid orders <?= $isToday ? 'yet today' : 'on this day' ?>.</p>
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
<p class="muted xs mt">Sales are the payments recorded that day. Net sales is sales minus the refunds given that day. It isn't income or profit. This is a summary, not an accounting record. Days run midnight to midnight, Manila time.</p>
