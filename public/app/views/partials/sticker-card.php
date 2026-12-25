<?php
/** One campaign a customer joined: the card being filled, and the rewards of full ones. @var array $c from Campaigns::cards() @var bool $team */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\LoyaltyService;
use Tto\Loyalty\Rewards;
$on = $c['on_card'];
$open = in_array($c['state'], ['running', 'coming'], true);
$cardName = static fn (array $w): string => $c['most_cards'] > 1 ? 'Card ' . $w['card_number'] . ': ' : '';
?>
<?php if ($on !== null && ($open || $team)): $has = max(0, min($on, $c['needed'])); ?>
<p class="sticker-dots" aria-hidden="true"><?php for ($i = 0; $i < $c['needed']; $i++): ?><span<?= $i < $has ? ' class="on"' : '' ?>><?= $i < $has ? icon('cup') : '' ?></span><?php endfor; ?></p>
<p class="no-mb"><b><?= $has ?> of <?= e(LoyaltyService::stickerText($c['needed'])) ?></b><?php if ($open): ?>, <?= $c['needed'] - $on ?> to go<?php endif; ?><?php if ($c['most_cards'] > 1): ?> <span class="muted small">on card <?= count(array_filter($c['rewards'], static fn (array $w): bool => in_array($w['status'], ['ready', 'used'], true))) + 1 ?> of <?= $c['most_cards'] ?></span><?php endif; ?></p>
<?php if ($on < 0): ?><p class="muted small no-mb"><?= e(ucfirst(LoyaltyService::stickerText(-$on))) ?> from a refunded order <?= $on === -1 ? 'was' : 'were' ?> taken back after a full card was used. New stickers fill this first.</p><?php endif; ?>
<?php elseif ($on === null): ?><p class="no-mb"><b><?= $c['most_cards'] > 1 ? 'All cards are full.' : 'The card is full.' ?></b></p><?php endif; ?>
<?php if ($c['state'] === 'coming'): ?><p class="muted small no-mb">Orders placed from <?= e(Campaigns::day($c['first_day'])) ?> to <?= e(Campaigns::day($c['last_day'])) ?> count.</p>
<?php elseif ($open && $on !== null): ?><p class="muted small no-mb">Orders placed until <?= e(Campaigns::day($c['last_day'])) ?> count.</p>
<?php elseif (!$open): ?><p class="muted small no-mb">This campaign has ended, so new orders give no stickers.</p><?php endif; ?>
<?php if ($c['rewards'] !== []): ?><ul class="order-list reward-list mt"><?php foreach ($c['rewards'] as $w): ?>
<li><div><?= e($cardName($w)) ?><b><?= e($c['reward']['name']) ?></b><br><span class="muted small"><?php if ($w['status'] === 'ready' && $c['usable']): ?><?= e(Rewards::describe($c['reward'])) ?> Use it until <?= e(Campaigns::day($c['reward_last_day'])) ?>.<?php elseif ($w['status'] === 'ready'): ?>Not used. Its last day was <?= e(Campaigns::day($c['reward_last_day'])) ?>.<?php elseif ($w['status'] === 'withdrawn'): ?>Withdrawn, because a sticker was taken back.<?= $open ? ' It returns when the card is full again.' : '' ?><?php else: ?>Used<?php if ($w['order_number'] !== null): ?> on order <?= $team ? e($w['order_number']) : '<a class="inline" href="' . e(url('/order/' . $w['public_token'])) . '">' . e($w['order_number']) . '</a>' ?><?php endif; ?>.<?php endif; ?></span></div>
<?php if (!$team && $w['status'] === 'ready' && $c['usable']): ?><div class="actions"><?php foreach (['use' => 'Use online', 'code' => 'Use at the counter'] as $path => $label): ?><form method="post" action="<?= e(url("/account/rewards/$path")) ?>"><?= Csrf::field() ?><input type="hidden" name="card" value="<?= (int) $w['id'] ?>"><button class="btn quiet sm" type="submit"><?= $label ?><span class="sr">: <?= e($cardName($w) . $c['reward']['name'] . ' from ' . $c['name']) ?></span></button></form><?php endforeach; ?></div><?php endif; ?></li>
<?php endforeach; ?></ul><?php endif; ?>
