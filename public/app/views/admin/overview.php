<?php
/** @var array{placed:int, sales:int, average:int, cancelled:int, open:int} $s */
defined('TTO_PUBLIC') || exit;
$links = [
    ['/staff', 'Orders', 'New and active orders, sold-out items and the pause switch.', 'orders.manage'],
    ['/admin/menu', 'Menu', 'Items, groups, extras, prices and photos.', 'menu.manage'],
    ['/admin/hours', 'Opening hours', 'When the café and online ordering are open.', 'hours.manage'],
    ['/admin/cafe', 'Café details', 'Address, phone and social links.', 'cafe.manage'],
    ['/admin/summary', 'Daily summary', 'Sales, top items and cancelled orders for any day.', 'reports.view'],
    ['/admin/payments', 'Payments', 'Every payment, by day or order number.', 'payments.view'],
    ['/admin/loyalty', 'Points', 'How customers collect points, and corrections.', 'loyalty.manage'],
    ['/admin/devices', 'Devices', 'Tablets that can open the POS and kitchen screens.', 'devices.manage'],
    ['/admin/team', 'Team', 'Staff accounts, roles and passwords.', 'team.manage'],
    ['/pos', 'POS', 'Counter orders and payments.', 'pos.use'],
    ['/kds', 'Kitchen', 'Kitchen screen. View only for now.', 'kds.use'],
];
?>
<div class="toolbar"><div><h1>Overview</h1><p class="muted small no-mb">Today so far</p></div></div>
<?php if (\Tto\Auth\Auth::can('payments.view')): ?><?= \Tto\View\View::partial('partials/request-list', ['requests' => \Tto\Payment\Requests::open()]) ?><?php endif; ?>
<div class="kpis">
<div class="kpi lead"><span class="small"><?= $s['refunds'] > 0 ? 'Sales after refunds' : 'Sales (paid)' ?></span><b><?= e(\Tto\Payment\Money::format($s['net'])) ?></b></div>
<div class="kpi"><span class="muted small">Orders</span><b><?= (int) $s['placed'] ?></b></div>
<div class="kpi"><span class="muted small">Still open</span><b><?= (int) $s['open'] ?></b></div>
<div class="kpi"><span class="muted small">Cancelled</span><b><?= (int) $s['cancelled'] ?></b></div>
</div>
<h2 class="h-md mt-lg">Screens</h2>
<ul class="link-cards"><?php foreach ($links as [$href, $label, $text, $permission]): if (!\Tto\Auth\Auth::can($permission)) { continue; } ?><li><a class="panel" href="<?= e(url($href)) ?>"><b><?= e($label) ?></b><span class="muted small"><?= e($text) ?></span></a></li><?php endforeach; ?></ul>
