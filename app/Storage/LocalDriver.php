<?php
declare(strict_types=1);

namespace Pixora\Storage;

use Pixora\ImageProcessor;
use RuntimeException;

final class LocalDriver implements StorageDriver
{
    public function __construct(private array $config = [])
    {
    }

    public function id(): string
    {
        return 'local';
    }

    public function label(): string
    {
        return '本地存储';
    }

    public function put(string $key, string $localFile, string $mime): void
    {
        $key = ltrim(str_replace('\\', '/', $key), '/');
        if ($key === '' || str_contains($key, '..')) {
            throw new RuntimeException('本地存储对象键不合法。');
        }
        $target = PUBLIC_PATH . '/uploads/' . $key;
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建本地存储目录，请检查 public/uploads/ 的写权限。');
        }
        if (!@copy($localFile, $target)) {
            throw new RuntimeException('无法写入本地存储，请检查 public/uploads/ 的写权限。');
        }
    }

    public function delete(string $key): bool
    {
        ImageProcessor::deleteStored($key);
        return true;
    }

    public function publicUrl(string $key): string
    {
        return base_url() . '/uploads/' . ltrim($key, '/');
    }

    public function test(): void
    {
        $dir = PUBLIC_PATH . '/uploads';
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new RuntimeException('public/uploads/ 不存在或不可写，请检查目录权限。');
        }
    }
}
