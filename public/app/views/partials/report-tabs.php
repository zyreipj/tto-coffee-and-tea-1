<?php
/** The reports, at the top of each of them, for the same period. @var string $on '', 'items', 'preparation', 'loyalty' or 'messages' @var \Tto\Report\Period $period */
defined('TTO_PUBLIC') || exit;
?>
<nav class="sub-nav report-tabs" aria-label="Reports"><?php foreach (['' => 'Sales', 'items' => 'Items and groups', 'preparation' => 'Preparation times', 'loyalty' => 'Discounts and loyalty', 'messages' => 'Messages'] as $k => $label): ?><a href="<?= e(url('/admin/reports' . ($k === '' ? '' : "/$k")) . $period->query()) ?>"<?= $on === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
