<?php
/** @var string $email @var string $error @var string $next @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
?>
<div class="login">
<img class="login-logo" src="<?= e(asset('img/logo/tto-coffee-and-tea-emblem.png')) ?>" alt="T'TO Coffee and Tea" width="168" height="56">
<div class="panel">
<h1>Team sign in</h1>
<p class="muted small">For the café team. Customers: <a href="<?= e(url('/account/login')) ?>">sign in here</a>.</p>
<?php if (!empty($flash)): $bad = $flash['kind'] === 'error'; ?><div class="notice <?= $bad ? 'error' : 'ok' ?> mb" role="<?= $bad ? 'alert' : 'status' ?>"><?= icon($bad ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('/team/login')) ?>" novalidate>
<?= Csrf::field() ?>
<?php if ($next !== ''): ?><input type="hidden" name="next" value="<?= e($next) ?>"><?php endif; ?>
<div class="field"><label for="em">Email</label><input id="em" name="email" type="email" autocomplete="username" value="<?= e($email) ?>" required></div>
<div class="field"><label for="pw">Password</label><input id="pw" name="password" type="password" autocomplete="current-password" required></div>
<button class="btn primary block" type="submit">Sign in</button>
</form>
<p class="hint mt"><a href="<?= e(url('/team/forgot')) ?>">Forgot your password?</a> Staff: ask the café owner to set a new one.</p>
</div>
</div>
