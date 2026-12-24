<?php
/** @var array<string,string> $values @var array<string,string> $errors @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Cafe\Details;

$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . e($f) . '-err"' : '';
?>
<div class="toolbar"><div><h1>Café details</h1><p class="muted small no-mb">Shown on the home page, Visit us and at the bottom of every page. Opening hours have their own screen.</p></div></div>
<?php if (!empty($flash)): ?><div class="notice ok mb" role="status"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<form class="panel narrow" method="post" action="<?= e(url('/admin/cafe')) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['cafe_address']) ? ' err' : '' ?>"><label for="c-address">Address</label><input id="c-address" name="cafe_address" value="<?= e($values['cafe_address']) ?>" maxlength="160"<?= $aria('cafe_address') ?> required><span class="hint">Put commas between the street, barangay, town and province.</span><?= $err('cafe_address') ?></div>
<div class="field<?= isset($errors['cafe_phone']) ? ' err' : '' ?>"><label for="c-phone">Phone</label><input id="c-phone" name="cafe_phone" value="<?= e($values['cafe_phone']) ?>" maxlength="40"<?= $aria('cafe_phone') ?> required><?= $err('cafe_phone') ?></div>
<div class="toggles mb"><label class="tg"><input class="sr-check" type="checkbox" name="cafe_details_are_samples" value="1"<?= $values['cafe_details_are_samples'] === '1' ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Label these details as samples</label></div>
<h2 class="h-md">Social links</h2>
<p class="muted small">Leave empty to show nothing.</p>
<?php foreach (Details::SOCIAL as $key => [$label, $host]): ?>
<div class="field<?= isset($errors[$key]) ? ' err' : '' ?>"><label for="<?= e($key) ?>"><?= e($label) ?></label><input id="<?= e($key) ?>" name="<?= e($key) ?>" type="url" value="<?= e($values[$key]) ?>" maxlength="200" placeholder="https://www.<?= e($host) ?>/…"<?= $aria($key) ?>><?= $err($key) ?></div>
<?php endforeach; ?>
<h2 class="h-md">Online orders</h2>
<div class="toggles"><label class="tg"><input class="sr-check" type="checkbox" name="customer_can_cancel" value="1" aria-describedby="cancel-hint"<?= $values['customer_can_cancel'] === '1' ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Customers can cancel online</label></div>
<p class="hint" id="cancel-hint">Only until the café starts preparing the order. When this is off, customers are asked to call.</p>
<div class="actions mt"><button class="btn primary" type="submit">Save</button></div>
</form>
