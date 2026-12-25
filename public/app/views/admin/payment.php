<?php
/** @var array $p from Payments::find() @var list<array> $items of the order @var ?array $reward used on the order @var array<int,int> $back what each item gives back, with a reward @var ?array $request the open one @var ?string $error @var array $old @var string $key @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Order\Status;
use Tto\Payment\Money;
use Tto\Payment\PaymentService;
use Tto\Payment\Requests;
use Tto\View\View;
$when = static fn (string $t): string => (new DateTimeImmutable($t))->format('j M Y, g:i A');
$refunded = (int) $p['refunded_centavos'];
$left = (int) $p['amount_centavos'] - $refunded;
$rows = array_filter([
    'Amount' => Money::format((int) $p['amount_centavos']),
    'Refunded' => $refunded > 0 ? Money::format($refunded) . ($left > 0 ? ', ' . Money::format($left) . ' kept' : ', in full') : null,
    'Paid by' => PaymentService::methodLabel((string) $p['method']),
    'Cash given' => $p['cash_given_centavos'] !== null ? Money::format((int) $p['cash_given_centavos']) . ', change ' . Money::format((int) $p['change_centavos']) : null,
    'GCash reference' => $p['reference'],
    'Taken' => $when((string) $p['paid_at']) . ' by ' . $p['taken_by_name'] . ($p['device_name'] !== null ? ' on ' . $p['device_name'] : ''),
    'Reward' => $reward !== null ? $reward['name'] . ', ' . peso((int) $p['order_discount']) . ' off' . ($reward['status'] === 'returned' ? ', returned to the customer' : '') : null,
    'Order' => $p['order_number'] . ', ' . ($p['channel'] === 'pos' ? 'counter' : 'online') . ', ' . mb_strtolower(Status::LABELS[$p['order_status']]) . ', total ' . peso((int) $p['order_total']),
], static fn ($v) => $v !== null);
$action = '/admin/payments/' . (int) $p['id'];
$active = in_array($p['order_status'], Status::ACTIVE, true);
$text = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
$form = $text('form');
// A request fills in the matching form; the manager can still change everything.
$pre = static fn (string $kind): array => $form === $kind
    ? ['reason' => $text('reason'), 'note' => $text('note')]
    : ['reason' => $request !== null && $request['kind'] === $kind ? (string) $request['reason'] : '', 'note' => $request !== null && $request['kind'] === $kind ? (string) $request['note'] : ''];
$amount = $form === 'refund' ? $text('amount') : ($request !== null && $request['amount_centavos'] !== null ? str_replace('₱', '', Money::format((int) $request['amount_centavos'])) : '');
$opened = static fn (string $kind): string => $form === $kind || ($form === '' && $request !== null && $request['kind'] === $kind) ? ' open' : '';
$noRefund = PaymentService::refundProblem($p, $refunded);
$noVoid = PaymentService::voidProblem($p, $refunded);
?>
<?php if ($flash !== null): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="alert"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<div class="toolbar"><h1>Payment for <?= e($p['order_number']) ?></h1><div class="actions"><?php if ($p['live_order_id'] !== null): ?><a class="btn quiet sm" href="<?= e(url($action . '/receipt')) ?>">Order slip</a><?php endif; ?><a class="btn quiet sm" href="<?= e(url('/admin/payments') . '?day=' . substr((string) $p['paid_at'], 0, 10)) ?>">That day's payments</a></div></div>
<?php if ($p['status'] === 'voided'): ?><div class="notice error mb"><?= icon('alert') ?><span>This payment is voided. It doesn't count in sales.</span></div><?php endif; ?>
<?php if ($request !== null): ?><div class="panel mb pay-request"><h2 class="h-md">Request from <?= e($request['requested_by_name']) ?></h2>
<p><b><?= e(Requests::describe($request)) ?></b><?php if ($request['note'] !== null): ?><br>“<?= e($request['note']) ?>”<?php endif; ?><br><span class="muted small"><?= e($when((string) $request['requested_at'])) ?></span></p>
<?php if (Auth::can('payments.refund')): ?><p class="muted small">To approve it, check the form below and save it.</p>
<form method="post" action="<?= e(url($action . '/decline')) ?>"><?= Csrf::field() ?><button class="btn quiet sm" type="submit">Decline the request</button></form><?php endif; ?></div><?php endif; ?>
<div class="panel"><dl class="pay-facts"><?php foreach ($rows as $k => $v): ?><div><dt class="muted small"><?= e($k) ?></dt><dd><?= e((string) $v) ?></dd></div><?php endforeach; ?></dl></div>

<?php if (Auth::can('payments.refund') && $p['status'] === 'paid'): ?>
<?php if ($noRefund === null && \Tto\Order\Preparation::canRemove((string) $p['order_status'], $items)): ?>
<details class="panel mt-lg pay-change"<?= $opened('remove') ?>><summary><b>Take one item off</b> <span class="muted small"><?= $back === [] ? 'Its price goes back' : 'What was paid for it goes back' ?>, and the rest of the order goes on</span></summary>
<form method="post" action="<?= e(url($action . '/remove-item')) ?>" data-once><?= Csrf::field() ?><input type="hidden" name="form" value="remove"><input type="hidden" name="key" value="<?= e($key) ?>">
<?= View::partial('partials/remove-item', ['items' => $items, 'version' => (int) $p['order_version'], 'id' => 'remove', 'chosen' => $form === 'remove' ? $text('item') : '', 'reason' => $form === 'remove' ? $text('reason') : '', 'back' => $back]) ?>
<?php if ($back !== []): ?><p class="small">This order has a reward, so an item can give back less than its price. Taking the free item off returns the reward to the customer.</p><?php endif; ?>
<?php if ($p['method'] === 'gcash'): ?><div class="field"><label class="check"><input type="checkbox" name="sent" value="1"<?= in_array(0, $back, true) ? '' : ' required' ?><?= $form === 'remove' && $text('sent') === '1' ? ' checked' : '' ?>><span>I sent <?= $back === [] ? "the item's price" : 'that amount' ?> back in the GCash app.</span></label></div>
<?php else: ?><p class="small">Give <?= $back === [] ? "the item's price" : 'that amount' ?> back in cash, from the drawer.</p><?php endif; ?>
<button class="btn danger" type="submit">Take it off and record the refund</button>
</form></details><?php endif; ?>
<details class="panel mt pay-change"<?= $opened('refund') ?>><summary><b>Refund</b> <span class="muted small">Money goes back to the customer</span></summary>
<?php if ($noRefund !== null): ?><p class="mt no-mb"><?= e($noRefund) ?></p>
<?php else: $v = $pre('refund'); ?>
<form method="post" action="<?= e(url($action . '/refund')) ?>" data-once><?= Csrf::field() ?><input type="hidden" name="form" value="refund"><input type="hidden" name="key" value="<?= e($key) ?>">
<div class="field"><label for="amount">Amount to give back <span class="muted small">(up to <?= e(Money::format($left)) ?>; empty means all of it)</span></label><input id="amount" name="amount" inputmode="decimal" autocomplete="off" maxlength="12" value="<?= e($amount) ?>"></div>
<?= View::partial('partials/reasons', ['name' => 'reason', 'reasons' => PaymentService::REFUND_REASONS, 'chosen' => $v['reason'], 'note' => $v['note'], 'id' => 'refund']) ?>
<?php if ($p['method'] === 'gcash'): ?><div class="field"><label class="check"><input type="checkbox" name="sent" value="1" required<?= $form === 'refund' && $text('sent') === '1' ? ' checked' : '' ?>><span>I sent the money back in the GCash app.</span></label></div>
<?php else: ?><p class="small">Give it back in cash, from the drawer.</p><?php endif; ?>
<?php if ($active): ?><p class="small"><b>A full refund also cancels <?= e($p['order_number']) ?>.</b></p><?php endif; ?>
<button class="btn danger" type="submit">Record the refund</button>
</form><?php endif; ?></details>
<?php endif; ?>
<?php if (Auth::can('payments.void') && $p['status'] === 'paid'): ?>
<details class="panel mt pay-change"<?= $opened('void') ?>><summary><b>Void</b> <span class="muted small">The payment was entered by mistake</span></summary>
<?php if ($noVoid !== null): ?><p class="mt no-mb"><?= e($noVoid) ?></p>
<?php else: $v = $pre('void'); ?>
<form method="post" action="<?= e(url($action . '/void')) ?>" data-once><?= Csrf::field() ?><input type="hidden" name="form" value="void">
<?= View::partial('partials/reasons', ['name' => 'reason', 'reasons' => PaymentService::VOID_REASONS, 'chosen' => $v['reason'], 'note' => $v['note'], 'id' => 'void']) ?>
<fieldset class="plain mb"><legend class="legend">What happens to <?= e($p['order_number']) ?>?</legend>
<label class="reason"><input type="radio" name="cancel" value="0" required<?= $form === 'void' && $text('cancel') === '0' ? ' checked' : '' ?>> Keep it. The cashier takes the right payment</label>
<label class="reason"><input type="radio" name="cancel" value="1"<?= $form === 'void' && $text('cancel') === '1' ? ' checked' : '' ?>> Cancel it. It shouldn't have been entered</label></fieldset>
<button class="btn danger" type="submit">Void the payment</button>
</form><?php endif; ?></details>
<?php endif; ?>

<div class="panel mt-lg"><h2 class="h-md">History</h2><ul class="cancel-list"><?php foreach ($p['events'] as $ev): ?><li><b><?= e(ucfirst((string) $ev['event'])) ?></b> <?= e(Money::format((int) $ev['amount_centavos'])) ?><?= $ev['detail'] !== null ? ', ' . e($ev['detail']) : '' ?><?= $ev['reason'] !== null ? ', ' . e(mb_strtolower(PaymentService::reasonLabel((string) $ev['event'], (string) $ev['reason']))) : '' ?> <span class="muted small"><?= e($when((string) $ev['created_at'])) ?>, <?= e((string) $ev['actor_name']) ?></span><?php if ($ev['note'] !== null): ?><div class="small">“<?= e($ev['note']) ?>”</div><?php endif; ?></li><?php endforeach; ?></ul></div>
