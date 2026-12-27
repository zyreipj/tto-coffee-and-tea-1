<?php
/** @var list<array{text:string, new:bool, at:string, link:?array{0:string, 1:string}}> $messages @var int $page @var bool $older
 * @var list<array<string,mixed>> $news what the café tells now, for customers who chose it @var array<string,bool> $choices from Consent @var bool $emailing whether the café sends optional emails now */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Customer\Consent;
use Tto\Loyalty\Campaigns;
use Tto\Message\Messages;
use Tto\View\View;
?>
<section class="section"><div class="wrap narrow">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Messages</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($news !== []): ?><section class="panel mb" aria-labelledby="news-h"><h2 id="news-h" class="h-md">News from T'TO</h2>
<ul class="order-list message-list"><?php foreach ($news as $n): ?>
<li<?= $n['read_at'] === null ? ' class="is-new"' : '' ?>><div><p class="no-mb"><?php if ($n['read_at'] === null): ?><b class="tag-new">New</b> <?php endif; ?><b><?= e($n['title']) ?></b></p>
<p class="no-mb"><?= e($n['body']) ?></p><p class="muted small no-mb">Until <?= e(Campaigns::day((string) $n['last_day'])) ?></p></div></li>
<?php endforeach; ?></ul></section>
<?php endif; ?>
<section class="panel" aria-labelledby="list-h"><h2 id="list-h" class="h-md">Your orders and rewards</h2>
<?php if ($messages === []): ?><p class="muted no-mb"><?= $page > 1 ? 'There are no older messages.' : 'No messages yet. Each order you place while signed in gets a line here.' ?></p>
<?php else: ?><ul class="order-list message-list"><?php foreach ($messages as $m): ?>
<li<?= $m['new'] ? ' class="is-new"' : '' ?>><div><p class="no-mb"><?php if ($m['new']): ?><b class="tag-new">New</b> <?php endif; ?><?= e($m['text']) ?></p>
<p class="muted small no-mb"><?= e((new DateTimeImmutable($m['at']))->format('j M Y, g:i A')) ?><?php if ($m['link'] !== null): ?> · <a class="inline" href="<?= e(url($m['link'][0])) ?>"><?= e($m['link'][1]) ?></a><?php endif; ?></p></div></li>
<?php endforeach; ?></ul><?php endif; ?>
<?php if ($older || $page > 1): ?><div class="actions mt"><?php if ($page > 1): ?><a class="btn quiet sm" href="<?= e(url('/account/messages') . '?page=' . ($page - 1)) ?>">Newer</a><?php endif; ?><?php if ($older): ?><a class="btn quiet sm" href="<?= e(url('/account/messages') . '?page=' . ($page + 1)) ?>">Older</a><?php endif; ?></div><?php endif; ?>
</section>
<section class="panel mt-lg" aria-labelledby="choices-h"><h2 id="choices-h" class="h-md">Your choices</h2>
<form method="post" action="<?= e(url('/account/messages/choices')) ?>"><?= Csrf::field() ?><input type="hidden" name="wording" value="<?= e(Consent::version('messages_page')) ?>"><input type="hidden" name="shown" value="<?= e(implode(',', array_keys(array_filter($choices)))) ?>">
<?php foreach (['In this account' => ['points_messages', 'news_in_account'], 'By email' => array_values(Consent::EMAILS)] as $where => $group): ?>
<fieldset class="plain"><legend class="legend"><?= e($where) ?></legend>
<?php foreach ($group as $k): [$label, $hint] = Consent::WORDS['messages_page'][$k]; ?>
<div class="field"><label class="check"><input type="checkbox" name="<?= e($k) ?>" value="1"<?= !empty($choices[$k]) ? ' checked' : '' ?> aria-describedby="<?= e($k) ?>-hint"><span><?= e($label) ?></span></label><span class="hint" id="<?= e($k) ?>-hint"><?= e($hint) ?></span></div>
<?php endforeach; ?></fieldset>
<?php endforeach; ?>
<?php if (!$emailing): ?><p class="small">T'TO isn't sending news or reminder emails right now. Your choice is kept for when it does.</p><?php endif; ?>
<button class="btn primary sm" type="submit">Save my choices</button></form>
<p class="muted small mt no-mb">Messages about your orders stay in your account; we don't email or text them. We remove messages after <?= Messages::KEEP_MONTHS ?> months.</p></section>
</div></section>
