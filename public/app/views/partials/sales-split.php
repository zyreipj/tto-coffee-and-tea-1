<?php
/** Sales, refunds and net sales, split by payment method or by where the order was made. @var string $by "method" or "channel" @var array<string,mixed> $s from Sales::forPeriod() */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
$names = $by === 'method' ? PaymentService::METHODS : ['pos' => 'Counter', 'website' => 'Online'];
$rows = array_map(static fn (string $k): array => [$names[$k] ?? $k, $s["by_$by"][$k] ?? 0, $s["refunds_by_$by"][$k] ?? 0], array_keys($s["by_$by"] + $s["refunds_by_$by"]));
if ($s['unrecorded_orders'] > 0) {
    $rows[] = ['Before payments were recorded', $s['unrecorded'], 0];
}
?>
<div class="table-wrap"><table class="t fig"><caption class="sr">Sales by <?= $by === 'method' ? 'payment method' : 'where the order was made' ?></caption>
<thead><tr><th scope="col"><?= $by === 'method' ? 'Paid by' : 'Order' ?></th><th scope="col" class="num">Sales</th><th scope="col" class="num">Refunds</th><th scope="col" class="num">Net sales</th></tr></thead>
<tbody><?php foreach ($rows as [$name, $sales, $back]): ?><tr><th scope="row"><?= e((string) $name) ?></th><td class="num" data-l="Sales"><?= e(Money::format($sales)) ?></td><td class="num" data-l="Refunds"><?= e(Money::format($back)) ?></td><td class="num" data-l="Net sales"><?= e(Money::format($sales - $back)) ?></td></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Total</th><td class="num" data-l="Sales"><?= e(Money::format($s['sales'])) ?></td><td class="num" data-l="Refunds"><?= e(Money::format($s['refunds'])) ?></td><td class="num" data-l="Net sales"><?= e(Money::format($s['net'])) ?></td></tr></tfoot></table></div>
