<?php
/**
 * The order board, rendered on the page and again for the polling endpoint (team/orders.php).
 * @var array<string, list<array>> $orders @var list<array> $cancelled @var array $ordering @var list<array> $products
 */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Preparation;
use Tto\Order\Status;
use Tto\Staff\Board;

$taking = !$ordering['paused'];
if ($ordering['paused']) {
    $note = $ordering['cafe_open']
        ? 'Paused: customers can browse the menu but can\'t order. Turn it back on when you\'re ready.'
        : 'Still paused. It stays paused until someone turns it back on, even after the café reopens.';
} elseif ($ordering['accepting']) {
    $note = 'Online orders are open until ' . $ordering['last_order']->format('g:i A') . '.';
} else {
    $note = 'Outside online ordering hours' . ($ordering['reopens'] ? '. Ordering opens ' . $ordering['reopens'] . '.' : '.');
}
$soldCount = count(array_filter($products, static fn ($p) => (int) $p['is_sold_out'] === 1));
$next = [
    'new' => ['preparing', 'Start preparing', 'green'],
    'preparing' => ['ready', 'Mark ready', 'green'],
    'ready' => ['picked_up', 'Picked up', 'primary'],
];
?>
<div class="board-tools">
<form class="pause-form" method="post" action="<?= e(url('/staff/ordering')) ?>" data-staff-ajax><?= Csrf::field() ?>
<input type="hidden" name="paused" value="<?= $taking ? '1' : '0' ?>">
<button class="switch<?= $taking ? '' : ' off' ?>" type="submit" role="switch" aria-checked="<?= $taking ? 'true' : 'false' ?>" aria-describedby="switch-note"><span class="track" aria-hidden="true"></span>Taking online orders</button>
</form>
<details class="sold-panel" data-keep="sold-out"><summary class="btn quiet sm">Sold out items (<?= $soldCount ?>)</summary>
<div class="sold-list"><p class="muted xs no-mb">Mark an item sold out for today. Customers see it as sold out and can't order it.</p>
<ul>
<?php foreach ($products as $p): $sold = (int) $p['is_sold_out'] === 1; ?>
<li><span><?= e($p['name']) ?></span><form method="post" action="<?= e(url('/staff/products/' . (int) $p['id'] . '/sold-out')) ?>" data-staff-ajax><?= Csrf::field() ?><input type="hidden" name="sold_out" value="<?= $sold ? '0' : '1' ?>"><button class="mini mini-btn<?= $sold ? ' off' : '' ?>" type="submit" role="switch" aria-checked="<?= $sold ? 'false' : 'true' ?>" aria-label="<?= e($p['name']) ?> available"><span class="track" aria-hidden="true"></span><?= $sold ? 'Sold out' : 'Available' ?></button></form></li>
<?php endforeach; ?>
</ul></div></details>
</div>
<p class="muted xs switch-note" id="switch-note"><?= e($note) ?></p>

