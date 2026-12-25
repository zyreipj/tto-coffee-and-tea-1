<?php
/** Choose the period, and the branch when there is more than one. @var \Tto\Report\Period $period @var array<int,string> $branches @var string $path */
defined('TTO_PUBLIC') || exit;
use Tto\Report\Period;
$max = $period->today->format('Y-m-d');
?>
<nav class="sub-nav period-nav" aria-label="Period"><?php foreach (Period::CHOICES as $k => $label): ?><a href="<?= e(url($path) . $period->query($k)) ?>"<?= $period->choice === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
<form class="day-form mb" method="get" action="<?= e(url($path)) ?>">
<div class="field no-mb"><label for="from" class="xs">First day</label><input id="from" type="date" name="from" value="<?= e($period->first->format('Y-m-d')) ?>" max="<?= e($max) ?>" required></div>
<div class="field no-mb"><label for="to" class="xs">Last day</label><input id="to" type="date" name="to" value="<?= e($period->last->format('Y-m-d')) ?>" max="<?= e($max) ?>" required></div>
<?= \Tto\View\View::partial('partials/branch-choice', ['branches' => $branches, 'branch' => $period->branch]) ?>
<button class="btn quiet sm" type="submit">Show</button>
</form>
<?php if ($period->problem !== null): ?><div class="notice error mb" role="alert"><?= icon('alert') ?><span><?= e($period->problem) ?></span></div><?php endif; ?>
