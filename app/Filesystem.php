<?php
declare(strict_types=1);

namespace Pixora;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class Filesystem
{
    public static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建目录：' . $dir);
        }
    }

    public static function deleteTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $items = @scandir($path);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                self::deleteTree($path . '/' . $item);
            }
        }
        @rmdir($path);
    }

    /**
     * 递归复制目录。$skip 接收相对源目录的路径（使用 "/" 分隔），返回 true 表示跳过。
     */
    public static function copyTree(string $source, string $target, ?callable $skip = null): int
    {
        if (!is_dir($source)) {
            return 0;
        }
        self::ensureDir($target);
        $count = 0;
        $source = rtrim(str_replace('\\', '/', $source), '/');
        $target = rtrim(str_replace('\\', '/', $target), '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $full = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($full, strlen($source)), '/');
            if ($skip !== null && $skip($relative)) {
                continue;
            }
            $destination = $target . '/' . $relative;
            if ($item->isLink()) {
                throw new RuntimeException('不允许复制符号链接：' . $relative);
            }
            if ($item->isDir()) {
                self::ensureDir($destination);
                continue;
            }
            self::ensureDir(dirname($destination));
            if (!@copy($full, $destination)) {
                throw new RuntimeException('无法写入文件：' . $destination);
            }
            $count++;
        }
        return $count;
    }

    public static function copyFile(string $source, string $target): void
    {
        self::ensureDir(dirname($target));
        if (!@copy($source, $target)) {
            throw new RuntimeException('无法写入文件：' . $target);
        }
    }

    public static function isWritablePath(string $path): bool
    {
        if (file_exists($path)) {
            return is_writable($path);
        }
        $parent = dirname($path);
        while ($parent !== '' && !file_exists($parent)) {
            $next = dirname($parent);
            if ($next === $parent) {
                break;
            }
            $parent = $next;
        }
        return is_dir($parent) && is_writable($parent);
    }

    public static function uniqueDir(string $parent, string $prefix): string
    {
        self::ensureDir($parent);
        for ($i = 0; $i < 5; $i++) {
            $dir = rtrim($parent, '/\\') . '/' . $prefix . bin2hex(random_bytes(6));
            if (@mkdir($dir, 0755)) {
                return $dir;
            }
        }
        throw new RuntimeException('无法在数据目录创建临时文件夹，请检查目录权限。');
    }
}
