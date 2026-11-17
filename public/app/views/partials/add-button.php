<?php
/**
 * The Add control for one menu item, shared by the menu and the home page.
 * @var array<string,mixed> $p product row (with extra_ids) @var array $ordering Ordering::state()
 * @var string $tone 'primary' or 'light' @var string $back 'menu' or 'home'
 */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
use Tto\Menu\Menu;

$tone = $tone ?? 'primary';
$back = $back ?? 'menu';
$hasOptions = count(Menu::chips($p)) > 1 || $p['extra_ids'] !== [];
?>
<?php if ((int) $p['is_sold_out'] === 1): ?><span class="soldout-tag">Sold out today</span>
<?php elseif (!$ordering['accepting']): ?><button class="btn <?= e($tone) ?> sm" type="button" disabled aria-label="Add <?= e($p['name']) ?>: online ordering is <?= $ordering['state'] === 'paused' ? 'paused' : 'closed' ?>">Add</button>
<?php elseif ($hasOptions): ?><a class="btn <?= e($tone) ?> sm" href="<?= e(url('/order') . '?item=' . (int) $p['id']) ?>" aria-label="Choose options and add <?= e($p['name']) ?>">Add</a>
<?php else: ?><form method="post" action="<?= e(url('/cart/add')) ?>" data-ajax-add><?= Csrf::field() ?><input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn <?= e($tone) ?> sm add" type="submit" data-add aria-label="Add <?= e($p['name']) ?> to your order"><span class="label">Add</span><span class="done"><?= icon('check') ?>Added</span></button></form>
<?php endif; ?>
