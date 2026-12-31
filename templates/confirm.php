<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

/**
 * @var string $token
 * @var string $state
 * @var string $csrf
 * @var string $sitename
 * @var string $username
 * @var string $requester
 * @var string $device
 * @var string $ip
 * @var string $location
 * @var int    $created_ts
 * @var bool   $temporary
 */
$state = in_array($state, ['pending', 'approved', 'consumed', 'denied', 'expired'], true) ? $state : 'invalid';
$pending = $state === 'pending';
$success = $state === 'approved' || $state === 'consumed';
$strings = [
    'approveError' => t("Couldn't confirm the sign-in. Try again."),
    'denyError' => t("Couldn't cancel the sign-in. Try again."),
    'approvedTitle' => t('Signed in'),
    'approvedText' => t('The computer will continue automatically.'),
    'deniedTitle' => t('Sign-in cancelled'),
    'deniedText' => t('The computer will not be signed in.'),
    'expiredTitle' => t('QR code expired'),
    'expiredText' => t('Refresh the QR code on the computer and scan again.'),
    'invalidTitle' => t('Sign-in request not found'),
    'invalidText' => t('The link may be incomplete, or the request has expired.'),
    'done' => t('Done'),
    'justNow' => t('Just now'),
    'secondsAgo' => t('{:n} seconds ago'),
];
$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<div class="auth-container">
<div class="qr-confirm" data-qr-confirm data-state="<?= htmlspecialchars($state) ?>"
     data-token="<?= htmlspecialchars($token) ?>">
    <script type="application/json" id="qr-confirm-strings"><?= json_encode($strings, $jsonFlags) ?></script>

    <?php if ($pending): ?>
        <h1 class="qr-confirm__title"><?= t('Confirm sign-in') ?></h1>
        <p class="qr-confirm__lead"><?= t('This device is requesting to sign in to {:sitename}.') ?></p>
        <?php if ($requester !== '' && $requester !== $sitename): ?>
            <p class="qr-confirm__requester"><?= t('Requested by {:app}', ['app' => $requester]) ?></p>
        <?php endif; ?>

        <div class="qr-confirm__device">
            <span class="qr-confirm__device-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="12" rx="1.5"></rect>
                    <path d="M8 20h8M12 16v4"></path>
                </svg>
            </span>
            <span class="qr-confirm__device-copy">
                <strong><?= htmlspecialchars($device) ?></strong>
                <span>
                    <span data-qr-time data-ts="<?= (int)$created_ts ?>"><?= t('Just now') ?></span>
                    <?php if ($ip !== ''): ?>
                        · <?= htmlspecialchars($ip) ?>
                    <?php endif; ?>
                    <?php if ($location !== ''): ?>
                        · <?= htmlspecialchars($location) ?>
                    <?php endif; ?>
                </span>
            </span>
        </div>

        <p class="qr-confirm__account"><?= t('Signed in as @{:username}', ['username' => $username]) ?></p>

        <form method="POST" action="/qr-login/approve" class="qr-confirm__form" data-qr-confirm-form>
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

            <label class="qr-confirm__switch">
                <span class="qr-confirm__switch-copy">
                    <strong><?= t('This is a public device') ?></strong>
                    <small><?= t("You'll need to sign in again after closing the browser.") ?></small>
                </span>
                <input type="checkbox" name="temporary" value="1"<?= $temporary ? ' checked' : '' ?>>
                <span class="qr-confirm__track" aria-hidden="true"></span>
            </label>

            <button type="submit" class="qr-confirm__primary" data-qr-approve><?= t('Confirm sign-in') ?></button>
            <button type="submit" class="qr-confirm__cancel" formaction="/qr-login/deny" data-qr-deny><?= t('Cancel') ?></button>
        </form>

        <p class="qr-confirm__hint"><?= t('If you did not start this sign-in, cancel it.') ?></p>
    <?php elseif ($success): ?>
        <div class="qr-confirm__result">
            <span class="qr-confirm__result-icon qr-confirm__result-icon--ok" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"></path></svg>
            </span>
            <h1 class="qr-confirm__title"><?= t('Signed in') ?></h1>
            <p class="qr-confirm__lead"><?= t('The computer will continue automatically.') ?></p>
            <button type="button" class="qr-confirm__primary" data-qr-done><?= t('Done') ?></button>
        </div>
    <?php elseif ($state === 'denied'): ?>
        <div class="qr-confirm__result">
            <span class="qr-confirm__result-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"></path></svg>
            </span>
            <h1 class="qr-confirm__title"><?= t('Sign-in cancelled') ?></h1>
            <p class="qr-confirm__lead"><?= t('The computer will not be signed in.') ?></p>
            <button type="button" class="qr-confirm__primary" data-qr-done><?= t('Done') ?></button>
        </div>
    <?php elseif ($state === 'expired'): ?>
        <div class="qr-confirm__result">
            <span class="qr-confirm__result-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>
            </span>
            <h1 class="qr-confirm__title"><?= t('QR code expired') ?></h1>
            <p class="qr-confirm__lead"><?= t('Refresh the QR code on the computer and scan again.') ?></p>
            <button type="button" class="qr-confirm__primary" data-qr-done><?= t('Done') ?></button>
        </div>
    <?php else: ?>
        <div class="qr-confirm__result">
            <span class="qr-confirm__result-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"></circle><path d="M12 8v5M12 16.5v.1"></path></svg>
            </span>
            <h1 class="qr-confirm__title"><?= t('Sign-in request not found') ?></h1>
            <p class="qr-confirm__lead"><?= t('The link may be incomplete, or the request has expired.') ?></p>
            <button type="button" class="qr-confirm__primary" data-qr-done><?= t('Done') ?></button>
        </div>
    <?php endif; ?>
</div>
</div>
