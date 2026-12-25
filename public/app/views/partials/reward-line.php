<?php
/** A reward on an order, between its items and the total. @var ?array $reward @var int $discount pesos @var ?string $remove path that takes it off @var ?string $from page to go back to, on the POS */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\LoyaltyService;
$problem = $reward['problem'] ?? null;
$returned = ($reward['status'] ?? 'used') === 'returned';
?>
<?php if ($reward !== null || $discount > 0): ?>
<div class="line<?= $problem !== null ? ' line-problem' : '' ?>"><div><b>Reward: <?= e($reward['name'] ?? 'taken off') ?></b><?php if (isset($reward['points'])): ?><div class="muted small"><?= e(LoyaltyService::text((int) $reward['points'])) ?><?= $returned ? ', returned' : '' ?></div><?php endif; ?>
<?php if ($problem !== null): ?><div class="err-msg"><?= icon('alert') ?><?= e($problem) ?></div><?php endif; ?>
<?php if (!empty($remove)): ?><form class="reward-remove" method="post" action="<?= e(url($remove)) ?>"<?= ($from ?? '') === 'panel' ? ' data-pos-form' : '' ?>><?= Csrf::field() ?><input type="hidden" name="<?= $remove === '/pos/reward' ? 'remove' : 'id' ?>" value="<?= $remove === '/pos/reward' ? '1' : '0' ?>"><input type="hidden" name="from" value="<?= e($from ?? '') ?>"><button class="<?= ($from ?? '') === '' ? 'link-muted' : 'btn quiet sm' ?>" type="submit">Remove<span class="sr"> the reward</span></button></form><?php endif; ?></div>
<?php if ($problem === null): ?><span><?= e('−' . peso($discount)) ?></span><?php endif; ?></div>
<?php endif; ?>
