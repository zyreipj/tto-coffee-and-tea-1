<?php
/** News by email, on the page to finish an account. @var bool $checked @var ?string $error */
defined('TTO_PUBLIC') || exit;
use Tto\Customer\Consent;
[$label, $hint] = Consent::WORDS['registering']['news_by_email'];
?>
<div class="field<?= $error !== null ? ' err' : '' ?>"><input type="hidden" name="wording" value="<?= e(Consent::version('registering')) ?>"><label class="check"><input type="checkbox" name="marketing" value="1"<?= $checked ? ' checked' : '' ?> aria-describedby="news-hint<?= $error !== null ? ' news-err" aria-invalid="true' : '' ?>"><span><?= e($label) ?></span></label><span class="hint" id="news-hint"><?= e($hint) ?></span><?php if ($error !== null): ?><span class="err-msg" id="news-err"><?= icon('alert') . e($error) ?></span><?php endif; ?></div>
