<?php
/** @var DateTimeImmutable $day @var DateTimeImmutable $today @var string $q @var string $method @var list<array> $payments */
defined('TTO_PUBLIC') || exit;
use Tto\Payment\Money;
use Tto\Payment\Payments;
use Tto\Payment\PaymentService;
use Tto\View\View;
$sum = array_sum(array_map(static fn ($p) => $p['status'] === 'paid' ? (int) $p['amount_centavos'] : 0, $payments));
?>
<h1 class="mb">Payments</h1>
<form class="panel pay-search" method="get" action="<?= e(url('/admin/payments')) ?>">
<div class="field"><label for="day">Day</label><input id="day" type="date" name="day" value="<?= e($day->format('Y-m-d')) ?>" max="<?= e($today->format('Y-m-d')) ?>"></div>
<div class="field"><label for="method">Paid by</label><select id="method" name="method"><option value="">Any</option><?php foreach (PaymentService::METHODS as $k => $l): ?><option value="<?= e($k) ?>"<?= $method === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
<div class="field"><label for="q">Order number <span class="muted small">(any day)</span></label><input id="q" name="q" value="<?= e($q) ?>" maxlength="20" autocomplete="off" placeholder="TTO-0012"></div>
<button class="btn primary sm" type="submit">Show</button>
</form>
<p class="muted mt"><?= $q !== '' ? 'Order ' . e(Payments::orderNumber($q) ?? $q) : e($day->format('l j F Y')) ?>: <?= count($payments) ?> <?= count($payments) === 1 ? 'payment' : 'payments' ?>, <?= e(Money::format($sum)) ?><?php if (count($payments) >= Payments::LIST_LIMIT): ?>. Only the latest <?= Payments::LIST_LIMIT ?> are listed and added up<?php endif; ?>.</p>
<?php if ($payments !== []): ?><?= View::partial('partials/payment-list', ['payments' => $payments, 'link' => static fn (array $p): string => '/admin/payments/' . (int) $p['id']]) ?><?php endif; ?>
