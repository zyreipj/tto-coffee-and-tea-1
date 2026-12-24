<?php
/**
 * One menu item. It says nothing about allergens until the café supplies that information.
 * @var array<string,mixed> $p @var array<string,mixed> $category @var list<string> $temps
 * @var list<array<string,mixed>> $extras @var array $ordering @var ?string $error
 */
defined('TTO_PUBLIC') || exit;
use Tto\Menu\Menu;
use Tto\View\View;

$sold = (int) $p['is_sold_out'] === 1;
$canOrder = !$sold && $ordering['accepting'];
$chips = $canOrder && count($temps) > 1 ? [] : Menu::chips($p); // the form below already offers the choice
?>
<section class="section tight"><div class="wrap">
<p class="small"><a href="<?= e(url('/menu') . '#' . $category['slug']) ?>">Back to <?= e($category['name']) ?></a></p>
<div class="split even item-page">
<?php if ($p['photo_path']): ?><div class="tile lifted<?= $sold ? ' soldout' : '' ?>"><div class="ph<?= $p['photo_crop'] === 'bottom' ? ' poster' : '' ?>"><img src="<?= e(url((string) $p['photo_path'])) ?>" alt="<?= e($p['name']) ?>" fetchpriority="high"></div></div><?php endif; ?>
<div class="panel">
<h1><?= e($p['name']) ?></h1>
<?php if ((string) $p['description'] !== ''): ?><p class="lede"><?= e($p['description']) ?></p><?php endif; ?>
<p class="item-price"><span class="price"><?= e(peso((int) $p['price'])) ?></span><?php if ((string) $category['note'] !== ''): ?> <span class="muted small"><?= e($category['note']) ?></span><?php endif; ?></p>
<?php if ($chips): ?><div class="chips mb"><?php foreach ($chips as $ch): ?><span class="chip"><?= e($ch) ?></span><?php endforeach; ?></div><?php endif; ?>
<?php if ($error !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if ($sold): ?><div class="notice closed" role="status"><?= icon('alert') ?><span><?= e($p['name']) ?> is sold out today. It's back tomorrow.</span></div>
<?php elseif (!$ordering['accepting']): ?><div class="notice <?= $ordering['state'] === 'paused' ? 'paused' : 'closed' ?>" role="status"><?= icon($ordering['state'] === 'paused' ? 'pause' : 'clock') ?><span><?= e($ordering['message']) ?></span></div>
<?php else: ?><?= View::partial('partials/options', ['p' => $p, 'temps' => $temps, 'extras' => $extras]) ?>
<?php endif; ?>
</div>
</div></div></section>
