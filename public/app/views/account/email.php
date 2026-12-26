<?php
/** @var string $purpose @var string $email @var bool $sent @var string $error @var ?string $code from an invitation */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Customer\EmailLinks;
use Tto\View\View;
$new = $purpose === 'register';
?>
<section class="section"><div class="wrap account-form"><div class="panel">
<?php if ($sent): ?>
<h1>Check your email</h1>
<p>We've sent the next step to <b><?= e($email) ?></b>. A link in it works once, for <?= EmailLinks::VALID_MINUTES ?> minutes.</p>
<p class="muted small">Nothing after a few minutes? Check your spam folder. You can ask up to <?= EmailLinks::MAX_PER_EMAIL_HOUR ?> times an hour.</p>
<a class="btn outline block" href="<?= e(url('/account/login')) ?>">Back to sign in</a>
<?php else: ?>
<h1><?= $new ? 'Create your account' : 'Forgot your password?' ?></h1>
<p class="muted"><?= $new ? "Enter your email. We'll send a link to confirm it's yours and finish your account." : "Enter your email. We'll send a link to choose a new password." ?></p>
<form method="post" action="<?= e(url($new ? '/account/register' : '/account/forgot')) ?>" novalidate><?= Csrf::field() ?><?php if ($code !== null): ?><input type="hidden" name="code" value="<?= e($code) ?>"><?php endif; ?>
<?= View::partial('account/field', ['id' => 'em', 'name' => 'email', 'label' => 'Email', 'errors' => $error !== '' ? ['email' => $error] : [], 'value' => $email, 'attrs' => 'type="email" autocomplete="email" maxlength="190" required']) ?>
<button class="btn primary block" type="submit">Email me a link</button></form>
<p class="small mt no-mb"><?php if ($new): ?>Already have an account? <?php endif; ?><a href="<?= e(url('/account/login')) ?>"><?= $new ? 'Sign in' : 'Back to sign in' ?></a> · <a href="<?= e(url('/privacy')) ?>">Privacy</a></p>
<?php endif; ?>
</div></div></section>
