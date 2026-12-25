<?php
/** @var list<array> $rewards @var array $form the reward in the editor @var list<array> $groups @var array<string,string> $errors @var ?string $error @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\View\View;
$isNew = empty($form['id']);
$used = (int) $form['is_used'] === 1;
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => ' aria-describedby="' . e($f) . '-hint' . (isset($errors[$f]) ? ' ' . e($f) . '-err" aria-invalid="true"' : '"');
$cls = static fn (string $f): string => 'field' . (isset($errors[$f]) ? ' err' : '');
?>
<p class="small"><a href="<?= e(url('/admin/loyalty')) ?>">Back to Points</a></p>
<div class="toolbar"><div><h1>Rewards</h1><p class="muted small no-mb">What customers can use points for, online or at the counter. A <a href="<?= e(url('/admin/loyalty/campaigns')) ?>">sticker campaign</a> can give one too.</p></div><a class="btn primary sm" href="<?= e(url('/admin/loyalty/rewards')) ?>#edit-h"><?= icon('plus') ?>Add reward</a></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<div class="split">
<section class="panel" aria-labelledby="list-h"><h2 id="list-h" class="h-md">All rewards</h2>
<?php if ($rewards === []): ?><p class="muted no-mb">No rewards yet.</p><?php else: ?><ul class="order-list"><?php foreach ($rewards as $r): ?>
<li><div><b><?= e($r['name']) ?></b><?php if ($r['is_shown'] !== 1): ?> <span class="tag-off">Hidden</span><?php endif; ?><br><span class="small"><?= e(LoyaltyService::text($r['points'])) ?>. <?= e(Rewards::describe($r)) ?></span></div><a class="btn quiet sm" href="<?= e(url('/admin/loyalty/rewards') . '?edit=' . $r['id']) ?>#edit-h">Edit<span class="sr"> <?= e($r['name']) ?></span></a></li>
<?php endforeach; ?></ul><?php endif; ?></section>
<aside class="panel editor-panel" aria-labelledby="edit-h"><h2 id="edit-h" class="h-md"><?= $isNew ? 'Add a reward' : 'Edit reward' ?></h2>
<form class="reward-form" method="post" action="<?= e(url('/admin/loyalty/rewards' . ($isNew ? '' : '/' . (int) $form['id']))) ?>" novalidate><?= Csrf::field() ?>
<div class="<?= $cls('name') ?>"><label for="r-name">Name</label><input id="r-name" name="name" maxlength="60" value="<?= e((string) $form['name']) ?>"<?= $aria('name') ?> required><span class="hint" id="name-hint">Customers see this, like "₱50 off".</span><?= $err('name') ?></div>
<?php if ($used): ?>
<div class="notice mb"><?= icon('note') ?><span><b><?= e(LoyaltyService::text((int) $form['points'])) ?>. <?= e(Rewards::describe($form)) ?></b> A customer already used this reward, has a code for it or collects stickers for it, so its value can't change. To change it, hide this one and add a new one.</span></div>
<?php else: ?>
<fieldset class="<?= $cls('kind') ?> plain"<?= isset($errors['kind']) ? ' aria-describedby="kind-err"' : '' ?>><legend class="legend">What the customer gets</legend><?php foreach (Rewards::KINDS as $k => $l): ?><label class="check"><input type="radio" name="kind" value="<?= e($k) ?>"<?= $form['kind'] === $k ? ' checked' : '' ?>><?= e($l) ?></label><?php endforeach; ?><?= $err('kind') ?></fieldset>
<div class="<?= $cls('points') ?>"><label for="r-points">Points it costs</label><input id="r-points" name="points" inputmode="numeric" maxlength="6" value="<?= e((string) $form['points']) ?>"<?= $aria('points') ?>><span class="hint" id="points-hint">Taken when the order is sent or the sale is saved.</span><?= $err('points') ?></div>
<div class="<?= $cls('amount') ?>"><label for="r-amount">Worth, in pesos</label><input id="r-amount" name="amount" inputmode="numeric" maxlength="6" value="<?= e((string) $form['amount']) ?>"<?= $aria('amount') ?>><span class="hint" id="amount-hint">The money taken off. For a free item, the most it can be worth: the customer pays extras and anything above it.</span><?= $err('amount') ?></div>
<div class="<?= $cls('minimum_order') ?> for-money"><label for="r-min">Smallest order in pesos <span class="muted small">(money off only)</span></label><input id="r-min" name="minimum_order" inputmode="numeric" maxlength="6" value="<?= e((string) $form['minimum_order'] === '0' ? '' : (string) $form['minimum_order']) ?>"<?= $aria('minimum_order') ?>><span class="hint" id="minimum_order-hint">More than the money off, before the reward is taken off.</span><?= $err('minimum_order') ?></div>
<fieldset class="<?= $cls('groups') ?> plain for-item"<?= $aria('groups') ?>><legend class="legend">Groups to choose from <span class="muted small">(free item only)</span></legend>
<div class="toggles"><?php foreach ($groups as $g): ?><label class="tg"><input class="sr-check" type="checkbox" name="groups[]" value="<?= (int) $g['id'] ?>"<?= in_array((int) $g['id'], $form['category_ids'], true) ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span><?= e($g['name']) ?></label><?php endforeach; ?></div><span class="hint" id="groups-hint">With more than one such item in an order, the one worth most is free.</span><?= $err('groups') ?></fieldset>
<?php endif; ?>
<div class="toggles"><label class="tg"><input class="sr-check" type="checkbox" name="is_shown" value="1"<?= (int) $form['is_shown'] === 1 ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Customers can use points for it</label></div>
<div class="actions mt"><button class="btn primary" type="submit"><?= $isNew ? 'Add reward' : 'Save' ?></button><?php if (!$isNew): ?><a class="btn quiet" href="<?= e(url('/admin/loyalty/rewards')) ?>">Cancel</a><?php endif; ?></div>
</form></aside>
</div>
