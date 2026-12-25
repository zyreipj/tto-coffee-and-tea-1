<?php
/** @var \Tto\Report\Period $period @var array<int,string> $branches @var array<string,mixed> $s from Sales::forPeriod(), amounts in centavos @var list<array> $issues @var bool $link @var array<string,mixed> $sold from Items::forPeriod() @var array<string,mixed> $loyalty from Loyalty::forPeriod() */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Auth;
use Tto\Payment\Money;
use Tto\Payment\Requests;
use Tto\Report\Items;
use Tto\Report\Loyalty;
use Tto\View\View;
$links = [
    ['/staff', 'Orders', 'New and active orders, sold-out items and the pause switch.', 'orders.manage'],
    ['/admin/menu', 'Menu', 'Items, groups, extras, prices and photos.', 'menu.manage'],
    ['/admin/hours', 'Opening hours', 'When the café and online ordering are open.', 'hours.manage'],
    ['/admin/cafe', 'Café details', 'Address, phone and social links.', 'cafe.manage'],
    ['/admin/summary', 'Daily summary', 'One day at a time, for closing the day.', 'reports.view'],
    ['/admin/reports', 'Reports', 'Sales, items, preparation times, discounts and loyalty for any period.', 'reports.view'],
    ['/admin/payments', 'Payments', 'Every payment, by day or order number.', 'payments.view'],
    ['/admin/loyalty', 'Points', 'How customers collect points, and corrections.', 'loyalty.manage'],
    ['/admin/devices', 'Devices', 'Tablets that can open the POS and kitchen screens.', 'devices.manage'],
    ['/admin/team', 'Team', 'Staff accounts, roles and passwords.', 'team.manage'],
    ['/admin/activity', 'Activity', 'Who changed what, and when.', 'activity.view'],
    ['/pos', 'POS', 'Counter orders and payments.', 'pos.use'],
    ['/kds', 'Kitchen', 'What to prepare, for the kitchen tablet.', 'kds.use'],
];
$lines = static function (array $rows): string {
    return implode('', array_map(static fn (array $r): string => '<div class="line"><span>' . e($r[0]) . '</span><b class="num">' . e($r[1]) . '</b></div>', array_filter($rows)));
};
$top = Items::top($sold['items']);
$bars = static function (array $items): string { // width classes in 5% steps (no inline styles: CSP)
    $most = max([1, ...array_column($items, 'amount')]);
    return '<div class="bars">' . implode('', array_map(static fn (array $i, int $n): string => '<div class="bar"><span>' . e($i['name']) . '</span><span class="b" aria-hidden="true"><i class="w-' . (int) (round($i['amount'] / $most * 20) * 5) . ' bd' . $n . '"></i></span><span class="num"><b>' . e(Money::format($i['amount'])) . '</b> · ' . number_format($i['qty']) . ' sold</span></div>', $items, array_keys($items))) . '</div>';
};
?>
<div class="toolbar summary-head"><div><h1>Overview</h1><p class="muted small no-mb"><?= e($period->label()) ?><?= $period->includesToday() ? ', so far' : '' ?></p></div></div>
<?php if (Auth::can('payments.view')): ?><?= View::partial('partials/request-list', ['requests' => Requests::open()]) ?><?php endif; ?>
<?php if ($issues !== []): ?><div class="mb"><?= View::partial('partials/mismatches', ['issues' => $issues, 'link' => $link]) ?></div><?php endif; ?>
<?= View::partial('partials/period-form', ['period' => $period, 'branches' => $branches, 'path' => '/admin']) ?>
<div class="kpis<?= max(array_map(static fn (string $k): int => mb_strlen(Money::format($s[$k])), ['net', 'sales'])) > 8 ? ' long' : '' ?>">
<div class="kpi lead"><span class="small">Net sales</span><b><?= e(Money::format($s['net'])) ?></b></div>
<div class="kpi"><span class="muted small">Sales</span><b><?= e(Money::format($s['sales'])) ?></b></div>
<div class="kpi"><span class="muted small">Paid orders</span><b><?= number_format($s['paid']) ?></b></div>
<div class="kpi"><span class="muted small">Average order</span><b><?= e(Money::format($s['average'])) ?></b></div>
</div>
<p class="muted xs mt">Net sales is sales minus refunds. It isn't income or profit.</p>
<div class="overview-panels mt-lg">
<div class="panel"><h2 class="h-md">Payments</h2><?= View::partial('partials/sales-split', ['by' => 'method', 's' => $s]) ?>
<?= $lines([$s['discounts'] > 0 ? ['Discounts, not in sales', Money::format($s['discounts'])] : null]) ?></div>
<div class="panel"><h2 class="h-md">Orders</h2><?= $lines([
    ['Orders made', number_format($s['placed'])],
    ['Still open', number_format($s['open'])],
    ['Still to be paid', number_format($s['to_pay'])],
    ['Cancelled', number_format($s['cancelled'])],
    $s['free'] > 0 ? ['With nothing to pay, because of a reward', number_format($s['free'])] : null,
    ['Active members', number_format($s['members'])],
]) ?></div>
<div class="panel"><h2 class="h-md">Top items</h2>
<?php if ($top === []): ?><p class="muted no-mb">Nothing sold<?= $period->includesToday() ? ' yet' : '' ?>.</p><?php else: ?><?= $bars($top) ?>
<p class="muted xs mt no-mb">By amount, at menu prices, before discounts and refunds.</p><?php endif; ?></div>
<div class="panel"><h2 class="h-md">Groups</h2>
<?php if ($sold['groups'] === []): ?><p class="muted no-mb">Nothing sold<?= $period->includesToday() ? ' yet' : '' ?>.</p><?php else: ?><?= $lines(array_map(static fn (array $g): array => [$g['name'] . ', ' . Items::share($g['amount'], $sold['gross']), Money::format($g['amount'])], $sold['groups'])) ?><?php endif; ?></div>
<?php if (Loyalty::any($loyalty)): [$given, $points, $stickers] = [$loyalty['discounts']['sources'], $loyalty['points']['rows'], $loyalty['stickers']['rows']]; ?><div class="panel"><h2 class="h-md">Discounts and loyalty</h2><?= $lines([
    ...array_map(static fn (string $k, array $d): ?array => $d['n'] > 0 ? [Loyalty::SOURCES[$k] . ", ×\u{A0}" . number_format($d['n']), Money::format($d['amount'])] : null, array_keys($given), $given),
    ['Points earned', number_format($points['collected']['sum'])],
    ['Points used', number_format(-$points['used']['sum'])],
    ['Points customers hold now', number_format($loyalty['held']['points'])],
    ['Stickers given', number_format($stickers['collected']['sum'])],
    ['Sticker cards completed', number_format($loyalty['cards']['completed'])],
    ['Rewards used from full cards', number_format($loyalty['cards']['used'])],
]) ?></div><?php endif; ?>

</div>
<?php if ($issues === []): ?><div class="mt"><?= View::partial('partials/mismatches', ['issues' => $issues, 'link' => $link]) ?></div><?php endif; ?>
<p class="mt"><a href="<?= e(url('/admin/reports') . $period->query()) ?>">See the full report</a> · <a href="<?= e(url('/admin/reports/items') . $period->query()) ?>">See all items</a> · <a href="<?= e(url('/admin/reports/loyalty') . $period->query()) ?>">See discounts and loyalty</a></p>
<h2 class="h-md mt-lg">Screens</h2>
<ul class="link-cards"><?php foreach ($links as [$href, $label, $text, $permission]): if (!Auth::can($permission)) { continue; } ?><li><a class="panel" href="<?= e(url($href)) ?>"><b><?= e($label) ?></b><span class="muted small"><?= e($text) ?></span></a></li><?php endforeach; ?></ul>
