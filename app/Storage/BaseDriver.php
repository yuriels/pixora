<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

abstract class BaseDriver implements StorageDriver
{
    /**
     * @param array<string,mixed> $config
     */
    public function __construct(protected array $config)
    {
    }

    public function test(): void
    {
        $key = 'pixora-connection-test/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.txt';
        $tmp = tempnam(sys_get_temp_dir(), 'pixora-storage-');
        if ($tmp === false) {
            throw new RuntimeException('无法创建临时测试文件。');
        }
        $written = @file_put_contents($tmp, 'Pixora storage connection test ' . date('c') . "\n");
        if ($written === false) {
            @unlink($tmp);
            throw new RuntimeException('无法写入临时测试文件。');
        }
        try {
            $this->put($key, $tmp, 'text/plain');
        } finally {
            @unlink($tmp);
        }
        try {
            $this->delete($key);
        } catch (\Throwable) {
            // 测试对象删除失败不影响上传测试结论，残留文件很小。
        }
    }

    protected function need(string $key, string $label): string
    {
        $value = trim((string) ($this->config[$key] ?? ''));
        if ($value === '') {
            throw new RuntimeException($label . ' 未配置。');
        }
        return $value;
    }

    protected function fail(string $message): never
    {
        throw new RuntimeException($message);
    }

    protected static function encodePath(string $key): string
    {
        $key = ltrim(str_replace('\\', '/', $key), '/');
        if ($key === '') {
            return '';
        }
        $segments = array_map(static fn (string $segment): string => rawurlencode($segment), explode('/', $key));
        return implode('/', $segments);
    }

    protected static function joinUrl(string $base, string $path): string
    {
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }

    protected static function isLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        return $host === 'localhost' || $host === '127.0.0.1' || $host === '::1';
    }

    /**
     * @return array{scheme:string,host:string,port:?int,host_port:string,path:string}
     */
    protected static function endpointParts(string $url): array
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('Endpoint 地址格式不正确。');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Endpoint 必须以 http:// 或 https:// 开头并包含主机名。');
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $hostPort = $host . ($port !== null ? ':' . $port : '');
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        return [
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port,
            'host_port' => $hostPort,
            'path' => $path,
        ];
    }
}
