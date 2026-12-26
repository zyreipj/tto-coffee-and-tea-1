<?php
/** @var array<string,mixed> $rules in force @var bool $open @var bool $bought @var ?string $link @var ?string $code @var array{registered:int, counted:int, refused:int, month:int, points:int} $totals @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\LoyaltyService;
use Tto\View\View;
$line = static fn (string $label, string $means, string $value): string => '<div class="line"><span>' . e($label) . '<br><span class="muted small">' . e($means) . '</span></span><b class="num">' . e($value) . '</b></div>';
?>
<section class="section"><div class="wrap narrow">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Share the Good</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<section class="panel" aria-labelledby="link-h"><h2 id="link-h" class="h-md">Invite a friend</h2>
<?php if (!$open): ?><p class="no-mb">Invitations are switched off right now<?= $link !== null ? ', so your link gives no points' : '' ?>. Friends who already registered keep what they were promised.</p>
<?php else: ?>
<p>Your friend gets <b><?= e(LoyaltyService::text($rules['friend_points'])) ?></b> and you get <b><?= e(LoyaltyService::text($rules['inviter_points'])) ?></b> when they create an account with your link, and an order of <?= e(peso($rules['minimum_order'])) ?> or more that they place within <?= $rules['days'] === 1 ? 'a day' : $rules['days'] . ' days' ?> is paid and picked up.</p>
<?php if ($link !== null): ?>
<div class="field"><label for="my-link">Your link</label><input id="my-link" readonly value="<?= e($link) ?>" aria-describedby="my-link-hint"><span class="hint" id="my-link-hint">Or tell them your code: <b><?= e($code) ?></b>. They can type it when they finish their account.</span></div>
<div class="actions" data-share hidden><button class="btn primary" type="button" data-copy="my-link">Copy my link</button><button class="btn outline" type="button" data-send-link="my-link" hidden>Share</button></div>
<?php elseif ($bought): ?>
<form class="no-mb" method="post" action="<?= e(url('/account/invite')) ?>"><?= Csrf::field() ?><button class="btn primary" type="submit">Get my link</button></form>
<?php else: ?><p class="no-mb"><b>You can invite friends once your first order is paid and picked up.</b></p><p class="mt no-mb"><a class="btn quiet sm" href="<?= e(url('/order')) ?>">Order for pickup</a></p><?php endif; ?>
<?php endif; ?></section>
<?php if ($link !== null || $totals['registered'] > 0): ?><section class="panel mt-lg" aria-labelledby="so-far-h"><h2 id="so-far-h" class="h-md">Your invitations so far</h2>
<?= $line('Friends who registered', 'With your link or code.', number_format($totals['registered'])) ?>
<?= $line('Orders that counted', 'Paid, picked up and large enough.', number_format($totals['counted'])) ?>
<?= $line('Points you received', 'After points that were taken back.', number_format($totals['points'])) ?>
<?php if ($open): ?><p class="small mt no-mb">This month: <b><?= $totals['month'] ?> of <?= $rules['monthly_limit'] ?></b> friends you can get points for. After that your friends still get theirs, but you don't.</p><?php endif; ?></section><?php endif; ?>
<section class="panel mt-lg" aria-labelledby="good-h"><h2 id="good-h" class="h-md">Good to know</h2>
<ul class="no-mb"><li>Only for new customers. A code can't be added to an account that already exists.</li><li>We never ask for your friend's name or email, and we never write to them.</li><li>You see only numbers, never who registered or what they ordered. Your friend doesn't see your name here either.</li><li>If the money for that order is given back, the points for both of you are taken back.</li><li>An invitation doesn't count for the same mobile number as yours, or one that was already used for another invitation.</li></ul></section>
</div></section>
