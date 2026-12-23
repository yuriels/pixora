<?php
declare(strict_types=1);

namespace Pixora;

use InvalidArgumentException;
use Pixora\Storage\AliyunOssDriver;
use Pixora\Storage\LocalDriver;
use Pixora\Storage\QiniuDriver;
use Pixora\Storage\S3Driver;
use Pixora\Storage\StorageDriver;
use Pixora\Storage\TencentCosDriver;
use Pixora\Storage\UpyunDriver;
use RuntimeException;
use Throwable;

final class StorageService
{
    /**
     * 云存储驱动与后台表单元数据。
     *
     * @var array<string,array<string,mixed>>
     */
    public const PROVIDERS = [
        'local' => [
            'label' => '本地存储',
            'badge' => 'LOCAL',
            'description' => '图片保存在服务器 public/uploads/ 目录，由 Web 服务器直接提供。',
            'help' => '无需额外配置。切换为云存储后，已有的本地图片仍会继续保存在本地并保持原链接可用。',
            'fields' => [],
        ],
        'aliyun' => [
            'label' => '阿里云 OSS',
            'badge' => 'ALIYUN OSS',
            'description' => '阿里云对象存储 OSS，使用 OSS 原生签名直接上传对象。',
            'help' => 'Bucket 需允许公共读取（或绑定可公开访问的 CDN 自定义域名）。建议为该 Bucket 创建仅有对象读写权限的 RAM 子账号 AccessKey。',
            'fields' => [
                'access_key_id' => ['label' => 'AccessKey ID', 'type' => 'text', 'required' => true, 'placeholder' => 'LTAI...', 'autocomplete' => 'off'],
                'access_key_secret' => ['label' => 'AccessKey Secret', 'type' => 'secret', 'required' => true, 'placeholder' => '输入 AccessKey Secret'],
                'bucket' => ['label' => 'Bucket 名称', 'type' => 'text', 'required' => true, 'format' => 'bucket', 'placeholder' => 'my-bucket', 'autocomplete' => 'off'],
                'endpoint' => ['label' => 'Endpoint', 'type' => 'url', 'required' => true, 'placeholder' => 'https://oss-cn-hangzhou.aliyuncs.com', 'help' => '填写 OSS 地域节点，例如 https://oss-cn-hangzhou.aliyuncs.com；程序会自动拼接 Bucket 访问域名。'],
                'domain' => ['label' => '访问域名 / CDN（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://img.example.com', 'help' => '留空时使用 https://{bucket}.{endpoint} 生成图片链接；也可填写自定义域名或 CDN 加速域名。'],
            ],
        ],
        'tencent' => [
            'label' => '腾讯云 COS',
            'badge' => 'TENCENT COS',
            'description' => '腾讯云对象存储 COS，使用 COS XML API 签名直传。',
            'help' => 'Bucket 格式为 名称-APPID（例如 examplebucket-1250000000），需允许公共读取或绑定 CDN 自定义域名。请使用最小权限的子账号 SecretId / SecretKey。',
            'fields' => [
                'secret_id' => ['label' => 'SecretId', 'type' => 'text', 'required' => true, 'placeholder' => 'AKID...', 'autocomplete' => 'off'],
                'secret_key' => ['label' => 'SecretKey', 'type' => 'secret', 'required' => true, 'placeholder' => '输入 SecretKey'],
                'bucket' => ['label' => 'Bucket 名称', 'type' => 'text', 'required' => true, 'format' => 'bucket', 'placeholder' => 'examplebucket-1250000000', 'autocomplete' => 'off'],
                'region' => ['label' => '地域（Region）', 'type' => 'text', 'required' => true, 'format' => 'region', 'placeholder' => 'ap-guangzhou', 'autocomplete' => 'off'],
                'endpoint' => ['label' => 'Endpoint（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://cos.ap-guangzhou.myqcloud.com', 'help' => '留空时自动使用 https://{bucket}.cos.{region}.myqcloud.com。'],
                'domain' => ['label' => '访问域名 / CDN（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://img.example.com', 'help' => '留空时使用 COS 默认访问域名。'],
            ],
        ],
        'qiniu' => [
            'label' => '七牛云 Kodo',
            'badge' => 'QINIU KODO',
            'description' => '七牛云对象存储 Kodo，使用表单上传凭证与管理 API 直连。',
            'help' => '请填写可公开访问的空间绑定域名（CDN 加速域名或自定义域名）。AccessKey / SecretKey 建议使用仅授权该空间的对象管理密钥。',
            'fields' => [
                'access_key' => ['label' => 'AccessKey', 'type' => 'text', 'required' => true, 'placeholder' => '七牛 AccessKey', 'autocomplete' => 'off'],
                'secret_key' => ['label' => 'SecretKey', 'type' => 'secret', 'required' => true, 'placeholder' => '输入 SecretKey'],
                'bucket' => ['label' => '空间名称（Bucket）', 'type' => 'text', 'required' => true, 'format' => 'bucket', 'placeholder' => 'pixora-images', 'autocomplete' => 'off'],
                'domain' => ['label' => '访问域名', 'type' => 'url', 'required' => true, 'placeholder' => 'https://cdn.example.com', 'help' => '填写空间绑定的公开访问域名，例如 CDN 加速域名或自定义域名，末尾不要带斜杠。'],
                'upload_endpoint' => ['label' => '上传地址（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://upload.qiniup.com', 'help' => '留空使用 https://upload.qiniup.com；如空间位于特定地域，可填写对应上传域名（例如 https://upload-z2.qiniup.com）。'],
                'api_endpoint' => ['label' => '管理 API 地址（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://rs.qiniuapi.com', 'help' => '用于删除对象，留空使用 https://rs.qiniuapi.com。'],
            ],
        ],
        'upyun' => [
            'label' => '又拍云',
            'badge' => 'UPYUN',
            'description' => '又拍云对象存储（USS），使用 REST API 基本签名直传。',
            'help' => '填写云存储服务名、操作员账号与密码。建议为操作员仅授予该服务的管理权限；绑定加速域名或自定义域名后可获得更稳定的公开访问地址。',
            'fields' => [
                'operator' => ['label' => '操作员', 'type' => 'text', 'required' => true, 'placeholder' => 'operator', 'autocomplete' => 'off'],
                'password' => ['label' => '操作员密码', 'type' => 'secret', 'required' => true, 'placeholder' => '输入操作员密码'],
                'bucket' => ['label' => '服务名称（Bucket）', 'type' => 'text', 'required' => true, 'format' => 'bucket', 'placeholder' => 'pixora', 'autocomplete' => 'off'],
                'domain' => ['label' => '访问域名（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://img.example.com', 'help' => '留空时使用 https://{bucket}.test.upcdn.net 测试域名；建议填写已绑定的加速域名或自定义域名。'],
                'endpoint' => ['label' => 'REST API 地址（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://v0.api.upyun.com', 'help' => '留空使用 https://v0.api.upyun.com。'],
            ],
        ],
        's3' => [
            'label' => 'S3 兼容存储',
            'badge' => 'S3 API',
            'description' => '兼容 AWS S3、Cloudflare R2、MinIO、Backblaze B2 等 S3 协议服务，使用 AWS Signature V4 签名。',
            'help' => '填写 S3 服务的 Endpoint、Bucket、Region 与访问密钥。AWS S3 可使用 https://s3.{region}.amazonaws.com；Cloudflare R2 可使用 https://{account_id}.r2.cloudflarestorage.com；MinIO 等通常还需开启路径风格访问。',
            'fields' => [
                'access_key' => ['label' => 'Access Key', 'type' => 'text', 'required' => true, 'placeholder' => 'Access Key ID', 'autocomplete' => 'off'],
                'secret_key' => ['label' => 'Secret Key', 'type' => 'secret', 'required' => true, 'placeholder' => '输入 Secret Key'],
                'bucket' => ['label' => 'Bucket 名称', 'type' => 'text', 'required' => true, 'format' => 'bucket', 'placeholder' => 'pixora-images', 'autocomplete' => 'off'],
                'region' => ['label' => 'Region', 'type' => 'text', 'required' => false, 'format' => 'region', 'default' => 'us-east-1', 'placeholder' => 'us-east-1', 'help' => 'AWS S3 填写 Bucket 所在地域；Cloudflare R2 通常填写 auto；留空默认 us-east-1。'],
                'endpoint' => ['label' => 'Endpoint', 'type' => 'url', 'required' => true, 'placeholder' => 'https://s3.us-east-1.amazonaws.com', 'help' => 'S3 API 的访问地址，不包含 Bucket。'],
                'domain' => ['label' => '访问域名 / CDN（可选）', 'type' => 'url', 'required' => false, 'placeholder' => 'https://img.example.com', 'help' => '留空时按 Endpoint 与 Bucket 生成图片链接；推荐填写公共读取的自定义域名或 CDN。'],
                'path_style' => ['label' => '路径风格访问（Path-style）', 'type' => 'checkbox', 'default' => '0', 'help' => '未开启时使用虚拟主机风格（bucket.endpoint）；MinIO、部分自建 S3 服务通常需要开启。'],
            ],
        ],
    ];

