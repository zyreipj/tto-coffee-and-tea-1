<?php
/** The files of a report page, for people who may download them. @var string $on the page, as in report-tabs @var \Tto\Report\Period $period */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Report\Export;
$files = array_filter(Export::REPORTS, static fn (array $r, string $k): bool => $r[1] === $on && Export::allowed($k, $period->branch), ARRAY_FILTER_USE_BOTH);
if ($files === []) {
    return;
}
// The dates themselves, so the file has the days on this page, also when it is opened again after midnight
?>
<form class="downloads mb" method="post" action="<?= e(url('/admin/reports/export')) ?>"><?= Csrf::field() ?>
<input type="hidden" name="from" value="<?= e($period->first->format('Y-m-d')) ?>"><input type="hidden" name="to" value="<?= e($period->last->format('Y-m-d')) ?>"><?php foreach ($period->branchQuery() as $name => $value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= (int) $value ?>"><?php endforeach; ?>

<div class="actions"><?php foreach ($files as $k => [$name]): ?><button class="btn quiet sm" type="submit" name="report" value="<?= e($k) ?>" aria-describedby="downloads-help">Download <?= e(lcfirst($name)) ?></button><?php endforeach; ?></div>
<p id="downloads-help" class="muted small no-mb"><?= count($files) === 1 ? 'A file' : 'Files' ?> for a spreadsheet (CSV), for the days shown here. Every download is saved in <?= \Tto\Auth\Auth::can('activity.view') ? '<a href="' . e(url('/admin/activity') . '?kind=reports') . '">Activity</a>' : 'Activity' ?>.</p>
</form>
