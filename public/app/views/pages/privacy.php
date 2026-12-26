<?php defined('TTO_PUBLIC') || exit;
use Tto\Customer\Customers;
use Tto\Order\Orders; ?>
<section class="section"><div class="wrap narrow">
<h1>Privacy</h1>
<div class="notice paused mb"><?= icon('note') ?><span><b>Draft.</b> The café owner hasn't approved the final wording. T'TO is a demonstration business.</span></div>
<h2 class="h-md">What we keep</h2>
<p>For an order: your name, mobile number, items and any note. For an account: your name, email, a mobile number if you add one, your password in a form we can't read, and whether you want news from us. When you pay at the counter: the amount, cash or GCash, the time, and a GCash reference number if the team notes it. If you have an account: your points, the sticker campaigns you joined, your stickers, the rewards you used, and which order, refund or correction each change came from. We also keep the messages in your account about your orders, points and stickers, when you read them, and whether you want the ones about points. If you were invited, or invited someone: that an account registered with a code, when, and which order counted for it. We never ask for a friend's name or email.</p>
<h2 class="h-md">What we use it for</h2>
<p>To prepare your order, contact you about it, and show your orders in your account. For an invitation we compare mobile numbers, on accounts and online orders, so nobody gets points for inviting themselves. Customers never see each other's name, number or orders. We send news and offers only if you ask for them. We don't sell your details.</p>
<h2 class="h-md">How long we keep it</h2>
<ul><li><b>Orders without an account:</b> your name, number and notes are removed <?= Orders::KEEP_CUSTOMER_DETAILS_DAYS ?> days after the order is picked up or cancelled.</li>
<li><b>Accounts:</b> while the account is open. After <?= Customers::CLOSE_AFTER_MONTHS ?> months without a sign-in we close it, and email you <?= Customers::NOTICE_DAYS ?> days before.</li>
<li><b>After an account is deleted:</b> past orders stay in the café's records without your name, number or notes. An order still being prepared follows the <?= Orders::KEEP_CUSTOMER_DETAILS_DAYS ?>-day rule.</li>
<li><b>Payments:</b> kept with the café's sales records, without your name. This includes refunds and the reason we chose for them. Anything the team typed as a note is removed after <?= \Tto\Payment\PaymentService::KEEP_NOTES_DAYS ?> days.</li>
<li><b>Messages in your account:</b> for <?= \Tto\Message\Messages::KEEP_MONTHS ?> months after the last change, or until the account is deleted.</li>
<li><b>Points and stickers:</b> while the account is open. When it is deleted, the points, stickers and unused rewards end for good. The records stay for the café's totals without your name, email or number. An internal number still ties them together, and they still say which past order they came from. The same is true for invitations. Your invitation link stops.</li>
<li><b>If you got points as an invited friend:</b> after your account is deleted we keep a scrambled code of your email address for <?= \Tto\Referral\Referrals::KEEP_MONTHS ?> months, only so the same address can't get them twice. It can't be turned back into your address.</li></ul>
<h2 class="h-md">Your choices</h2>
<p>You can change your details, stop news emails or delete your account from <a href="<?= e(url('/account/details')) ?>">Your details</a>. You can switch off messages about points, stickers and invitations on your <a href="<?= e(url('/account/messages')) ?>">Messages</a> page.</p>
</div></section>
