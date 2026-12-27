<?php
/** @var string $token @var ?string $choice null when the link belongs to nobody @var bool $on whether these emails still come */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Customer\Consent;
$news = $choice === 'news_by_email';
[$button, $means] = $choice === null ? ['', ''] : Consent::WORDS['stop_link'][$choice];
?>
<section class="section"><div class="wrap account-form"><div class="panel">
<?php if ($choice === null): ?>
<h1>This link doesn't work</h1>
<p>Check that you opened the whole link. If the account was deleted, no more of these emails are sent.</p>
<p class="no-mb">With an account, you can choose your emails on your <a href="<?= e(url('/account/messages')) ?>">Messages</a> page.</p>
<?php elseif ($on): ?>
<h1><?= $news ? 'Stop news emails?' : 'Stop reminder emails?' ?></h1>
<p><?= e($means) ?></p>
<form method="post" action="<?= e(url('/stop-emails/' . $token)) ?>"><?= Csrf::field() ?><button class="btn primary block" type="submit"><?= e($button) ?></button></form>
<p class="muted small mt no-mb">Nothing else changes. Emails about your account itself, like a new password, still come.</p>
<?php else: ?>
<h1><?= $news ? 'News emails are stopped' : 'Reminder emails are stopped' ?></h1>
<p><?= $news ? "You don't get T'TO news and offers by email." : "You don't get emails before your points or rewards end." ?></p>
<p class="no-mb">Changed your mind? Sign in and choose them again on your <a href="<?= e(url('/account/messages')) ?>">Messages</a> page.</p>
<?php endif; ?>
</div></div></section>
