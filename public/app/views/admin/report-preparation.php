<?php
/** @var \Tto\Report\Period $period @var array<int,string> $branches @var array<string,mixed> $t from PrepTimes::forPeriod(), times in seconds */
defined('TTO_PUBLIC') || exit;
use Tto\Report\Items;
use Tto\Report\PrepTimes;
use Tto\View\View;

$rows = static fn (array $rows): string => implode('', array_map(static fn (array $r): string => '<tr><th scope="row">' . e($r[0]) . '</th>'
    . '<td class="num" data-l="Half within">' . ($r[1]['half'] === null ? '–' : e(PrepTimes::text($r[1]['half']))) . '</td>'
    . '<td class="num" data-l="9 of 10 within">' . ($r[1]['most'] === null ? '–' : e(PrepTimes::text($r[1]['most']))) . '</td>'
    . '<td class="num" data-l="Measured">' . number_format($r[1]['n']) . '</td></tr>', $rows));
$head = static fn (string $caption, string $first): string => '<caption class="sr">' . e($caption) . '</caption><thead><tr><th scope="col">' . e($first) . '</th><th scope="col" class="num">Half within</th><th scope="col" class="num">9 of 10 within</th><th scope="col" class="num">Measured</th></tr></thead>';
$line = static fn (string $label, string $value, string $means): string => '<div class="line"><span>' . e($label) . '<br><span class="muted small">' . e($means) . '</span></span><b class="num">' . e($value) . '</b></div>';
$part = static fn (string $label, int $n, int $all, string $what): string => $line($label, $all === 0 ? '–' : Items::share($n, $all), $all === 0 ? 'None measured.' : number_format($n) . ' of ' . number_format($all) . ' ' . $what);
$left = $t['left_out'];
$any = $t['items']['all']['n'] > 0 || $t['ready']['n'] > 0 || $t['online'] > 0;
?>
<div class="toolbar summary-head"><div><h1>Preparation times</h1><p class="muted small no-mb"><?= e($period->label()) ?><?= $period->includesToday() ? ', so far' : '' ?></p></div></div>
<?= View::partial('partials/report-tabs', ['on' => 'preparation', 'period' => $period]) ?>
<?= View::partial('partials/period-form', ['period' => $period, 'branches' => $branches, 'path' => '/admin/reports/preparation']) ?>
<?= View::partial('partials/downloads', ['on' => 'preparation', 'period' => $period]) ?>
<p class="muted small">These times run from tap to tap on the kitchen and orders screens. They measure taps, not work: a late tap counts as a long time. Each one counts on the day the item or order became ready.</p>
<?php if (!$any): ?><p class="panel muted mt">No preparation times were recorded in this period<?= $period->includesToday() ? ' yet' : '' ?>.</p><?php else: ?>

<div class="mt-lg"><h2 class="h-md">Orders</h2>
<div class="table-wrap"><table class="t fig"><?= $head('How long orders took', 'From receiving the order') ?>
<tbody><?= $rows([['Until started, counter orders', $t['started']['pos']], ['Until ready, counter orders', $t['ready']], ['Until started, online orders', $t['started']['website']]]) ?></tbody></table></div>
<p class="muted small mt">Online orders are often placed hours before pickup, so a long wait until they are started is normal.</p>
<div class="panel mt"><?= $part('Slow counter orders', $t['late'], $t['ready']['n'], 'took ' . $t['late_minutes'] . ' minutes or longer until ready. That is the "Late" setting on Opening hours today.') ?>
<?= $part('Online orders ready on time', $t['on_time'], $t['online'], 'were ready at or before their pickup time.') ?></div></div>

<div class="mt-lg"><h2 class="h-md">Making an item</h2>
<div class="table-wrap"><table class="t fig"><?= $head('How long items took, by where the order was made and by menu group', 'From started to ready') ?>
<tbody><?= $rows([['All items', $t['items']['all']], ['Counter orders', $t['items']['pos']], ['Online orders', $t['items']['website']]]) ?></tbody>
<tbody><tr class="part"><th scope="rowgroup" colspan="4">By group</th></tr><?= $rows(array_map(static fn (array $g): array => [$g['name'], $g], $t['groups'])) ?></tbody></table></div>
<p class="muted small mt no-mb">Two of the same item in one order line count as one. If "Ready" was undone, the extra time counts.<?php if ($t['unsaved'] > 0): ?> <?= $t['unsaved'] === 1 ? '1 item is' : number_format($t['unsaved']) . ' items are' ?> from before the group was saved with each sale, and counted in the group the item is in today.<?php endif; ?></p></div>
<p class="muted small mt">"Half within" is the middle: half were faster, half slower. "9 of 10 within" is shown from <?= PrepTimes::FEW ?> measured, because one slow order would decide it before that.</p>
<?php endif; ?>

<div class="panel mt-lg"><h2 class="h-md">Not measured</h2>
<?= $line('Orders handed over at once', number_format($left['handed']), '"Hand over now" on the POS: there was nothing to prepare.') ?>
<?= $line('Items never started', number_format($left['unstarted']), 'Marked ready without a "Start" tap first.') ?>
<?= $line('Items taken off', number_format($left['removed']), 'Taken off their order. These count on the day they were taken off.') ?>
<?php if ($left['before'] > 0): ?><?= $line('Items from before times were recorded', number_format($left['before']), 'Finished or started before the kitchen screen saved each tap.') ?><?php endif; ?></div>
<p class="muted xs mt">Days run midnight to midnight, Manila time.</p>
