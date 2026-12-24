<?php
/**
 * @var array<int, array{weekday:int, opens_at:string, closes_at:string, is_open:bool}> $rows
 * @var array<string,int|string> $times @var ?string $timesError
 * @var array<int,string> $errors @var int $lastOrder @var ?array $flash
 */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Cafe\Hours;
?>
<form method="post" action="<?= e(url('/admin/hours')) ?>" novalidate><?= Csrf::field() ?>
<div class="toolbar"><div><h1>Opening hours</h1><p class="muted no-mb">Online ordering runs only during these hours, and stops <?= (int) $lastOrder ?> minutes before closing. Times are Manila time.</p></div><button class="btn primary sm" type="submit">Save hours</button></div>
<?php if (!empty($flash)): ?><div class="notice ok mb" role="status"><?= icon('check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<?php if ($errors): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span>Some days need fixing before the hours can be saved.</span></div><?php endif; ?>
<div class="table-wrap"><table class="t hours-table"><thead><tr><th scope="col">Day</th><th scope="col">Opens</th><th scope="col">Closes</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach (Hours::DAYS as $d => $day): $r = $rows[$d]; $err = $errors[$d] ?? null; ?>
<tr<?= $err ? ' class="row-err"' : '' ?>><th scope="row"><b><?= e($day) ?></b><?php if ($err): ?><div class="err-msg" id="hours-err-<?= $d ?>"><?= icon('alert') ?><?= e($err) ?></div><?php endif; ?></th>
<td><input class="time-in" type="time" step="900" name="opens[<?= $d ?>]" value="<?= e($r['opens_at']) ?>" aria-label="<?= e($day) ?> opens"<?= $err ? ' aria-invalid="true" aria-describedby="hours-err-' . $d . '"' : '' ?>></td>
<td><input class="time-in" type="time" step="900" name="closes[<?= $d ?>]" value="<?= e($r['closes_at']) ?>" aria-label="<?= e($day) ?> closes"<?= $err ? ' aria-invalid="true" aria-describedby="hours-err-' . $d . '"' : '' ?>></td>
<td><label class="mini mini-check"><input class="sr-check" type="checkbox" name="open[<?= $d ?>]" value="1"<?= $r['is_open'] ? ' checked' : '' ?>><span class="track" aria-hidden="true"></span>Open<span class="sr"> on <?= e($day) ?></span></label></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<p class="muted xs mt">Untick a day to close for the whole day. The hours were set up with the sample hours agreed for this project (7:00 AM to 9:00 PM every day).</p>
<fieldset class="panel mt-lg"><legend class="h-md">Kitchen waiting times</legend>
<p class="muted small">In minutes. These only add labels on the kitchen screen. An online order is always "Late" after its pickup time.</p>
<?php if ($timesError !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($timesError) ?></span></div><?php endif; ?>
<?php foreach (\Tto\Order\Preparation::TIMES as $k => [$label]): ?><div class="field"><label for="<?= e($k) ?>"><?= e($label) ?></label><input id="<?= e($k) ?>" name="<?= e($k) ?>" inputmode="numeric" maxlength="3" value="<?= e((string) $times[$k]) ?>"></div>
<?php endforeach; ?></fieldset>
<button class="btn primary mt" type="submit">Save hours</button>
</form>
