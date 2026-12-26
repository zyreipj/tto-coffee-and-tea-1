<?php
/** @var array $now the rules in force @var array $form @var list<array> $versions newest first @var bool $points whether collecting points is on @var bool $key whether REFERRAL_KEY is set @var array<string,string> $errors @var ?string $error @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\LoyaltyService;
use Tto\Referral\Referrals;
use Tto\View\View;
$field = static function (string $name, string $label, string $hint) use ($errors, $form): string {
    return View::partial('account/field', ['id' => 'i-' . $name, 'name' => $name, 'label' => $label, 'errors' => $errors, 'value' => (string) $form[$name], 'hint' => $hint, 'attrs' => 'inputmode="numeric" maxlength="6" autocomplete="off"']);
};
$on = $now['is_on'] === 1;
?>
<p class="small"><a href="<?= e(url('/admin/loyalty')) ?>">Back to Points</a></p>
<div class="toolbar"><div><h1>Invitations</h1><p class="muted small no-mb"><?= $on ? 'Share the Good is on.' : 'Share the Good is off. Nobody can register with a code.' ?></p></div></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if (!$points): ?><div class="notice paused mb"><?= icon('note') ?><span><?= $on ? 'Collecting points is off, so nobody can register with a code right now. Friends who already registered still get what they were promised.' : 'Collecting points is off. Turn it on first, because the reward for an invitation is points.' ?></span></div><?php endif; ?>
<?php if (!$key): ?><div class="notice paused mb"><?= icon('note') ?><span>The server settings don't have a REFERRAL_KEY of at least <?= Referrals::KEY_LENGTH ?> characters yet, so <?= $on ? 'nobody can register with a code' : 'invitations can\'t be turned on' ?>. It keeps the same email address from being rewarded twice.</span></div><?php endif; ?>
<div class="split">
<section class="panel" aria-labelledby="rules-h"><h2 id="rules-h" class="h-md">Rules</h2>
<p class="muted">Changes count for friends who register after you save. Friends who already registered keep their rules.</p>
<form method="post" action="<?= e(url('/admin/loyalty/invitations')) ?>" novalidate><?= Csrf::field() ?><input type="hidden" name="version" value="<?= (int) $now['id'] ?>">
<div class="toggles mb"><label class="tg"><input class="sr-check" type="checkbox" name="is_on" value="1"<?= (int) $form['is_on'] === 1 ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Customers can invite friends</label></div>
<?= $field('friend_points', 'Points for the friend', 'For the first order that counts.') ?>
<?= $field('inviter_points', 'Points for the customer who invites', 'At the same moment.') ?>
<?= $field('minimum_order', 'Smallest order in pesos', 'After a refund, the money you keep must still reach it. Otherwise both lose the points.') ?>
<?= $field('days', 'Days to order', 'Counted from the day the friend registers. The order must be placed by then.') ?>
<?= $field('monthly_limit', 'Most rewarded friends in a month', 'For each customer who invites. Above it, the friend still gets points.') ?>
<button class="btn primary" type="submit">Save rules</button></form></section>
<section class="panel" aria-labelledby="past-h"><h2 id="past-h" class="h-md">Saved versions</h2>
<ul class="order-list"><?php foreach ($versions as $i => $v): ?>
<li><div><b><?= $v['is_on'] === 1 ? 'On' : 'Off' ?><?= $i === 0 ? ', in force now' : '' ?></b><br><span class="small"><?= e(LoyaltyService::text($v['friend_points'])) ?> for the friend and <?= e(LoyaltyService::text($v['inviter_points'])) ?> for the customer who invites, for an order of <?= e(peso($v['minimum_order'])) ?> or more within <?= $v['days'] === 1 ? '1 day' : $v['days'] . ' days' ?>. At most <?= $v['monthly_limit'] ?> rewarded <?= $v['monthly_limit'] === 1 ? 'friend' : 'friends' ?> a month.</span><br><span class="muted small"><?= e((new DateTimeImmutable((string) $v['created_at']))->format('j M Y, g:i A')) ?>, <?= $v['saved_by'] !== null ? 'by ' . e($v['saved_by']) : 'starting settings' ?></span></div></li>
<?php endforeach; ?></ul></section>
</div>