<?php foreach ($cancelled as $c): ?><div class="notice error mb" data-cancelled="<?= (int) $c['id'] ?>"><?= icon('alert') ?><span><b><?= e($c['order_number']) ?></b> for <?= e($c['customer_name']) ?> was cancelled by the customer at <?= e(Board::when((string) $c['changed_at'])) ?>. Don't make it.</span></div><?php endforeach; ?>
<div class="cols3">
<?php foreach (Status::ACTIVE as $status): $list = $orders[$status]; ?>
<section class="col" aria-labelledby="col-<?= e($status) ?>">
<h2 id="col-<?= e($status) ?>"><?= e(Status::LABELS[$status]) ?> <span class="n"><?= count($list) ?></span></h2>
<?php if ($list === []): ?><p class="muted small col-empty"><?= $status === 'new' ? 'No new orders.' : ($status === 'preparing' ? 'Nothing being prepared.' : 'Nothing waiting for pickup.') ?></p><?php endif; ?>
<?php foreach ($list as $o): [$to, $label, $cls] = $next[$status]; $num = (string) $o['order_number']; $counter = $o['channel'] === 'pos'; $isPaid = in_array($o['payment_status'], \Tto\Payment\PaymentService::HOLDS_MONEY, true);
$prep = Preparation::progress($o['items']); $left = $prep['total'] - $prep['ready']; if ($status === 'preparing' && $prep['total'] > 1) { $label = "Mark all ready ($left not finished)"; } ?>
<article class="ocard <?= $status === 'preparing' ? 'prep' : e($status) ?>" data-order="<?= (int) $o['id'] ?>" aria-labelledby="o<?= (int) $o['id'] ?>">
<div class="top"><span class="no" id="o<?= (int) $o['id'] ?>"><span class="sr">Order </span><?= e($num) ?></span><span class="when"><?= icon('clock') ?><?= $counter ? 'Counter ' : '<span class="sr">Pickup </span>' ?><?= e(Board::when((string) $o['pickup_at'])) ?></span></div>
<div class="who"><b><?= e($o['customer_name'] !== '' ? $o['customer_name'] : 'Counter order') ?></b><?php if ((string) $o['customer_phone'] !== ''): ?> · <a href="tel:<?= e(str_replace(" ", "", (string) $o["customer_phone"])) ?>"><?= e($o['customer_phone']) ?></a><?php endif; ?><span data-tag></span></div>
<ul>
<?php foreach ($o['items'] as $it): $d = Board::describe($it); ?>
<li<?= ($off = $it['prep_status'] === 'cancelled') ? ' class="is-gone"' : '' ?>><?= $off ? '<s>' : '' ?><?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?><?= $off ? '</s> <b class="xs">(taken off)</b>' : '' ?><?php if (!$off && $status === 'preparing' && $prep['total'] > 1): ?> <b class="xs">(<?= e(mb_strtolower(Preparation::LABELS[$it['prep_status']] ?? '')) ?>)</b><?php endif; ?><?php if ($d !== ''): ?> <span><?= e($d) ?></span><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php if ((string) $o['note'] !== ''): ?><div class="note"><?= icon('note') ?><span>“<?= e($o['note']) ?>”</span></div><?php endif; ?>
<p class="ometa xs muted"><?php if ($status === 'preparing' && $prep['total'] > 1): ?><b><?= e((string) Preparation::progressText($o['items'])) ?></b> · <?php endif; ?><?= e(peso((int) $o['total'])) ?><?= (int) $o['total'] === 0 ? ', nothing to pay' : ($isPaid ? ' paid' : ' to pay at pickup') ?> · <?= $status === 'new' ? 'Ordered ' . e((new DateTimeImmutable((string) $o['created_at']))->format('g:i A')) : e(Status::LABELS[$status]) . ' since ' . e((new DateTimeImmutable((string) $o['last_changed_at']))->format('g:i A')) . ($o['last_changed_by'] ? ' · ' . e($o['last_changed_by']) : '') ?></p>
<div class="acts">
<?php if ($to === 'picked_up' && !$isPaid): ?><a class="btn primary" href="<?= e(url('/pos/orders/' . (int) $o['id'])) ?>"><?= (int) $o['total'] === 0 ? 'Nothing to pay, hand over' : 'Take payment' ?><span class="sr"> for <?= e($num) ?></span></a>
<?php else: ?><form method="post" action="<?= e(url('/staff/orders/' . (int) $o['id'] . '/status')) ?>" data-staff-ajax><?= Csrf::field() ?><input type="hidden" name="from_status" value="<?= e($status) ?>"><input type="hidden" name="to_status" value="<?= e($to) ?>"><?php if ($to !== 'picked_up'): ?><input type="hidden" name="version" value="<?= (int) $o['prep_version'] ?>"><?php endif; ?><button class="btn <?= e($cls) ?>" type="submit"><?= e($label) ?><span class="sr"> <?= e($num) ?></span></button></form><?php endif; ?>
<?php if (!$isPaid || (int) $o['total'] === 0): ?><details class="cancel-box" data-keep="cancel-<?= (int) $o['id'] ?>"><summary class="btn danger sm">Cancel<span class="sr"> order <?= e($num) ?></span></summary>
<form method="post" action="<?= e(url('/staff/orders/' . (int) $o['id'] . '/status')) ?>" data-staff-ajax><?= Csrf::field() ?><input type="hidden" name="from_status" value="<?= e($status) ?>"><input type="hidden" name="to_status" value="cancelled">
<fieldset class="plain"><legend class="small"><b>Why cancel <?= e($num) ?>?</b></legend>
<?php foreach (Status::CANCEL_REASONS as $k => $r): ?><label class="reason"><input type="radio" name="reason" value="<?= e($k) ?>" required> <?= e($r) ?></label><?php endforeach; ?>
<label class="reason"><input type="radio" name="reason" value="other"> Other</label>
<label class="sr" for="ro<?= (int) $o['id'] ?>">Other reason</label><input class="reason-other" id="ro<?= (int) $o['id'] ?>" name="reason_other" maxlength="200" placeholder="Other reason">
</fieldset>
<button class="btn danger sm" type="submit">Cancel order <?= e($num) ?></button>
</form></details>
<?php if (!$isPaid && Preparation::canRemove($status, $o['items'])): ?><details class="cancel-box" data-keep="remove-<?= (int) $o['id'] ?>"><summary class="btn quiet sm">Take an item off<span class="sr"> order <?= e($num) ?></span></summary>
<form method="post" action="<?= e(url('/staff/orders/' . (int) $o['id'] . '/remove-item')) ?>" data-staff-ajax><?= Csrf::field() ?>
<?= \Tto\View\View::partial('partials/remove-item', ['items' => $o['items'], 'version' => (int) $o['prep_version'], 'id' => 'r' . (int) $o['id'], 'chosen' => '', 'reason' => '']) ?>
<button class="btn danger sm" type="submit">Take it off <?= e($num) ?></button>
</form></details><?php endif; ?>
<?php elseif ($o['payment_id'] !== null): ?><a class="btn quiet sm" href="<?= e(url(\Tto\Auth\Auth::can('payments.refund') ? '/admin/payments/' . (int) $o['payment_id'] : '/pos/orders/' . (int) $o['id'])) ?>">Refund or cancel<span class="sr"> <?= e($num) ?></span></a><?php endif; ?>
</div>
</article>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
</div>
