<?php
/** One open order. @var array $o from Kitchen::open() @var string $show */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Preparation;
use Tto\Staff\Board;

$id = (int) $o['id'];
$num = (string) $o['order_number'];
$status = (string) $o['status'];
$progress = Preparation::progressText($o['items']);
$next = ['queued' => ['preparing', 'Start', 'primary'], 'preparing' => ['ready', 'Ready', 'green'], 'ready' => ['preparing', 'Undo', 'quiet']];
$all = ['new' => ['preparing', 'Start all'], 'preparing' => ['ready', 'All ready']][$status] ?? null;
?>
<article class="ticket <?= e($status) ?><?= $o['wait'] !== null ? ' is-' . e($o['wait'][0]) : '' ?>" data-order="<?= $id ?>" aria-labelledby="t<?= $id ?>">
<h3 id="t<?= $id ?>"><span><?= e($num) ?></span><span><?= icon('clock') ?><?= $o['channel'] === 'pos' ? 'Counter' : 'Pickup ' . e(Board::when((string) $o['pickup_at'])) ?></span></h3>
<p class="ticket-age"><span data-tag></span><?php if ($o['wait'] !== null): ?><b class="wait <?= e($o['wait'][0]) ?>"><?= e($o['wait'][1]) ?></b> <?php endif; ?>Received <?= e(Board::when((string) $o['created_at'])) ?>, <?= (int) $o['minutes'] ?> min ago<?= $progress !== null && $status === 'preparing' ? ' · <b>' . e($progress) . '</b>' : '' ?></p>
<ul>
<?php foreach ($o['items'] as $it): $d = Board::describe($it); $s = (string) $it['prep_status']; ?>
<li class="k-item <?= e($s) ?>"><div><b><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?></b><?php if ($d !== ''): ?><span><?= e($d) ?></span><?php endif; ?><em><?= $s === 'cancelled' ? "Taken off. Don't make it." : e(Preparation::LABELS[$s] ?? '') ?></em></div>
<?php if (isset($next[$s])): [$to, $label, $cls] = $next[$s]; ?><form method="post" action="<?= e(url('/kds/items/' . (int) $it['id'] . '/status')) ?>" data-kds-form><?= Csrf::field() ?><input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="version" value="<?= (int) $it['prep_version'] ?>"><input type="hidden" name="to_status" value="<?= e($to) ?>"><button class="btn <?= e($cls) ?>" type="submit" data-key="i<?= (int) $it['id'] ?>"><?= e($label) ?><span class="sr">: <?= e($it['product_name']) ?>, <?= e($num) ?></span></button></form><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php if ((string) $o['note'] !== ''): ?><p class="ticket-note"><?= icon('note') ?><span><?= e($o['note']) ?></span></p><?php endif; ?>
<?php if ($all !== null && Preparation::progress($o['items'])['total'] > 1): ?><form class="ticket-all" method="post" action="<?= e(url("/kds/orders/$id/status")) ?>" data-kds-form><?= Csrf::field() ?><input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="version" value="<?= (int) $o['prep_version'] ?>"><input type="hidden" name="to_status" value="<?= e($all[0]) ?>"><button class="btn quiet" type="submit" data-key="o<?= $id ?>"><?= e($all[1]) ?><span class="sr"> in <?= e($num) ?></span></button></form><?php endif; ?>
</article>
