<?php
/** Move up and down. @var string $action @var string $name @var bool $first @var bool $last */
defined('TTO_PUBLIC') || exit;
use Tto\Auth\Csrf;
?>
<form class="move" method="post" action="<?= e(url($action)) ?>"><?= Csrf::field() ?><button class="mini-step" type="submit" name="to" value="up" aria-label="Move <?= e($name) ?> up"<?= $first ? ' disabled' : '' ?>><?= icon('up') ?></button><button class="mini-step" type="submit" name="to" value="down" aria-label="Move <?= e($name) ?> down"<?= $last ? ' disabled' : '' ?>><?= icon('down') ?></button></form>
