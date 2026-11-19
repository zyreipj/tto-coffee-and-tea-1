<?php
/** @var string $email @var bool $sent @var string $error @var int $minutes */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
?>
<div class="login">
<img class="login-logo" src="<?= e(asset('img/logo/tto-coffee-and-tea-emblem.png')) ?>" alt="T'TO Coffee and Tea" width="168" height="56">
<div class="panel">
<h1>Forgot your password?</h1>
<?php if ($sent): ?>
<div class="notice ok mb" role="status"><?= icon('check') ?><span>If <?= e($email) ?> is the owner's email, a link to choose a new password is on its way. It works once, for <?= (int) $minutes ?> minutes.</span></div>
<p class="small">Nothing after a few minutes? Check your spam folder, or ask again.</p>
<a class="btn primary block" href="<?= e(url('/team/login')) ?>">Back to sign in</a>
<?php else: ?>
<p class="muted small">For the café owner. Enter your email and we'll send you a link to choose a new password. Staff: ask the owner to set a new one for you.</p>
<?php if ($error !== ''): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('/team/forgot')) ?>" novalidate>
<?= Csrf::field() ?>
<div class="field<?= $error !== '' ? ' err' : '' ?>"><label for="em">Email</label><input id="em" name="email" type="email" autocomplete="username" value="<?= e($email) ?>"<?= $error !== '' ? ' aria-invalid="true"' : '' ?> required></div>
<button class="btn primary block" type="submit">Send the link</button>
</form>
<p class="hint mt"><a href="<?= e(url('/team/login')) ?>">Back to sign in</a></p>
<?php endif; ?>
</div>
</div>
