<?php
/** @var string $posTab @var ?array $flash */
defined('TTO_PUBLIC') || exit;
$tabs = ['sell' => ['/pos', 'New order'], 'orders' => ['/pos/orders', 'Open orders'], 'payments' => ['/pos/payments', "Today's payments"]];
?>
<nav class="pos-tabs" aria-label="POS"><?php foreach ($tabs as $k => [$href, $label]): ?><a href="<?= e(url($href)) ?>"<?= $k === $posTab ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
<?php if (!empty($flash)): ?><div class="notice <?= $flash['kind'] === 'error' ? 'error' : 'ok' ?> mb" role="alert"><?= icon($flash['kind'] === 'error' ? 'alert' : 'check') ?><span><?= e($flash['message']) ?></span></div><?php endif; ?>
