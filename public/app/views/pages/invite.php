<?php
/** @var string $state open, closed, unknown, locked, member or own @var ?string $code @var array<string,mixed> $rules */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Customer\EmailLinks;
use Tto\Loyalty\LoyaltyService;
use Tto\Referral\Referrals;
use Tto\View\View;
$join = '<div class="actions"><a class="btn primary" href="' . e(url('/account/register')) . '">Create an account</a><a class="btn outline" href="' . e(url('/menu')) . '">See the menu</a></div>';
?>
<section class="section"><div class="wrap account-form"><div class="panel">
<?php if ($state === 'open'): ?>
<h1>A friend invites you</h1>
<p>Create an account and you <b>both get points</b> for rewards at T'TO. You get <b><?= e(LoyaltyService::text($rules['friend_points'])) ?></b>.</p>
<h2 class="h-md">How it works</h2>
<ul><li>Create your account here. It's only for new customers.</li><li>Order while signed in, within <?= $rules['days'] === 1 ? 'a day' : $rules['days'] . ' days' ?>, for <?= e(peso($rules['minimum_order'])) ?> or more.</li><li>Your points arrive when that order is paid and picked up. If its money is given back, the points are taken back.</li></ul>
<p class="muted small">One invitation for each customer. It doesn't count for the same mobile number twice. Your friend sees that an invitation counted, never your name or what you ordered.</p>
<form method="post" action="<?= e(url('/account/register')) ?>" novalidate><?= Csrf::field() ?><input type="hidden" name="code" value="<?= e((string) $code) ?>">
<?= View::partial('account/field', ['id' => 'em', 'name' => 'email', 'label' => 'Email', 'errors' => [], 'value' => '', 'hint' => "We'll send a link to confirm it's yours. It works for " . EmailLinks::VALID_MINUTES . ' minutes.', 'attrs' => 'type="email" autocomplete="email" maxlength="190" required']) ?>
<button class="btn primary block" type="submit">Email me a link</button></form>
<p class="small mt no-mb">See <a href="<?= e(url('/privacy')) ?>">how we use your details</a>.</p>
<?php elseif ($state === 'own'): ?>
<h1>This is your own link</h1>
<p>Invitations are for new customers. Send this link to a friend who doesn't have an account yet.</p>
<a class="btn primary" href="<?= e(url('/account/invite')) ?>">See your invitations</a>
<?php elseif ($state === 'member'): ?>
<h1>You already have an account</h1>
<p>Invitations are for new customers, so this one can't be used with your account.</p>
<div class="actions"><a class="btn primary" href="<?= e(url('/account')) ?>">Your account</a><a class="btn outline" href="<?= e(url('/order')) ?>">Order for pickup</a></div>
<?php elseif ($state === 'closed'): ?>
<h1>Invitations are switched off</h1>
<p>This link gives no points right now. You're still welcome to create an account or order for pickup.</p><?= $join ?>
<?php elseif ($state === 'locked'): ?>
<h1>Too many tries</h1>
<p>Wait <?= Referrals::WRONG_MINUTES ?> minutes, then open the link again.</p><?= $join ?>
<?php else: ?>
<h1>This invitation doesn't work</h1>
<p>Check that you opened the whole link, or ask your friend for a new one. You can also create an account without an invitation.</p><?= $join ?>
<?php endif; ?>
</div></div></section>
