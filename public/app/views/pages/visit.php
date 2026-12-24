<?php
/**
 * Visit us (approved design: contact). Address, phone and hours come from the owner's settings.
 * Map at town level with an "Open in Maps" link; no exact pin for the sample address (docs/CONTENT.md).
 * @var array $week
 */
defined('TTO_PUBLIC') || exit;
use Tto\Cafe\Details;

$lines = Details::addressLines();
$sample = Details::areSamples();
?>
<section class="section tight"><div class="wrap split even">
<div>
<h1>Find T'TO</h1>
<p class="contact-line"><?= icon('pin') ?><span><b>Address</b><br><?= e($lines[0]) ?><?php if (isset($lines[1])): ?><br><?= e($lines[1]) ?><?php endif; ?><?php if ($sample): ?> <span class="sample">Sample address</span><?php endif; ?></span></p>
<p class="contact-line"><?= icon('phone') ?><span><b>Phone</b><br><?= e(Details::phone()) ?></span></p>
<h2 class="h-md with-icon"><?= icon('clock') ?>Opening hours</h2>
<table class="t hours-list"><tbody>
<?php foreach (Details::hourRows($week) as [$days, $hours]): ?><tr><td><?= e($days) ?></td><td class="num"><?= e($hours) ?></td></tr><?php endforeach; ?>
<tr><td>Last online order</td><td class="num"><?= e(Details::lastOnlineOrder($week)) ?></td></tr>
</tbody></table>
<p class="muted small mt">Order ahead for pickup and pay at the counter, by cash or GCash.</p>
</div>
<div class="panel map-panel">
<div class="map-box" role="img" aria-label="Map of Santa Rosa, Laguna, at town level"><?= icon('pin', 'icon icon-lg') ?>Map: Santa Rosa, Laguna<span class="small muted">Town level.<?php if ($sample): ?> No exact pin for the sample address.<?php endif; ?></span></div>
<a class="btn outline" href="https://www.google.com/maps/search/?api=1&amp;query=Santa+Rosa+Laguna" rel="noopener" target="_blank">Open in Maps<span class="sr"> (opens in a new tab)</span></a>
</div>
</div></section>
