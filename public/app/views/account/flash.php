<?php defined('TTO_PUBLIC') || exit;
if (!empty($flash)): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="status"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
