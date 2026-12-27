<?php
/** @var array $customer @var array<string,string> $errors @var array<string,mixed> $old @var int $points @var list<string> $lost stickers and card rewards that go too @var bool $wasInvited got points as an invited friend */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Auth\Users;
use Tto\Customer\Customers;
use Tto\Loyalty\LoyaltyService;
use Tto\View\View;
?>
<section class="section"><div class="wrap account-form">
<p class="small"><a href="<?= e(url('/account')) ?>">Back to your account</a></p>
<h1>Your details</h1>
<?= View::partial('account/flash', ['flash' => $flash ?? null]) ?>
<section class="panel"><form method="post" action="<?= e(url('/account/details')) ?>" novalidate><?= Csrf::field() ?>
<p class="muted">Signed in as <b><?= e($customer['email']) ?></b></p>
<?= View::partial('account/field', ['id' => 'nm', 'name' => 'name', 'label' => 'Your name', 'errors' => $errors, 'value' => $old['name'], 'attrs' => 'autocomplete="name" maxlength="60" required']) ?>
<?= View::partial('account/field', ['id' => 'ph', 'name' => 'phone', 'label' => 'Mobile number (optional)', 'errors' => $errors, 'value' => $old['phone_raw'], 'attrs' => 'inputmode="tel" autocomplete="tel" maxlength="20"']) ?>
<button class="btn primary" type="submit">Save my details</button></form></section>
<section class="panel mt-lg"><h2 class="h-md">Messages, news and emails</h2>
<p>Choose what you want to hear about. Saving your details changes none of it.</p>
<p class="no-mb"><a class="btn quiet sm" href="<?= e(url('/account/messages')) ?>#choices-h">Your choices</a></p></section>
<section class="panel mt-lg"><h2 class="h-md">Change your password</h2><form method="post" action="<?= e(url('/account/password')) ?>" novalidate><?= Csrf::field() ?>
<?= View::partial('account/field', ['id' => 'cp', 'name' => 'current', 'label' => 'Current password', 'errors' => $errors, 'attrs' => 'type="password" autocomplete="current-password" required']) ?>
<?= View::partial('account/field', ['id' => 'pw', 'name' => 'password', 'label' => 'New password', 'errors' => $errors, 'hint' => 'At least ' . Users::MIN_PASSWORD . ' characters.', 'attrs' => 'type="password" autocomplete="new-password" required']) ?>
<button class="btn primary" type="submit">Save my new password</button></form></section>
<section class="panel mt-lg"><h2 class="h-md">Delete your account</h2>
<p class="muted">This removes your name, email, phone number and sign-in for good. Your messages and choices are deleted too, and no more emails are sent. The café keeps past order totals without your name or phone. We also close accounts after <?= Customers::CLOSE_AFTER_MONTHS ?> months without a sign-in, and email you <?= Customers::NOTICE_DAYS ?> days before.</p>
<?php if ($lost !== []): ?><p><b>You have <?= e(\Tto\Loyalty\Rules::listed($lost)) ?>.</b> Deleting your account ends them for good.</p><?php endif; ?>
<?php if ($points !== 0): ?><p><b>You have <?= e(LoyaltyService::text($points)) ?>.</b> <?= $points > 0 ? 'Deleting your account ends them for good. A new account starts at zero.' : '' ?></p><?php endif; ?>
<?php if ($wasInvited): ?><p><?= e(Customers::keptAfterReward()) ?></p><?php endif; ?>
<details class="pw"<?= isset($errors['delete_password']) ? ' open' : '' ?>><summary class="btn danger sm">Delete my account</summary><form class="mt" method="post" action="<?= e(url('/account/delete')) ?>" novalidate><?= Csrf::field() ?>
<?= View::partial('account/field', ['id' => 'dp', 'name' => 'delete_password', 'label' => 'Your password', 'errors' => $errors, 'attrs' => 'type="password" autocomplete="current-password" required']) ?>
<button class="btn danger" type="submit">Delete it for good</button></form></details></section>
</div></section>
