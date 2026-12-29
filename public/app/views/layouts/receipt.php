<?php
/** A page made to be printed. @var string $content @var string $title */
defined('TTO_PUBLIC') || exit;
use Tto\Http\Security;
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | T'TO</title>
<link rel="icon" type="image/png" href="<?= e(asset('img/logo/favicon-64.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/fonts.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/tto.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/receipt.css')) ?>">
<script><?= Security::INLINE_JS_FLAG ?></script>
<script src="<?= e(asset('js/ops.js')) ?>" defer></script>
</head>
<body class="receipt-page"><main id="main"><?= $content ?></main></body>
</html>
