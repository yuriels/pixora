<?php
declare(strict_types=1);

namespace Pixora;

final class Requirements
{
    public static function checks(): array
    {
        $uploadLimitBytes = php_upload_limit_bytes();
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        $gdFormats = [];
        foreach (['jpeg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'gif' => 'imagecreatefromgif', 'webp' => 'imagecreatefromwebp'] as $label => $fn) {
            if (function_exists($fn)) {
                $gdFormats[] = strtoupper($label);
            }
        }

        $dirs = [];
        foreach ([
            'config' => CONFIG_PATH,
            'data' => DATA_PATH,
            'public/uploads' => PUBLIC_PATH . '/uploads',
        ] as $label => $dir) {
            $writable = is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
            $dirs[] = [
                'group' => '目录权限',
                'label' => $label . '/ 可写',
                'detail' => $dir,
                'ok' => $writable,
                'required' => true,
                'hint' => '请给该目录写权限（Linux 下通常为 chown 给 PHP 运行用户，或 chmod 755/775）。',
            ];
        }

        $hasCoreGd = function_exists('imagecreatefromjpeg') && function_exists('imagecreatefrompng') && function_exists('imagecreatefromgif');

        return [
            [
                'group' => '运行环境',
                'label' => 'PHP 8.2 或更高版本',
                'detail' => '当前 ' . PHP_VERSION,
                'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
                'required' => true,
                'hint' => '请在主机面板或 php-fpm 配置中切换到 PHP 8.2 / 8.3 / 8.4。',
            ],
            [
                'group' => '运行环境',
                'label' => 'PDO SQLite 扩展',
                'detail' => extension_loaded('pdo_sqlite') ? '已启用' : '未启用',
                'ok' => extension_loaded('pdo_sqlite'),
                'required' => true,
                'hint' => '用于保存图片信息，安装 php-sqlite3 / pdo_sqlite 扩展即可。',
            ],
            [
                'group' => '运行环境',
                'label' => 'GD 图像处理扩展',
                'detail' => extension_loaded('gd') ? ('已启用 · ' . ($gdFormats ? implode(' / ', $gdFormats) : '无可用格式')) : '未启用',
                'ok' => extension_loaded('gd') && $hasCoreGd,
                'required' => true,
                'hint' => '需要 GD 及 JPEG、PNG、GIF 支持，用于校验图片和生成缩略图。',
            ],
            [
                'group' => '运行环境',
                'label' => 'Fileinfo 扩展',
                'detail' => extension_loaded('fileinfo') ? '已启用' : '未启用',
                'ok' => extension_loaded('fileinfo'),
                'required' => true,
                'hint' => '用于识别文件的真实类型，拒绝伪装成图片的文件。',
            ],
            [
                'group' => '运行环境',
                'label' => 'Mbstring 扩展',
                'detail' => extension_loaded('mbstring') ? '已启用' : '未启用',
                'ok' => extension_loaded('mbstring'),
                'required' => true,
                'hint' => '用于正确处理中文文件名和字符长度。',
            ],
            [
                'group' => '上传与传输',
                'label' => 'PHP 允许上传的大小',
                'detail' => 'upload_max_filesize = ' . ini_get('upload_max_filesize') . '，post_max_size = ' . ini_get('post_max_size'),
                'ok' => $uploadLimitBytes >= 1024 * 1024,
                'required' => true,
                'hint' => '至少需要 1 MB。建议调大到 16M 以上（php.ini 或主机面板的 PHP 设置）。',
            ],
            [
                'group' => '上传与传输',
                'label' => 'WebP 输出（缩略图）',
                'detail' => function_exists('imagewebp') ? '可用' : '不可用，缩略图将改用 JPEG',
                'ok' => function_exists('imagewebp'),
                'required' => false,
                'hint' => '非必需。没有 WebP 支持时系统会自动用 JPEG 生成缩略图。',
            ],
            [
                'group' => '上传与传输',
                'label' => 'HTTPS',
                'detail' => $https ? '当前连接已加密' : '当前为 HTTP 连接',
                'ok' => $https,
                'required' => false,
                'hint' => '建议为站点启用 HTTPS；未启用时，登录凭据、API 令牌和邮箱验证码会以明文传输。',
            ],
            [
                'group' => '扩展能力',
                'label' => 'cURL 扩展（GitHub 登录与云存储）',
                'detail' => function_exists('curl_init') ? '已启用' : '未启用',
                'ok' => function_exists('curl_init'),
                'required' => false,
                'hint' => '非必需。如果要在后台开启 GitHub 登录或使用云对象存储，需要启用 PHP 的 curl 扩展。',
            ],
            [
                'group' => '扩展能力',
                'label' => 'ZipArchive 扩展（备份与自动更新）',
                'detail' => class_exists('ZipArchive') ? '已启用' : '未启用',
                'ok' => class_exists('ZipArchive'),
                'required' => false,
                'hint' => '非必需。用于后台备份与恢复，以及从 GitHub Releases 自动更新。',
            ],
            ...$dirs,
        ];
    }

    public static function failures(array $checks): array
    {
        return array_values(array_filter($checks, static fn (array $c): bool => !$c['ok'] && $c['required']));
    }

    public static function hasFailures(): bool
    {
        return self::failures(self::checks()) !== [];
    }

    public static function uploadLimitMb(): int
    {
        return php_upload_limit_mb();
    }
}
