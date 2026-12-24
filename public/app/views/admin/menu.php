<?php
/** @var list<array> $groups @var list<array> $categories @var list<array> $extras @var array $item @var array<string,string> $errors @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\View\View;

$isNew = empty($item['id']);
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => isset($errors[$f]) ? ' aria-invalid="true" aria-describedby="' . e($f) . '-err"' : '';
$checked = static fn ($v): string => (int) $v === 1 ? ' checked' : '';
$count = array_sum(array_map(static fn ($g) => count($g['items']), $groups));
?>
<div class="toolbar"><div><h1>Menu</h1><p class="muted small no-mb"><?= (int) $count ?> items. Changes show on the menu straight away.</p></div><a class="btn primary sm" href="<?= e(url('/admin/menu')) ?>#edit-h"><?= icon('plus') ?>Add item</a></div>
<?= View::partial('partials/menu-tabs', ['on' => 'menu']) ?>
<?php if (!empty($flash)): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="status"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<div class="split">
<div>
<?php foreach ($groups as $g): ?>
<h2 class="h-md mt"><?= e($g['category']['name']) ?><?php if ((int) $g['category']['is_active'] !== 1): ?> <span class="tag-off">Hidden group</span><?php endif; ?></h2>
<div class="table-wrap"><table class="t">
<thead><tr><th><span class="sr">Photo</span></th><th>Item</th><th class="num">Price</th><th>Today</th><th>Order</th><th><span class="sr">Actions</span></th></tr></thead>
<tbody>
<?php $last = count($g['items']) - 1; foreach ($g['items'] as $i => $p): $sold = (int) $p['is_sold_out'] === 1; $shown = (int) $p['is_active'] === 1; ?>
<tr id="item-<?= (int) $p['id'] ?>"<?= $shown ? '' : ' class="row-off"' ?>>
<td><?php if ($p['photo_path']): ?><img class="thumb-s<?= $p['photo_crop'] === 'bottom' ? ' crop-bottom' : '' ?>" src="<?= e(thumb_url((string) $p['photo_path'])) ?>" alt="" loading="lazy"><?php endif; ?></td>
<td><b><?= e($p['name']) ?></b><?php if (!$shown): ?> <span class="tag-off">Hidden</span><?php endif; ?></td>
<td class="num"><?= e(peso((int) $p['price'])) ?></td>
<td><form method="post" action="<?= e(url('/admin/menu/' . (int) $p['id'] . '/sold-out')) ?>"><?= Csrf::field() ?><input type="hidden" name="sold_out" value="<?= $sold ? '0' : '1' ?>">
<button class="mini<?= $sold ? ' off' : '' ?> mini-btn" type="submit" aria-label="<?= e($p['name']) ?>: <?= $sold ? 'sold out, mark available' : 'available, mark sold out' ?>"><span class="track"></span><?= $sold ? 'Sold out' : 'Available' ?></button></form></td>
<td><?= View::partial('partials/move-buttons', ['action' => '/admin/menu/' . (int) $p['id'] . '/move', 'name' => $p['name'], 'first' => $i === 0, 'last' => $i === $last]) ?></td>
<td><a class="btn quiet sm" href="<?= e(url('/admin/menu') . '?edit=' . (int) $p['id']) ?>#edit-h">Edit</a></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endforeach; ?>
</div>
<aside class="panel editor-panel" aria-labelledby="edit-h">
<h2 id="edit-h" class="h-md"><?= $isNew ? 'Add an item' : 'Edit ' . e($item['name']) ?></h2>
<form method="post" enctype="multipart/form-data" action="<?= e(url($isNew ? '/admin/menu' : '/admin/menu/' . (int) $item['id'])) ?>" novalidate><?= Csrf::field() ?>
<div class="field<?= isset($errors['name']) ? ' err' : '' ?>"><label for="m-name">Name</label><input id="m-name" name="name" value="<?= e((string) $item['name']) ?>" maxlength="100"<?= $aria('name') ?> required><?= $err('name') ?></div>
<div class="field<?= isset($errors['description']) ? ' err' : '' ?>"><label for="m-desc">Description</label><textarea id="m-desc" name="description" maxlength="300"<?= $aria('description') ?>><?= e((string) $item['description']) ?></textarea><?= $err('description') ?></div>
<div class="field<?= isset($errors['price']) ? ' err' : '' ?>"><label for="m-price">Price (₱)</label><input id="m-price" name="price" value="<?= e((string) $item['price']) ?>" inputmode="numeric" pattern="[0-9]*"<?= $aria('price') ?> required><?= $err('price') ?></div>
<div class="field<?= isset($errors['category_id']) ? ' err' : '' ?>"><label for="m-cat">Group</label><select id="m-cat" name="category_id"<?= $aria('category_id') ?>><option value="">Choose…</option>
<?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $item['category_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
</select><?= $err('category_id') ?></div>
<fieldset class="plain"><legend class="legend">Served</legend><div class="toggles">
<?php foreach (['allows_hot' => 'Hot', 'allows_iced' => 'Iced', 'allows_blended' => 'Blended'] as $k => $label): ?>
<label class="tg"><input class="sr-check" type="checkbox" name="<?= $k ?>" value="1"<?= $checked($item[$k]) ?>><span class="box"><?= icon('check') ?></span><?= e($label) ?></label>
<?php endforeach; ?></div><span class="hint">Leave all off for beans, tea and pastries.</span></fieldset>
<fieldset class="plain"><legend class="legend">Extras allowed</legend><div class="toggles">
<?php foreach ($extras as $x): ?>
<label class="tg"><input class="sr-check" type="checkbox" name="extras[]" value="<?= (int) $x['id'] ?>"<?= in_array((int) $x['id'], array_map('intval', $item['extra_ids']), true) ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span><?= e($x['name']) ?> +<?= e(peso((int) $x['price'])) ?><?= (int) $x['is_active'] === 1 ? '' : ' (hidden)' ?></label>
<?php endforeach; ?></div></fieldset>
<div class="field<?= isset($errors['photo']) ? ' err' : '' ?>"><label for="m-photo">Photo</label>
<?php if (!empty($item['photo_path'])): ?><img class="photo-preview<?= $item['photo_crop'] === 'bottom' ? ' crop-bottom' : '' ?>" src="<?= e(url($item['photo_path'])) ?>" alt="Current photo of <?= e((string) $item['name']) ?>"><?php endif; ?>
<input id="m-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"<?= $aria('photo') ?>><span class="hint">JPEG, PNG or WebP, up to 8 MB. Resized automatically.<?= $isNew ? '' : ' Leave empty to keep the current photo.' ?></span><?= $err('photo') ?></div>
<fieldset class="plain"><legend class="sr">Show</legend><div class="toggles">
<label class="tg"><input class="sr-check" type="checkbox" name="is_active" value="1"<?= $checked($item['is_active']) ?>><span class="box"><?= icon('check') ?></span>Show on the menu</label>
</div></fieldset>
<div class="actions mt"><button class="btn primary" type="submit"><?= $isNew ? 'Add item' : 'Save' ?></button><?php if (!$isNew): ?><a class="btn quiet" href="<?= e(url('/admin/menu')) ?>">Cancel</a><?php endif; ?></div>
<p class="muted xs mt">Only the owner and managers can change the menu and prices.</p>
</form>
</aside>
</div>
