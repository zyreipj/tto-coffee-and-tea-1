<?php
/** @var string $type */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Devices\Devices;
$label = Devices::TYPES[$type];
?>
<div class="panel narrow">
<h1 class="h-md">This device isn't registered for the <?= e($label) ?> screen</h1>
<?php if (Auth::can('devices.manage')): ?>
<p class="muted">Register it only if it belongs to the café. You can revoke it later from Devices.</p>
<form method="post" action="<?= e(url('/admin/devices')) ?>"><?= Csrf::field() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="open" value="1">
<div class="field"><label for="dn">Device name</label><input id="dn" name="name" maxlength="60" autocomplete="off" placeholder="<?= $type === 'pos' ? 'Counter tablet' : 'Kitchen tablet' ?>" required></div>
<button class="btn primary" type="submit">Register this device</button>
</form>
<?php else: ?>
<p class="muted">Ask the owner or a manager to sign in here and register it.</p>
<?php if (Auth::can('orders.manage')): ?><a class="btn primary" href="<?= e(url('/staff')) ?>">Go to orders</a><?php endif; ?>
<?php endif; ?>
</div>
