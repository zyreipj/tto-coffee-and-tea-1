<?php
/** @var array{id:?int, balance:int, last_day:?string} $points @var list<array> $rows @var int $page @var array $rules @var string $groups */
defined('TTO_PUBLIC') || exit;
use Tto\View\View;
?>
<section class="section"><div class="wrap narrow">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Rewards</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<section class="panel" aria-labelledby="points-h"><h2 id="points-h" class="h-md">Your points</h2>
<?= View::partial('partials/points-balance', ['points' => $points]) ?></section>
<section class="panel mt-lg" aria-labelledby="how-h"><h2 id="how-h" class="h-md">How it works</h2>
<?php if ($rules['is_on'] === 1): ?>
<p>You collect 1 point for every <?= e(peso($rules['pesos_per_point'])) ?> you spend on <?= e($groups) ?><?= $rules['minimum_order'] > 0 ? ', on orders of ' . e(peso($rules['minimum_order'])) . ' or more' : '' ?>. Order while signed in, or ask at the counter to use your account. Points arrive when your order is paid and picked up. If money is given back, its points are taken back.</p>
<?php else: ?><p>Points are switched off right now, so new orders don't collect any.</p><?php endif; ?>
<p class="muted no-mb">You can't use points yet. The café is still setting up the rewards.</p></section>
<section class="panel mt-lg" aria-labelledby="rows-h"><h2 id="rows-h" class="h-md">Your points so far</h2>
<?= View::partial('partials/points-rows', ['rows' => $rows, 'page' => $page, 'path' => '/account/rewards', 'team' => false]) ?></section>
</div></section>
