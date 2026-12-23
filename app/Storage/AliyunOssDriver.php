<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

final class AliyunOssDriver extends BaseDriver
{
    public function id(): string
    {
        return 'aliyun';
    }

    public function label(): string
    {
        return '阿里云 OSS';
    }

    public function put(string $key, string $localFile, string $mime): void
    {
        $key = ltrim($key, '/');
        $url = $this->objectUrl($key);
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $resource = '/' . $this->bucket() . '/' . $key;
        $stringToSign = "PUT\n\n{$mime}\n{$date}\n{$resource}";
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $this->secret(), true));
        $response = StorageHttp::request('PUT', $url, [
            'Date: ' . $date,
            'Content-Type: ' . $mime,
            'Authorization: OSS ' . $this->accessKey() . ':' . $signature,
        ], null, $localFile);
        if (!in_array($response['status'], [200, 201, 204], true)) {
            throw new RuntimeException(StorageHttp::errorMessage($response, 'OSS 上传失败'));
        }
    }

    public function delete(string $key): bool
    {
        $key = ltrim($key, '/');
        $url = $this->objectUrl($key);
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $resource = '/' . $this->bucket() . '/' . $key;
        $stringToSign = "DELETE\n\n\n{$date}\n{$resource}";
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $this->secret(), true));
        $response = StorageHttp::request('DELETE', $url, [
            'Date: ' . $date,
            'Authorization: OSS ' . $this->accessKey() . ':' . $signature,
        ]);
        if (in_array($response['status'], [200, 204, 404], true)) {
            return true;
        }
        throw new RuntimeException(StorageHttp::errorMessage($response, 'OSS 删除失败'));
    }

    public function publicUrl(string $key): string
    {
        $key = ltrim($key, '/');
        $domain = trim((string) ($this->config['domain'] ?? ''));
        if ($domain !== '') {
            return self::joinUrl($domain, self::encodePath($key));
        }
        $endpoint = $this->endpointParts(rtrim($this->need('endpoint', 'Endpoint'), '/'));
        if (self::isLocalHost($endpoint['host'])) {
            $base = $endpoint['scheme'] . '://' . $endpoint['host_port'] . $endpoint['path'];
            return $base . '/' . rawurlencode($this->bucket()) . '/' . self::encodePath($key);
        }
        $host = $this->bucket() . '.' . $endpoint['host'];
        return $endpoint['scheme'] . '://' . $host . $endpoint['path'] . '/' . self::encodePath($key);
    }

    public function test(): void
    {
        parent::test();
    }

    private function objectUrl(string $key): string
    {
        $endpoint = self::endpointParts(rtrim($this->need('endpoint', 'Endpoint'), '/'));
        $keyPath = self::encodePath($key);
        if (self::isLocalHost($endpoint['host'])) {
            $base = $endpoint['scheme'] . '://' . $endpoint['host_port'] . $endpoint['path'];
            return $base . '/' . rawurlencode($this->bucket()) . '/' . $keyPath;
        }
        $host = str_starts_with($endpoint['host'], $this->bucket() . '.')
            ? $endpoint['host']
            : $this->bucket() . '.' . $endpoint['host'];
        $port = $endpoint['port'] !== null ? ':' . $endpoint['port'] : '';
        return $endpoint['scheme'] . '://' . $host . $port . $endpoint['path'] . '/' . $keyPath;
    }

    private function accessKey(): string
    {
        return $this->need('access_key_id', 'AccessKey ID');
    }

    private function secret(): string
    {
        return $this->need('access_key_secret', 'AccessKey Secret');
    }

    private function bucket(): string
    {
        return $this->need('bucket', 'Bucket');
    }
}