    public static function providerIds(): array
    {
        return array_keys(self::PROVIDERS);
    }

    public static function label(string $driverId): string
    {
        return (string) (self::PROVIDERS[$driverId]['label'] ?? '本地存储');
    }

    public static function activeDriverId(): string
    {
        $id = (string) Settings::get('storage_driver', 'local');
        return isset(self::PROVIDERS[$id]) ? $id : 'local';
    }

    public static function activeLabel(): string
    {
        return self::label(self::activeDriverId());
    }

    public static function isCloud(?string $driverId = null): bool
    {
        $driverId ??= self::activeDriverId();
        return $driverId !== 'local';
    }

    public static function prefix(): string
    {
        return trim((string) Settings::get('storage_prefix', ''), "/ \t\n\r\0\x0B\\");
    }

    public static function settingKey(string $driverId, string $field): string
    {
        return 'storage_' . $driverId . '_' . $field;
    }

    /**
     * @return array<string,string>
     */
    public static function config(string $driverId): array
    {
        $config = [];
        $meta = self::PROVIDERS[$driverId] ?? null;
        if (!is_array($meta)) {
            return $config;
        }
        foreach ((array) ($meta['fields'] ?? []) as $name => $field) {
            $config[$name] = (string) Settings::get(self::settingKey($driverId, $name), (string) ($field['default'] ?? ''));
        }
        return $config;
    }

