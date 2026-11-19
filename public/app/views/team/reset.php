<?php
/** @var string $token @var bool $valid @var string $error @var int $min */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
?>
<div class="login">
<img class="login-logo" src="<?= e(asset('img/logo/tto-coffee-and-tea-emblem.png')) ?>" alt="T'TO Coffee and Tea" width="168" height="56">
<div class="panel">
<h1>Choose a new password</h1>
<?php if (!$valid): ?>
<div class="notice error mb" role="alert"><?= icon('alert') ?><span>This link has expired or has already been used. Ask for a new one.</span></div>
<a class="btn primary block" href="<?= e(url('/team/forgot')) ?>">Get a new link</a>
<?php else: ?>
<?php if ($error !== ''): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span id="pw-err"><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('/team/reset/' . $token)) ?>" novalidate>
<?= Csrf::field() ?>
<div class="field<?= $error !== '' ? ' err' : '' ?>"><label for="pw">New password</label><input id="pw" name="password" type="password" autocomplete="new-password" minlength="<?= (int) $min ?>"<?= $error !== '' ? ' aria-invalid="true" aria-describedby="pw-hint pw-err"' : ' aria-describedby="pw-hint"' ?> required><span class="hint" id="pw-hint">At least <?= (int) $min ?> characters.</span></div>
<div class="field"><label for="pw2">Type it again</label><input id="pw2" name="password_confirm" type="password" autocomplete="new-password" minlength="<?= (int) $min ?>" required></div>
<button class="btn primary block" type="submit">Save my new password</button>
</form>
<?php endif; ?>
</div>
</div>
