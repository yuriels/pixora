<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

final class QiniuDriver extends BaseDriver
{
    public function id(): string
    {
        return 'qiniu';
    }

    public function label(): string
    {
        return '七牛云 Kodo';
    }

    public function put(string $key, string $localFile, string $mime): void
    {
        $key = ltrim($key, '/');
        $policy = json_encode([
            'scope' => $this->bucket() . ':' . $key,
            'deadline' => time() + 3600,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($policy === false) {
            throw new RuntimeException('无法生成七牛上传策略。');
        }
        $encodedPolicy = self::urlsafeBase64($policy);
        $encodedSign = self::urlsafeBase64(hash_hmac('sha1', $encodedPolicy, $this->secret(), true));
        $uploadToken = $this->accessKey() . ':' . $encodedSign . ':' . $encodedPolicy;

        $endpoint = rtrim((string) (($this->config['upload_endpoint'] ?? '') ?: 'https://upload.qiniup.com'), '/');
        $url = $endpoint . '/';
        $response = StorageHttp::request('POST', $url, [], null, null, [
            'token' => $uploadToken,
            'key' => $key,
            'file' => new \CURLFile($localFile, $mime, basename($localFile)),
        ]);
        if ($response['status'] !== 200) {
            throw new RuntimeException(StorageHttp::errorMessage($response, '七牛上传失败'));
        }
        $decoded = json_decode($response['body'], true);
        if (is_array($decoded) && isset($decoded['error']) && trim((string) $decoded['error']) !== '') {
            throw new RuntimeException('七牛上传失败：' . mb_substr(trim((string) $decoded['error']), 0, 160, 'UTF-8'));
        }
    }

    public function delete(string $key): bool
    {
        $key = ltrim($key, '/');
        $entry = self::urlsafeBase64($this->bucket() . ':' . $key);
        $api = rtrim((string) (($this->config['api_endpoint'] ?? '') ?: 'https://rs.qiniuapi.com'), '/');
        $url = $api . '/delete/' . $entry;
        $uri = parse_url($url, PHP_URL_PATH);
        $signingPath = is_string($uri) && $uri !== '' ? $uri : '/delete/' . $entry;
        $encodedSign = self::urlsafeBase64(hash_hmac('sha1', $signingPath . "\n", $this->secret(), true));
        $response = StorageHttp::request('DELETE', $url, [
            'Authorization: QBox ' . $this->accessKey() . ':' . $encodedSign,
        ]);
        if (in_array($response['status'], [200, 204, 404, 612], true)) {
            return true;
        }
        $decoded = json_decode($response['body'], true);
        if (is_array($decoded) && (int) ($decoded['error_code'] ?? $decoded['code'] ?? 0) === 612) {
            return true;
        }
        throw new RuntimeException(StorageHttp::errorMessage($response, '七牛删除失败'));
    }

    public function publicUrl(string $key): string
    {
        $domain = rtrim($this->need('domain', '访问域名'), '/');
        return self::joinUrl($domain, self::encodePath(ltrim($key, '/')));
    }

    private function accessKey(): string
    {
        return $this->need('access_key', 'AccessKey');
    }

    private function secret(): string
    {
        return $this->need('secret_key', 'SecretKey');
    }

    private function bucket(): string
    {
        return $this->need('bucket', 'Bucket');
    }

    private static function urlsafeBase64(string $data): string
    {
        return str_replace(['+', '/'], ['-', '_'], base64_encode($data));
    }
}
