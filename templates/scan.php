<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

/**
 * @var string[] $allowedHosts
 * @var string   $confirmPath
 * @var string   $mode
 * @var string   $sitename
 * @var array<string,string> $strings
 */
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<div class="qr-scan" data-qr-scan
     data-mode="<?= htmlspecialchars($mode) ?>"
     data-confirm-path="<?= htmlspecialchars($confirmPath) ?>"
     data-allowed-hosts="<?= htmlspecialchars(json_encode(array_values($allowedHosts), $jsonFlags), ENT_QUOTES, 'UTF-8') ?>">
    <script type="application/json" id="qr-scan-strings"><?= json_encode($strings, $jsonFlags) ?></script>

    <video id="qr-scan-video" class="qr-scan__video" playsinline muted autoplay aria-label="<?= htmlspecialchars(t('Camera preview')) ?>"></video>

    <div class="qr-scan__shade" aria-hidden="true">
        <div class="qr-scan__frame">
            <span class="qr-scan__corner qr-scan__corner--tl"></span>
            <span class="qr-scan__corner qr-scan__corner--tr"></span>
            <span class="qr-scan__corner qr-scan__corner--bl"></span>
            <span class="qr-scan__corner qr-scan__corner--br"></span>
            <span class="qr-scan__line"></span>
        </div>
    </div>

    <header class="qr-scan__bar">
        <button type="button" class="qr-scan__icon-btn" data-qr-close aria-label="<?= htmlspecialchars(t('Close')) ?>">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"></path></svg>
        </button>
        <span class="qr-scan__bar-title"><?= t('Scan a QR code') ?></span>
        <button type="button" class="qr-scan__icon-btn" data-qr-torch aria-label="<?= htmlspecialchars(t('Turn on the flashlight')) ?>" hidden>
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 3h6l-1 6h-4L9 3Z"></path>
                <path d="M10 9v9a2 2 0 0 0 4 0V9"></path>
                <path d="M12 14v2"></path>
            </svg>
        </button>
    </header>

    <div class="qr-scan__bottom">
        <p class="qr-scan__hint"><?= t('Point the camera at the QR code on the computer.') ?></p>
        <div class="qr-scan__actions">
            <button type="button" class="qr-scan__ghost" data-qr-gallery><?= t('Use a photo instead') ?></button>
            <button type="button" class="qr-scan__ghost" data-qr-switch hidden><?= t('Switch camera') ?></button>
        </div>
    </div>

    <div class="qr-scan__starting" data-qr-starting>
        <span><?= t('Starting the camera…') ?></span>
    </div>

    <div class="qr-scan__error" data-qr-error hidden>
        <span class="qr-scan__error-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                <path d="M3 8V5a2 2 0 0 1 2-2h3M16 3h3a2 2 0 0 1 2 2v3M21 16v3a2 2 0 0 1-2 2h-3M8 21H5a2 2 0 0 1-2-2v-3"></path>
                <path d="M9 9l6 6M15 9l-6 6"></path>
            </svg>
        </span>
        <strong data-qr-error-title><?= t("Couldn't start the camera.") ?></strong>
        <p data-qr-error-text></p>
        <button type="button" class="qr-scan__primary" data-qr-retry><?= t('Allow camera access') ?></button>
        <button type="button" class="qr-scan__ghost" data-qr-gallery-alt><?= t('Use a photo instead') ?></button>
    </div>

    <div class="qr-scan__toast" data-qr-toast role="status" aria-live="polite"></div>

    <input type="file" accept="image/*" data-qr-file hidden>

    <noscript>
        <p class="qr-scan__noscript"><?= t('Turn on JavaScript to use the camera.') ?></p>
    </noscript>
</div>
