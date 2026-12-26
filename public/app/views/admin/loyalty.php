<?php
/** @var array $now the rules in force @var array $form @var list<array> $versions newest first @var list<array> $groups @var array<string,string> $errors @var ?string $error @var list<array> $mismatches @var list<string> $cardMismatches @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Loyalty\Rules;
use Tto\View\View;
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => ' aria-describedby="' . e($f) . '-hint' . (isset($errors[$f]) ? ' ' . e($f) . '-err" aria-invalid="true"' : '"');
$cls = static fn (string $f): string => 'field' . (isset($errors[$f]) ? ' err' : '');
?>
<div class="toolbar"><div><h1>Points</h1><p class="muted small no-mb"><?= $now['is_on'] === 1 ? 'Points are on.' : 'Points are off. New orders don\'t collect.' ?></p></div><div class="actions"><a class="btn quiet sm" href="<?= e(url('/admin/loyalty/rewards')) ?>">Rewards</a><a class="btn quiet sm" href="<?= e(url('/admin/loyalty/campaigns')) ?>">Sticker campaigns</a><a class="btn quiet sm" href="<?= e(url('/admin/loyalty/invitations')) ?>">Invitations</a><?php if (Auth::can('loyalty.adjust')): ?><a class="btn quiet sm" href="<?= e(url('/admin/loyalty/account')) ?>">Find a customer's points</a><?php endif; ?></div></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if ($mismatches !== [] || $cardMismatches !== []): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><div><b>Some balances don't match their records.</b> Nothing was corrected.<ul class="changes"><?php foreach ($mismatches as $m): ?><li>Points account <?= (int) $m['id'] ?>: the balance is <?= (int) $m['balance'] ?>, but its rows add up to <?= (int) $m['rows'] ?>.</li><?php endforeach; ?><?php foreach ($cardMismatches as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div></div>
<?php else: ?><p class="muted small cash-line"><?= icon('check') ?>Every balance and sticker card matches its records.</p><?php endif; ?>
<div class="split">
<section class="panel" aria-labelledby="rules-h"><h2 id="rules-h" class="h-md">Rules</h2>
<p class="muted">Changes count for orders placed after you save. Earlier orders keep their rules.</p>
<form method="post" action="<?= e(url('/admin/loyalty/rules')) ?>" novalidate><?= Csrf::field() ?><input type="hidden" name="version" value="<?= (int) $now['id'] ?>">
<div class="toggles mb"><label class="tg"><input class="sr-check" type="checkbox" name="is_on" value="1"<?= (int) $form['is_on'] === 1 ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Customers collect points</label></div>
<div class="<?= $cls('pesos_per_point') ?>"><label for="per">Pesos for 1 point</label><input id="per" name="pesos_per_point" inputmode="numeric" maxlength="6" value="<?= e((string) $form['pesos_per_point']) ?>"<?= $aria('pesos_per_point') ?>><span class="hint" id="pesos_per_point-hint">Rounded down. With 20, ₱190 gives 9 points.</span><?= $err('pesos_per_point') ?></div>
<div class="<?= $cls('minimum_order') ?>"><label for="min">Smallest order in pesos <span class="muted small">(optional)</span></label><input id="min" name="minimum_order" inputmode="numeric" maxlength="6" value="<?= e((string) $form['minimum_order'] === '0' ? '' : (string) $form['minimum_order']) ?>"<?= $aria('minimum_order') ?>><span class="hint" id="minimum_order-hint">Smaller orders give no points. After a refund, the money you keep must still reach it.</span><?= $err('minimum_order') ?></div>
<fieldset class="<?= $cls('groups') ?> plain"<?= $aria('groups') ?>><legend class="legend">Groups that collect</legend>
<div class="toggles"><?php foreach ($groups as $g): ?><label class="tg"><input class="sr-check" type="checkbox" name="groups[]" value="<?= (int) $g['id'] ?>"<?= in_array((int) $g['id'], $form['category_ids'], true) ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span><?= e($g['name']) ?></label><?php endforeach; ?></div><span class="hint" id="groups-hint">A new menu group doesn't collect until you tick it here.</span><?= $err('groups') ?></fieldset>
<div class="<?= $cls('expiry_months') ?>"><label for="exp">Points expire after this many months <span class="muted small">(optional)</span></label><input id="exp" name="expiry_months" inputmode="numeric" maxlength="2" value="<?= e((string) $form['expiry_months']) ?>"<?= $aria('expiry_months') ?>><span class="hint" id="expiry_months-hint">Counted from the last time the customer collected or used points. This also counts for points customers already have. A shorter time starts <?= Rules::NOTICE_DAYS ?> days after you save it at the earliest. Points also expire while collecting is off. Empty means never.</span><?= $err('expiry_months') ?></div>
<button class="btn primary" type="submit">Save rules</button></form></section>
<section class="panel" aria-labelledby="past-h"><h2 id="past-h" class="h-md">Saved versions</h2>
<ul class="order-list"><?php foreach ($versions as $i => $v): ?>
<li><div><b><?= $v['is_on'] === 1 ? 'On' : 'Off' ?><?= $i === 0 ? ', in force now' : '' ?></b><br><span class="small">1 point for every <?= e(peso($v['pesos_per_point'])) ?> on <?= e(Rules::groupNames($v)) ?><?= $v['minimum_order'] > 0 ? ', orders of ' . e(peso($v['minimum_order'])) . ' or more' : '' ?>. <?= $v['expiry_months'] === null ? 'Points never expire.' : 'Points expire after ' . $v['expiry_months'] . ' months.' ?></span><br><span class="muted small"><?= e((new DateTimeImmutable((string) $v['created_at']))->format('j M Y, g:i A')) ?>, <?= $v['saved_by'] !== null ? 'by ' . e($v['saved_by']) : 'starting settings' ?></span></div></li>
<?php endforeach; ?></ul></section>
</div>