    public static function isConfigured(string $driverId): bool
    {
        if ($driverId === 'local') {
            return true;
        }
        if (!isset(self::PROVIDERS[$driverId])) {
            return false;
        }
        $config = self::config($driverId);
        foreach ((array) (self::PROVIDERS[$driverId]['fields'] ?? []) as $name => $field) {
            if (($field['type'] ?? '') === 'checkbox') {
                continue;
            }
            if (!empty($field['required']) && trim((string) ($config[$name] ?? '')) === '') {
                return false;
            }
        }
        return true;
    }

    public static function driver(?string $driverId = null): StorageDriver
    {
        $driverId ??= self::activeDriverId();
        if ($driverId === 'local') {
            return new LocalDriver();
        }
        if (!isset(self::PROVIDERS[$driverId])) {
            throw new RuntimeException('未知的存储驱动。');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('当前 PHP 未启用 cURL 扩展，无法使用云存储。');
        }
        if (!self::isConfigured($driverId)) {
            throw new RuntimeException(self::label($driverId) . ' 配置不完整，请先到后台“设置 → 云存储”完善并保存配置。');
        }
        $config = self::config($driverId);
        return match ($driverId) {
            'aliyun' => new AliyunOssDriver($config),
            'tencent' => new TencentCosDriver($config),
            'qiniu' => new QiniuDriver($config),
            'upyun' => new UpyunDriver($config),
            's3' => new S3Driver($config),
            default => throw new RuntimeException('未知的存储驱动。'),
        };
    }

    /**
     * 后台设置页展示数据（不包含任何已保存的 secret 明文）。
     *
     * @return array<string,mixed>
     */
    public static function viewData(): array
    {
        $providers = [];
        foreach (self::PROVIDERS as $id => $meta) {
            $values = [];
            $hasSecrets = [];
            foreach ((array) ($meta['fields'] ?? []) as $name => $field) {
                $key = self::settingKey((string) $id, (string) $name);
                $type = (string) ($field['type'] ?? 'text');
                if ($type === 'secret') {
                    $values[$name] = '';
                    $hasSecrets[$name] = trim((string) Settings::get($key, '')) !== '';
                } elseif ($type === 'checkbox') {
                    $values[$name] = (string) Settings::get($key, (string) ($field['default'] ?? '0'));
                } else {
                    $values[$name] = (string) Settings::get($key, (string) ($field['default'] ?? ''));
                }
            }
            $providers[$id] = [
                'meta' => $meta,
                'values' => $values,
                'has_secrets' => $hasSecrets,
                'ready' => self::isConfigured((string) $id),
            ];
        }
        return [
            'driver' => self::activeDriverId(),
            'prefix' => (string) Settings::get('storage_prefix', ''),
            'providers' => $providers,
            'has_curl' => function_exists('curl_init'),
        ];
    }

