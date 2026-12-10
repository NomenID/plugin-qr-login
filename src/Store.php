<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-qr-login
 * Project: https://nomenid.org/w/plugin-qr-login
 */

namespace Nomen\Plugin\QrLogin;

use Nomen\Src\Database;

final class Store
{
    private const TABLE = 'qr_login_requests';

    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function sessionHash(): string
    {
        return hash('sha256', session_id());
    }

    public static function create(
        string $tokenHash,
        string $sessionHash,
        string $redirectTo,
        string $ip,
        string $device,
        string $location,
        int $ttl
    ): void {
        $now = time();
        $stmt = Database::getInstance()->prepare(
            'INSERT INTO ' . self::TABLE . ' (token_hash, session_hash, state, redirect_to, ip, device, location, created_at, expires_at)
             VALUES (:token, :session, :state, :redirect, :ip, :device, :location, :created, :expires)'
        );
        $stmt->execute([
            ':token' => $tokenHash,
            ':session' => $sessionHash,
            ':state' => 'pending',
            ':redirect' => $redirectTo,
            ':ip' => $ip,
            ':device' => $device,
            ':location' => $location,
            ':created' => gmdate('Y-m-d H:i:s', $now),
            ':expires' => gmdate('Y-m-d H:i:s', $now + $ttl),
        ]);
    }

    /** @return array<string,mixed>|null */
    public static function findByToken(string $token): ?array
    {
        $stmt = Database::getInstance()->prepare(
            'SELECT * FROM ' . self::TABLE . ' WHERE token_hash = :token LIMIT 1'
        );
        $stmt->execute([':token' => self::tokenHash($token)]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** @return array<string,mixed>|null */
    public static function findForSession(string $token, string $sessionHash): ?array
    {
        $stmt = Database::getInstance()->prepare(
            'SELECT * FROM ' . self::TABLE . ' WHERE token_hash = :token AND session_hash = :session LIMIT 1'
        );
        $stmt->execute([
            ':token' => self::tokenHash($token),
            ':session' => $sessionHash,
        ]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function countRecentByIp(string $ip, int $seconds): int
    {
        $stmt = Database::getInstance()->prepare(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ip = :ip AND created_at > :since'
        );
        $stmt->execute([
            ':ip' => $ip,
            ':since' => gmdate('Y-m-d H:i:s', time() - $seconds),
        ]);

        return (int)$stmt->fetchColumn();
    }

    public static function markScanned(int $id): void
    {
        $stmt = Database::getInstance()->prepare(
            'UPDATE ' . self::TABLE . ' SET scanned_at = :now
             WHERE id = :id AND state = :pending AND scanned_at IS NULL'
        );
        $stmt->execute([
            ':now' => gmdate('Y-m-d H:i:s'),
            ':id' => $id,
            ':pending' => 'pending',
        ]);
    }

    public static function approve(string $token, int $userId, bool $temporary): bool
    {
        // 原生 prepare 下同一个命名参数不能复用（HY093），到期判断单独用 :alive
        $stmt = Database::getInstance()->prepare(
            'UPDATE ' . self::TABLE . '
             SET state = :state, user_id = :user, temporary = :temporary, decided_at = :now
             WHERE token_hash = :token AND state = :pending AND expires_at > :alive'
        );
        $stmt->execute([
            ':state' => 'approved',
            ':user' => $userId,
            ':temporary' => $temporary ? 1 : 0,
            ':now' => gmdate('Y-m-d H:i:s'),
            ':token' => self::tokenHash($token),
            ':pending' => 'pending',
            ':alive' => gmdate('Y-m-d H:i:s'),
        ]);

        return $stmt->rowCount() === 1;
    }

    public static function deny(string $token, int $userId): bool
    {
        $stmt = Database::getInstance()->prepare(
            'UPDATE ' . self::TABLE . '
             SET state = :state, user_id = :user, decided_at = :now
             WHERE token_hash = :token AND state = :pending'
        );
        $stmt->execute([
            ':state' => 'denied',
            ':user' => $userId,
            ':now' => gmdate('Y-m-d H:i:s'),
            ':token' => self::tokenHash($token),
            ':pending' => 'pending',
        ]);

        return $stmt->rowCount() === 1;
    }

    public static function consume(string $token, string $sessionHash): bool
    {
        // 同上：:now 只用在 consumed_at，过期判断用 :alive
        $stmt = Database::getInstance()->prepare(
            'UPDATE ' . self::TABLE . '
             SET state = :state, consumed_at = :now
             WHERE token_hash = :token AND session_hash = :session
               AND state = :approved AND expires_at > :alive'
        );
        $stmt->execute([
            ':state' => 'consumed',
            ':now' => gmdate('Y-m-d H:i:s'),
            ':token' => self::tokenHash($token),
            ':session' => $sessionHash,
            ':approved' => 'approved',
            ':alive' => gmdate('Y-m-d H:i:s'),
        ]);

        return $stmt->rowCount() === 1;
    }

    public static function expire(int $id): void
    {
        $stmt = Database::getInstance()->prepare(
            'UPDATE ' . self::TABLE . ' SET state = :expired WHERE id = :id AND state = :pending'
        );
        $stmt->execute([
            ':expired' => 'expired',
            ':id' => $id,
            ':pending' => 'pending',
        ]);
    }

    public static function prune(int $olderThanSeconds = 3600): int
    {
        $stmt = Database::getInstance()->prepare(
            'DELETE FROM ' . self::TABLE . ' WHERE expires_at < :cut'
        );
        $stmt->execute([':cut' => gmdate('Y-m-d H:i:s', time() - $olderThanSeconds)]);

        return $stmt->rowCount();
    }
}
