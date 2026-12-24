<?php
/** Reasons to choose from, and a short note. @var string $name @var array<string,string> $reasons @var string $chosen @var string $note @var string $id */
defined('TTO_PUBLIC') || exit;
?>
<fieldset class="plain"><legend class="legend">Reason</legend>
<?php foreach ($reasons as $k => $label): ?><label class="reason"><input type="radio" name="<?= e($name) ?>" value="<?= e($k) ?>" required<?= $chosen === $k ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach; ?>
</fieldset>
<div class="field"><label for="<?= e($id) ?>-note">Note <span class="muted small">(needed only for "Other"; removed after <?= \Tto\Payment\PaymentService::KEEP_NOTES_DAYS ?> days)</span></label><input id="<?= e($id) ?>-note" name="note" maxlength="200" autocomplete="off" value="<?= e($note) ?>"></div>
