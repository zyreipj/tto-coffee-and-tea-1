<?php
/** What the matching check found. @var list<array{number:string, payment_id:?int, text:string}> $issues @var bool $link whether to link to the payments */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Reconciliation;
$n = count($issues);
if ($n === 0): ?><div class="notice ok"><?= icon('check') ?><span>Payments and orders match.</span></div>
<?php else: ?><div class="notice error"><?= icon('alert') ?><div><b>Payments and orders don't match:</b><?php if ($n > 1): ?> <?= number_format($n) ?> problems<?= $n > Reconciliation::LISTED ? '. The first ' . Reconciliation::LISTED . ' are listed' : '' ?>.<?php endif; ?><ul class="changes"><?php foreach (array_slice($issues, 0, Reconciliation::LISTED) as $i): ?><li><?php if ($i['payment_id'] !== null && $link): ?><a href="<?= e(url('/admin/payments/' . $i['payment_id'])) ?>"><?= e($i['number']) ?></a><?php else: ?><?= e($i['number']) ?><?php endif; ?>: <?= e($i['text']) ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>

