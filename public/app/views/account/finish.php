<?php
/** @var string $token @var ?string $email @var array<string,string> $errors @var array<string,mixed> $old */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Auth\Users;
use Tto\View\View;
?>
<section class="section"><div class="wrap account-form"><div class="panel">
<h1>Finish your account</h1>
<?php if ($email === null): ?>
<div class="notice error mb" role="alert"><?= icon('alert') ?><span>This link has expired or has already been used.</span></div>
<a class="btn primary block" href="<?= e(url('/account/register')) ?>">Get a new link</a>
<?php else: ?>
<p class="muted">For <b><?= e($email) ?></b></p>
<form method="post" action="<?= e(url('/account/finish/' . $token)) ?>" novalidate><?= Csrf::field() ?>
<input type="hidden" autocomplete="username" value="<?= e($email) ?>">
<?= View::partial('account/field', ['id' => 'nm', 'name' => 'name', 'label' => 'Your name', 'errors' => $errors, 'value' => $old['name'] ?? '', 'attrs' => 'autocomplete="name" maxlength="60" required']) ?>
<?= View::partial('account/field', ['id' => 'ph', 'name' => 'phone', 'label' => 'Mobile number (optional)', 'errors' => $errors, 'value' => $old['phone_raw'] ?? '', 'hint' => 'Fills in your checkout, so we can contact you about an order.', 'attrs' => 'inputmode="tel" autocomplete="tel" maxlength="20"']) ?>
<?= View::partial('account/field', ['id' => 'pw', 'name' => 'password', 'label' => 'Password', 'errors' => $errors, 'hint' => 'At least ' . Users::MIN_PASSWORD . ' characters.', 'attrs' => 'type="password" autocomplete="new-password" required']) ?>
<?= View::partial('account/marketing', ['checked' => $old['marketing'] ?? false]) ?>
<button class="btn primary block" type="submit">Create my account</button></form>
<p class="small mt no-mb">See <a href="<?= e(url('/privacy')) ?>">how we use your details</a>.</p>
<?php endif; ?>
</div></div></section>
