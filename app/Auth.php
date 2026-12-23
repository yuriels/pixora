<?php
declare(strict_types=1);

namespace Pixora;

final class Auth
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_USER = 'user';

    private static ?array $user = null;
    private static bool $userLoaded = false;

    public static function user(): ?array
    {
        if (!self::$userLoaded) {
            self::$userLoaded = true;
            $id = (int) ($_SESSION['admin_id'] ?? 0);
            $user = null;
            if ($id > 0) {
                $user = Database::fetch(
                    'SELECT id, username, email, role, status, password_set, github_id, github_login, iam_id, iam_issuer, iam_login, avatar, last_login_at, created_at FROM users WHERE id = ?',
                    [$id]
                );
                if ($user && ($user['status'] ?? 'active') !== 'active') {
                    unset($_SESSION['admin_id']);
                    $user = null;
                }
            }
            self::$user = $user;
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $user = self::user();
        return $user !== null && ($user['role'] ?? self::ROLE_USER) === self::ROLE_ADMIN;
    }

    public static function id(): int
    {
        $user = self::user();
        return $user ? (int) $user['id'] : 0;
    }

    public static function homeUrl(?array $user = null): string
    {
        $user = $user ?? self::user();
        return route_url(($user['role'] ?? self::ROLE_USER) === self::ROLE_ADMIN ? '/app' : '/u');
    }

    public static function login(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $userId;
        self::$user = null;
        self::$userLoaded = false;
    }

    public static function logout(): void
    {
        unset($_SESSION['admin_id']);
        self::$user = null;
        self::$userLoaded = false;
        session_regenerate_id(true);
    }

    public static function authorizationHeader(): string
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            if (!empty($_SERVER[$key]) && is_string($_SERVER[$key])) {
                return trim($_SERVER[$key]);
            }
        }
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (strtolower((string) $name) === 'authorization' && is_string($value)) {
                    return trim($value);
                }
            }
        }
        return '';
    }

    public static function bearerToken(): ?string
    {
        $header = self::authorizationHeader();
        if ($header === '') {
            return null;
        }
        if (preg_match('/^Bearer\s+([A-Za-z0-9._\-]+)$/i', $header, $matches)) {
            return $matches[1];
        }
        return '';
    }

    public static function tokenByPlain(string $plain): ?array
    {
        $hash = hash('sha256', $plain);
        $row = Database::fetch('SELECT id, user_id, name, prefix, created_at, last_used_at FROM api_tokens WHERE token_hash = ?', [$hash]);
        if (!$row) {
            return null;
        }
        Database::run('UPDATE api_tokens SET last_used_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $row['id']]);
        return $row;
    }
}
