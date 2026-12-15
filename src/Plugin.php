<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

namespace Nomen\Plugin\QrLogin;

use Nomen\Src\Brand;
use Nomen\Src\Hooks;
use Nomen\Src\Nav;
use Nomen\Src\PluginSettings;
use Nomen\Src\Plugins;
use Nomen\Src\Url;

final class Plugin
{
    public const SLUG = 'qr-login';
    public const START_PATH = '/qr-login/start';
    public const SCAN_PATH = '/qr-login/scan';
    public const CONFIRM_PATH = '/qr-login/confirm';

    public static function boot(): void
    {
        Nav::add('qr-login-scan', [
            'label' => 'Scan a QR code',
            'href' => self::SCAN_PATH,
            'icon' => 'qr-login-scan',
            'order' => 15,
            'group' => 'user',
            'visible' => static fn(?int $uid): bool => $uid !== null && $uid > 0,
        ]);

        Plugins::route('GET', self::START_PATH, [Controller::class, 'startPage']);
        Plugins::route('GET', self::CONFIRM_PATH, [Controller::class, 'confirmPage']);
        Plugins::route('GET', '/special/qr-login/confirm', [Controller::class, 'legacyConfirm']);
        Plugins::route('GET', self::SCAN_PATH, [Controller::class, 'scanPage'], ['auth']);
        Plugins::route('POST', '/qr-login/create', [Controller::class, 'create']);
        Plugins::route('POST', '/qr-login/status', [Controller::class, 'status']);
        Plugins::route('POST', '/qr-login/approve', [Controller::class, 'approve'], ['auth']);
        Plugins::route('POST', '/qr-login/deny', [Controller::class, 'deny'], ['auth']);
    }

    /**
     * 把扫码登录注册成「更多登录方式」里的一项。核心只存 id / label / url，
     * 选它之后会跳到 START_PATH，由插件自己画二维码。
     */
    public static function loginMethod(array $methods): array
    {
        $methods[] = [
            'id' => 'qr-login',
            'label' => t('QR code sign-in'),
            'url' => Url::to(self::START_PATH),
        ];

        return $methods;
    }

    /** @return array<string,string> */
    public static function entryStrings(): array
    {
        return [
            'scan' => t('Scan with your phone'),
            'subtitle' => t('Use the scanner in your account app.'),
            'waiting' => t('Waiting for confirmation…'),
            'scanned' => t('Phone recognized the QR code. Confirm it on your phone.'),
            'scannedShort' => t('Recognized'),
            'scannedHint' => t('Once you confirm on the phone, this page continues automatically.'),
            'confirmed' => t('Confirmed. Signing you in…'),
            'expired' => t('This QR code expired.'),
            'refresh' => t('Refresh the QR code'),
            'denied' => t('Sign-in was cancelled.'),
            'createError' => t("Couldn't create the QR code. Try again."),
            'statusError' => t("Couldn't check the QR code. Check your connection."),
            'hint' => t('Point your phone at the code. It stays valid for a couple of minutes.'),
        ];
    }

    public static function ttl(): int
    {
        $ttl = (int)PluginSettings::get(self::SLUG, 'ttl', 120);

        return max(60, min(600, $ttl));
    }

    public const POLL_DEFAULT_MS = 500;
    public const POLL_MIN_MS = 10;
    public const POLL_MAX_MS = 10000;

    /**
     * 电脑端检查确认状态的间隔（毫秒）。
     * 小于 10 的值直接忽略（老版本按秒配置的 1–10 会落到这里），回到默认值。
     */
    public static function pollInterval(): int
    {
        $poll = (int)PluginSettings::get(self::SLUG, 'poll_interval', self::POLL_DEFAULT_MS);
        if ($poll < self::POLL_MIN_MS) {
            return self::POLL_DEFAULT_MS;
        }

        return min(self::POLL_MAX_MS, $poll);
    }

    public static function statusRatePerSecond(): int
    {
        $limit = (int)PluginSettings::get(self::SLUG, 'status_rate_per_second', 5);

        return max(1, min(1000, $limit));
    }

    public static function statusRatePerMinute(): int
    {
        $limit = (int)PluginSettings::get(self::SLUG, 'status_rate_per_minute', 200);

        return max(1, min(60000, $limit));
    }

    public static function mode(): string
    {
        $mode = (string)PluginSettings::get(self::SLUG, 'mode', 'login');

        return $mode === 'link' ? 'link' : 'login';
    }

    public static function confirmUrl(string $token): string
    {
        return Url::absolute(self::CONFIRM_PATH . '?t=' . rawurlencode($token));
    }

    /** @return string[] */
    public static function allowedHosts(): array
    {
        $hosts = [];

        $base = (string)Brand::get('base_url', '');
        $baseHost = parse_url($base, PHP_URL_HOST);
        if (is_string($baseHost) && $baseHost !== '') {
            $hosts[] = strtolower($baseHost);
        }

        $current = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $current = (string)preg_replace('/:\d+$/', '', $current);
        if ($current !== '') {
            $hosts[] = $current;
        }

        $extra = (string)PluginSettings::get(self::SLUG, 'extra_hosts', '');
        foreach (explode(',', $extra) as $host) {
            $host = strtolower(trim($host));
            if ($host !== '' && preg_match('/^[a-z0-9.-]+$/', $host)) {
                $hosts[] = $host;
            }
        }

        $hosts = array_values(array_unique(array_filter($hosts)));

        return (array)Hooks::filter('qrlogin.allowed_hosts', $hosts);
    }
}
