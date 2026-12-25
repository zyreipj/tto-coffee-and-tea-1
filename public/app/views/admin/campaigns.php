<?php
/** @var list<array> $campaigns newest first @var array $form the campaign in the editor @var array<int,array> $rewards by id @var list<array> $groups @var array<string,string> $errors @var ?string $error @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Campaigns;
use Tto\Loyalty\Rewards;
use Tto\View\View;
$isNew = empty($form['id']);
$joined = (int) $form['joined'] > 0;
$stopped = $form['state'] === 'stopped';
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => ' aria-describedby="' . e($f) . '-hint' . (isset($errors[$f]) ? ' ' . e($f) . '-err" aria-invalid="true"' : '"');
$cls = static fn (string $f): string => 'field' . (isset($errors[$f]) ? ' err' : '');
$date = static fn (string $f, string $label, string $hint): string => '<div class="' . $cls($f) . '"><label for="c-' . $f . '">' . $label . '</label><input id="c-' . $f . '" type="date" name="' . $f . '" value="' . e((string) $form[$f]) . '"' . $aria($f) . '><span class="hint" id="' . $f . '-hint">' . $hint . '</span>' . $err($f) . '</div>';
?>
<p class="small"><a href="<?= e(url('/admin/loyalty')) ?>">Back to Points</a></p>
<div class="toolbar"><div><h1>Sticker campaigns</h1><p class="muted small no-mb">Customers join in their account. Stickers arrive when an order is paid and picked up.</p></div><a class="btn primary sm" href="<?= e(url('/admin/loyalty/campaigns')) ?>#edit-h"><?= icon('plus') ?>Add campaign</a></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<div class="split">
<section class="panel" aria-labelledby="list-h"><h2 id="list-h" class="h-md">All campaigns</h2>
<?php if ($campaigns === []): ?><p class="muted no-mb">No campaigns yet.</p><?php else: ?><ul class="order-list campaign-list"><?php foreach ($campaigns as $c): $r = $rewards[$c['reward_id']]; $open = in_array($c['state'], ['running', 'coming'], true); ?>
<li><div><b><?= e($c['name']) ?></b> <span class="tag-off<?= $open ? ' tag-on' : '' ?>"><?= e(Campaigns::STATES[$c['state']]) ?></span><br>
<span class="small"><?= e(Campaigns::describe($c)) ?> <?= $c['needed'] ?> stickers fill a card, <?= $c['most_cards'] === 1 ? 'one card' : 'up to ' . $c['most_cards'] . ' cards' ?> for each customer. Reward: <?= e($r['name']) ?>.</span><br>
<span class="muted small"><?php if ($c['first_day'] === null): ?>No dates yet. It runs <?= Campaigns::RUN_DAYS ?> days from the day you turn it on, and rewards can be used <?= Campaigns::USE_DAYS ?> days longer.<?php else: ?><?= e(Campaigns::day($c['first_day'])) ?> to <?= e(Campaigns::day($c['last_day'])) ?><?= $c['stopped_at'] !== null ? ', stopped on ' . e(Campaigns::day(substr((string) $c['stopped_at'], 0, 10))) : '' ?>. Rewards until <?= e(Campaigns::day($c['reward_last_day'])) ?>.<?php endif; ?> <?= $c['joined'] === 1 ? '1 customer joined.' : $c['joined'] . ' customers joined.' ?></span></div>
<div class="actions"><?php if ($c['state'] === 'off'): ?><form method="post" action="<?= e(url("/admin/loyalty/campaigns/{$c['id']}/on")) ?>"><?= Csrf::field() ?><button class="btn outline sm" type="submit">Turn on<span class="sr"> <?= e($c['name']) ?></span></button></form><?php endif; ?>
<a class="btn quiet sm" href="<?= e(url('/admin/loyalty/campaigns') . '?edit=' . $c['id']) ?>#edit-h">Edit<span class="sr"> <?= e($c['name']) ?></span></a>
<?php if ($open): ?><details class="pw"><summary class="btn quiet sm">Stop<span class="sr"> <?= e($c['name']) ?></span></summary><form class="mt" method="post" action="<?= e(url("/admin/loyalty/campaigns/{$c['id']}/stop")) ?>"><?= Csrf::field() ?><p class="small"><?= $c['joined'] === 0 ? 'Nobody joined yet, so this only switches it off again.' : 'New orders give no more stickers, and you can\'t start this campaign again. Rewards from full cards stay valid until ' . e(Campaigns::day($c['reward_last_day'])) . '.' ?></p><button class="btn danger sm" type="submit">Yes, stop it</button></form></details><?php endif; ?></div></li>
<?php endforeach; ?></ul><?php endif; ?></section>
<aside class="panel editor-panel" aria-labelledby="edit-h"><h2 id="edit-h" class="h-md"><?= $isNew ? 'Add a campaign' : 'Edit campaign' ?></h2>
<form class="campaign-form" method="post" action="<?= e(url('/admin/loyalty/campaigns' . ($isNew ? '' : '/' . (int) $form['id']))) ?>" novalidate><?= Csrf::field() ?>
<div class="<?= $cls('name') ?>"><label for="c-name">Name</label><input id="c-name" name="name" maxlength="60" value="<?= e((string) $form['name']) ?>"<?= $aria('name') ?> required><span class="hint" id="name-hint">Customers see this, like "Eight drinks, one free".</span><?= $err('name') ?></div>
<div class="<?= $cls('description') ?>"><label for="c-text">Description <span class="muted small">(optional)</span></label><textarea id="c-text" name="description" maxlength="200"<?= $aria('description') ?>><?= e((string) $form['description']) ?></textarea><span class="hint" id="description-hint">The rules are shown under it by themselves.</span><?= $err('description') ?></div>
<?php if ($joined): ?>
<div class="notice mb"><?= icon('note') ?><span><b><?= e(Campaigns::describe($form)) ?> <?= (int) $form['needed'] ?> stickers fill a card. Reward: <?= e($rewards[$form['reward_id']]['name']) ?>.</b> Customers already joined, so the rules can't change. You can change the texts and move the last days later.</span></div>
<?php if ($stopped): ?><p class="muted small">Collecting was stopped and can't start again.</p><?php else: ?><?= $date('last_day', 'Last day to collect', 'Orders placed on this day still count.') ?><?php endif; ?>
<?= $date('reward_last_day', 'Last day to use the reward', 'It can only move later.') ?>
<?php else: ?>
<?= $date('first_day', 'First day', 'Leave all three dates empty to start on the day you turn it on.') ?>
<?= $date('last_day', 'Last day to collect', 'Orders placed on this day still count.') ?>
<?= $date('reward_last_day', 'Last day to use the reward', 'The campaign\'s last day, or later.') ?>
<fieldset class="<?= $cls('give') ?> plain"<?= isset($errors['give']) ? ' aria-describedby="give-err"' : '' ?>><legend class="legend">How stickers are given</legend><?php foreach (Campaigns::GIVE as $k => $l): ?><label class="check"><input type="radio" name="give" value="<?= e($k) ?>"<?= $form['give'] === $k ? ' checked' : '' ?>><?= e($l) ?></label><?php endforeach; ?><?= $err('give') ?></fieldset>
<div class="<?= $cls('most_per_order') ?> for-item"><label for="c-most">Most stickers per order</label><input id="c-most" name="most_per_order" inputmode="numeric" maxlength="2" value="<?= e((string) $form['most_per_order']) ?>"<?= $aria('most_per_order') ?>><span class="hint" id="most_per_order-hint">1 to <?= Campaigns::MAX_PER_ORDER ?>.</span><?= $err('most_per_order') ?></div>
<div class="<?= $cls('minimum_order') ?> for-order"><label for="c-min">Smallest order in pesos <span class="muted small">(optional)</span></label><input id="c-min" name="minimum_order" inputmode="numeric" maxlength="6" value="<?= e((string) $form['minimum_order'] === '0' ? '' : (string) $form['minimum_order']) ?>"<?= $aria('minimum_order') ?>><span class="hint" id="minimum_order-hint">After a refund, the money you keep must still reach it.</span><?= $err('minimum_order') ?></div>
<fieldset class="<?= $cls('groups') ?> plain"<?= $aria('groups') ?>><legend class="legend">Groups that qualify</legend>
<div class="toggles"><?php foreach ($groups as $g): ?><label class="tg"><input class="sr-check" type="checkbox" name="groups[]" value="<?= (int) $g['id'] ?>"<?= in_array((int) $g['id'], $form['category_ids'], true) ? ' checked' : '' ?>><span class="box"><?= icon('check') ?></span><?= e($g['name']) ?></label><?php endforeach; ?></div><span class="hint" id="groups-hint">A free item never gives a sticker.</span><?= $err('groups') ?></fieldset>
<div class="<?= $cls('needed') ?>"><label for="c-needed">Stickers for a full card</label><input id="c-needed" name="needed" inputmode="numeric" maxlength="2" value="<?= e((string) $form['needed']) ?>"<?= $aria('needed') ?>><span class="hint" id="needed-hint">2 to <?= Campaigns::MAX_NEEDED ?>.</span><?= $err('needed') ?></div>
<div class="<?= $cls('most_cards') ?>"><label for="c-cards">Cards each customer can fill</label><input id="c-cards" name="most_cards" inputmode="numeric" maxlength="2" value="<?= e((string) $form['most_cards']) ?>"<?= $aria('most_cards') ?>><span class="hint" id="most_cards-hint">1 to <?= Campaigns::MAX_CARDS ?>. Extra stickers go to the next card.</span><?= $err('most_cards') ?></div>
<div class="<?= $cls('reward_id') ?>"><label for="c-reward">Reward for a full card</label><select id="c-reward" name="reward_id"<?= $aria('reward_id') ?>><option value="">Choose a reward</option><?php foreach ($rewards as $r): ?><option value="<?= $r['id'] ?>"<?= (int) $form['reward_id'] === $r['id'] ? ' selected' : '' ?>><?= e($r['name'] . ($r['is_shown'] === 1 ? '' : ' (hidden)')) ?></option><?php endforeach; ?></select><span class="hint" id="reward_id-hint">From your <a href="<?= e(url('/admin/loyalty/rewards')) ?>">rewards</a>. A hidden one can't be bought with points, but a full card still gives it.</span><?= $err('reward_id') ?></div>
<?php endif; ?>
<div class="actions mt"><button class="btn primary" type="submit"><?= $isNew ? 'Add campaign' : 'Save' ?></button><?php if (!$isNew): ?><a class="btn quiet" href="<?= e(url('/admin/loyalty/campaigns')) ?>">Cancel</a><?php endif; ?></div>
</form></aside>
</div>
