<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

namespace Nomen\Plugin\QrLogin;

use Nomen\Controllers\AuthController;
use Nomen\Src\ActivityLog;
use Nomen\Src\Brand;
use Nomen\Src\Csrf;
use Nomen\Src\Database;
use Nomen\Src\GeoIP;
use Nomen\Src\Hooks;
use Nomen\Src\RateLimiter;
use Nomen\Src\Response;
use Nomen\Src\Session;

final class Controller
{
    public static function create(): void
    {
        if (!Csrf::validate($_POST['_csrf'] ?? null)) {
            self::jsonError(t('Invalid request, try again'), 403);
        }

        $ip = self::ip();
        if (Store::countRecentByIp($ip, 60) >= 10) {
            self::jsonError(t('Too many attempts. Wait a minute and try again.'), 429, 'rate');
        }

        $redirect = AuthController::safeRedirectPath($_POST['redirect_to'] ?? '/dashboard');
        $token = Store::newToken();
        $ttl = Plugin::ttl();
        $uag = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

        Store::create(
            Store::tokenHash($token),
            Store::sessionHash(),
            $redirect,
            $ip,
            Device::describe($uag),
            mb_substr(GeoIP::getLocation($ip), 0, 120, 'UTF-8'),
            $ttl
        );

        Hooks::run('qrlogin.created', [$redirect, Device::describe($uag)]);

        header('Cache-Control: no-store, private');
        Response::json([
            'ok' => true,
            'token' => $token,
            'url' => Plugin::confirmUrl($token),
            'expires_in' => $ttl,
            'poll' => Plugin::pollInterval(),
        ]);
    }

    public static function status(): void
    {
        header('Cache-Control: no-store, private');

        $retry = self::statusRateLimit();
        if ($retry !== null) {
            header('Retry-After: ' . $retry);
            Response::json([
                'ok' => false,
                'state' => 'rate',
                'retry_after' => $retry,
            ], 429);
        }

        $token = (string)($_POST['token'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token)) {
            Response::json(['ok' => false, 'state' => 'invalid'], 400);
        }

        $row = Store::findForSession($token, Store::sessionHash());
        if (!$row) {
            Response::json(['ok' => false, 'state' => 'invalid'], 404);
        }

        $now = time();
        $expires = strtotime((string)$row['expires_at'] . ' UTC') ?: 0;

        if ($row['state'] === 'pending' && $expires <= $now) {
            Store::expire((int)$row['id']);
            Response::json(['ok' => false, 'state' => 'expired']);
        }

        if ($row['state'] === 'approved') {
            if ($expires <= $now || !Store::consume($token, Store::sessionHash())) {
                Response::json(['ok' => false, 'state' => 'expired']);
            }

            $stmt = Database::getInstance()->prepare(
                'SELECT id, username, role, email_verified, two_factor_policy, two_factor_disabled, locale, skin
                   FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => (int)$row['user_id']]);
            $user = $stmt->fetch();
            if (!$user) {
                Response::json(['ok' => false, 'state' => 'expired']);
            }

            Hooks::run('qrlogin.login', [$user, (bool)$row['temporary']]);

            Session::regenerate();
            if (AuthController::beginSecondFactorIfNeeded(
                $user,
                'qrlogin',
                (string)$row['redirect_to'],
                (bool)$row['temporary']
            )) {
                Response::json([
                    'ok' => true,
                    'success' => false,
                    'state' => '2fa',
                    'redirect' => '/2fa/verify',
                ]);
                return;
            }

            AuthController::finishLogin(
                $user,
                (string)$row['redirect_to'],
                (bool)$row['temporary'],
                true,
                [],
                'qrlogin'
            );
        }

