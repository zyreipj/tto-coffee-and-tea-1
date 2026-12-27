<?php
/** @var list<array<string,mixed>> $items newest first @var array<string,string> $form @var bool $check show the step before publishing @var string $key @var array<string,int> $totals from Consent @var bool $on whether optional emails go out
 * @var bool $mailbox whether emails can go anywhere @var array<string,string> $errors @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Campaigns;
use Tto\News\News;
use Tto\View\View;
$err = static fn (string $f): string => isset($errors[$f]) ? '<span class="err-msg" id="' . e($f) . '-err">' . icon('alert') . e($errors[$f]) . '</span>' : '';
$aria = static fn (string $f): string => ' aria-describedby="' . e($f) . '-hint' . (isset($errors[$f]) ? ' ' . e($f) . '-err" aria-invalid="true"' : '"');
$cls = static fn (string $f): string => 'field' . (isset($errors[$f]) ? ' err' : '');
$people = static fn (int $n): string => number_format($n) . ($n === 1 ? ' customer' : ' customers');
$today = Campaigns::today();
?>
<div class="toolbar"><div><h1>News</h1><p class="muted small no-mb">Customers who chose news see it on their Messages page until its last day.</p></div></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<?php if ($errors !== []): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span>Nothing was published. Check the marked fields.</span></div><?php endif; ?>
<div class="split">
<div>
<?php if ($check): ?><section class="panel" aria-labelledby="check-h"><h2 id="check-h" class="h-md">Check it, then publish</h2>
<p class="small">After publishing you can end it, but not change it.</p>
<div class="notice mb"><span><b><?= e($form['title']) ?></b><br><?= e($form['body']) ?><br><span class="muted small">Until <?= e(Campaigns::day($form['last_day'])) ?></span></span></div>
<form method="post" action="<?= e(url('/admin/news')) ?>"><?= Csrf::field() ?><input type="hidden" name="key" value="<?= e($key) ?>"><?php foreach ($form as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<div class="actions"><button class="btn primary" type="submit" name="step" value="publish">Publish</button><button class="btn quiet" type="submit" name="step" value="change">Change it</button></div>
<p class="muted small mt no-mb"><?= e($people($totals['news_in_account'])) ?> chose news in the account. This sends no email; you can do that afterwards.</p></form></section>
<?php else: ?><section class="panel" aria-labelledby="write-h"><h2 id="write-h" class="h-md">Write news</h2>
<form method="post" action="<?= e(url('/admin/news')) ?>" novalidate><?= Csrf::field() ?><input type="hidden" name="key" value="<?= e($key) ?>">
<div class="<?= $cls('title') ?>"><label for="n-title">Title</label><input id="n-title" name="title" maxlength="<?= News::TITLE ?>" value="<?= e($form['title']) ?>" autocomplete="off"<?= $aria('title') ?> required><span class="hint" id="title-hint">Up to <?= News::TITLE ?> characters. In an email this is the subject.</span><?= $err('title') ?></div>
<div class="<?= $cls('body') ?>"><label for="n-body">News</label><textarea id="n-body" name="body" rows="5" maxlength="<?= News::BODY ?>"<?= $aria('body') ?> required><?= e($form['body']) ?></textarea><span class="hint" id="body-hint">Up to <?= News::BODY ?> characters of plain text. It gives no discount by itself.</span><?= $err('body') ?></div>
<div class="<?= $cls('last_day') ?>"><label for="n-last">Last day</label><input id="n-last" type="date" name="last_day" min="<?= e($today) ?>" value="<?= e($form['last_day']) ?>"<?= $aria('last_day') ?> required><span class="hint" id="last_day-hint">Customers see it until the end of this day.</span><?= $err('last_day') ?></div>
<button class="btn primary" type="submit" name="step" value="check">Check it first</button></form></section><?php endif; ?>
<section class="panel mt-lg" aria-labelledby="emails-h"><h2 id="emails-h" class="h-md">Emails for the whole café</h2>
<p><b><?= $on ? 'On.' : 'Off.' ?></b> <?= $on ? 'News is emailed when you press the button on its page, and reminders go out when someone from the team signs in, at most two emails each time.' : 'No news and no reminders are emailed. Account emails, like a new password, still go out.' ?></p>
<p class="small"><?= e($people($totals['news_by_email'])) ?> chose news by email. <?= e($people($totals['reminder_emails'])) ?> chose emails before points or rewards end.</p>
<?php if (!$mailbox): ?><p class="small">The server settings have no mailbox yet, so emails can't be switched on.</p><?php endif; ?>
<?php if (!$on): ?><div class="notice paused mb"><?= icon('note') ?><span>Before using this for real customers: choose the mailbox, check how many emails a day the hosting plan allows, and have the consent and privacy wording checked.</span></div><?php endif; ?>
<?php if ($on || $mailbox): ?><form method="post" action="<?= e(url('/admin/news/emails')) ?>"><?= Csrf::field() ?><input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>"><button class="btn quiet sm" type="submit"><?= $on ? 'Switch emails off' : 'Switch emails on' ?></button></form><?php endif; ?></section>
</div>
<section class="panel" aria-labelledby="list-h"><h2 id="list-h" class="h-md">All news</h2>
<?php if ($items === []): ?><p class="muted no-mb">No news yet.</p><?php else: ?><ul class="order-list message-list"><?php foreach ($items as $n): $open = $n['state'] === 'showing'; ?>
<li><div><b><?= e($n['title']) ?></b> <span class="tag-off<?= $open ? ' tag-on' : '' ?>"><?= $open ? 'Showing' : 'Ended' ?></span><br><span class="small"><?= e($n['body']) ?></span><br>
<span class="muted small">Published <?= e(Campaigns::day(substr((string) $n['published_at'], 0, 10))) ?>. <?= $n['state'] === 'ended' ? 'Ended by the café on ' . e(Campaigns::day(substr((string) $n['ended_at'], 0, 10))) : 'Last day ' . e(Campaigns::day((string) $n['last_day'])) ?>.</span></div>
<div class="actions"><a class="btn quiet sm" href="<?= e(url('/admin/news/' . $n['id'])) ?>">Open<span class="sr"> <?= e($n['title']) ?></span></a></div></li>
<?php endforeach; ?></ul><?php endif; ?></section></div>
