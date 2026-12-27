<?php
declare(strict_types=1);

namespace Pixora;

use PDO;

final class Schema
{
    public const VERSION = 7;

    public static function migrate(PDO $pdo): void
    {
        $previousVersion = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        $statements = [
            "CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                email TEXT,
                role TEXT NOT NULL DEFAULT 'user',
                status TEXT NOT NULL DEFAULT 'active',
                password_set INTEGER NOT NULL DEFAULT 1,
                github_id TEXT,
                github_login TEXT,
                iam_id TEXT,
                iam_issuer TEXT,
                iam_login TEXT,
                avatar TEXT,
                last_login_at TEXT,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS images (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                filename TEXT NOT NULL,
                original_name TEXT NOT NULL,
                storage_path TEXT NOT NULL UNIQUE,
                thumb_path TEXT,
                mime TEXT NOT NULL,
                ext TEXT NOT NULL,
                size INTEGER NOT NULL DEFAULT 0,
                width INTEGER NOT NULL DEFAULT 0,
                height INTEGER NOT NULL DEFAULT 0,
                thumb_size INTEGER NOT NULL DEFAULT 0,
                thumb_width INTEGER NOT NULL DEFAULT 0,
                thumb_height INTEGER NOT NULL DEFAULT 0,
                sha256 TEXT NOT NULL DEFAULT '',
                storage_driver TEXT NOT NULL DEFAULT 'local',
                is_animated INTEGER NOT NULL DEFAULT 0,
                source TEXT NOT NULL DEFAULT 'web',
                token_id INTEGER,
                integration_id INTEGER,
                ip TEXT,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS integrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                name TEXT NOT NULL,
                site_url TEXT NOT NULL DEFAULT '',
                description TEXT NOT NULL DEFAULT '',
                token_hash TEXT NOT NULL UNIQUE,
                prefix TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'active',
                last_used_at TEXT,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS api_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER,
                name TEXT NOT NULL,
                token_hash TEXT NOT NULL UNIQUE,
                prefix TEXT NOT NULL,
                last_used_at TEXT,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS rate_limits (
                bucket TEXT PRIMARY KEY,
                hits INTEGER NOT NULL DEFAULT 0,
                reset_at INTEGER NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS email_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL,
                code_hash TEXT NOT NULL,
                purpose TEXT NOT NULL DEFAULT 'login',
                expires_at INTEGER NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                ip TEXT,
                created_at INTEGER NOT NULL
            )",
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        // 兼容 1.0.x 已安装的旧数据库：逐列补齐，重复执行安全。
        self::ensureColumn($pdo, 'users', 'email', 'TEXT');
        self::ensureColumn($pdo, 'users', 'role', "TEXT NOT NULL DEFAULT 'user'");
        self::ensureColumn($pdo, 'users', 'status', "TEXT NOT NULL DEFAULT 'active'");
        self::ensureColumn($pdo, 'users', 'password_set', 'INTEGER NOT NULL DEFAULT 1');
        self::ensureColumn($pdo, 'users', 'github_id', 'TEXT');
        self::ensureColumn($pdo, 'users', 'github_login', 'TEXT');
        self::ensureColumn($pdo, 'users', 'iam_id', 'TEXT');
        self::ensureColumn($pdo, 'users', 'iam_issuer', 'TEXT');
        self::ensureColumn($pdo, 'users', 'iam_login', 'TEXT');
        self::ensureColumn($pdo, 'users', 'avatar', 'TEXT');
        self::ensureColumn($pdo, 'users', 'last_login_at', 'TEXT');

        self::ensureColumn($pdo, 'images', 'user_id', 'INTEGER');
        self::ensureColumn($pdo, 'images', 'storage_driver', "TEXT NOT NULL DEFAULT 'local'");
        self::ensureColumn($pdo, 'images', 'integration_id', 'INTEGER');
        self::ensureColumn($pdo, 'api_tokens', 'user_id', 'INTEGER');

        $indexes = [
            "CREATE INDEX IF NOT EXISTS idx_images_created ON images (created_at DESC, id DESC)",
            "CREATE INDEX IF NOT EXISTS idx_images_ext ON images (ext)",
            "CREATE INDEX IF NOT EXISTS idx_images_sha ON images (sha256)",
            "CREATE INDEX IF NOT EXISTS idx_images_user ON images (user_id, created_at DESC, id DESC)",
            "CREATE INDEX IF NOT EXISTS idx_images_integration ON images (integration_id, created_at DESC, id DESC)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_integrations_name ON integrations (name COLLATE NOCASE)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_email ON users (email)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_github ON users (github_id)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_iam ON users (iam_issuer, iam_id)",
            "CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username_nocase ON users (username COLLATE NOCASE)",
            "CREATE INDEX IF NOT EXISTS idx_email_codes ON email_codes (email, purpose, id DESC)",
        ];
        foreach ($indexes as $sql) {
            $pdo->exec($sql);
        }

        // 旧库首个用户视为管理员；旧图片与令牌归属该管理员。
        $hasUsers = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($hasUsers > 0) {
            $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
            if ($adminCount === 0) {
                $pdo->exec("UPDATE users SET role = 'admin' WHERE id = (SELECT MIN(id) FROM users)");
            }
            $adminId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn();
            if ($adminId > 0) {
                $stmt = $pdo->prepare('UPDATE images SET user_id = ? WHERE user_id IS NULL');
                $stmt->execute([$adminId]);
                $stmt = $pdo->prepare('UPDATE api_tokens SET user_id = ? WHERE user_id IS NULL');
                $stmt->execute([$adminId]);
            }
        }

        // 1.3.0 曾在安装时写入公共默认镜像；1.3.1 起默认关闭国内镜像，
        // 升级时清理这个出厂默认值（管理员自行填写的其他镜像地址保留）。
        if ($previousVersion > 0 && $previousVersion < 4) {
            $mirrorUrl = $pdo->query("SELECT value FROM settings WHERE key = 'update_mirror_url'")->fetchColumn();
            $normalized = is_string($mirrorUrl) ? rtrim(trim($mirrorUrl), '/') : '';
            $legacyDefaultMirrorHash = '6500a4a807fa3e576ac74c5812b4224eefca3b3f6dd299a2f22b93ff2e43d1f0';
            if ($normalized === '' || hash_equals($legacyDefaultMirrorHash, hash('sha256', $normalized))) {
                $pdo->exec("DELETE FROM settings WHERE key IN ('update_use_mirror', 'update_mirror_url')");
            }
        }

        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }

    private static function ensureColumn(PDO $pdo, string $table, string $column, string $definition): bool
    {
        $columns = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($columns as $info) {
            if (($info['name'] ?? '') === $column) {
                return false;
            }
        }
        try {
            $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
        } catch (\PDOException $e) {
            // 并发首次访问时可能已被另一个请求补齐该列。
            if (stripos($e->getMessage(), 'duplicate column') !== false) {
                return false;
            }
            throw $e;
        }
        return true;
    }
}
