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
<div class="toolbar"><div><h1>Extras</h1><p class="muted small no-mb">Choose which items offer an extra in each item's own editor.</p></div><a class="btn primary sm" href="<?= e(url('/admin/extras')) ?>#edit-h"><?= icon('plus') ?>Add extra</a></div>
<?= View::partial('partials/menu-tabs', ['on' => 'extras']) ?>
<?php if (!empty($flash)): ?><div class="notice ok mb" role="status"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="split">
<div class="table-wrap"><table class="t t-lists">
<thead><tr><th>Extra</th><th class="num">Price</th><th class="num">Items</th><th>Order</th><th><span class="sr">Actions</span></th></tr></thead>
<tbody>
<?php foreach ($rows as $i => $x): $shown = (int) $x['is_active'] === 1; ?>
<tr<?= $shown ? '' : ' class="row-off"' ?>><td><b><?= e($x['name']) ?></b><?php if (!$shown): ?> <span class="tag-off">Hidden</span><?php endif; ?></td>
<td class="num">+<?= e(peso((int) $x['price'])) ?></td><td class="num"><?= (int) $x['items'] ?></td>
<td><?= View::partial('partials/move-buttons', ['action' => '/admin/extras/' . (int) $x['id'] . '/move', 'name' => $x['name'], 'first' => $i === 0, 'last' => $i === $n - 1]) ?></td>
<td><a class="btn quiet sm" href="<?= e(url('/admin/extras') . '?edit=' . (int) $x['id']) ?>#edit-h" aria-label="Edit <?= e($x['name']) ?>">Edit</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<aside class="panel editor-panel" aria-labelledby="edit-h">
<h2 id="edit-h" class="h-md"><?= $isNew ? 'Add an extra' : 'Edit extra' ?></h2>
<form method="post" action="<?= e(url('/admin/extras' . ($isNew ? '' : '/' . (int) $row['id']))) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="x-name">Name</label><input id="x-name" name="name" value="<?= e((string) $row['name']) ?>" maxlength="60"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['price']) ? ' err' : '' ?>"><label for="x-price">Added price (₱)</label><input id="x-price" name="price" value="<?= e((string) $row['price']) ?>" inputmode="numeric" pattern="[0-9]*"<?= $aria('price') ?> required><span class="hint">Past orders keep the price they were placed at.</span><?= $err('price') ?></div>
<div class="toggles"><label class="tg"><input class="sr-check" type="checkbox" name="is_active" value="1"<?= (int) $row['is_active'] === 1 ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span>Offer to customers</label></div>
<div class="actions mt"><button class="btn primary" type="submit"><?= $isNew ? 'Add extra' : 'Save' ?></button><?php if (!$isNew): ?><a class="btn quiet" href="<?= e(url('/admin/extras')) ?>">Cancel</a><?php endif; ?></div>
</form>
</aside>
</div>
