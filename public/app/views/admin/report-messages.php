<?php
/** @var \Tto\Report\Period $period @var array<string,mixed> $m from Report\Messages::forPeriod() */
defined('TTO_PUBLIC') || exit;
use Tto\Customer\Consent;
use Tto\Message\Messages as Mine;
use Tto\Report\Messages;
use Tto\View\View;

$cell = static fn (string $label, int $n): string => '<td class="num" data-l="' . e($label) . '">' . number_format($n) . '</td>';
$emails = array_sum(array_map('array_sum', $m['emails']));
$choices = ['points_messages' => 'Messages about points and stickers', 'news_in_account' => 'News in the account', 'news_by_email' => 'News by email', 'reminder_emails' => 'Reminders by email'];
?>
<div class="toolbar summary-head"><div><h1>Messages</h1><p class="muted small no-mb"><?= e($period->label()) ?><?= $period->includesToday() ? ', so far' : '' ?></p></div></div>
<?= View::partial('partials/report-tabs', ['on' => 'messages', 'period' => $period]) ?>
<?= View::partial('partials/period-form', ['period' => $period, 'branches' => [], 'path' => '/admin/reports/messages']) ?>
<?php if ($m['incomplete']): ?><div class="notice paused mb"><?= icon('note') ?><span>Messages and emails are deleted after <?= Mine::KEEP_MONTHS ?> months, so this period is incomplete.</span></div><?php endif; ?>

<div class="mt-lg"><h2 class="h-md">In the account</h2>
<p class="muted small">Messages count on the day they last changed. An order has one, however often it changes. Only totals are shown, never a customer.</p>
<?php if ($m['all']['n'] === 0): ?><p class="panel muted">No messages in this period<?= $period->includesToday() ? ' yet' : '' ?>.</p><?php else: ?>
<div class="table-wrap"><table class="t fig"><caption class="sr">Messages of each kind and how many were read, with the total at the end</caption>
<thead><tr><th scope="col">Kind</th><th scope="col" class="num">Messages</th><th scope="col" class="num">Read</th></tr></thead>
<tbody><?php foreach ($m['kinds'] as $label => $k): ?><tr><th scope="row"><?= e($label) ?></th><?= $cell('Messages', $k['n']) . $cell('Read', $k['read']) ?></tr><?php endforeach; ?></tbody>
<tfoot><tr><th scope="row">Total</th><?= $cell('Messages', $m['all']['n']) . $cell('Read', $m['all']['read']) ?></tr></tfoot></table></div>
<p class="muted small mt no-mb">A change that a customer doesn't need to look at, like "received", counts as read from the start.</p><?php endif; ?></div>

<div class="mt-lg"><h2 class="h-md">Emails</h2>
<p class="muted small">News and reminders. "Sent" means that the mail server took it, not that it arrived. "Not known" means that the connection broke halfway. Account emails aren't counted.</p>
<?php if ($emails === 0): ?><p class="panel muted">No news or reminders were emailed in this period<?= $period->includesToday() ? ' yet' : '' ?>.</p><?php else: ?>
<div class="table-wrap"><table class="t fig"><caption class="sr">Emails of each kind</caption>
<thead><tr><th scope="col">Kind</th><th scope="col" class="num">Sent</th><th scope="col" class="num">Refused</th><th scope="col" class="num">Not known</th></tr></thead>
<tbody><?php foreach ($m['emails'] as $k => $r): ?><tr><th scope="row"><?= e(Messages::EMAILS[$k]) ?></th><?= $cell('Sent', $r['sent']) . $cell('Refused', $r['failed']) . $cell('Not known', $r['unknown']) ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>

<div class="mt-lg"><h2 class="h-md">What customers chose</h2>
<p class="muted small">As of now, whatever period is chosen, of <?= $m['choices']['all'] === 1 ? '1 account' : number_format($m['choices']['all']) . ' accounts' ?>.</p>
<div class="panel"><?php foreach (array_keys(Consent::CHOICES) as $k): ?><div class="line"><span><?= e($choices[$k]) ?></span><b class="num"><?= number_format($m['choices'][$k]) ?></b></div><?php endforeach; ?></div></div>
<p class="muted xs mt">Totals for every branch. Messages of deleted accounts are no longer counted. Days run midnight to midnight, Manila time.</p>
