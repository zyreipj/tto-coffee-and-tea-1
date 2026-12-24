<?php
/** @var array $p from Payments::find() */
defined('TTO_PUBLIC') || exit;
use Tto\Order\Status;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
$when = static fn (string $t): string => (new DateTimeImmutable($t))->format('j M Y, g:i A');
$rows = array_filter([
    'Amount' => Money::format((int) $p['amount_centavos']),
    'Paid by' => PaymentService::METHODS[$p['method']] ?? (string) $p['method'],
    'Cash given' => $p['cash_given_centavos'] !== null ? Money::format((int) $p['cash_given_centavos']) . ', change ' . Money::format((int) $p['change_centavos']) : null,
    'GCash reference' => $p['reference'],
    'Taken' => $when((string) $p['paid_at']) . ' by ' . $p['taken_by_name'] . ($p['device_name'] !== null ? ' on ' . $p['device_name'] : ''),
    'Order' => $p['order_number'] . ', ' . ($p['channel'] === 'pos' ? 'counter' : 'online') . ', ' . mb_strtolower(Status::LABELS[$p['order_status']]) . ', total ' . peso((int) $p['order_total']),
], static fn ($v) => $v !== null);
?>
<div class="toolbar"><h1>Payment for <?= e($p['order_number']) ?></h1><div class="actions"><?php if ($p['live_order_id'] !== null): ?><a class="btn primary sm" href="<?= e(url('/admin/payments/' . (int) $p['id'] . '/receipt')) ?>">Order slip</a><?php endif; ?><a class="btn quiet sm" href="<?= e(url('/admin/payments') . '?day=' . substr((string) $p['paid_at'], 0, 10)) ?>">That day's payments</a></div></div>
<div class="panel"><dl class="pay-facts"><?php foreach ($rows as $k => $v): ?><div><dt class="muted small"><?= e($k) ?></dt><dd><?= e((string) $v) ?></dd></div><?php endforeach; ?></dl></div>
<div class="panel mt-lg"><h2 class="h-md">History</h2><ul class="cancel-list"><?php foreach ($p['events'] as $ev): ?><li><b><?= e(ucfirst((string) $ev['event'])) ?></b> <?= e(Money::format((int) $ev['amount_centavos'])) ?> <span class="muted small"><?= e($when((string) $ev['created_at'])) ?>, <?= e((string) $ev['actor_name']) ?></span></li><?php endforeach; ?></ul></div>
