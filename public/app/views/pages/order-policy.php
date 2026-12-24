<?php
/** Says only how ordering works now. @var array $week */
defined('TTO_PUBLIC') || exit;
use Tto\Cafe\Details; ?>
<section class="section"><div class="wrap narrow">
<h1>Order policy</h1>
<div class="notice paused mb"><?= icon('note') ?><span><b>Draft.</b> The café owner hasn't approved the final wording. T'TO is a demonstration business.</span></div>
<h2 class="h-md">Pickup</h2>
<p>Online orders are for pickup at the café on the same day. The earliest pickup is <?= \Tto\Settings::int('min_lead_minutes', 15) ?> minutes after you order. The last online order is <?= preg_match('/^\d+:/', Details::lastOnlineOrder($week)) ? 'at ' : '' ?><?= e(Details::lastOnlineOrder($week)) ?>. The opening hours are on the <a href="<?= e(url('/visit')) ?>">Visit us</a> page.</p>
<h2 class="h-md">Payment</h2>
<p>You pay at the counter when you pick up, by cash or GCash. We don't take payments on this website.</p>
<h2 class="h-md">Following your order</h2>
<p>After you order, you get an order number and a page that shows when it's being prepared and when it's ready. The café can cancel an order, for example when an item runs out, and the page then shows it as cancelled.</p>
<h2 class="h-md">Changes, cancellations and refunds</h2>
<p>Not decided yet. The café owner still has to set these rules. You can't change or cancel an order on the website.</p>
</div></section>
