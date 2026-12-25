<?php
/**
 * @var \Tto\Report\Period $period @var array<int,string> $branches @var string $sort a key of Items::SORTS
 * @var array<string,mixed> $sold from Items::forPeriod(), amounts in centavos @var list<array{name:string, qty:int}> $extras
 */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Money;
use Tto\Report\Items;
use Tto\View\View;

$cell = static fn (string $label, string $value): string => '<td class="num" data-l="' . e($label) . '">' . e($value) . '</td>';
$sum = static fn (array $r): string => $cell('Quantity', number_format($r['qty'])) . $cell('Amount', Money::format($r['amount'])) . $cell('Share', Items::share($r['amount'], $sold['gross']));
$total = ['qty' => $sold['qty'], 'amount' => $sold['gross']];
$none = 'Nothing was sold ' . ($period->includesToday() ? 'in this period yet.' : 'in this period.');
?>
<div class="toolbar summary-head"><div><h1>Items and groups</h1><p class="muted small no-mb"><?= e($period->label()) ?><?= $period->includesToday() ? ', so far' : '' ?></p></div></div>
<?= View::partial('partials/report-tabs', ['on' => 'items', 'period' => $period]) ?>
<?= View::partial('partials/period-form', ['period' => $period, 'branches' => $branches, 'path' => '/admin/reports/items', 'keep' => $sort === 'amount' ? [] : ['sort' => $sort]]) ?>
<?= View::partial('partials/downloads', ['on' => 'items', 'period' => $period]) ?>
<p class="muted small">Amounts are menu prices with extras, before discounts and refunds. They count on the day the order was paid. Items and groups each add up to gross sales. A discount is saved for the whole order, so there is no amount after discounts for each item.</p>
<?php if ($sold['unsaved'] > 0): ?><p class="muted small">This period has <?= $sold['unsaved'] === 1 ? '1 order line' : number_format($sold['unsaved']) . ' order lines' ?> from before the group was saved with each sale. <?= $sold['unsaved'] === 1 ? 'It is' : 'They are' ?> counted in the group the item is in today.</p><?php endif; ?>

<div class="mt-lg"><h2 class="h-md">Groups</h2>
<?php if ($sold['groups'] === []): ?><p class="panel muted"><?= e($none) ?></p><?php else: ?>
<div class="table-wrap"><table class="t fig"><caption class="sr">Sales by menu group, with the total at the end</caption>
<thead><tr><th scope="col">Group</th><th scope="col" class="num">Quantity</th><th scope="col" class="num">Amount</th><th scope="col" class="num">Share</th></tr></thead>
<tbody><?php foreach ($sold['groups'] as $g): ?><tr><th scope="row"><?= e($g['name']) ?></th><?= $sum($g) ?></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Total, gross sales</th><?= $sum($total) ?></tr></tfoot></table></div><?php endif; ?></div>

<div class="mt-lg"><h2 class="h-md" id="items">Items</h2>
<?php if ($sold['items'] === []): ?><p class="panel muted"><?= e($none) ?></p><?php else: ?>
<nav class="sub-nav" aria-label="Sort by"><?php foreach (Items::SORTS as $k => $label): ?><a href="<?= e(url('/admin/reports/items') . $period->query() . ($k === 'amount' ? '' : "&sort=$k") . '#items') ?>"<?= $sort === $k ? ' aria-current="true"' : '' ?>>By <?= e(strtolower($label)) ?></a><?php endforeach; ?></nav>
<div class="table-wrap"><table class="t fig"><caption class="sr">Every item sold, highest <?= e(strtolower(Items::SORTS[$sort])) ?> first, with the total at the end</caption>
<thead><tr><th scope="col">Item</th><th scope="col" class="num">Quantity</th><th scope="col" class="num">Amount</th><th scope="col" class="num">Share</th><th scope="col" class="num">Refunds</th></tr></thead>
<tbody><?php foreach ($sold['items'] as $i): ?><tr><th scope="row"><?= e($i['name']) ?><br><span class="muted small"><?= e(implode(', earlier ', $i['groups'])) ?><?= $i['on_menu'] ? '' : '. Removed from the menu' ?></span></th><?= $sum($i) . $cell('Refunds', Money::format($i['refunds'])) ?></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Total, gross sales</th><?= $sum($total) . $cell('Refunds', Money::format($sold['refunds'])) ?></tr></tfoot></table></div>
<p class="muted small mt no-mb">Refunds here are only the ones given for one item. They count on the day the money was given back, so an item can have a refund and no sale.<?php if ($sold['other_refunds'] > 0): ?> Another <?= e(Money::format($sold['other_refunds'])) ?> was refunded for whole orders or parts of them, which can't be split over items.<?php endif; ?></p><?php endif; ?></div>

<div class="panel mt-lg"><h2 class="h-md">Extras</h2>
<?php if ($extras === []): ?><p class="muted no-mb"><?= $period->includesToday() ? 'No extras were sold in this period yet.' : 'No extras were sold in this period.' ?></p><?php else: ?>
<?php foreach ($extras as $x): ?><div class="line"><span><?= e($x['name']) ?></span><b class="num"><?= number_format($x['qty']) ?></b></div><?php endforeach; ?>
<p class="muted small mt no-mb">How often each extra was sold. Its price is already in the amount of the item it was added to.</p><?php endif; ?></div>
<p class="muted xs mt">This is a summary, not an accounting record. Days run midnight to midnight, Manila time.</p>
