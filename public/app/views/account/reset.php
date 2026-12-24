<?php
/** @var string $token @var bool $valid @var array<string,string> $errors */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Auth\Users;
use Tto\View\View;
?>
<section class="section"><div class="wrap account-form"><div class="panel">
<h1>Choose a new password</h1>
<?php if (!$valid): ?>
<div class="notice error mb" role="alert"><?= icon('alert') ?><span>This link has expired or has already been used.</span></div>
<a class="btn primary block" href="<?= e(url('/account/forgot')) ?>">Get a new link</a>
<?php else: ?>
<form method="post" action="<?= e(url('/account/reset/' . $token)) ?>" novalidate><?= Csrf::field() ?>
<?= View::partial('account/field', ['id' => 'pw', 'name' => 'password', 'label' => 'New password', 'errors' => $errors, 'hint' => 'At least ' . Users::MIN_PASSWORD . " characters. You'll be signed out everywhere else.", 'attrs' => 'type="password" autocomplete="new-password" required']) ?>
<button class="btn primary block" type="submit">Save my new password</button></form>
<?php endif; ?>
</div></div></section>
