<?php
/**
 * @var \Tto\Report\Period $period @var array<int,string> $branches @var array<string,mixed> $s from Sales::forPeriod(), amounts in centavos
 * @var list<array> $issues @var bool $link @var ?array<string,list<array>> $changes from Sales::changes(), null when the payments can't be opened
 */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
use Tto\Report\Sales;
use Tto\View\View;

$line = static fn (string $label, string $value, string $means = '', bool $main = false): string => '<div class="line"><span>' . ($main ? '<b>' . e($label) . '</b>' : e($label)) . ($means === '' ? '' : '<br><span class="muted small">' . e($means) . '</span>') . '</span><b class="num">' . e($value) . '</b></div>';
$money = static fn (string $k): string => Money::format($s[$k]);
$number = static fn (string $k): string => number_format($s[$k]);
$most = max([1, ...array_column($s['days'], 'sales')]);
$width = static fn (int $sales): int => (int) (round($sales / $most * 20) * 5); // width classes in 5% steps (no inline styles: CSP)
$cells = [['gross', 'Gross sales'], ['discounts', 'Discounts'], ['sales', 'Sales'], ['refunds', 'Refunds'], ['net', 'Net sales']];
$kinds = [
    ['refunds', 'Refunds', $s['refund_count'], $s['refunds'], array_map(static fn (array $r): array => [Sales::reason('refund', $r['reason']) . ', ' . PaymentService::methodLabel($r['method']), $r['n'], $r['amount']], $s['refund_kinds']), 'Money given back in this period, also for earlier sales.'],
    ['voids', 'Voided payments', $s['voids'], $s['voided'], array_map(static fn (array $r): array => [Sales::reason('void', $r['reason']) . ', ' . PaymentService::methodLabel($r['method']), $r['n'], $r['amount']], $s['void_kinds']), 'Payments entered by mistake. They are in no other figure on this page.'],
    ['corrections', 'Corrected payment methods', $s['corrections'], $s['corrected'], array_map(static fn (array $r): array => [(string) $r['detail'], $r['n'], $r['amount']], $s['correction_kinds']), 'The sale counts under the corrected method. Its amount stayed the same.'],
];
?>
<div class="toolbar summary-head"><div><h1>Reports</h1><p class="muted small no-mb"><?= e($period->label()) ?><?= $period->includesToday() ? ', so far' : '' ?></p></div></div>
<?= View::partial('partials/report-tabs', ['on' => '', 'period' => $period]) ?>
<?= View::partial('partials/period-form', ['period' => $period, 'branches' => $branches, 'path' => '/admin/reports']) ?>
<?= View::partial('partials/downloads', ['on' => '', 'period' => $period]) ?>
<?php if ($issues !== []): ?><?= View::partial('partials/mismatches', ['issues' => $issues, 'link' => $link]) ?><?php endif; ?>

<div class="panel mt"><h2 class="h-md">Sales</h2>
<?= $line('Gross sales', $money('gross'), 'Every item sold, at its menu price with extras, before discounts and refunds. Counts on the day the order was paid.') ?>
<?= $line('Discounts', Money::format(-$s['discounts']), 'Taken off the price before paying: rewards from points and full sticker cards.') ?>
<?= $line('Sales', $money('sales'), 'Gross sales minus discounts. The same as the payments taken' . ($s['unrecorded_orders'] > 0 ? ', plus the orders from before payments were recorded.' : '.'), true) ?>
<?= $line('Refunds', Money::format(-$s['refunds']), 'Money given back. Counts on the day it was given back, even if the sale was earlier.') ?>
<?= $line('Net sales', $money('net'), 'Sales minus refunds. Not income or profit.', true) ?>
</div>

<div class="panel mt-lg"><h2 class="h-md">Cash and GCash</h2><?= View::partial('partials/sales-split', ['by' => 'method', 's' => $s]) ?></div>
<div class="panel mt-lg"><h2 class="h-md">Counter and online</h2><?= View::partial('partials/sales-split', ['by' => 'channel', 's' => $s]) ?>
<?php if ($s['unrecorded_orders'] > 0): ?><p class="muted small mt no-mb">Before payments were recorded: orders picked up before this system saved how they were paid. They count on the day they were made.</p><?php endif; ?></div>

