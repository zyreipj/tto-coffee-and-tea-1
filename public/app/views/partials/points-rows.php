<?php
/** Points or sticker rows, newest first, with links to newer and older ones. @var list<array> $rows from LoyaltyService::rows() or stickerRows() @var ?bool $stickers @var int $page @var string $path @var bool $team */
defined('TTO_PUBLIC') || exit;
use Tto\Loyalty\LoyaltyService;
$param = !empty($stickers) ? 'stickers' : 'page';
$older = count($rows) > LoyaltyService::PAGE;
$signed = static fn (int $n): string => ($n > 0 ? '+' : '−') . number_format(abs($n));
?>
<?php if ($rows === []): ?><p class="muted no-mb">No <?= !empty($stickers) ? 'stickers' : 'points' ?> yet.</p><?php else: ?>
<ul class="order-list points-list"><?php foreach (array_slice($rows, 0, LoyaltyService::PAGE) as $t): ?>
<li><div><b><?= e(LoyaltyService::label($t)) ?></b><br><span class="muted small"><?= isset($t['campaign']) ? e($t['campaign']) . ' · ' : '' ?><?= e((new DateTimeImmutable((string) $t['created_at']))->format($team ? 'j M Y, g:i A' : 'j M Y')) ?><?php if ($t['order_number'] !== null): ?> · <?= $team ? 'Order ' . e($t['order_number']) : 'Order <a class="inline" href="' . e(url('/order/' . $t['public_token'])) . '">' . e($t['order_number']) . '</a>' ?><?php endif; ?><?= $team && $t['actor_name'] !== null ? ' · ' . e($t['actor_name']) : '' ?></span></div><b class="price"><?= e($signed((int) $t['points'])) ?></b></li>
<?php endforeach; ?></ul><?php endif; ?>
<?php if ($older || $page > 1): ?><div class="actions mt"><?php if ($page > 1): ?><a class="btn quiet sm" href="<?= e(url($path) . '?' . $param . '=' . ($page - 1)) ?>">Newer</a><?php endif; ?><?php if ($older): ?><a class="btn quiet sm" href="<?= e(url($path) . '?' . $param . '=' . ($page + 1)) ?>">Older</a><?php endif; ?></div><?php endif; ?>
