<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

final class S3Driver extends BaseDriver
{
    public function id(): string
    {
        return 's3';
    }

    public function label(): string
    {
        return 'S3 兼容存储';
    }

    public function put(string $key, string $localFile, string $mime): void
    {
        $payloadHash = hash_file('sha256', $localFile);
        if ($payloadHash === false) {
            throw new RuntimeException('无法读取本地文件以计算校验值。');
        }
        [$url, $host, $path] = $this->objectTarget(ltrim($key, '/'));
        $headers = $this->signedHeaders('PUT', $host, $path, $payloadHash);
        $headers[] = 'Content-Type: ' . $mime;
        $response = StorageHttp::request('PUT', $url, $headers, null, $localFile);
        if (!in_array($response['status'], [200, 201, 204], true)) {
            throw new RuntimeException(StorageHttp::errorMessage($response, 'S3 上传失败'));
        }
    }

    public function delete(string $key): bool
    {
        $payloadHash = hash('sha256', '');
        [$url, $host, $path] = $this->objectTarget(ltrim($key, '/'));
        $headers = $this->signedHeaders('DELETE', $host, $path, $payloadHash);
        $response = StorageHttp::request('DELETE', $url, $headers);
        if (in_array($response['status'], [200, 202, 204, 404], true)) {
            return true;
        }
        throw new RuntimeException(StorageHttp::errorMessage($response, 'S3 删除失败'));
    }

    public function publicUrl(string $key): string
    {
        $key = ltrim($key, '/');
        $domain = trim((string) ($this->config['domain'] ?? ''));
        if ($domain !== '') {
            return self::joinUrl($domain, self::encodePath($key));
        }
        $endpoint = $this->endpointParts(rtrim($this->need('endpoint', 'Endpoint'), '/'));
        $keyPath = self::encodePath($key);
        if ($this->pathStyle()) {
            $host = $endpoint['host_port'];
            return $endpoint['scheme'] . '://' . $host . $endpoint['path'] . '/' . rawurlencode($this->bucket()) . '/' . $keyPath;
        }
        $bucket = $this->bucket();
        $host = str_starts_with($endpoint['host'], $bucket . '.')
            ? $endpoint['host']
            : $bucket . '.' . $endpoint['host'];
        if ($endpoint['port'] !== null) {
            $host .= ':' . $endpoint['port'];
        }
        return $endpoint['scheme'] . '://' . $host . $endpoint['path'] . '/' . $keyPath;
    }

    /**
     * @return array{0:string,1:string,2:string} [URL, Host 头, 规范化 URI 路径]
     */
    private function objectTarget(string $key): array
    {
        $endpoint = self::endpointParts(rtrim($this->need('endpoint', 'Endpoint'), '/'));
        $keyPath = self::encodePath($key);
        $bucket = $this->bucket();
        if ($this->pathStyle()) {
            $host = $endpoint['host_port'];
            $path = $endpoint['path'] . '/' . rawurlencode($bucket) . '/' . $keyPath;
            return [$endpoint['scheme'] . '://' . $host . $path, $host, $path];
        }
        $host = str_starts_with($endpoint['host'], $bucket . '.')
            ? $endpoint['host']
            : $bucket . '.' . $endpoint['host'];
        if ($endpoint['port'] !== null) {
            $host .= ':' . $endpoint['port'];
        }
        $path = $endpoint['path'] . '/' . $keyPath;
        return [$endpoint['scheme'] . '://' . $host . $path, $host, $path];
    }

    /**
     * @return array<int,string>
     */
    private function signedHeaders(string $method, string $host, string $path, string $payloadHash): array
    {
        $accessKey = $this->need('access_key', 'AccessKey');
        $secretKey = $this->need('secret_key', 'SecretKey');
        $region = trim((string) ($this->config['region'] ?? '')) ?: 'us-east-1';
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $amzDate = $now->format('Ymd\THis\Z');
        $dateStamp = $now->format('Ymd');

        $canonicalHeaders = "host:{$host}\n"
            . "x-amz-content-sha256:{$payloadHash}\n"
            . "x-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalRequest = strtoupper($method) . "\n"
            . $path . "\n"
            . '' . "\n"
            . $canonicalHeaders . "\n"
            . $signedHeaders . "\n"
            . $payloadHash;
        $scope = $dateStamp . '/' . $region . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n"
            . $amzDate . "\n"
            . $scope . "\n"
            . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $secretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);
        $authorization = 'AWS4-HMAC-SHA256 Credential=' . $accessKey . '/' . $scope
            . ', SignedHeaders=' . $signedHeaders
            . ', Signature=' . $signature;

        return [
            'Host: ' . $host,
            'x-amz-date: ' . $amzDate,
            'x-amz-content-sha256: ' . $payloadHash,
            'Authorization: ' . $authorization,
        ];
    }

    private function pathStyle(): bool
    {
        return in_array(strtolower((string) ($this->config['path_style'] ?? '0')), ['1', 'true', 'on', 'yes'], true);
    }

    private function bucket(): string
    {
        return $this->need('bucket', 'Bucket');
    }
}
