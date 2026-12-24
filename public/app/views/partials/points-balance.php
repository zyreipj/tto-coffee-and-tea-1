<?php
/** The balance, and when it expires. @var array{id:?int, balance:int, last_day:?string} $points */
defined('TTO_PUBLIC') || exit;
?>
<p class="points-balance"><b><?= $points['balance'] < 0 ? '−' : '' ?><?= e(number_format(abs($points['balance']))) ?></b> <?= abs($points['balance']) === 1 ? 'point' : 'points' ?></p>
<?php if ($points['last_day'] !== null): ?><p class="muted no-mb">Good until <?= e((new DateTimeImmutable($points['last_day']))->format('j F Y')) ?>. Collecting more points starts the time again.</p>
<?php elseif ($points['balance'] > 0): ?><p class="muted no-mb">These points don't expire.</p>
<?php elseif ($points['balance'] < 0): ?><p class="muted no-mb">Points from a refunded order were taken back after they were gone from the balance. New points fill this first.</p><?php endif; ?>
