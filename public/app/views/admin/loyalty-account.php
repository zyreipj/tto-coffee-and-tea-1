<?php
/** @var ?array $customer @var ?array $points @var list<array> $rows @var int $page @var string $key @var ?string $error @var array $old @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Auth;
use Tto\Auth\Csrf;
use Tto\Loyalty\LoyaltyService;
use Tto\View\View;
$text = static fn (string $k): string => is_string($old[$k] ?? null) ? $old[$k] : '';
?>
<?php if (Auth::can('loyalty.manage')): ?><p class="small"><a href="<?= e(url('/admin/loyalty')) ?>">Back to Points</a></p><?php endif; ?>
<div class="toolbar"><h1>A customer's points</h1></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<form class="panel" method="post" action="<?= e(url('/admin/loyalty/find')) ?>"><?= Csrf::field() ?>
<div class="field"><label for="find">Email or mobile number</label><input id="find" name="find" autocomplete="off" maxlength="190" required aria-describedby="find-hint"><span class="hint" id="find-hint">Only if the customer asks. Type all of it.</span></div>
<button class="btn <?= $customer === null ? 'primary' : 'quiet' ?> sm" type="submit">Find account</button></form>
<?php if ($customer !== null): ?>
<div class="split mt-lg">
<section class="panel" aria-labelledby="c-h"><h2 id="c-h" class="h-md"><?= e($customer['name']) ?></h2><p class="muted small"><?= e($customer['email']) ?></p>
<?= View::partial('partials/points-balance', ['points' => $points]) ?>
<h3 class="h-md mt-lg">History</h3>
<?= View::partial('partials/points-rows', ['rows' => $rows, 'page' => $page, 'path' => '/admin/loyalty/account', 'team' => true]) ?></section>
<section class="panel" aria-labelledby="fix-h"><h2 id="fix-h" class="h-md">Correct the points</h2>
<p class="muted">The customer sees the correction and its reason.</p>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<form method="post" action="<?= e(url('/admin/loyalty/correct')) ?>" novalidate><?= Csrf::field() ?><input type="hidden" name="key" value="<?= e($key) ?>"><input type="hidden" name="customer" value="<?= (int) $customer['id'] ?>">
<fieldset class="field plain"><legend class="legend">What to do</legend><?php foreach (['add' => 'Add points', 'remove' => 'Remove points'] as $k => $l): ?><label class="check"><input type="radio" name="do" value="<?= $k ?>"<?= $text('do') === $k ? ' checked' : '' ?>><?= $l ?></label><?php endforeach; ?></fieldset>
<div class="field"><label for="pts">Points</label><input id="pts" name="points" inputmode="numeric" maxlength="3" autocomplete="off" value="<?= e($text('points')) ?>" aria-describedby="pts-hint"><span class="hint" id="pts-hint">1 to <?= LoyaltyService::MAX_CORRECTION ?>.</span></div>
<div class="field"><label for="why">Reason</label><select id="why" name="reason"><option value="">Choose a reason</option><?php foreach (LoyaltyService::REASONS as $k => $l): ?><option value="<?= e($k) ?>"<?= $text('reason') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
<button class="btn primary" type="submit">Save correction</button></form></section>
</div>
<?php endif; ?>