        Response::json([
            'ok' => true,
            'state' => (string)$row['state'],
            'scanned' => !empty($row['scanned_at']),
            'expires_in' => max(0, $expires - $now),
        ]);
    }

    public static function approve(): void
    {
        $userId = (int)Session::get('user_id');
        if ($userId <= 0) {
            self::decisionResponse(false, t('Your session expired. Sign in again.'), 401, 'auth');
        }

        if (!Csrf::validate($_POST['_csrf'] ?? null)) {
            self::decisionResponse(false, t('Invalid request, try again'), 403, 'invalid');
        }

        $limit = RateLimiter::check('qr-login-approve:' . $userId, 30, 60);
        if (empty($limit['allowed'])) {
            self::decisionResponse(false, t('Too many attempts. Wait a minute and try again.'), 429, 'rate');
        }

        $token = (string)($_POST['token'] ?? '');
        $row = Store::findByToken($token);
        if (!$row) {
            self::decisionResponse(false, t('This sign-in request no longer exists.'), 404, 'invalid');
        }

        $expires = strtotime((string)$row['expires_at'] . ' UTC') ?: 0;
        if ($row['state'] === 'pending' && $expires <= time()) {
            Store::expire((int)$row['id']);
            self::decisionResponse(false, t('This QR code expired. Refresh it on the computer.'), 410, 'expired');
        }

        if ($row['state'] !== 'pending') {
            self::decisionResponse(false, t('This sign-in request was already handled.'), 409, (string)$row['state']);
        }

        $allowed = (bool)Hooks::filter('qrlogin.approval.allowed', true, $row, $userId);
        if (!$allowed) {
            self::decisionResponse(false, t('This sign-in request cannot be approved.'), 403, 'denied');
        }

        $temporary = !empty($_POST['temporary']);
        if (!Store::approve($token, $userId, $temporary)) {
            self::decisionResponse(false, t('This sign-in request was already handled.'), 409, 'used');
        }

        ActivityLog::record([
            'action' => 'auth.qr.approved',
            'category' => ActivityLog::CAT_AUTH,
            'actor_type' => 'user',
            'actor_id' => $userId,
            'actor_username' => (string)Session::get('username', ''),
            'summary' => '确认了一次扫码登录',
        ]);

        Hooks::run('qrlogin.approved', [$row, $userId, $temporary]);

        if (self::wantsJson()) {
            Response::json(['ok' => true, 'state' => 'approved']);
        }

        Response::redirect(Plugin::CONFIRM_PATH . '?t=' . rawurlencode($token) . '&done=approved');
    }

    public static function deny(): void
    {
        $userId = (int)Session::get('user_id');
        if ($userId <= 0) {
            self::decisionResponse(false, t('Your session expired. Sign in again.'), 401, 'auth');
        }

        if (!Csrf::validate($_POST['_csrf'] ?? null)) {
            self::decisionResponse(false, t('Invalid request, try again'), 403, 'invalid');
        }

        $token = (string)($_POST['token'] ?? '');
        $row = Store::findByToken($token);
        if (!$row) {
            self::decisionResponse(false, t('This sign-in request no longer exists.'), 404, 'invalid');
        }

        if ($row['state'] !== 'pending') {
            self::decisionResponse(false, t('This sign-in request was already handled.'), 409, (string)$row['state']);
        }

        if (!Store::deny($token, $userId)) {
            self::decisionResponse(false, t('This sign-in request was already handled.'), 409, 'used');
        }

        ActivityLog::record([
            'action' => 'auth.qr.denied',
            'category' => ActivityLog::CAT_AUTH,
            'actor_type' => 'user',
            'actor_id' => $userId,
            'actor_username' => (string)Session::get('username', ''),
            'summary' => '取消了一次扫码登录',
        ]);

        Hooks::run('qrlogin.denied', [$row, $userId]);

        if (self::wantsJson()) {
            Response::json(['ok' => true, 'state' => 'denied']);
        }

        Response::redirect(Plugin::CONFIRM_PATH . '?t=' . rawurlencode($token) . '&done=denied');
    }

    public static function confirmPage(): void
    {
        $token = (string)($_GET['t'] ?? '');
        $userId = (int)Session::get('user_id');

        if ($userId <= 0) {
            Response::redirect('/login?redirect_to=' . rawurlencode(
                Plugin::CONFIRM_PATH . '?t=' . rawurlencode($token)
            ));
        }

        header('Cache-Control: no-store, private');
        header('Referrer-Policy: same-origin');

        $row = $token !== '' ? Store::findByToken($token) : null;
        $state = 'invalid';

        if ($row) {
            $expires = strtotime((string)$row['expires_at'] . ' UTC') ?: 0;
            $state = (string)$row['state'];

            if ($state === 'pending' && $expires <= time()) {
                Store::expire((int)$row['id']);
                $state = 'expired';
            }

            if ($state === 'pending') {
                Store::markScanned((int)$row['id']);
            }
        }

        $createdTs = $row ? (strtotime((string)$row['created_at'] . ' UTC') ?: time()) : time();
        $device = $row && (string)$row['device'] !== '' ? (string)$row['device'] : t('Unknown device');
        $ip = $row ? (string)$row['ip'] : '';
        $location = $row ? (string)$row['location'] : '';

        Response::view('@qr-login/confirm', [
            'title' => t('Confirm sign-in'),
            'token' => $token,
            'state' => $state,
            'csrf' => Csrf::getToken(),
            'sitename' => (string)Brand::get('name'),
            'username' => (string)Session::get('username', ''),
            'requester' => self::requesterName((string)($row['redirect_to'] ?? '')),
            'device' => $device,
            'ip' => $ip,
            'location' => $location,
            'created_ts' => $createdTs,
            'temporary' => $row ? (bool)$row['temporary'] : false,
        ], 'default');
    }

    public static function legacyConfirm(): void
    {
        $token = (string)($_GET['t'] ?? '');
        Response::redirect(Plugin::CONFIRM_PATH . ($token !== '' ? '?t=' . rawurlencode($token) : ''));
    }

    public static function startPage(): void
    {
        if ((int)Session::get('user_id') > 0) {
            Response::redirect('/dashboard');
        }

        header('Cache-Control: no-store, private');

        $redirect = AuthController::safeRedirectPath($_GET['redirect_to'] ?? '/dashboard');

        Response::view('@qr-login/start', [
            'title' => t('QR code sign-in'),
            'csrf' => Csrf::getToken(),
            'redirectTo' => $redirect,
            'strings' => Plugin::entryStrings(),
            'logo' => (string)Brand::get('logo'),
            'sitename' => (string)Brand::get('name'),
        ], 'default');
    }

    public static function scanPage(): void
    {
        $userId = (int)Session::get('user_id');
        if ($userId <= 0) {
            Response::redirect('/login?redirect_to=' . rawurlencode(Plugin::SCAN_PATH));
        }

        header('Cache-Control: no-store, private');

        $strings = [
            'hint' => t('Point the camera at the QR code on the computer.'),
            'notLogin' => t("This isn't a sign-in QR code"),
            'otherSite' => t('This QR code belongs to another site'),
            'opening' => t('Opening…'),
            'cameraDenied' => t('Camera access is blocked. Allow it in your browser settings.'),
            'cameraError' => t("Couldn't start the camera."),
            'cameraBusy' => t('The camera is busy in another app.'),
            'cameraUnsupported' => t('This browser does not support camera access.'),
            'noCamera' => t('No camera found.'),
            'retry' => t('Try again'),
            'gallery' => t('Use a photo instead'),
            'torchOn' => t('Turn on the flashlight'),
            'torchOff' => t('Turn off the flashlight'),
            'switchCamera' => t('Switch camera'),
            'readingPhoto' => t('Reading the photo…'),
            'photoError' => t("Couldn't read a QR code from that photo."),
            'close' => t('Close'),
            'allow' => t('Allow camera access'),
            'title' => t('Scan a QR code'),
            'subtitle' => t('Point the camera at the QR code on the computer.'),
        ];

        Response::view('@qr-login/scan', [
            'title' => t('Scan a QR code'),
            'allowedHosts' => Plugin::allowedHosts(),
            'confirmPath' => Plugin::CONFIRM_PATH,
            'mode' => Plugin::mode(),
            'sitename' => (string)Brand::get('name'),
            'strings' => $strings,
        ], '@qr-login/blank');
    }

    public static function prune(): int
    {
        return Store::prune(3600);
    }

    private static function requesterName(string $redirectTo): string
    {
        $query = (string)(parse_url($redirectTo, PHP_URL_QUERY) ?: '');
        if ($query !== '') {
            parse_str($query, $params);
            $clientId = (string)($params['client_id'] ?? '');
            if ($clientId !== '') {
                try {
                    $stmt = Database::getInstance()->prepare(
                        'SELECT name FROM oauth_clients WHERE client_id = :id LIMIT 1'
                    );
                    $stmt->execute([':id' => $clientId]);
                    $name = (string)($stmt->fetchColumn() ?: '');
                    if ($name !== '') {
                        return $name;
                    }
                } catch (\Throwable) {
                    // 没有 OAuth 表也不影响登录二维码
                }
            }
        }

        return (string)Brand::get('name');
    }

    private static function decisionResponse(bool $ok, string $message, int $status, string $state): void
    {
        if (self::wantsJson()) {
            Response::json([
                'ok' => $ok,
                'state' => $state,
                'message' => $message,
            ], $status);
        }

        $token = (string)($_POST['token'] ?? '');
        $done = $state === 'approved' ? 'approved' : ($state === 'denied' ? 'denied' : 'error');
        Response::redirect(Plugin::CONFIRM_PATH . '?t=' . rawurlencode($token) . '&done=' . $done);
    }

    private static function jsonError(string $message, int $status = 400, string $state = 'error'): void
    {
        header('Cache-Control: no-store, private');
        Response::json(['ok' => false, 'state' => $state, 'message' => $message], $status);
    }

    private static function wantsJson(): bool
    {
        if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
            return true;
        }

        return str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
    }

    /** 状态查询按 IP 限流：每秒和每分钟两道滑动窗口，超限返回需要等待的秒数。 */
    private static function statusRateLimit(): ?int
    {
        $key = 'qr-login-status:' . self::ip();

        $perSecond = RateLimiter::check($key . ':second', Plugin::statusRatePerSecond(), 1);
        if (empty($perSecond['allowed'])) {
            return max(1, (int)($perSecond['retry_after'] ?? 1));
        }

        $perMinute = RateLimiter::check($key . ':minute', Plugin::statusRatePerMinute(), 60);
        if (empty($perMinute['allowed'])) {
            return max(1, (int)($perMinute['retry_after'] ?? 60));
        }

        return null;
    }

    private static function ip(): string
    {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));

        return $ip !== '' ? mb_substr($ip, 0, 45, 'UTF-8') : '0.0.0.0';
    }
}
