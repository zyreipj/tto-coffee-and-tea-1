<?php
/** @var array{id:?int, balance:int, last_day:?string} $points @var list<array> $rows @var int $page @var array $rules @var string $groups
 * @var list<array> $rewards the ones customers can choose @var ?array{code:string, name:string, state:string, until:string} $code the open code for the counter */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\View\View;
?>
<section class="section"><div class="wrap narrow">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Rewards</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($code !== null): ?><section class="panel mb reward-code" aria-labelledby="code-h"><h2 id="code-h" class="h-md"><?= e($code['name']) ?> at the counter</h2>
<?php if ($code['state'] === 'open'): ?><p>Show or read this code to the cashier. It works once, until <b><?= e($code['until']) ?></b>.</p>
<p class="code"><span class="sr"><?= e(implode(' ', str_split($code['code']))) ?></span><span aria-hidden="true"><?= e(substr($code['code'], 0, 3) . ' ' . substr($code['code'], 3)) ?></span></p>
<p class="muted small no-mb">Your points are used only when the cashier saves your order.</p>
<?php else: ?><p class="no-mb">The cashier has your code. Your points are used when they save your order.</p><?php endif; ?></section><?php endif; ?>
<section class="panel" aria-labelledby="points-h"><h2 id="points-h" class="h-md">Your points</h2>
<?= View::partial('partials/points-balance', ['points' => $points]) ?></section>
<section class="panel mt-lg" aria-labelledby="use-h"><h2 id="use-h" class="h-md">Use your points</h2>
<?php if ($rewards === []): ?><p class="muted no-mb">There are no rewards right now.</p>
<?php else: ?><ul class="order-list reward-list"><?php foreach ($rewards as $r): $short = $r['points'] - max(0, $points['balance']); ?>
<li><div><b><?= e($r['name']) ?></b> · <?= e(LoyaltyService::text($r['points'])) ?><br><span class="muted small"><?= e(Rewards::describe($r)) ?></span><?php if ($short > 0): ?><br><span class="small">You need <?= e(LoyaltyService::text($short)) ?> more.</span><?php endif; ?></div>
<?php if ($short <= 0): ?><div class="actions"><?php foreach (['use' => 'Use online', 'code' => 'Use at the counter'] as $path => $label): ?><form method="post" action="<?= e(url("/account/rewards/$path")) ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn quiet sm" type="submit"><?= $label ?><span class="sr">: <?= e($r['name']) ?></span></button></form><?php endforeach; ?></div><?php endif; ?></li>
<?php endforeach; ?></ul>
<p class="muted small no-mb">One reward per order. At the counter you get a code that works for <?= Codes::MINUTES ?> minutes.</p><?php endif; ?></section>
<section class="panel mt-lg" aria-labelledby="how-h"><h2 id="how-h" class="h-md">How it works</h2>
<?php if ($rules['is_on'] === 1): ?>
<p>You collect 1 point for every <?= e(peso($rules['pesos_per_point'])) ?> you spend on <?= e($groups) ?><?= $rules['minimum_order'] > 0 ? ', on orders of ' . e(peso($rules['minimum_order'])) . ' or more' : '' ?>. Order while signed in, or ask at the counter to use your account. Points arrive when your order is paid and picked up. If money is given back, its points are taken back.</p>
<?php else: ?><p>Points are switched off right now, so new orders don't collect any.</p><?php endif; ?>
<p class="muted no-mb">What a reward pays for doesn't collect points. If an order with a reward is cancelled or refunded in full, the reward comes back to you. Points can't be exchanged for cash.</p></section>
<section class="panel mt-lg" aria-labelledby="rows-h"><h2 id="rows-h" class="h-md">Your points so far</h2>
<?= View::partial('partials/points-rows', ['rows' => $rows, 'page' => $page, 'path' => '/account/rewards', 'team' => false]) ?></section>
</div></section>
