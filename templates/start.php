<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

/**
 * @var string $csrf
 * @var string $redirectTo
 * @var array<string,string> $strings
 * @var string $logo
 * @var string $sitename
 */
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$backUrl = \Nomen\Src\Url::to('/login', $redirectTo !== '/dashboard' ? ['redirect_to' => $redirectTo] : []);
?>
<div class="qr-login-start">
    <div class="qr-login-start__card">
        <?php if ($logo !== ''): ?>
            <img class="qr-login-start__logo" src="<?= htmlspecialchars($logo) ?>" alt="" width="44" height="44">
        <?php endif; ?>
        <h1 class="qr-login-start__title"><?= t('QR code sign-in') ?></h1>
        <p class="qr-login-start__lead"><?= t('Scan this code with your phone, then confirm the sign-in there.') ?></p>

        <div class="qr-login-entry qr-login-entry--start"
             data-qr-login-entry
             data-open="1"
             data-csrf="<?= htmlspecialchars($csrf) ?>"
             data-redirect="<?= htmlspecialchars($redirectTo) ?>"
             data-strings="<?= htmlspecialchars((string)json_encode($strings, $jsonFlags), ENT_QUOTES, 'UTF-8') ?>"></div>

        <p class="qr-login-start__alt">
            <a href="<?= htmlspecialchars($backUrl) ?>"><?= t('Use another sign-in method') ?></a>
        </p>

        <noscript>
            <p class="qr-login-start__noscript"><?= t('Turn on JavaScript to show the QR code.') ?></p>
        </noscript>
    </div>
</div>
