<?php
declare(strict_types=1);

namespace Pixora;

final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'site_name' => 'Pixora',
        'site_url' => '',
        'max_upload_mb' => '10',
        'allowed_formats' => 'jpg,png,webp,gif',
        'thumb_edge' => '640',
        'allow_registration' => '0',
        'allow_user_upload' => '0',
        'allow_password_login' => '1',
        'allow_email_login' => '0',
        'allow_github_login' => '0',
        'github_client_id' => '',
        'github_client_secret' => '',
        'allow_iam_login' => '0',
        'iam_issuer' => '',
        'iam_client_id' => '',
        'iam_client_secret' => '',
        'smtp_host' => '',
        'smtp_port' => '465',
        'smtp_secure' => 'ssl',
        'smtp_username' => '',
        'smtp_password' => '',
        'smtp_from_email' => '',
        'smtp_from_name' => '',
        'update_use_mirror' => '0',
        'update_mirror_url' => '',
        'update_source_mode' => 'auto',
        'storage_driver' => 'local',
        'storage_prefix' => '',
        'admin_theme' => 'ink',
        'admin_sidebar_style' => 'floating',
        'admin_sidebar_color' => 'glass',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = Database::fetchAll('SELECT key, value FROM settings');
            $values = [];
            foreach ($rows as $row) {
                $values[$row['key']] = $row['value'];
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        if ($default !== null) {
            return $default;
        }
        return self::DEFAULTS[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        Database::run(
            'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
            [$key, (string) $value]
        );
        self::all();
        self::$cache[$key] = (string) $value;
    }

    public static function setMany(array $values): void
    {
        Database::transaction(static function () use ($values): void {
            foreach ($values as $key => $value) {
                Database::run(
                    'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
                    [$key, (string) $value]
                );
            }
        });
        self::refresh();
    }

    public static function refresh(): void
    {
        self::$cache = null;
    }
}
