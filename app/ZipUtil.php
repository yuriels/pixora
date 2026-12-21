<?php
declare(strict_types=1);

namespace Pixora;

use RuntimeException;
use ZipArchive;

final class ZipUtil
{
    public const MAX_FILES = 6000;
    public const MAX_UNCOMPRESSED_BYTES = 314572800; // 300 MB

    public static function available(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /**
     * 只解压通过路径与大小检查的 ZIP，拒绝绝对路径、目录穿越、符号链接与超大压缩包。
     */
    public static function extractSafely(string $zipPath, string $destination, int $maxFiles = self::MAX_FILES, int $maxBytes = self::MAX_UNCOMPRESSED_BYTES): int
    {
        if (!self::available()) {
            throw new RuntimeException('当前 PHP 未启用 ZipArchive 扩展，无法处理压缩包。');
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('无法打开压缩包，文件可能已损坏。');
        }
        try {
            $total = $zip->numFiles;
            if ($total > $maxFiles) {
                throw new RuntimeException('压缩包内文件数量过多，已中止。');
            }
            $bytes = 0;
            for ($i = 0; $i < $total; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat) || empty($stat['name'])) {
                    continue;
                }
                $name = (string) $stat['name'];
                if (str_contains($name, "\0") || str_contains($name, '\\')) {
                    throw new RuntimeException('压缩包包含不安全的文件路径。');
                }
                $trimmed = rtrim($name, '/');
                if ($trimmed === '' || str_starts_with($name, '/') || preg_match('~^[A-Za-z]:~', $name)) {
                    throw new RuntimeException('压缩包包含绝对路径条目。');
                }
                foreach (explode('/', $trimmed) as $segment) {
                    if ($segment === '..') {
                        throw new RuntimeException('压缩包包含目录穿越路径。');
                    }
                }
                if (str_starts_with($name, '__MACOSX/')) {
                    continue;
                }
                $opsys = 0;
                $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                    $mode = ($attr >> 16) & 0170000;
                    if ($mode === 0120000) {
                        throw new RuntimeException('压缩包包含符号链接，已拒绝解压。');
                    }
                }
                $size = (int) ($stat['size'] ?? 0);
                $bytes += max(0, $size);
                if ($bytes > $maxBytes) {
                    throw new RuntimeException('压缩包解压后体积过大，已中止。');
                }
            }

            Filesystem::ensureDir($destination);
            $ok = $zip->extractTo($destination);
            if (!$ok) {
                throw new RuntimeException('解压压缩包失败，请检查目录权限。');
            }
            return $total;
        } finally {
            $zip->close();
        }
    }

    public static function readEntry(string $zipPath, string $entry): ?string
    {
        if (!self::available()) {
            return null;
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return null;
        }
        try {
            $content = $zip->getFromName($entry);
            return is_string($content) ? $content : null;
        } finally {
            $zip->close();
        }
    }
}
