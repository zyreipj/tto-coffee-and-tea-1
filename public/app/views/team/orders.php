<?php
/** @var array $ordering (Tto\Cafe\Ordering::state) @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;

$taking = !$ordering['paused'];
if ($ordering['paused']) {
    $note = $ordering['cafe_open']
        ? 'Customers see that online orders are paused and can still browse the menu. Turn it back on when you are ready.'
        : 'Still paused. It stays paused until someone turns it back on, even after the café reopens.';
} elseif ($ordering['accepting']) {
    $note = 'Online orders are open until ' . $ordering['last_order']->format('g:i A') . '.';
} else {
    $note = 'The café is outside online ordering hours now' . ($ordering['reopens'] ? ', so no orders come in. Ordering opens ' . $ordering['reopens'] . '.' : '.');
}
?>
<div class="toolbar"><div><h1>Orders</h1><p class="muted small no-mb">New orders will appear here on their own.</p></div>
<div><form class="pause-form" method="post" action="<?= e(url('/staff/ordering')) ?>"><?= Csrf::field() ?>
<input type="hidden" name="paused" value="<?= $taking ? '1' : '0' ?>">
<button class="switch<?= $taking ? '' : ' off' ?>" type="submit" role="switch" aria-checked="<?= $taking ? 'true' : 'false' ?>" aria-describedby="switch-note"><span class="track" aria-hidden="true"></span>Taking online orders</button>
</form>
<p class="muted xs switch-note" id="switch-note"><?= e($note) ?></p></div></div>
<?php if (!empty($flash)): ?><div class="notice <?= $ordering['paused'] ? 'paused' : 'ok' ?> mb" role="status"><?= icon($ordering['paused'] ? 'pause' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="panel empty-state">
<?= icon('cup', 'icon icon-lg') ?>
<h2>No orders yet</h2>
<p class="muted">The order screen, with new, being prepared and ready for pickup, arrives with "Build the staff order screen". You're signed in and ready.</p>
</div>
