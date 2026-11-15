<?php
/** @var array<string,string> $errors @var array<string,mixed> $result @var list<string> $pending @var bool $dbOk @var bool $ownerExists */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Auth\Users;

$old = $result['old'] ?? [];
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . e($f) . '-err"' : '';
?>
<div class="login">
<img class="login-logo" src="<?= e(asset('img/logo/tto-coffee-and-tea-emblem.png')) ?>" alt="T'TO Coffee and Tea" width="168" height="56">
<div class="panel">
<h1>Set up the team area</h1>
<?php if (!empty($result['done'])): ?>
<div class="notice ok mb" role="status"><?= icon('check') ?><span>Done.
<?= $result['applied'] ? e(count($result['applied']) . ' database update' . (count($result['applied']) === 1 ? '' : 's') . ' applied: ' . implode(', ', $result['applied']) . '.') : 'The database was already up to date.' ?>
<?= $result['owner'] ? ' Owner account created for ' . e($result['owner']) . '.' : '' ?></span></div>
<p><b>Now remove SETUP_KEY from config.php.</b> This page stops working as soon as it's gone.</p>
<a class="btn primary block" href="<?= e(url('/team/login')) ?>">Go to team sign in</a>
<?php else: ?>
<p class="muted small">For CONSTNTDEV and the café owner. This applies database updates and, the first time, creates the owner's account.</p>
<?php if (!$dbOk): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span>The database can't be reached. Check DB_HOST, DB_NAME, DB_USER and DB_PASS in config.php.</span></div><?php endif; ?>
<p class="small"><?= $pending ? e(count($pending) . ' database update' . (count($pending) === 1 ? '' : 's') . ' waiting.') : ($dbOk ? 'The database is up to date.' : '') ?></p>
<form method="post" action="<?= e(url('/team/setup')) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['key']) ? ' err' : '' ?>"><label for="sk">Setup key from config.php</label><input id="sk" name="setup_key" type="password" autocomplete="off"<?= $aria('key') ?> required><?= $err('key') ?></div>
<?php if (!$ownerExists): ?>
<h2 class="h-md mt">The owner's account</h2>
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="nm">Name</label><input id="nm" name="name" value="<?= e($old['name'] ?? '') ?>" autocomplete="name"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['email']) ? ' err' : '' ?>"><label for="em">Email</label><input id="em" name="email" type="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="username"<?= $aria('email') ?> required><?= $err('email') ?></div>
<div class="field<?= isset($errors['password']) ? ' err' : '' ?>"><label for="pw">Password</label><input id="pw" name="password" type="password" autocomplete="new-password" minlength="<?= Users::MIN_PASSWORD ?>"<?= $aria('password') ?> required><span class="hint">At least <?= Users::MIN_PASSWORD ?> characters. Only the owner should type this.</span><?= $err('password') ?></div>
<?php endif; ?>
<button class="btn primary block" type="submit">Run setup</button>
</form>
<?php endif; ?>
</div>
</div>
