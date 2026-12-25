<?php
/**
 * The choices for taking one item off an order. @var list<array> $items from Orders::items() @var int $version orders.prep_version
 * @var string $id @var string $chosen @var string $reason @var ?array<int,int> $back pesos that go back for an item, when a reward makes it less than the price
 */
defined('TTO_PUBLIC') || exit;
use Tto\Order\Preparation;
?>
<input type="hidden" name="version" value="<?= (int) $version ?>">
<fieldset class="plain"><legend class="legend">Which item?</legend>
<?php foreach ($items as $it): if ($it['prep_status'] === 'cancelled') { continue; } ?><label class="reason"><input type="radio" name="item" value="<?= (int) $it['id'] ?>" required<?= $chosen === (string) $it['id'] ? ' checked' : '' ?>> <?= (int) $it['quantity'] ?> × <?= e($it['product_name']) ?>, <?= e(peso((int) $it['line_total'])) ?><?= isset($back[$it['id']]) ? ' (' . ($back[$it['id']] === 0 ? 'nothing' : e(peso($back[$it['id']]))) . ' goes back)' : '' ?></label><?php endforeach; ?>
</fieldset>
<fieldset class="plain"><legend class="legend">Why?</legend>
<?php foreach (Preparation::REMOVAL_REASONS as $k => $label): ?><label class="reason"><input type="radio" name="reason" value="<?= e($k) ?>" required<?= $reason === $k ? ' checked' : '' ?>> <?= e($label) ?></label><?php endforeach; ?>
</fieldset>
<p class="small">Ask the customer first. This can't be undone.</p>
