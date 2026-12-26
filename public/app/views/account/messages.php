<?php
/** @var list<array{text:string, new:bool, at:string, link:?string}> $messages @var int $page @var bool $older @var bool $points the choice about points and stickers */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Message\Messages;
use Tto\View\View;
?>
<section class="section"><div class="wrap narrow">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Messages</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<section class="panel" aria-labelledby="list-h"><h2 id="list-h" class="h-md">Your orders and rewards</h2>
<?php if ($messages === []): ?><p class="muted no-mb"><?= $page > 1 ? 'There are no older messages.' : 'No messages yet. Each order you place while signed in gets a line here.' ?></p>
<?php else: ?><ul class="order-list message-list"><?php foreach ($messages as $m): $order = $m['link'] !== '/account/rewards'; ?>
<li<?= $m['new'] ? ' class="is-new"' : '' ?>><div><p class="no-mb"><?php if ($m['new']): ?><b class="tag-new">New</b> <?php endif; ?><?= e($m['text']) ?></p>
<p class="muted small no-mb"><?= e((new DateTimeImmutable($m['at']))->format('j M Y, g:i A')) ?><?php if ($m['link'] !== null): ?> · <a class="inline" href="<?= e(url($m['link'])) ?>"><?= $order ? 'See your order' : 'See your rewards' ?></a><?php endif; ?></p></div></li>
<?php endforeach; ?></ul><?php endif; ?>
<?php if ($older || $page > 1): ?><div class="actions mt"><?php if ($page > 1): ?><a class="btn quiet sm" href="<?= e(url('/account/messages') . '?page=' . ($page - 1)) ?>">Newer</a><?php endif; ?><?php if ($older): ?><a class="btn quiet sm" href="<?= e(url('/account/messages') . '?page=' . ($page + 1)) ?>">Older</a><?php endif; ?></div><?php endif; ?>
</section>
<section class="panel mt-lg" aria-labelledby="choices-h"><h2 id="choices-h" class="h-md">Your choices</h2>
<form method="post" action="<?= e(url('/account/messages/choices')) ?>"><?= Csrf::field() ?>
<div class="field"><label class="check"><input type="checkbox" name="points_messages" value="1"<?= $points ? ' checked' : '' ?> aria-describedby="choices-hint"><span>Messages about my points, stickers and rewards</span></label><span class="hint" id="choices-hint">Switching this off changes no points, and your Rewards page still shows everything. Your orders always have their line here.</span></div>
<button class="btn primary sm" type="submit">Save my choice</button></form>
<p class="muted small mt no-mb">Messages stay in your account; we don't email or text them. We remove them after <?= Messages::KEEP_MONTHS ?> months.</p></section>
</div></section>
