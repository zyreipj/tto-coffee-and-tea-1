<?php
/** @var array<string,mixed> $n from News @var array<string,int> $emails from Deliveries::ofNews() @var array<string,int> $totals from Consent @var bool $on whether optional emails go out @var ?array $flash */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Loyalty\Campaigns;
use Tto\Mail\Deliveries;
use Tto\View\View;
$showing = $n['state'] === 'showing';
$listed = $n['emailed_at'] !== null;
$wanted = $totals['news_by_email'];
$rows = ['sent' => ['Sent', 'The mail server took it. That doesn\'t mean it arrived.'], 'waiting' => ['Waiting', 'Not sent yet.'], 'sending' => ['Being sent', 'Right now, on this or another screen.'],
    'failed' => ['Refused', 'The mail server didn\'t take it. It isn\'t sent again.'], 'unknown' => ['Not known', 'The connection broke halfway. It isn\'t sent again, because it may have arrived.'], 'dropped' => ['Not needed any more', 'The customer stopped these emails or deleted the account, or the news ended first.']];
?>
<div class="news-item"><p class="small"><a href="<?= e(url('/admin/news')) ?>">Back to News</a></p>
<div class="toolbar"><div><h1><?= e($n['title']) ?></h1><p class="muted small no-mb"><?= $showing ? 'Showing until the end of ' . e(Campaigns::day((string) $n['last_day'])) : ($n['state'] === 'ended' ? 'Ended by the café on ' . e(Campaigns::day(substr((string) $n['ended_at'], 0, 10))) : 'Ended after ' . e(Campaigns::day((string) $n['last_day']))) ?>.</p></div></div>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<div class="split">
<section class="panel" aria-labelledby="text-h"><h2 id="text-h" class="h-md">The news</h2><p><?= e($n['body']) ?></p>
<p class="muted small">Published <?= e((new DateTimeImmutable((string) $n['published_at']))->format('j M Y, g:i A')) ?>. It can't be changed. To correct something, end it and write it again.</p>
<?php if ($showing): ?><details class="pw"><summary class="btn quiet sm">End it now</summary><form class="mt" method="post" action="<?= e(url("/admin/news/{$n['id']}/end")) ?>"><?= Csrf::field() ?><p class="small">Customers stop seeing it, and waiting emails aren't sent. You can't show it again.</p><button class="btn danger sm" type="submit">Yes, end it</button></form></details><?php endif; ?></section>
<section class="panel" aria-labelledby="mail-h"><h2 id="mail-h" class="h-md">By email</h2>
<?php if (!$listed && !$showing): ?><p class="muted no-mb">It wasn't emailed.</p>
<?php elseif (!$listed): ?>
<?php if (!$on): ?><p class="no-mb">Emails are switched off for the whole café, on the <a href="<?= e(url('/admin/news')) ?>#emails-h">News</a> page.</p>
<?php elseif ($wanted === 0): ?><p class="no-mb">No customer chose news by email yet.</p>
<?php else: ?><p><?= $wanted === 1 ? '1 customer' : number_format($wanted) . ' customers' ?> chose news by email. Each gets it once.</p>
<details class="pw"><summary class="btn quiet sm">Email this news</summary><form class="mt" method="post" action="<?= e(url("/admin/news/{$n['id']}/email")) ?>"><?= Csrf::field() ?><p class="small">An email can't be taken back after it is sent. First they are put on a list; you start sending on this page.</p><button class="btn primary sm" type="submit">Yes, put the emails on the list</button></form></details><?php endif; ?>
<?php else: ?>
<div data-counts><?php foreach ($rows as $k => [$label, $means]): if ($emails[$k] === 0 && !in_array($k, ['sent', 'waiting'], true)) { continue; } ?><div class="line"><span><?= e($label) ?><br><span class="muted small"><?= e($means) ?></span></span><b class="num"><?= number_format($emails[$k]) ?></b></div><?php endforeach; ?></div>
<?php if ($emails['waiting'] > 0): ?><?php if (!$on): ?><p class="mt no-mb">Emails are switched off for the whole café, so the waiting ones aren't sent.</p>
<?php else: ?><form class="mt" method="post" action="<?= e(url("/admin/news/{$n['id']}/send")) ?>" data-send-news><?= Csrf::field() ?><p class="small" id="send-hint">They go out in groups of <?= Deliveries::GROUP ?> while this page is open. If you close it, the rest waits until you come back.</p><button class="btn primary sm" type="submit" aria-describedby="send-hint">Send the next <?= min(Deliveries::GROUP, $emails['waiting']) ?></button> <button class="btn quiet sm" type="button" data-pause hidden>Pause</button></form><?php endif; ?><?php endif; ?>
<p class="small mt no-mb" role="status" tabindex="-1" data-send-status></p>
<?php endif; ?></section></div></div>
