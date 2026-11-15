<?php
/**
 * T'TO Coffee and Tea: front controller. Every request that isn't a real file comes here (see .htaccess).
 */
declare(strict_types=1);

define('TTO_PUBLIC', __DIR__);

require __DIR__ . '/app/bootstrap.php';

\Tto\App::run($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
