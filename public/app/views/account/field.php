<?php
/** One labelled field. @var string $id @var string $name @var string $label @var array<string,string> $errors @var string $attrs trusted markup */
defined('TTO_PUBLIC') || exit;
$err = $errors[$name] ?? null;
$hint = $hint ?? '';
$by = trim(($hint !== '' ? $id . '-hint ' : '') . ($err ? $id . '-err' : ''));
?>
<div class="field<?= $err ? ' err' : '' ?>"><label for="<?= e($id) ?>"><?= e($label) ?></label><input id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($value ?? '') ?>" <?= $attrs ?><?= $by !== '' ? ' aria-describedby="' . e($by) . '"' : '' ?><?= $err ? ' aria-invalid="true"' : '' ?>><?php if ($hint !== ''): ?><span class="hint" id="<?= e($id) ?>-hint"><?= e($hint) ?></span><?php endif; ?><?php if ($err): ?><span class="err-msg" id="<?= e($id) ?>-err"><?= icon('alert') . e($err) ?></span><?php endif; ?></div>
