<?php
/** @var ?array $customer @var list<array> $orders @var ?array $points @var bool $collecting */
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
<div class="actions"><a class="btn quiet sm" href="<?= e(url('/account/details')) ?>">Your details</a><form method="post" action="<?= e(url('/account/logout')) ?>"><?= Csrf::field() ?><button class="btn quiet sm" type="submit">Sign out</button></form></div></div>
<section class="panel" aria-labelledby="orders-h"><h2 id="orders-h" class="h-md">Your orders</h2>
<?php if ($orders === []): ?><p class="muted">Orders you place while signed in appear here.</p><a class="btn primary sm" href="<?= e(url('/order')) ?>">Order for pickup</a>
<?php else: ?><ul class="order-list"><?php foreach ($orders as $o): ?>
<li><a href="<?= e(url('/order/' . $o['public_token'])) ?>"><b><?= e($o['order_number']) ?></b><span class="muted small"><?= e((new DateTimeImmutable($o['created_at']))->format('j M Y')) ?> · <?= e(Status::forCustomer((string) $o['status'], $o['cancelled_by'])) ?><?= in_array($o['payment_status'], \Tto\Payment\PaymentService::HOLDS_MONEY, true) ? ' · Paid' : ($o['payment_status'] === 'refunded' ? ' · Refunded' : '') ?></span><span class="small"><?= e($o['summary'] ?? '') ?></span></a><b class="price"><?= e(peso((int) $o['total'])) ?></b></li>
<?php endforeach; ?></ul><?php endif; ?></section>
<section class="panel mt-lg"><h2 class="h-md">Rewards</h2><?php if (!$collecting && $points['id'] === null): ?><p class="muted no-mb">Points aren't switched on yet, so nothing is being collected.</p>
<?php else: ?><?= View::partial('partials/points-balance', ['points' => $points]) ?><p class="mt no-mb"><a class="btn quiet sm" href="<?= e(url('/account/rewards')) ?>">See your points</a></p><?php endif; ?></section>
<?php endif; ?>
</div></section>
