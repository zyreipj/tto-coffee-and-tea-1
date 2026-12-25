<?php
/** @var array{id:?int, balance:int, last_day:?string} $points @var list<array> $rows @var int $page @var array $rules @var string $groups
 * @var list<array> $rewards the ones customers can choose @var ?array{code:string, name:string, card:bool, state:string, until:string} $code the open code for the counter
 * @var list<array> $cards from Campaigns::cards() @var list<array> $joinable campaigns @var list<array> $stickerRows @var int $stickerPage */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\Codes;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
use Tto\View\View;
$used = $code !== null && $code['card'] ? 'Your full card is' : 'Your points are';
?>
<section class="section"><div class="wrap narrow">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Rewards</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($code !== null): ?><section class="panel mb reward-code" aria-labelledby="code-h"><h2 id="code-h" class="h-md"><?= e($code['name']) ?> at the counter</h2>
<?php if ($code['state'] === 'open'): ?><p>Show or read this code to the cashier. It works once, until <b><?= e($code['until']) ?></b>.</p>
<p class="code"><span class="sr"><?= e(implode(' ', str_split($code['code']))) ?></span><span aria-hidden="true"><?= e(substr($code['code'], 0, 3) . ' ' . substr($code['code'], 3)) ?></span></p>
<p class="muted small no-mb"><?= $used ?> used only when the cashier saves your order.</p>
<?php else: ?><p class="no-mb">The cashier has your code. <?= $used ?> used when they save your order.</p><?php endif; ?></section><?php endif; ?>
<section class="panel" aria-labelledby="points-h"><h2 id="points-h" class="h-md">Your points</h2>
<?= View::partial('partials/points-balance', ['points' => $points]) ?></section>
<?php foreach ($cards as $c): $h = 'card-' . (int) $c['id']; ?><section class="panel mt-lg" aria-labelledby="<?= $h ?>"><h2 id="<?= $h ?>" class="h-md"><?= e($c['name']) ?></h2>
<?php if ($c['description'] !== ''): ?><p><?= e($c['description']) ?></p><?php endif; ?>
<?= View::partial('partials/sticker-card', ['c' => $c, 'team' => false]) ?>
<p class="muted small mt no-mb"><?= e(Campaigns::describe($c)) ?></p></section>
<?php endforeach; ?>
<?php foreach ($joinable as $c): $h = 'join-' . (int) $c['id']; $r = Rewards::find($c['reward_id']); ?><section class="panel mt-lg" aria-labelledby="<?= $h ?>"><h2 id="<?= $h ?>" class="h-md"><?= e($c['name']) ?></h2>
<?php if ($c['description'] !== ''): ?><p><?= e($c['description']) ?></p><?php endif; ?>
<ul><li><?= e(Campaigns::describe($c)) ?></li><li><?= $c['needed'] ?> stickers fill a card. You can fill <?= $c['most_cards'] === 1 ? 'one card' : 'up to ' . $c['most_cards'] . ' cards' ?>.</li><li>A full card gives: <?= e($r['name']) ?>. <?= e(Rewards::describe($r)) ?></li><li>Orders placed after you join, from <?= e(Campaigns::day($c['first_day'])) ?> to <?= e(Campaigns::day($c['last_day'])) ?>, count. Use the reward by <?= e(Campaigns::day($c['reward_last_day'])) ?>.</li></ul>
<form class="no-mb" method="post" action="<?= e(url('/account/rewards/join')) ?>"><?= Csrf::field() ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn primary sm" type="submit">Join<span class="sr"> <?= e($c['name']) ?></span></button></form></section>
<?php endforeach; ?>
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
<p class="muted no-mb">What a reward pays for doesn't collect points or stickers. If an order with a reward is cancelled or refunded in full, the reward comes back to you. Points and stickers can't be exchanged for cash.</p></section>
<section class="panel mt-lg" aria-labelledby="rows-h"><h2 id="rows-h" class="h-md">Your points so far</h2>
<?= View::partial('partials/points-rows', ['rows' => $rows, 'page' => $page, 'path' => '/account/rewards', 'team' => false]) ?></section>
<?php if ($cards !== [] || $stickerRows !== []): ?><section class="panel mt-lg" aria-labelledby="srows-h"><h2 id="srows-h" class="h-md">Your stickers so far</h2>
<?= View::partial('partials/points-rows', ['rows' => $stickerRows, 'page' => $stickerPage, 'path' => '/account/rewards', 'team' => false, 'stickers' => true]) ?></section><?php endif; ?>
</div></section>
