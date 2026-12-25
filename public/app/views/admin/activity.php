<?php
/**
 * @var \Tto\Report\Period $period @var array<int,string> $branches @var array<int,string> $team names by id @var string $kind @var ?int $member
 * @var ?array{number: string, id: ?int} $order when searched by order number, on any day @var int $page @var list<array> $rows from ActivityLog::search()
 */
defined('TTO_PUBLIC') || exit;
use Tto\Audit\ActivityLog;
use Tto\Audit\ActivityText;
use Tto\View\View;

$keep = array_filter(['kind' => $kind, 'member' => (string) $member], static fn (string $v): bool => $v !== '');
parse_str(ltrim($period->query(), '?'), $days);
$link = static fn (array $with): string => url('/admin/activity') . '?' . http_build_query($days + $keep + $with);
$older = count($rows) > ActivityLog::PAGE;
$rows = array_slice($rows, 0, ActivityLog::PAGE);
$first = ($page - 1) * ActivityLog::PAGE + 1;
$byOrder = $order === null ? [] : ['order' => $order['number']];
?>
<div class="toolbar summary-head"><div><h1>Activity</h1><p class="muted small no-mb"><?= $order !== null ? 'Order ' . e($order['number']) . ' and its payments, any day' : e($period->label()) ?></p></div></div>
<p class="muted small">Who changed what, and when. Records can't be changed or deleted. Customers' names and contact details are never shown.</p>
<?php if ($order === null): ?><?= View::partial('partials/period-form', ['period' => $period, 'branches' => $branches, 'path' => '/admin/activity', 'keep' => $keep]) ?><?php endif; ?>
<form class="day-form activity-form mb" method="get" action="<?= e(url('/admin/activity')) ?>"><?php foreach ($days as $name => $value): ?><input type="hidden" name="<?= e((string) $name) ?>" value="<?= e((string) $value) ?>"><?php endforeach; ?>
<div class="field no-mb"><label for="kind" class="xs">Kind of change</label><select id="kind" name="kind"><option value="">All kinds</option><?php foreach (ActivityText::GROUPS as $k => [$label]): ?><option value="<?= e($k) ?>"<?= $k === $kind ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="field no-mb"><label for="member" class="xs">Done by</label><select id="member" name="member"><option value="">Everyone</option><?php foreach ($team as $id => $name): ?><option value="<?= (int) $id ?>"<?= $id === $member ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
<div class="field no-mb"><label for="order" class="xs">Order number (any day)</label><input id="order" name="order" value="<?= e($order['number'] ?? '') ?>" maxlength="20" autocomplete="off" placeholder="TTO-0012"></div>
<button class="btn quiet sm" type="submit">Search</button><?php if ($keep !== [] || $order !== null): ?><a class="btn quiet sm" href="<?= e(url('/admin/activity') . $period->query()) ?>">Clear search</a><?php endif; ?>
</form>
<?php if ($rows === []): ?>
<div class="panel"><p class="no-mb"><?= $order !== null && $order['id'] === null ? 'There is no order ' . e($order['number']) . '. Check the number.' : ($page > 1 ? 'There are no older records.' : 'No records found.' . ($keep === [] ? '' : ' Choose "All kinds" and "Everyone" to see more.')) ?></p></div>
<?php else: ?>
<p class="muted small"><?= $page === 1 && !$older ? count($rows) . (count($rows) === 1 ? ' record' : ' records') : 'Records ' . number_format($first) . ' to ' . number_format($first + count($rows) - 1) ?>, newest first</p>
<ul class="panel activity-list"><?php foreach ($rows as $r): $at = new DateTimeImmutable($r['at']); ?>
<li><p class="what"><?= e($r['text']) ?></p>
<?php if ($r['lines'] !== []): ?><ul class="small"><?php foreach ($r['lines'] as [$label, $now, $was]): ?><li><?= e($label) ?>: <b><?= e($now) ?></b><?= $was === null ? '' : ' (was ' . e($was) . ')' ?></li><?php endforeach; ?></ul><?php endif; ?>
<p class="muted small"><time datetime="<?= e($at->format('Y-m-d\TH:i:sP')) ?>"><?= e($at->format('D j M Y, g:i A')) ?></time><?= $r['where'] === '' ? '' : ' · ' . e($r['where']) ?><?= $r['hidden'] === 0 ? '' : ' · ' . e(ActivityText::HIDDEN) . ($r['hidden'] > 1 ? ' (' . (int) $r['hidden'] . ')' : '') ?></p></li>
<?php endforeach; ?></ul>
<?php endif; ?>
<?php if ($older || $page > 1): ?><nav class="actions mt" aria-label="Pages"><?php if ($page > 1): ?><a class="btn quiet sm" href="<?= e($link($byOrder + ['page' => $page - 1])) ?>">Newer</a><?php endif; ?><?php if ($older): ?><a class="btn quiet sm" href="<?= e($link($byOrder + ['page' => $page + 1])) ?>">Older</a><?php endif; ?></nav><?php endif; ?>
