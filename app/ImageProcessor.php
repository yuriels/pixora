<?php
declare(strict_types=1);

namespace Pixora;

use GdImage;
use Throwable;

final class ImageProcessor
{
    public const MAX_PIXELS = 40_000_000;
    public const MAX_EDGE = 12000;

    private const MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/pjpeg' => 'jpg',
        'image/png' => 'png',
        'image/x-png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    private const TYPE_MAP = [
        'jpg' => IMAGETYPE_JPEG,
        'png' => IMAGETYPE_PNG,
        'webp' => IMAGETYPE_WEBP,
        'gif' => IMAGETYPE_GIF,
    ];

    public static function supported(): array
    {
        $formats = [];
        if (function_exists('imagecreatefromjpeg') && function_exists('imagejpeg')) {
            $formats[] = 'jpg';
        }
        if (function_exists('imagecreatefrompng') && function_exists('imagepng')) {
            $formats[] = 'png';
        }
        if (function_exists('imagecreatefromwebp') && function_exists('imagewebp')) {
            $formats[] = 'webp';
        }
        if (function_exists('imagecreatefromgif') && function_exists('imagegif')) {
            $formats[] = 'gif';
        }
        return $formats;
    }

    /**
     * 校验、处理并落盘一张图片，返回可直接写入 images 表的字段。
     *
     * @param array{max_bytes:int, allowed_formats:array<int,string>, thumb_edge:int} $options
     * @return array<string,mixed>
     */
    public static function process(string $tmpPath, string $originalName, array $options, string $uploadRoot): array
    {
        $cleanup = [];
        try {
            return self::doProcess($tmpPath, $originalName, $options, $uploadRoot, $cleanup);
        } catch (UploadException $e) {
            self::cleanup($cleanup, $uploadRoot);
            throw $e;
        } catch (Throwable $e) {
            self::cleanup($cleanup, $uploadRoot);
            app_log('image process failed', ['message' => $e->getMessage(), 'file' => $e->getFile() . ':' . $e->getLine()]);
            throw new UploadException('图片处理失败，文件可能已损坏或格式不受支持。');
        }
    }

    private static function doProcess(string $tmpPath, string $originalName, array $options, string $uploadRoot, array &$cleanup): array
    {
        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new UploadException('没有收到有效的上传文件。');
        }
        $size = (int) filesize($tmpPath);
        $maxBytes = (int) ($options['max_bytes'] ?? 10 * 1024 * 1024);
        if ($size <= 0) {
            throw new UploadException('文件内容为空。');
        }
        if ($size > $maxBytes) {
            throw new UploadException('文件超过站点允许的大小（最大 ' . format_bytes($maxBytes) . '）。');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string) $finfo->file($tmpPath));
        $ext = self::MIME_MAP[$mime] ?? null;
        if ($ext === null || !in_array($ext, self::supported(), true)) {
            throw new UploadException('不支持的文件类型，仅支持 JPG、PNG、WebP、GIF 图片。');
        }

        $info = @getimagesize($tmpPath);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw new UploadException('文件不是有效的图片，或图片已损坏。');
        }
        if (($info[2] ?? null) !== self::TYPE_MAP[$ext]) {
            throw new UploadException('文件内容与图片格式不匹配，已拒绝上传。');
        }
        $allowed = array_values(array_intersect((array) ($options['allowed_formats'] ?? []), self::supported()));
        if (!in_array($ext, $allowed, true)) {
            throw new UploadException('当前站点未开启 ' . strtoupper($ext) . ' 格式上传。');
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 1 || $height < 1 || $width > self::MAX_EDGE || $height > self::MAX_EDGE || ($width * $height) > self::MAX_PIXELS) {
            throw new UploadException('图片分辨率过大（上限 4000 万像素、单边 12000 像素）。');
        }

        @ini_set('memory_limit', '256M');

        $edge = max(160, min(1600, (int) ($options['thumb_edge'] ?? 640)));
        $bytes = (string) file_get_contents($tmpPath);
        $extracted = self::extractOriginalName($originalName, $ext);
        $relativeDir = 'i/' . date('Y/m');
        $absoluteDir = rtrim($uploadRoot, '/\\') . '/' . $relativeDir;
        if (!is_dir($absoluteDir) && !@mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
            throw new UploadException('无法创建图片存储目录，请检查 public/uploads/ 的写权限。');
        }
        if (!is_file($absoluteDir . '/index.html')) {
            @file_put_contents($absoluteDir . '/index.html', '');
        }
        $base = bin2hex(random_bytes(10));
        $storageRel = $relativeDir . '/' . $base . '.' . $ext;
        $storageAbs = rtrim($uploadRoot, '/\\') . '/' . $storageRel;

        $animated = self::isAnimated($ext, $bytes);
        unset($bytes);
        // GIF 统一保留原始字节，避免重编码破坏透明色或动画帧；它已经通过 MIME 与文件头双重校验。
        $preserveOriginal = $animated || $ext === 'gif';

        $thumbRel = null;
        $thumbSize = 0;
        $thumbWidth = 0;
        $thumbHeight = 0;

        if ($preserveOriginal) {
            if (!@copy($tmpPath, $storageAbs)) {
                throw new UploadException('图片保存失败，请检查 public/uploads/ 的写权限。');
            }
            $cleanup[] = $storageRel;
            $frame = self::decode($ext, $storageAbs);
            if ($frame !== false) {
                if (!imageistruecolor($frame)) {
                    imagepalettetotruecolor($frame);
                }
                $thumbRel = $relativeDir . '/' . $base . '_thumb.' . self::thumbExtension();
                $thumbAbs = rtrim($uploadRoot, '/\\') . '/' . $thumbRel;
                $thumb = self::makeThumbnail($frame, $thumbAbs, $edge);
                imagedestroy($frame);
                if ($thumb !== null) {
                    $cleanup[] = $thumbRel;
                    [$thumbWidth, $thumbHeight, $thumbSize] = $thumb;
                } else {
                    $thumbRel = null;
                }
            }
        } else {
            $image = self::decode($ext, $tmpPath);
            if ($image === false) {
                throw new UploadException('图片无法解码，文件可能已损坏。');
            }
            $image = self::applyOrientation($image, $ext, $tmpPath);
            if (!imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            if ($ext === 'png' || $ext === 'webp') {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }
            $width = imagesx($image);
            $height = imagesy($image);
            if (!self::saveImage($image, $ext, $storageAbs)) {
                imagedestroy($image);
                throw new UploadException('图片保存失败，请检查 public/uploads/ 的写权限。');
            }
            $cleanup[] = $storageRel;

            if (max($width, $height) <= $edge) {
                $thumbRel = $storageRel;
                $thumbWidth = $width;
                $thumbHeight = $height;
                $thumbSize = 0;
            } else {
                $thumbName = $relativeDir . '/' . $base . '_thumb.' . self::thumbExtension();
                $thumbAbs = rtrim($uploadRoot, '/\\') . '/' . $thumbName;
                $thumb = self::makeThumbnail($image, $thumbAbs, $edge);
                if ($thumb !== null) {
                    $thumbRel = $thumbName;
                    $cleanup[] = $thumbName;
                    [$thumbWidth, $thumbHeight, $thumbSize] = $thumb;
                }
            }
            imagedestroy($image);
        }

        clearstatcache(true, $storageAbs);
        return [
            'filename' => $base . '.' . $ext,
            'original_name' => $extracted,
            'storage_path' => $storageRel,
            'thumb_path' => $thumbRel,
            'mime' => self::mimeForExt($ext),
            'ext' => $ext,
            'size' => (int) filesize($storageAbs),
            'width' => $width,
            'height' => $height,
            'thumb_size' => $thumbSize,
            'thumb_width' => $thumbWidth,
            'thumb_height' => $thumbHeight,
            'sha256' => (string) hash_file('sha256', $storageAbs),
            'is_animated' => $animated ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    public static function mimeForExt(string $ext): string
    {
        return match ($ext) {
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'application/octet-stream',
        };
    }

    public static function deleteStored(?string $storageRel, ?string $thumbRel = null, ?string $root = null): void
    {
        $root = rtrim($root ?? (PUBLIC_PATH . '/uploads'), '/\\');
        $paths = array_unique(array_filter([$storageRel, $thumbRel]));
        foreach ($paths as $rel) {
            $rel = ltrim((string) $rel, '/');
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }
            $abs = $root . '/' . $rel;
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }

    private static function cleanup(array $cleanup, string $uploadRoot): void
    {
        $root = rtrim($uploadRoot, '/\\');
        foreach ($cleanup as $rel) {
            $abs = $root . '/' . ltrim($rel, '/');
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }

    private static function decode(string $ext, string $path): GdImage|false
    {
        return match ($ext) {
            'jpg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            'webp' => @imagecreatefromwebp($path),
            'gif' => @imagecreatefromgif($path),
            default => false,
        };
    }

    public static function applyOrientation(GdImage $image, string $ext, string $path): GdImage
    {
        if ($ext !== 'jpg' || !function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        if ($orientation <= 1 || $orientation > 8) {
            return $image;
        }
        try {
            $rotated = null;
            switch ($orientation) {
                case 2:
                    imageflip($image, IMG_FLIP_HORIZONTAL);
                    break;
                case 3:
                    $rotated = imagerotate($image, 180, 0);
                    break;
                case 4:
                    imageflip($image, IMG_FLIP_VERTICAL);
                    break;
                case 5:
                    imageflip($image, IMG_FLIP_HORIZONTAL);
                    $rotated = imagerotate($image, 90, 0);
                    break;
                case 6:
                    $rotated = imagerotate($image, -90, 0);
                    break;
                case 7:
                    $rotated = imagerotate($image, 90, 0);
                    imageflip($rotated, IMG_FLIP_HORIZONTAL);
                    break;
                case 8:
                    $rotated = imagerotate($image, 90, 0);
                    break;
            }
            if ($rotated instanceof GdImage) {
                imagedestroy($image);
                return $rotated;
            }
        } catch (Throwable) {
            // 方向信息异常时保留原方向，不阻断上传。
        }
        return $image;
    }

    private static function saveImage(GdImage $image, string $ext, string $destination): bool
    {
        return match ($ext) {
            'jpg' => @imagejpeg($image, $destination, 86),
            'png' => @imagepng($image, $destination, 6),
            'webp' => @imagewebp($image, $destination, 86),
            'gif' => @imagegif($image, $destination),
            default => false,
        };
    }

    private static function thumbExtension(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'jpg';
    }

    /**
     * @return array{0:int,1:int,2:int}|null [宽, 高, 字节数]
     */
    private static function makeThumbnail(GdImage $source, string $destination, int $edge): ?array
    {
        $width = imagesx($source);
        $height = imagesy($source);
        if ($width < 1 || $height < 1) {
            return null;
        }
        if (!imageistruecolor($source)) {
            imagepalettetotruecolor($source);
        }
        $scale = min(1.0, $edge / max($width, $height));
        $thumbWidth = max(1, (int) round($width * $scale));
        $thumbHeight = max(1, (int) round($height * $scale));
        $thumb = imagecreatetruecolor($thumbWidth, $thumbHeight);
        if ($thumb === false) {
            return null;
        }
        $useWebp = function_exists('imagewebp');
        if ($useWebp) {
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            $fill = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
        } else {
            $fill = imagecolorallocate($thumb, 255, 255, 255);
        }
        imagefilledrectangle($thumb, 0, 0, $thumbWidth, $thumbHeight, $fill);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);
        $ok = $useWebp ? @imagewebp($thumb, $destination, 82) : @imagejpeg($thumb, $destination, 82);
        imagedestroy($thumb);
        if (!$ok) {
            return null;
        }
        clearstatcache(true, $destination);
        return [$thumbWidth, $thumbHeight, (int) filesize($destination)];
    }

    private static function isAnimated(string $ext, string $bytes): bool
    {
        return match ($ext) {
            'gif' => self::isAnimatedGif($bytes),
            'webp' => self::isAnimatedWebp($bytes),
            default => false,
        };
    }

    private static function isAnimatedGif(string $data): bool
    {
        $length = strlen($data);
        if ($length < 13) {
            return false;
        }
        $signature = substr($data, 0, 6);
        if ($signature !== 'GIF87a' && $signature !== 'GIF89a') {
            return false;
        }
        $packed = ord($data[10]);
        $pos = 13;
        if ($packed & 0x80) {
            $pos += 3 * (1 << (($packed & 0x07) + 1));
        }
        $frames = 0;
        while ($pos < $length) {
            $marker = ord($data[$pos]);
            if ($marker === 0x3B) {
                break;
            }
            if ($marker === 0x21) {
                $pos += 2;
                $pos = self::skipGifSubBlocks($data, $pos);
            } elseif ($marker === 0x2C) {
                $frames++;
                if ($frames > 1) {
                    return true;
                }
                if ($pos + 10 > $length) {
                    return false;
                }
                $descPacked = ord($data[$pos + 9]);
                $pos += 10;
                if ($descPacked & 0x80) {
                    $pos += 3 * (1 << (($descPacked & 0x07) + 1));
                }
                $pos += 1; // LZW minimum code size
                $pos = self::skipGifSubBlocks($data, $pos);
            } else {
                return false;
            }
        }
        return false;
    }

    private static function skipGifSubBlocks(string $data, int $pos): int
    {
        $length = strlen($data);
        while ($pos < $length) {
            $size = ord($data[$pos]);
            $pos++;
            if ($size === 0) {
                return $pos;
            }
            $pos += $size;
        }
        return $pos;
    }

    private static function isAnimatedWebp(string $data): bool
    {
        $length = strlen($data);
        if ($length < 16 || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') {
            return false;
        }
        $pos = 12;
        $frames = 0;
        while ($pos + 8 <= $length) {
            $fourcc = substr($data, $pos, 4);
            $size = unpack('V', substr($data, $pos + 4, 4))[1] ?? 0;
            $pos += 8;
            if ($fourcc === 'ANIM') {
                return true;
            }
            if ($fourcc === 'ANMF') {
                $frames++;
                if ($frames > 1) {
                    return true;
                }
            }
            $pos += $size + ($size & 1);
        }
        return false;
    }

    private static function extractOriginalName(string $name, string $ext): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        if (!mb_check_encoding($name, 'UTF-8')) {
            $name = mb_convert_encoding($name, 'UTF-8', 'UTF-8');
        }
        $name = trim($name);
        if ($name === '') {
            $name = 'image.' . $ext;
        }
        return mb_substr($name, 0, 180, 'UTF-8');
    }
}
