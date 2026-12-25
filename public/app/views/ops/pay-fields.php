<?php
/** How the customer paid; used for counter orders and for pickup. @var int $total whole pesos @var array $old */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\PaymentService;
$text = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
$method = $text('method') ?: 'cash';
?>
<?php if ($total === 0): ?><input type="hidden" name="method" value="<?= e(PaymentService::REWARD) ?>"><p><b>Nothing to pay.</b> The reward covers this order. Don't take any money.</p>
<?php return; endif; ?>
<div data-pay data-total="<?= $total * 100 ?>">
<fieldset class="plain mb"><legend class="legend">Paid by</legend><div class="seg seg-radio"><?php foreach (PaymentService::METHODS as $k => $label): ?><label><input class="sr-check" type="radio" name="method" value="<?= e($k) ?>"<?= $method === $k ? ' checked' : '' ?>><?= e($label) ?></label><?php endforeach; ?></div></fieldset>
<div data-method="cash"><div class="field"><label for="cash-given">Cash given</label><input id="cash-given" name="cash_given" inputmode="decimal" autocomplete="off" maxlength="12" value="<?= e($text('cash_given')) ?>"></div>
<div class="actions mb" data-quick hidden><button class="btn quiet sm" type="button" data-cash="<?= $total ?>">Exact</button><?php foreach ([100, 200, 500, 1000] as $bill): if ($bill > $total): ?><button class="btn quiet sm" type="button" data-cash="<?= $bill ?>"><?= e(peso($bill)) ?></button><?php endif; endforeach; ?></div>
<p class="pos-change" role="status" data-change></p></div>
<div data-method="gcash"><div class="field"><label class="check"><input type="checkbox" name="confirmed" value="1"<?= $text('confirmed') === '1' ? ' checked' : '' ?>><span>For GCash: I checked that <?= e(peso($total)) ?> arrived in the café's own GCash.</span></label></div>
<div class="field"><label for="reference">GCash reference number <span class="muted small">(optional)</span></label><input id="reference" name="reference" autocomplete="off" maxlength="40" value="<?= e($text('reference')) ?>"></div></div>
</div>
