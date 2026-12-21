<?php
declare(strict_types=1);

namespace Pixora;

use GdImage;
use Throwable;

/**
 * 用户头像：校验上传图片，居中裁剪为正方形并输出为 256×256 的 WebP（无 WebP 时回退 PNG/JPEG）。
 */
final class AvatarService
{
    public const MAX_BYTES = 5242880; // 5 MB
    public const EDGE = 256;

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

    public static function maxMb(): int
    {
        $phpLimit = php_upload_limit_mb();
        return max(1, (int) floor(min(self::MAX_BYTES, $phpLimit * 1024 * 1024) / (1024 * 1024)));
    }

    /**
     * 校验并保存头像，返回相对 public/uploads/ 的路径（avatars/xxx.webp）。
     *
     * @param array{name?:string,tmp_name?:string,error?:int,size?:int} $file
     */
    public static function upload(array $file, int $userId): string
    {
        if ($userId <= 0) {
            throw new UploadException('账号不存在。');
        }
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new UploadException(self::uploadErrorMessage($error));
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || !is_uploaded_file($tmp)) {
            throw new UploadException('没有收到上传的头像文件。');
        }
        $size = (int) filesize($tmp);
        if ($size <= 0) {
            throw new UploadException('头像文件为空。');
        }
        if ($size > self::MAX_BYTES) {
            throw new UploadException('头像图片不能超过 ' . format_bytes(self::MAX_BYTES) . '。');
        }
        if (!class_exists(\finfo::class)) {
            throw new UploadException('服务器未启用 Fileinfo 扩展，无法校验头像图片。');
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string) $finfo->file($tmp));
        $ext = self::MIME_MAP[$mime] ?? null;
        if ($ext === null) {
            throw new UploadException('头像仅支持 JPG、PNG、WebP 或 GIF 图片。');
        }
        if (!function_exists('imagecreatefrom' . ($ext === 'jpg' ? 'jpeg' : $ext))) {
            throw new UploadException('服务器 GD 扩展暂不支持 ' . strtoupper($ext) . ' 格式的头像。');
        }
        $info = @getimagesize($tmp);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw new UploadException('文件不是有效的图片，或图片已损坏。');
        }
        if (($info[2] ?? null) !== self::TYPE_MAP[$ext]) {
            throw new UploadException('文件内容与图片格式不匹配，已拒绝上传。');
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 1 || $height < 1 || $width > ImageProcessor::MAX_EDGE || $height > ImageProcessor::MAX_EDGE || ($width * $height) > ImageProcessor::MAX_PIXELS) {
            throw new UploadException('头像图片分辨率过大（上限 4000 万像素、单边 12000 像素）。');
        }

        @ini_set('memory_limit', '256M');
        $image = self::decode($ext, $tmp);
        if (!$image instanceof GdImage) {
            throw new UploadException('头像图片无法解码，文件可能已损坏。');
        }
        try {
            $image = ImageProcessor::applyOrientation($image, $ext, $tmp);
            if (!imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }
            [$outExt, $outImage] = self::square($image, self::EDGE);
            $relativeDir = 'avatars';
            $absoluteDir = PUBLIC_PATH . '/uploads/' . $relativeDir;
            if (!is_dir($absoluteDir) && !@mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
                throw new UploadException('无法创建头像存储目录，请检查 public/uploads/ 的写权限。');
            }
            if (!is_file($absoluteDir . '/index.html')) {
                @file_put_contents($absoluteDir . '/index.html', '');
            }
            $filename = 'u' . $userId . '-' . bin2hex(random_bytes(8)) . '.' . $outExt;
            $absolute = $absoluteDir . '/' . $filename;
            if (!self::save($outImage, $outExt, $absolute)) {
                throw new UploadException('头像保存失败，请检查 public/uploads/ 的写权限。');
            }
            @chmod($absolute, 0644);
            return $relativeDir . '/' . $filename;
        } catch (UploadException $e) {
            throw $e;
        } catch (Throwable $e) {
            app_log('avatar process failed', ['message' => $e->getMessage(), 'user_id' => $userId]);
            throw new UploadException('头像处理失败，请更换图片后重试。');
        } finally {
            if ($image instanceof GdImage) {
                imagedestroy($image);
            }
        }
    }

    public static function delete(?string $relative): void
    {
        $relative = ltrim((string) $relative, '/');
        if ($relative === '' || !preg_match('~^avatars/[A-Za-z0-9._-]+$~', $relative)) {
            return;
        }
        $absolute = PUBLIC_PATH . '/uploads/' . $relative;
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    /**
     * @return array{0:string,1:GdImage}
     */
    private static function square(GdImage $source, int $edge): array
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $srcX = (int) floor(($width - $side) / 2);
        $srcY = (int) floor(($height - $side) / 2);

        $outExt = function_exists('imagewebp') ? 'webp' : (function_exists('imagepng') ? 'png' : 'jpg');
        $canvas = imagecreatetruecolor($edge, $edge);
        if ($canvas === false) {
            throw new UploadException('无法创建头像画布。');
        }
        if ($outExt !== 'jpg') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $fill = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        } else {
            $fill = imagecolorallocate($canvas, 255, 255, 255);
        }
        imagefilledrectangle($canvas, 0, 0, $edge, $edge, $fill);
        imagecopyresampled($canvas, $source, 0, 0, $srcX, $srcY, $edge, $edge, $side, $side);
        return [$outExt, $canvas];
    }

    private static function save(GdImage $image, string $ext, string $destination): bool
    {
        $ok = match ($ext) {
            'webp' => @imagewebp($image, $destination, 86),
            'png' => @imagepng($image, $destination, 6),
            'jpg' => @imagejpeg($image, $destination, 86),
            default => false,
        };
        if ($image instanceof GdImage) {
            imagedestroy($image);
        }
        clearstatcache(true, $destination);
        return $ok && is_file($destination) && filesize($destination) > 0;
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

    private static function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '头像图片超过服务器允许的上传大小。',
            UPLOAD_ERR_PARTIAL => '头像图片只上传了一部分，请重试。',
            UPLOAD_ERR_NO_FILE => '请选择一张头像图片。',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录，无法接收上传文件。',
            UPLOAD_ERR_CANT_WRITE => '服务器无法写入临时文件，请检查磁盘空间与权限。',
            UPLOAD_ERR_EXTENSION => '上传被 PHP 扩展中止。',
            default => '头像上传失败，请重试。',
        };
    }
}
