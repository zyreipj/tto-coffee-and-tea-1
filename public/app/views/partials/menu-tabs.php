<?php
/** Items, Groups and Extras, at the top of each menu screen. @var string $on */
defined('TTO_PUBLIC') || exit;
?>
<nav class="sub-nav" aria-label="Menu screens"><?php foreach (['menu' => 'Items', 'groups' => 'Groups', 'extras' => 'Extras'] as $k => $label): ?><a href="<?= e(url("/admin/$k")) ?>"<?= $on === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
