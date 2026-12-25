<?php
/** What a cashier can do about a paid order. @var array $order @var array $payment @var ?array $request the latest @var array $old */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
use Tto\Payment\Requests;
use Tto\View\View;
$refunded = (int) $payment['refunded_centavos'];
$left = (int) $payment['amount_centavos'] - $refunded;
$free = (int) $payment['amount_centavos'] === 0; // a reward paid for all of it: it can only be voided
$other = $payment['method'] === 'cash' ? 'gcash' : 'cash';
$path = '/pos/orders/' . (int) $order['id'];
$text = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
$open = $request !== null && $request['status'] === 'open';
$choices = [];
foreach ($free ? [] : PaymentService::REFUND_REASONS as $k => $l) {
    $choices["refund:$k"] = "Give money back: " . mb_strtolower($l);
}
foreach (PaymentService::VOID_REASONS as $k => $l) {
    $choices["void:$k"] = "Entered by mistake: " . mb_strtolower($l);
}
?>
<?php if ($request !== null): ?><div class="notice <?= $request['status'] === 'approved' ? 'ok' : 'error' ?> mt"><?= icon($request['status'] === 'approved' ? 'check' : 'bell') ?><span><b><?= e(['open' => 'Waiting for a manager', 'approved' => 'Answered', 'declined' => 'Declined'][$request['status']]) ?><?= $open ? '' : ' by ' . e((string) $request['decided_by_name']) ?>.</b> <?= e(Requests::describe($request)) ?>.<?php if ($open): ?> Call or text a manager: the system sends no alert. <a href="<?= e(url($path)) ?>">Check for an answer</a><?php endif; ?></span></div><?php endif; ?>
<?php if ($left <= 0 && !$free) { return; } ?>
<?php if (Auth::can('payments.refund')): ?><p class="mt no-mb"><a href="<?= e(url('/admin/payments/' . (int) $payment['id'])) ?>"><?= $free ? 'Void this payment' : 'Refund or void this payment' ?></a></p><?php endif; ?>
<?php if (!$free && $refunded === 0 && PaymentService::canCorrect($payment, (int) Auth::user()['id'])): ?>
<details class="mt pay-change"<?= $text('form') === 'correct' ? ' open' : '' ?>><summary><b>Correct payment method</b></summary>
<form method="post" action="<?= e(url($path . '/correct')) ?>" data-once><?= Csrf::field() ?><input type="hidden" name="form" value="correct"><input type="hidden" name="method" value="<?= e($other) ?>">
<p>Change it from <?= e(PaymentService::METHODS[$payment['method']]) ?> to <b><?= e(PaymentService::METHODS[$other]) ?></b>. The amount stays <?= e(Money::format((int) $payment['amount_centavos'])) ?>. You can do this for <?= PaymentService::CORRECT_MINUTES ?> minutes after taking the payment.</p>
<?php if ($other === 'gcash'): ?><div class="field"><label class="check"><input type="checkbox" name="confirmed" value="1" required><span>I checked that the money arrived in the café's own GCash.</span></label></div><?php endif; ?>
<button class="btn primary" type="submit">Change to <?= e(PaymentService::METHODS[$other]) ?></button></form></details>
<?php endif; ?>
<?php if (!$open && !Auth::can('payments.refund')): ?>
<details class="mt pay-change"<?= $text('form') === 'ask' ? ' open' : '' ?>><summary><b>Ask a manager</b> <span class="muted small"><?= $free ? 'An order entered by mistake' : 'Refund, or a payment entered by mistake' ?></span></summary>
<form method="post" action="<?= e(url($path . '/ask')) ?>" data-once><?= Csrf::field() ?><input type="hidden" name="form" value="ask">
<?= View::partial('partials/reasons', ['name' => 'what', 'reasons' => $choices, 'chosen' => $text('what'), 'note' => $text('note'), 'id' => 'ask']) ?>
<?php if (!$free): ?><div class="field"><label for="ask-amount">Amount to give back <span class="muted small">(empty means all <?= e(Money::format($left)) ?>)</span></label><input id="ask-amount" name="amount" inputmode="decimal" autocomplete="off" maxlength="12" value="<?= e($text('amount')) ?>"></div><?php endif; ?>
<p class="small">Nothing changes until a manager answers. Don't give any money back yet.</p>
<button class="btn primary" type="submit">Send the request</button></form></details>
<?php endif; ?>
