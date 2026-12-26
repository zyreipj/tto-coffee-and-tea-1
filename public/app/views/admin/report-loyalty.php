<?php
/**
 * @var \Tto\Report\Period $period @var array<int,string> $branches @var array<string,mixed> $l from Loyalty::forPeriod(), amounts in centavos
 * @var list<array<string,mixed>> $orders from Loyalty::orders() @var int $gross gross sales in centavos @var bool $link whether orders link to their payment
 */
defined('TTO_PUBLIC') || exit;
use Tto\Loyalty\Rewards;
use Tto\Payment\Money;
use Tto\Report\Items;
use Tto\Report\Loyalty;
use Tto\Report\Sales;
use Tto\View\View;

$cell = static fn (string $label, string $value): string => '<td class="num" data-l="' . e($label) . '">' . e($value) . '</td>';
$count = static fn (int $n): string => ($n < 0 ? '−' : '') . number_format(abs($n));
$sum = static fn (array $d): string => $cell('Orders', number_format($d['n'])) . $cell('Discount', Money::format($d['amount'])) . $cell('Share', Items::share($d['amount'], $gross));
$line = static fn (string $label, string $value, string $means): string => '<div class="line"><span>' . e($label) . '<br><span class="muted small">' . e($means) . '</span></span><b class="num">' . e($value) . '</b></div>';
$kind = static fn (array $d): string => $d['source'] === 'none' ? 'The matching check on the Sales report lists these orders.' : Rewards::KINDS[$d['kind']] . ', ' . ($d['source'] === 'card' ? 'for a full sticker card' : 'for points');
$changes = static fn (string $caption, string $unit, array $labels, array $t): string => '<div class="table-wrap"><table class="t fig"><caption class="sr">' . e($caption) . '</caption><thead><tr><th scope="col">What</th><th scope="col" class="num">Times</th><th scope="col" class="num">' . e($unit) . '</th></tr></thead><tbody>'
    . implode('', array_map(static fn (string $k, array $r): string => '<tr><th scope="row">' . e($labels[$k][0]) . '<br><span class="muted small">' . e($labels[$k][1]) . '</span></th>' . $cell('Times', number_format($r['n'])) . $cell($unit, $count($r['sum'])) . '</tr>', array_keys($t['rows']), $t['rows']))
    . '</tbody><tfoot><tr><th scope="row">Change in this period</th>' . $cell('Times', number_format((int) array_sum(array_column($t['rows'], 'n')))) . $cell($unit, $count($t['sum'])) . '</tr></tfoot></table></div>';
$d = $l['discounts'];
$yet = $period->includesToday() ? ' yet' : '';
$happened = static fn (array $t): bool => array_sum(array_column($t['rows'], 'n')) > 0;
?>
<div class="toolbar summary-head"><div><h1>Discounts and loyalty</h1><p class="muted small no-mb"><?= e($period->label()) ?><?= $period->includesToday() ? ', so far' : '' ?></p></div></div>
<?= View::partial('partials/report-tabs', ['on' => 'loyalty', 'period' => $period]) ?>
<?= View::partial('partials/period-form', ['period' => $period, 'branches' => $branches, 'path' => '/admin/reports/loyalty']) ?>
<?= View::partial('partials/downloads', ['on' => 'loyalty', 'period' => $period]) ?>

<div class="mt-lg"><h2 class="h-md">Discounts</h2>
<p class="muted small">What rewards took off orders. They count on the day the order was paid, like sales, and stay when the order is refunded later: that is in Refunds.</p>
<?php if ($d['n'] === 0): ?><p class="panel muted">No discounts in this period<?= $yet ?>.</p><?php else: ?>
<div class="panel"><?php foreach ($d['sources'] as $k => $s): ?><div class="line"><span><?= e(Loyalty::SOURCES[$k]) ?> <span class="muted">×&nbsp;<?= number_format($s['n']) ?></span></span><b class="num"><?= e(Money::format($s['amount'])) ?></b></div><?php endforeach; ?></div>
<div class="table-wrap mt"><table class="t fig"><caption class="sr">Discounts for each reward, highest amount first, with the total at the end</caption>
<thead><tr><th scope="col">Reward</th><th scope="col" class="num">Orders</th><th scope="col" class="num">Discount</th><th scope="col" class="num">Share</th></tr></thead>
<tbody><?php foreach ($d['rewards'] as $r): ?><tr><th scope="row"><?= e($r['name']) ?><br><span class="muted small"><?= e($kind($r)) ?></span></th><?= $sum($r) ?></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Total discounts</th><?= $sum($d) ?></tr></tfoot></table></div>
<p class="muted small mt no-mb">Share is the part of gross sales, <?= e(Money::format($gross)) ?> in this period.</p>
<details class="change-list"><summary>Show the orders<?= $d['n'] > Sales::LIST_LIMIT ? ' (the newest ' . Sales::LIST_LIMIT . ')' : '' ?><span class="sr"> with a discount</span></summary><ul class="cancel-list"><?php foreach ($orders as $o): ?><li><div class="cl-top"><?php if ($link && $o['payment_id'] !== null): ?><a href="<?= e(url('/admin/payments/' . $o['payment_id'])) ?>"><?= e($o['order_number']) ?></a><?php else: ?><b><?= e($o['order_number']) ?></b><?php endif; ?><span class="muted small"><?= e((new DateTimeImmutable($o['at']))->format('j M, g:i A')) ?></span><span class="num"><?= e(Money::format($o['amount'])) ?></span></div><div class="muted small"><?= e($o['reward']) ?>, <?= $o['channel'] === 'pos' ? 'counter' : 'online' ?></div></li><?php endforeach; ?></ul></details><?php endif; ?></div>