<div class="panel mt-lg"><h2 class="h-md">Orders and customers</h2>
<?= $line('Orders', $number('placed'), 'Made in this period, without cancelled ones.') ?>
<?= $line('Paid orders', $number('paid'), 'Paid in this period, whatever day they were made, so this can differ from Orders.') ?>
<?php if ($s['free'] > 0): ?><?= $line('Orders with nothing to pay', $number('free'), 'A reward paid for everything. They are not in paid orders or in the average.') ?><?php endif; ?>
<?= $line('Average order', $money('average'), 'Sales divided by paid orders, to the nearest peso.') ?>
<?= $line('Cancelled', $number('cancelled'), 'Made in this period and cancelled since.') ?>
<?= $line('Still to be paid', $number('to_pay'), 'Made in this period, not cancelled and not paid, as of now.') ?>
<?= $line('Active members', $number('members'), 'Customer accounts with at least one paid order. Guests can\'t be counted. Deleted accounts are left out.') ?>
</div>

<?php if ($period->days() > 1): ?>
<div class="mt-lg"><h2 class="h-md">Day by day</h2>
<div class="table-wrap"><table class="t fig day-table"><caption class="sr">Sales for each day, with the total at the end</caption>
<thead><tr><th scope="col">Day</th><?php foreach ($cells as [, $label]): ?><th scope="col" class="num"><?= e($label) ?></th><?php endforeach; ?><th scope="col" class="num">Paid orders</th></tr></thead>
<tbody><?php foreach ($s['days'] as $date => $d): $day = new DateTimeImmutable($date); ?>
<tr><th scope="row"><?= e($day->format('D j M')) ?><span class="b" aria-hidden="true"><i class="w-<?= $width($d['sales']) ?>"></i></span></th><?php foreach ($cells as [$k, $label]): ?><td class="num" data-l="<?= e($label) ?>"><?= e(Money::format($d[$k])) ?></td><?php endforeach; ?><td class="num" data-l="Paid orders"><?= number_format($d['paid']) ?></td></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Total</th><?php foreach ($cells as [$k, $label]): ?><td class="num" data-l="<?= e($label) ?>"><?= e($money($k)) ?></td><?php endforeach; ?><td class="num" data-l="Paid orders"><?= $number('paid') ?></td></tr></tfoot></table></div>
<p class="muted xs mt no-mb">The bars compare sales. A day is negative when more was given back than sold.</p></div>
<?php endif; ?>

<div class="panel mt-lg"><h2 class="h-md">Voids, refunds and corrections</h2>
<?php foreach ($kinds as [$key, $label, $n, $amount, $rows, $means]): ?>
<section class="change-kind"><h3><?= e($label) ?>: <?= number_format($n) ?><?= $n > 0 ? ', ' . e(Money::format($amount)) : '' ?></h3>
<p class="muted small"><?= e($n === 0 ? 'None in this period.' : $means) ?></p>
<?php foreach ($rows as [$what, $count, $sum]): ?><div class="line"><span><?= e($what) ?> <span class="muted">× <?= number_format($count) ?></span></span><span class="num"><?= e(Money::format($sum)) ?></span></div><?php endforeach; ?>
<?php if (($changes[$key] ?? []) !== []): ?><details class="change-list"><summary>Show the payments<?= $n > Sales::LIST_LIMIT ? ' (the newest ' . Sales::LIST_LIMIT . ')' : '' ?><span class="sr">: <?= e($label) ?></span></summary><ul class="cancel-list"><?php foreach ($changes[$key] as $c): ?><li><div class="cl-top"><a href="<?= e(url('/admin/payments/' . $c['payment_id'])) ?>"><?= e($c['order_number']) ?></a><span class="muted small"><?= e((new DateTimeImmutable($c['at']))->format('j M, g:i A')) ?></span><span class="num"><?= e(Money::format($c['amount'])) ?></span></div><div class="muted small"><?= e($c['what']) ?></div></li><?php endforeach; ?></ul></details><?php endif; ?>
</section>
<?php endforeach; ?>
</div>

<?php if ($issues === []): ?><div class="mt-lg"><?= View::partial('partials/mismatches', ['issues' => $issues, 'link' => $link]) ?></div><?php endif; ?>
<p class="muted xs mt">This is a summary, not an accounting record. Days run midnight to midnight, Manila time.</p>
