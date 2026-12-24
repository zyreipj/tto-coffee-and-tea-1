<?php
/** @var list<array<string,mixed>> $users @var array<string,string> $errors @var array<string,string> $old @var ?array $flash @var array $me @var array<string,array> $roles */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Auth\Users;

$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . e($f) . '-err"' : '';
?>
<div class="toolbar"><h1>Team</h1></div>
<?php if (!empty($flash)): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="status"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="split">
<div>
<div class="table-wrap"><table class="t">
<thead><tr><th>Name</th><th>Role</th><th>Can</th><th><span class="sr">Actions</span></th></tr></thead>
<tbody>
<?php foreach ($users as $u): $isStaff = $u['role'] === 'staff'; $active = (int) $u['is_active'] === 1; ?>
<tr<?= $active ? '' : ' class="row-off"' ?>>
<td><b><?= e($u['name']) ?></b><div class="muted xs"><?= e($u['email']) ?></div><?php if (!$active): ?><span class="tag-off">Turned off</span><?php endif; ?></td>
<td><?= e($u['role_name'] ?? 'No role') ?></td>
<td class="small"><?= e($u['role_summary'] ?? 'Nothing until a role is set') ?></td>
<td><div class="actions-cell">
<?php if ($isStaff): ?>
<details class="pw"><summary class="btn quiet sm">Change role</summary>
<form method="post" action="<?= e(url('/admin/team/' . (int) $u['id'] . '/role')) ?>" class="pw-form"><?= Csrf::field() ?>
<label class="sr" for="rl<?= (int) $u['id'] ?>">Role for <?= e($u['name']) ?></label>
<select id="rl<?= (int) $u['id'] ?>" name="role"><?php foreach ($roles as $code => $r): ?><option value="<?= e($code) ?>"<?= $u['role_code'] === $code ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select>
<button class="btn primary sm" type="submit">Save</button></form></details>
<form method="post" action="<?= e(url('/admin/team/' . (int) $u['id'] . '/active')) ?>"><?= Csrf::field() ?><input type="hidden" name="active" value="<?= $active ? '0' : '1' ?>"><button class="btn quiet sm" type="submit"><?= $active ? 'Turn off' : 'Turn on' ?></button></form>
<details class="pw"><summary class="btn quiet sm">New password</summary>
<form method="post" action="<?= e(url('/admin/team/' . (int) $u['id'] . '/password')) ?>" class="pw-form"><?= Csrf::field() ?>
<label class="sr" for="np<?= (int) $u['id'] ?>">New password for <?= e($u['name']) ?></label>
<input id="np<?= (int) $u['id'] ?>" name="password" type="password" autocomplete="new-password" minlength="<?= Users::MIN_PASSWORD ?>" required>
<button class="btn primary sm" type="submit">Save</button></form></details>
<?php endif; ?>
</div></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<p class="muted xs mt">Only the owner can manage team accounts. A role change takes effect straight away.</p>
</div>
<aside class="panel" aria-labelledby="add-h">
<h2 id="add-h" class="h-md">Add a staff member</h2>
<form method="post" action="<?= e(url('/admin/team')) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="nm">Name</label><input id="nm" name="name" value="<?= e($old['name'] ?? '') ?>" autocomplete="off"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['email']) ? ' err' : '' ?>"><label for="em">Email</label><input id="em" name="email" type="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="off"<?= $aria('email') ?> required><?= $err('email') ?></div>
<div class="field<?= isset($errors['password']) ? ' err' : '' ?>"><label for="pw">Password</label><input id="pw" name="password" type="password" autocomplete="new-password" minlength="<?= Users::MIN_PASSWORD ?>"<?= $aria('password') ?> required><span class="hint">At least <?= Users::MIN_PASSWORD ?> characters. Give it to them in person, not by message.</span><?= $err('password') ?></div>
<div class="field<?= isset($errors['role']) ? ' err' : '' ?>"><label for="rl">Role</label><select id="rl" name="role"><?php foreach ($roles as $code => $r): ?><option value="<?= e($code) ?>"<?= ($old['role'] ?? 'cashier') === $code ? ' selected' : '' ?>><?= e($r['name'] . ': ' . $r['summary']) ?></option><?php endforeach; ?></select><?= $err('role') ?></div>
<button class="btn primary block" type="submit"><?= icon('plus') ?>Add staff member</button>
</form>
</aside>
</div>