    /**
     * 校验并生成待保存的设置项。
     *
     * @param array<string,mixed> $post
     * @return array<string,string>
     * @throws InvalidArgumentException 校验失败时抛出
     */
    public static function prepareSettings(array $post): array
    {
        $driverId = (string) ($post['storage_driver'] ?? 'local');
        if (!isset(self::PROVIDERS[$driverId])) {
            throw new InvalidArgumentException('未知的存储驱动。');
        }
        if ($driverId !== 'local' && !function_exists('curl_init')) {
            throw new InvalidArgumentException('当前 PHP 未启用 cURL 扩展，无法使用云存储。请先在服务器上安装或启用 curl。');
        }

        $prefixRaw = trim(str_replace('\\', '/', (string) ($post['storage_prefix'] ?? '')));
        $prefix = trim($prefixRaw, '/');
        if ($prefix !== '') {
            if (strlen($prefix) > 128 || !preg_match('~^[A-Za-z0-9][A-Za-z0-9._-]*(/[A-Za-z0-9][A-Za-z0-9._-]*)*$~', $prefix)) {
                throw new InvalidArgumentException('对象键前缀格式不正确：仅支持字母、数字、点、下划线、短横线和斜杠，不能包含 .. 或空路径段。');
            }
        }

        $save = [
            'storage_driver' => $driverId,
            'storage_prefix' => $prefix,
        ];
        $fields = (array) (self::PROVIDERS[$driverId]['fields'] ?? []);
        foreach ($fields as $name => $field) {
            $name = (string) $name;
            $key = self::settingKey($driverId, $name);
            $label = (string) ($field['label'] ?? $name);
            $type = (string) ($field['type'] ?? 'text');
            if ($type === 'checkbox') {
                $save[$key] = !empty($post[$key]) ? '1' : '0';
                continue;
            }
            $raw = trim((string) ($post[$key] ?? ''));
            if ($type === 'secret') {
                if ($raw === '') {
                    $existing = trim((string) Settings::get($key, ''));
                    if ($existing === '') {
                        if (!empty($field['required'])) {
                            throw new InvalidArgumentException('请填写' . $label . '。');
                        }
                        $save[$key] = '';
                    } else {
                        $save[$key] = $existing;
                    }
                    continue;
                }
                if (strlen($raw) > 512 || preg_match('/[\x00-\x1F\x7F]/', $raw)) {
                    throw new InvalidArgumentException($label . ' 格式不正确。');
                }
                $save[$key] = $raw;
                continue;
            }
            if ($raw === '') {
                if (!empty($field['required'])) {
                    throw new InvalidArgumentException('请填写' . $label . '。');
                }
                $save[$key] = '';
                continue;
            }
            $format = (string) ($field['format'] ?? '');
            if ($type === 'url') {
                $raw = self::validateUrl($raw, $label);
            } elseif ($format === 'bucket') {
                if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/', $raw)) {
                    throw new InvalidArgumentException($label . ' 格式不正确，只能包含字母、数字、点、下划线和短横线。');
                }
            } elseif ($format === 'region') {
                if (!preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', strtolower($raw))) {
                    throw new InvalidArgumentException($label . ' 格式不正确，例如 us-east-1 或 ap-guangzhou。');
                }
                $raw = strtolower($raw);
            } elseif (strlen($raw) > 256 || preg_match('/[\x00-\x1F\x7F]/', $raw)) {
                throw new InvalidArgumentException($label . ' 格式不正确。');
            }
            $save[$key] = $raw;
        }
        return $save;
    }

    public static function cloudKey(string $relativePath): string
    {
        $key = ltrim(str_replace('\\', '/', $relativePath), '/');
        $prefix = self::prefix();
        return $prefix !== '' ? $prefix . '/' . $key : $key;
    }

    /**
     * 把本地 staging 目录中处理好的图片写入当前存储后端。
     *
     * @param array<string,mixed> $meta ImageProcessor::process 返回的元数据
     * @return array{storage_driver:string,storage_path:string,thumb_path:?string}
     * @throws UploadException 云存储上传失败时抛出
     */
    public static function storeProcessed(array $meta, string $stagingRoot): array
    {
        $driverId = self::activeDriverId();
        $storageRel = (string) ($meta['storage_path'] ?? '');
        $thumbRel = !empty($meta['thumb_path']) ? (string) $meta['thumb_path'] : null;
        if ($driverId === 'local') {
            return [
                'storage_driver' => 'local',
                'storage_path' => $storageRel,
                'thumb_path' => $thumbRel,
            ];
        }

        try {
            $driver = self::driver($driverId);
        } catch (Throwable $e) {
            throw new UploadException('上传到云存储失败：' . mb_substr($e->getMessage(), 0, 200, 'UTF-8'));
        }

        $root = rtrim($stagingRoot, '/\\');
        $key = self::cloudKey($storageRel);
        $thumbKey = null;
        if ($thumbRel !== null) {
            $thumbKey = $thumbRel === $storageRel ? $key : self::cloudKey($thumbRel);
        }
        $uploaded = [];
        try {
            $driver->put($key, $root . '/' . $storageRel, (string) ($meta['mime'] ?? 'application/octet-stream'));
            $uploaded[] = $key;
            if ($thumbKey !== null && $thumbKey !== $key) {
                $thumbAbs = $root . '/' . $thumbRel;
                $thumbExt = strtolower(pathinfo($thumbAbs, PATHINFO_EXTENSION));
                $driver->put($thumbKey, $thumbAbs, ImageProcessor::mimeForExt($thumbExt));
                $uploaded[] = $thumbKey;
            }
        } catch (Throwable $e) {
            foreach ($uploaded as $objectKey) {
                try {
                    $driver->delete($objectKey);
                } catch (Throwable) {
                    // 回滚尽力而为，不覆盖原始错误。
                }
            }
            app_log('cloud storage upload failed', [
                'driver' => $driverId,
                'key' => $key,
                'error' => $e->getMessage(),
            ]);
            throw new UploadException('上传到云存储失败：' . mb_substr($e->getMessage(), 0, 200, 'UTF-8'));
        }

        return [
            'storage_driver' => $driverId,
            'storage_path' => $key,
            'thumb_path' => $thumbKey,
        ];
    }

    /**
     * 根据图片记录所属驱动删除原图与缩略图；删除失败只记录日志。
     */
    public static function deleteRow(array $row): void
    {
        $driverId = (string) ($row['storage_driver'] ?? 'local');
        if ($driverId === '' || $driverId === 'local') {
            ImageProcessor::deleteStored(
                isset($row['storage_path']) ? (string) $row['storage_path'] : null,
                isset($row['thumb_path']) ? (string) $row['thumb_path'] : null
            );
            return;
        }
        if (!isset(self::PROVIDERS[$driverId])) {
            app_log('cloud storage delete skipped: unknown driver', ['driver' => $driverId]);
            return;
        }
        $keys = array_values(array_unique(array_filter([
            (string) ($row['storage_path'] ?? ''),
            (string) ($row['thumb_path'] ?? ''),
        ], static fn (string $value): bool => $value !== '')));
        if ($keys === []) {
            return;
        }
        try {
            $driver = self::driver($driverId);
        } catch (Throwable $e) {
            app_log('cloud storage delete skipped', ['driver' => $driverId, 'error' => $e->getMessage()]);
            return;
        }
        foreach ($keys as $key) {
            try {
                $driver->delete($key);
            } catch (Throwable $e) {
                app_log('cloud storage delete failed', [
                    'driver' => $driverId,
                    'key' => $key,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public static function publicUrl(string $driverId, string $key): string
    {
        $key = ltrim($key, '/');
        if ($key === '') {
            return '';
        }
        if ($driverId === '' || $driverId === 'local') {
            return base_url() . '/uploads/' . $key;
        }
        try {
            return self::driver($driverId)->publicUrl($key);
        } catch (Throwable $e) {
            app_log('cloud storage public url failed', ['driver' => $driverId, 'error' => $e->getMessage()]);
            return base_url() . '/uploads/' . $key;
        }
    }

    public static function testActive(): string
    {
        $driverId = self::activeDriverId();
        self::driver($driverId)->test();
        return self::label($driverId);
    }

    private static function validateUrl(string $url, string $label): string
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException($label . ' 格式不正确，请填写完整的 http(s) 地址。');
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new InvalidArgumentException($label . ' 格式不正确。');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException($label . ' 必须以 http:// 或 https:// 开头并包含主机名。');
        }
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException($label . ' 不能包含查询参数、锚点或账号信息。');
        }
        $localHost = $host === 'localhost' || $host === '127.0.0.1' || $host === '::1' || $host === '[::1]';
        if ($scheme !== 'https' && !$localHost) {
            throw new InvalidArgumentException($label . ' 必须使用 HTTPS（本机地址除外）。');
        }
        if (strlen($url) > 500) {
            throw new InvalidArgumentException($label . ' 过长。');
        }
        return rtrim($url, '/');
    }
}
