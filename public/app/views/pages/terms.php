<?php defined('TTO_PUBLIC') || exit; ?>
<section class="section"><div class="wrap narrow">
<h1>Terms</h1>
<div class="notice paused mb"><?= icon('note') ?><span><b>Draft.</b> The café owner hasn't approved the final wording. T'TO is a demonstration business.</span></div>
<h2 class="h-md">About this website</h2>
<p>This is a concept project for a fictional café. It shows how a small café can present its menu and take orders for pickup.</p>
<h2 class="h-md">Menu and prices</h2>
<p>Prices are in Philippine pesos. Items and prices can change, and items can sell out during the day. Your order uses the menu prices at the moment you send it.</p>
<h2 class="h-md">Orders and accounts</h2>
<p>How ordering, payment and pickup work is on the <a href="<?= e(url('/order-policy')) ?>">order policy</a> page. You can order without an account. What we keep about you is on the <a href="<?= e(url('/privacy')) ?>">privacy</a> page.</p>
<h2 class="h-md">Points</h2>
<p>When points are switched on, orders placed with an account collect them after the order is paid and picked up. Points are taken back when money is given back, can expire, can't be exchanged for cash and end when the account is deleted. The rules in force, and the last day of your points, are on the Rewards page in your account.</p>
<p>Points can be used for the rewards shown there, one reward per order. The points are taken when you send the order, or when the cashier saves it. A reward has no cash value and a refund never pays it out. If the order is cancelled or refunded in full, the reward's points come back to your account. The café can change or stop its rewards; one already on an order stays as it was.</p>
<h2 class="h-md">Sticker campaigns</h2>
<p>When a campaign runs, you can join it on the Rewards page in your account. That page shows its dates, which items or orders count, how many stickers fill a card, the reward, how many cards you can fill and the last day to use the reward. Orders placed after you join and within those dates count, and stickers arrive when the order is paid and picked up. A free item gives no sticker.</p>
<p>Stickers are taken back when an order is refunded in full, and can be taken back after a partial refund. A card that loses a sticker gives its reward again when it is full again. A full card gives its reward once, one reward per order, and it has no cash value. If the order it was used on is cancelled or refunded in full, the reward comes back but keeps its last day. The café can stop a campaign early; rewards from full cards stay valid until their last day. Stickers and unused rewards end when the account is deleted.</p>
<h2 class="h-md">Invitations</h2>
<p>When invitations are switched on, a customer who has bought something can invite new customers with a link or code. Both get points when an order of the new customer counts: placed in time, large enough, paid and picked up. The amounts in force are on the invitation and in your account. The code can only be used while creating an account, once for each customer.</p>
<p>The points are taken back when that order's money is given back, also when they were already used. An invitation doesn't count for the same mobile number twice, or for an email address that already got points as an invited friend in the last <?= \Tto\Referral\Referrals::KEEP_MONTHS ?> months. There is a limit to how many friends you can get points for in a month. The café can stop invitations; friends who already registered keep what they were promised.</p>
<h2 class="h-md">Not decided yet</h2>
<p>The café owner still has to supply the rest of the terms.</p>
</div></section>
