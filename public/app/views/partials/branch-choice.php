<?php
/** @var array<int,string> $branches empty when there is nothing to choose @var int $branch */
defined('TTO_PUBLIC') || exit;
if ($branches === []) {
    return;
}
?>
<div class="field no-mb"><label for="branch" class="xs">Branch</label><select id="branch" name="branch"><?php foreach ($branches as $id => $name): ?><option value="<?= (int) $id ?>"<?= $id === $branch ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></div>
