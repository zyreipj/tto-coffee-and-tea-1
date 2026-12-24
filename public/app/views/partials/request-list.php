<?php
/** Requests from cashiers that wait for an answer. @var list<array> $requests */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Requests;
if ($requests === []) {
    return;
}
?>
<div class="notice error mb"><?= icon('bell') ?><div><b><?= count($requests) === 1 ? '1 request is' : count($requests) . ' requests are' ?> waiting for a manager</b><ul class="changes"><?php foreach ($requests as $q): ?><li><a href="<?= e(url('/admin/payments/' . (int) $q['payment_id'])) ?>"><?= e($q['order_number']) ?></a>: <?= e(Requests::describe($q)) ?>. <?= e($q['requested_by_name']) ?>, <?= e((new DateTimeImmutable((string) $q['requested_at']))->format('j M, g:i A')) ?></li><?php endforeach; ?></ul></div></div>
