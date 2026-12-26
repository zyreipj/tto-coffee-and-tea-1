<?php
/** @var ?array $customer @var list<array> $orders @var ?array $points @var list<array> $cards @var list<array> $joinable campaigns @var bool $collecting @var int $unread
 * @var array{points:int, minimum_order:int, last_day:string}|null $invitation what an invited customer can still get @var bool $inviting whether friends can be invited now */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Order\Status;
use Tto\View\View;
?>
<section class="section"><div class="wrap narrow">
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($customer === null): ?>
<h1>Your account</h1>
<p class="lede">Keep your orders in one place. You can still order for pickup without an account.</p>
<div class="actions"><a class="btn primary" href="<?= e(url('/account/register')) ?>">Create an account</a><a class="btn outline" href="<?= e(url('/account/login')) ?>">Sign in</a></div>
<?php else: ?>
<div class="toolbar"><h1>Hi, <?= e(explode(' ', (string) $customer['name'])[0]) ?></h1>
<div class="actions"><a class="btn quiet sm" href="<?= e(url('/account/messages')) ?>">Messages<?php if ($unread > 0): ?> <span class="count"><?= $unread ?><span class="sr"> unread</span></span><?php endif; ?></a><a class="btn quiet sm" href="<?= e(url('/account/details')) ?>">Your details</a><form method="post" action="<?= e(url('/account/logout')) ?>"><?= Csrf::field() ?><button class="btn quiet sm" type="submit">Sign out</button></form></div></div>
<?php if ($invitation !== null): ?><section class="panel mb" aria-labelledby="inv-h"><h2 id="inv-h" class="h-md">Your invitation</h2>
<p class="no-mb">You get <b><?= e(\Tto\Loyalty\LoyaltyService::text($invitation['points'])) ?></b> when an order of <?= e(peso($invitation['minimum_order'])) ?> or more is paid and picked up. Place it while signed in, on or before <b><?= e(\Tto\Loyalty\Campaigns::day($invitation['last_day'])) ?></b>.</p></section><?php endif; ?>
<section class="panel" aria-labelledby="orders-h"><h2 id="orders-h" class="h-md">Your orders</h2>
<?php if ($orders === []): ?><p class="muted">Orders you place while signed in appear here.</p><a class="btn primary sm" href="<?= e(url('/order')) ?>">Order for pickup</a>
<?php else: ?><ul class="order-list"><?php foreach ($orders as $o): ?>
<li><a href="<?= e(url('/order/' . $o['public_token'])) ?>"><b><?= e($o['order_number']) ?></b><span class="muted small"><?= e((new DateTimeImmutable($o['created_at']))->format('j M Y')) ?> · <?= e(Status::forCustomer((string) $o['status'], $o['cancelled_by'])) ?><?= in_array($o['payment_status'], \Tto\Payment\PaymentService::HOLDS_MONEY, true) ? ' · Paid' : ($o['payment_status'] === 'refunded' ? ' · Refunded' : '') ?></span><span class="small"><?= e($o['summary'] ?? '') ?></span></a><b class="price"><?= e(peso((int) $o['total'])) ?></b></li>
<?php endforeach; ?></ul><?php endif; ?></section>
<section class="panel mt-lg"><h2 class="h-md">Rewards</h2><?php if (!$collecting && $points['id'] === null && $joinable === []): ?><p class="muted no-mb">Points aren't switched on yet, so nothing is being collected.</p>
<?php else: ?><?= View::partial('partials/points-balance', ['points' => $points]) ?>
<?php foreach ($cards as $c): $ready = count(array_filter($c['rewards'], static fn (array $w): bool => $w['status'] === 'ready')); ?><p class="mt no-mb"><b><?= e($c['name']) ?>:</b> <?= $ready > 0 ? 'a full card is ready to use' : ($c['on_card'] === null ? 'your card is full and used' : max(0, $c['on_card']) . ' of ' . e(\Tto\Loyalty\LoyaltyService::stickerText($c['needed']))) ?></p><?php endforeach; ?>
<?php foreach ($joinable as $c): ?><p class="mt no-mb"><b><?= e($c['name']) ?>:</b> join on your Rewards page to collect stickers.</p><?php endforeach; ?>
<p class="mt no-mb"><a class="btn quiet sm" href="<?= e(url('/account/rewards')) ?>">See your rewards</a></p><?php endif; ?></section>
<?php if ($inviting): ?><section class="panel mt-lg" aria-labelledby="share-h"><h2 id="share-h" class="h-md">Share the Good</h2><p>Invite a friend, and you both get points when their first order counts.</p>
<p class="no-mb"><a class="btn quiet sm" href="<?= e(url('/account/invite')) ?>">Invite a friend</a></p></section><?php endif; ?>
<?php endif; ?>
</div></section>
