<?php
/** @var list<array> $devices @var array<string,int> $here @var array<string,string> $errors @var array<string,string> $old @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Devices\Devices;
$when = static fn (?string $t): string => $t ? (new DateTimeImmutable($t))->format('j M Y, g:i A') : 'Not yet';
?>
<div class="toolbar"><div><h1>Devices</h1><p class="muted small no-mb">POS and kitchen screens open only on devices registered here.</p></div></div>
<?php if (!empty($flash)): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="status"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="split">
<div>
<?php if ($devices === []): ?><div class="panel empty-state"><h2 class="h-md">No devices yet</h2><p class="muted no-mb">Sign in on the tablet, open this page there and register it.</p></div><?php else: ?>
<div class="table-wrap"><table class="t">
<thead><tr><th>Device</th><th>Screen</th><th>Last used</th><th><span class="sr">Actions</span></th></tr></thead>
<tbody>
<?php foreach ($devices as $d): $off = $d['revoked_at'] !== null; ?>
<tr<?= $off ? ' class="row-off"' : '' ?>>
<td><b><?= e($d['name']) ?></b><?php if (in_array((int) $d['id'], array_map('intval', $here), true)): ?> <span class="chip">This browser</span><?php endif; ?><div class="muted xs">Registered <?= e($when($d['registered_at'])) ?><?php if ($d['registered_by_name']): ?> by <?= e($d['registered_by_name']) ?><?php endif; ?></div><?php if ($off): ?><span class="tag-off">Revoked <?= e($when($d['revoked_at'])) ?></span><?php endif; ?></td>
<td><?= e(Devices::TYPES[$d['type']]) ?></td>
<td class="small"><?= e($when($d['last_seen_at'])) ?></td>
<td><?php if (!$off): ?><details class="pw"><summary class="btn quiet sm">Revoke<span class="sr"> <?= e($d['name']) ?></span></summary><form method="post" action="<?= e(url('/admin/devices/' . (int) $d['id'] . '/revoke')) ?>" class="pw-form"><?= Csrf::field() ?><button class="btn danger sm" type="submit">Yes, revoke it</button></form></details><?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<p class="muted xs mt">Lost a tablet? Revoke it here, then set a new password for whoever was signed in on it.</p>
</div>
<aside class="panel" aria-labelledby="reg-h">
<h2 id="reg-h" class="h-md">Register this browser</h2>
<form method="post" action="<?= e(url('/admin/devices')) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="dn">Device name</label><input id="dn" name="name" maxlength="60" value="<?= e($old['name'] ?? '') ?>" autocomplete="off" placeholder="Counter tablet"<?= isset($errors['name']) ? ' aria-invalid="true" aria-describedby="dn-err"' : '' ?> required><?php if (isset($errors['name'])): ?><span class="err-msg" id="dn-err"><?= icon('alert') . e($errors['name']) ?></span><?php endif; ?></div>
<div class="field<?= isset($errors['type']) ? ' err' : '' ?>"><label for="dt">Screen</label><select id="dt" name="type"><?php foreach (Devices::TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= ($old['type'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?php if (isset($errors['type'])): ?><span class="err-msg"><?= icon('alert') . e($errors['type']) ?></span><?php endif; ?></div>
<button class="btn primary block" type="submit">Register</button>
</form>
</aside>
</div>
