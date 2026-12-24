<?php
/** @var list<array> $rows @var array $row @var array<string,string> $errors @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\View\View;

$isNew = empty($row['id']);
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . e($f) . '-err"' : '';
$n = count($rows);
?>
<div class="toolbar"><div><h1>Menu groups</h1><p class="muted small no-mb">Hiding a group hides all its items.</p></div><a class="btn primary sm" href="<?= e(url('/admin/groups')) ?>#edit-h"><?= icon('plus') ?>Add group</a></div>
<?= View::partial('partials/menu-tabs', ['on' => 'groups']) ?>
<?php if (!empty($flash)): ?><div class="notice ok mb" role="status"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="split">
<div class="table-wrap"><table class="t t-lists">
<thead><tr><th>Group</th><th class="num">Items</th><th>Order</th><th><span class="sr">Actions</span></th></tr></thead>
<tbody>
<?php foreach ($rows as $i => $c): $shown = (int) $c['is_active'] === 1; ?>
<tr<?= $shown ? '' : ' class="row-off"' ?>><td><b><?= e($c['name']) ?></b><?php if (!$shown): ?> <span class="tag-off">Hidden</span><?php endif; ?></td>
<td class="num"><?= (int) $c['items'] ?></td>
<td><?= View::partial('partials/move-buttons', ['action' => '/admin/groups/' . (int) $c['id'] . '/move', 'name' => $c['name'], 'first' => $i === 0, 'last' => $i === $n - 1]) ?></td>
<td><a class="btn quiet sm" href="<?= e(url('/admin/groups') . '?edit=' . (int) $c['id']) ?>#edit-h" aria-label="Edit <?= e($c['name']) ?>">Edit</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<aside class="panel editor-panel" aria-labelledby="edit-h">
<h2 id="edit-h" class="h-md"><?= $isNew ? 'Add a group' : 'Edit group' ?></h2>
<form method="post" action="<?= e(url('/admin/groups' . ($isNew ? '' : '/' . (int) $row['id']))) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="g-name">Name</label><input id="g-name" name="name" value="<?= e((string) $row['name']) ?>" maxlength="60"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['note']) ? ' err' : '' ?>"><label for="g-note">Note beside the name <span class="muted small">(optional)</span></label><input id="g-note" name="note" value="<?= e((string) $row['note']) ?>" maxlength="60"<?= $aria('note') ?>><span class="hint">Such as a pack size. Empty shows the number of items.</span><?= $err('note') ?></div>
<div class="field<?= isset($errors['intro']) ? ' err' : '' ?>"><label for="g-intro">Intro <span class="muted small">(optional)</span></label><textarea id="g-intro" name="intro" maxlength="200"<?= $aria('intro') ?>><?= e((string) $row['intro']) ?></textarea><span class="hint">One line under the name on the menu page.</span><?= $err('intro') ?></div>
<div class="toggles"><label class="tg"><input class="sr-check" type="checkbox" name="is_active" value="1"<?= (int) $row['is_active'] === 1 ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Show on the menu</label></div>
<div class="actions mt"><button class="btn primary" type="submit"><?= $isNew ? 'Add group' : 'Save' ?></button><?php if (!$isNew): ?><a class="btn quiet" href="<?= e(url('/admin/groups')) ?>">Cancel</a><?php endif; ?></div>
</form>
</aside>
</div>