<div class="mt-lg"><h2 class="h-md">Points</h2>
<p class="muted small">Points and stickers count on the day they were given, used or taken back. That can be another day than the payment.</p>
<?php if (!$happened($l['points'])): ?><p class="panel muted">No points were earned or used in this period<?= $yet ?>.</p><?php else: ?><?= $changes('What happened to points, with the change at the end', 'Points', Loyalty::POINTS, $l['points']) ?><?php endif; ?>
<div class="panel mt"><?= $line('Points customers hold now', number_format($l['held']['points']), $l['held']['accounts'] === 0 ? 'Nobody has points. As of now, whatever period is chosen.' : 'On ' . number_format($l['held']['accounts']) . ($l['held']['accounts'] === 1 ? ' account' : ' accounts') . ', as of now, whatever period is chosen.' . ($branches === [] ? '' : ' Points can be used at every branch, so this is for all of them.')) ?>
<?php if ($l['held']['owing'] > 0): ?><?= $line('Points below zero now', $count(-$l['held']['owed']), 'On ' . number_format($l['held']['owing']) . ($l['held']['owing'] === 1 ? ' account' : ' accounts') . '. Points that were already used were taken back after a refund. New points fill this first.') ?><?php endif; ?></div></div>

<?php if (array_sum($l['invitations']) > 0): ?><div class="mt-lg"><h2 class="h-md">Invitations</h2>
<div class="panel"><?php foreach (Loyalty::INVITATIONS as $k => $label): ?><?= $line($label[0], number_format($l['invitations'][$k]), $label[1]) ?><?php endforeach; ?></div></div>

<?php endif; ?><div class="mt-lg"><h2 class="h-md">Stickers</h2>
<?php if (!$happened($l['stickers']) && $l['campaigns'] === []): ?><p class="panel muted">No stickers were given in this period<?= $yet ?>.</p><?php else: ?><?= $changes('What happened to stickers, with the change at the end', 'Stickers', Loyalty::STICKERS, $l['stickers']) ?><?php endif; ?>
<div class="panel mt"><?= $line('Cards completed', number_format($l['cards']['completed']), 'Full for the first time in this period.' . ($l['cards']['withdrawn'] > 0 ? ' ' . number_format($l['cards']['withdrawn']) . ' of them ' . ($l['cards']['withdrawn'] === 1 ? 'has' : 'have') . ' lost a sticker since, before the reward was used.' : '')) ?>
<?= $line('Rewards used', number_format($l['cards']['used']), 'Full cards used on an order made in this period.') ?>
<?php if ($l['cards']['returned'] > 0): ?><?= $line('Rewards given back', number_format($l['cards']['returned']), 'The order was cancelled or refunded, or its free item was taken off. The card can be used again.') ?><?php endif; ?></div>
<?php if ($l['campaigns'] !== []): ?><div class="table-wrap mt"><table class="t fig"><caption class="sr">Stickers for each campaign</caption>
<thead><tr><th scope="col">Campaign</th><th scope="col" class="num">Stickers given</th><th scope="col" class="num">Cards completed</th><th scope="col" class="num">Rewards used</th></tr></thead>
<tbody><?php foreach ($l['campaigns'] as $c): ?><tr><th scope="row"><?= e($c['name']) ?></th><?= $cell('Stickers given', number_format($c['given'])) . $cell('Cards completed', number_format($c['completed'])) . $cell('Rewards used', number_format($c['used'])) ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
<p class="muted xs mt">This is a summary, not an accounting record. Days run midnight to midnight, Manila time.</p>
