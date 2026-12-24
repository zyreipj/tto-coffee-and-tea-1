<?php
/** @var string $email @var string $error @var string $next */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\View\View;
?>
<section class="section"><div class="wrap account-form"><div class="panel">
<h1>Sign in</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($error !== ''): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('/account/login')) ?>" novalidate><?= Csrf::field() ?><input type="hidden" name="next" value="<?= e($next) ?>">
<?= View::partial('account/field', ['id' => 'em', 'name' => 'email', 'label' => 'Email', 'errors' => [], 'value' => $email, 'attrs' => 'type="email" autocomplete="username" required']) ?>
<?= View::partial('account/field', ['id' => 'pw', 'name' => 'password', 'label' => 'Password', 'errors' => [], 'attrs' => 'type="password" autocomplete="current-password" required']) ?>
<button class="btn primary block" type="submit">Sign in</button></form>
<p class="small mt"><a href="<?= e(url('/account/forgot')) ?>">Forgot your password?</a></p>
<p class="small no-mb">New here? <a href="<?= e(url('/account/register')) ?>">Create an account</a></p>
</div></div></section>
