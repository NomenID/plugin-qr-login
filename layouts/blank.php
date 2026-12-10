<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

use Nomen\Src\Brand;
use Nomen\Src\I18n;
use Nomen\Src\Plugins;

/** @var string $content */
$title = isset($title) ? (string)$title : '';
$siteName = (string)Brand::get('name');
$lang = I18n::code();
$dir = I18n::isRtl() ? 'rtl' : 'ltr';
?><!doctype html>
<html lang="<?= htmlspecialchars($lang) ?>" dir="<?= htmlspecialchars($dir) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#08090c">
    <title><?= htmlspecialchars($title !== '' ? $title . ' · ' . $siteName : $siteName) ?></title>
    <?php foreach (Plugins::styles() as $href): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($href) ?>">
    <?php endforeach; ?>
</head>
<body class="qr-scan-body">
<?= $content ?>
<script src="<?= htmlspecialchars(I18n::catalogUrl()) ?>"></script>
<?php foreach (Plugins::scripts() as $src): ?>
    <script src="<?= htmlspecialchars($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
