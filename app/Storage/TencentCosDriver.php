<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

final class TencentCosDriver extends BaseDriver
{
    public function id(): string
    {
        return 'tencent';
    }

    public function label(): string
    {
        return '腾讯云 COS';
    }

    public function put(string $key, string $localFile, string $mime): void
    {
        [$url, $host, $path] = $this->objectTarget(ltrim($key, '/'));
        $headers = [
            'Host: ' . $host,
            'Content-Type: ' . $mime,
            'Authorization: ' . $this->authorization('put', $path, $host),
        ];
        $response = StorageHttp::request('PUT', $url, $headers, null, $localFile);
        if (!in_array($response['status'], [200, 201, 204], true)) {
            throw new RuntimeException(StorageHttp::errorMessage($response, 'COS 上传失败'));
        }
    }

    public function delete(string $key): bool
    {
        [$url, $host, $path] = $this->objectTarget(ltrim($key, '/'));
        $headers = [
            'Host: ' . $host,
            'Authorization: ' . $this->authorization('delete', $path, $host),
        ];
        $response = StorageHttp::request('DELETE', $url, $headers);
        if (in_array($response['status'], [200, 204, 404], true)) {
            return true;
        }
        throw new RuntimeException(StorageHttp::errorMessage($response, 'COS 删除失败'));
    }

    public function publicUrl(string $key): string
    {
        $key = ltrim($key, '/');
        $domain = trim((string) ($this->config['domain'] ?? ''));
        if ($domain !== '') {
            return self::joinUrl($domain, self::encodePath($key));
        }
        $endpoint = $this->endpointParts($this->endpointUrl());
        if (self::isLocalHost($endpoint['host'])) {
            $base = $endpoint['scheme'] . '://' . $endpoint['host_port'] . $endpoint['path'];
            return $base . '/' . rawurlencode($this->bucket()) . '/' . self::encodePath($key);
        }
        $host = str_starts_with($endpoint['host'], $this->bucket() . '.')
            ? $endpoint['host']
            : $this->bucket() . '.' . $endpoint['host'];
        $port = $endpoint['port'] !== null ? ':' . $endpoint['port'] : '';
        return $endpoint['scheme'] . '://' . $host . $port . $endpoint['path'] . '/' . self::encodePath($key);
    }

    private function authorization(string $method, string $path, string $host): string
    {
        $secretId = $this->need('secret_id', 'SecretId');
        $secretKey = $this->need('secret_key', 'SecretKey');
        $now = time();
        $signTime = $now . ';' . ($now + 600);
        $signKey = hash_hmac('sha1', $signTime, $secretKey);
        $headerString = 'host=' . rawurlencode($host);
        $httpString = $method . "\n" . $path . "\n" . '' . "\n" . $headerString . "\n";
        $stringToSign = "sha1\n" . $signTime . "\n" . sha1($httpString) . "\n";
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        return 'q-sign-algorithm=sha1'
            . '&q-ak=' . rawurlencode($secretId)
            . '&q-sign-time=' . $signTime
            . '&q-key-time=' . $signTime
            . '&q-header-list=host'
            . '&q-url-param-list='
            . '&q-signature=' . $signature;
    }

    /**
     * @return array{0:string,1:string,2:string} [URL, Host 头, 签名路径]
     */
    private function objectTarget(string $key): array
    {
        $endpoint = self::endpointParts($this->endpointUrl());
        $keyPath = self::encodePath($key);
        if (self::isLocalHost($endpoint['host'])) {
            $path = $endpoint['path'] . '/' . rawurlencode($this->bucket()) . '/' . $keyPath;
            $host = $endpoint['host_port'];
            return [$endpoint['scheme'] . '://' . $host . $path, $host, $path];
        }
        $bucket = $this->bucket();
        $host = str_starts_with($endpoint['host'], $bucket . '.')
            ? $endpoint['host']
            : $bucket . '.' . $endpoint['host'];
        if ($endpoint['port'] !== null) {
            $host .= ':' . $endpoint['port'];
        }
        $path = $endpoint['path'] . '/' . $keyPath;
        return [$endpoint['scheme'] . '://' . $host . $path, $host, $path];
    }

    private function bucket(): string
    {
        return $this->need('bucket', 'Bucket');
    }

    private function endpointUrl(): string
    {
        $endpoint = trim((string) ($this->config['endpoint'] ?? ''));
        if ($endpoint !== '') {
            return rtrim($endpoint, '/');
        }
        return 'https://' . $this->bucket() . '.cos.' . $this->need('region', '地域') . '.myqcloud.com';
    }
}
