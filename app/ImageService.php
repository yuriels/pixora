<?php
declare(strict_types=1);

namespace Pixora;

use RuntimeException;
use Throwable;

final class ImageService
{
    public static function allowedFormats(): array
    {
        $configured = array_filter(array_map('trim', explode(',', (string) Settings::get('allowed_formats', 'jpg,png,webp,gif'))));
        return array_values(array_intersect($configured, ImageProcessor::supported()));
    }

    public static function maxUploadBytes(): int
    {
        $mb = max(1, (int) Settings::get('max_upload_mb', 10));
        return $mb * 1024 * 1024;
    }

    /**
     * @param array{name?:string,tmp_name?:string,error?:int,size?:int} $file
     */
    public static function upload(array $file, string $source, ?int $tokenId, string $ip, int $userId, ?int $integrationId = null): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new UploadException(self::uploadErrorMessage($error));
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp) || !is_uploaded_file($tmp)) {
            throw new UploadException('没有收到上传文件。');
        }

        $useCloud = StorageService::isCloud();
        $stagingRoot = $useCloud ? DATA_PATH . '/tmp/staging' : PUBLIC_PATH . '/uploads';
        $meta = ImageProcessor::process(
            $tmp,
            (string) ($file['name'] ?? 'image'),
            [
                'max_bytes' => self::maxUploadBytes(),
                'allowed_formats' => self::allowedFormats(),
                'thumb_edge' => max(160, min(1600, (int) Settings::get('thumb_edge', 640))),
            ],
            $stagingRoot
        );

        try {
            $stored = StorageService::storeProcessed($meta, $stagingRoot);
        } catch (Throwable $e) {
            ImageProcessor::deleteStored($meta['storage_path'], $meta['thumb_path'], $stagingRoot);
            throw $e;
        }

        $data = array_merge($meta, $stored, [
            'user_id' => $userId,
            'source' => $source,
            'token_id' => $tokenId,
            'integration_id' => $integrationId,
            'ip' => $ip,
        ]);

        try {
            $id = Database::insert('images', $data);
        } catch (Throwable $e) {
            if ($stored['storage_driver'] === 'local') {
                ImageProcessor::deleteStored($meta['storage_path'], $meta['thumb_path'], $stagingRoot);
            } else {
                StorageService::deleteRow($stored);
                ImageProcessor::deleteStored($meta['storage_path'], $meta['thumb_path'], $stagingRoot);
            }
            throw $e;
        }
        if ($stored['storage_driver'] !== 'local') {
            ImageProcessor::deleteStored($meta['storage_path'], $meta['thumb_path'], $stagingRoot);
        }
        $row = self::find($id);
        if ($row === null) {
            throw new RuntimeException('图片记录写入失败。');
        }
        return $row;
    }

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT i.*, g.name AS integration_name
             FROM images i LEFT JOIN integrations g ON g.id = i.integration_id
             WHERE i.id = ?',
            [$id]
        );
    }

    /**
     * 删除图片。传入 $ownerId 时只会删除该用户自己的图片。
     */
    public static function delete(int $id, ?int $ownerId = null): bool
    {
        $row = self::find($id);
        if ($row === null) {
            return false;
        }
        if ($ownerId !== null && (int) ($row['user_id'] ?? 0) !== $ownerId) {
            return false;
        }
        Database::run('DELETE FROM images WHERE id = ?', [$id]);
        StorageService::deleteRow($row);
        return true;
    }

    public static function deleteAllForUser(int $userId): int
    {
        $rows = Database::fetchAll('SELECT id FROM images WHERE user_id = ?', [$userId]);
        $count = 0;
        foreach ($rows as $row) {
            if (self::delete((int) $row['id'], $userId)) {
                $count++;
            }
        }
        return $count;
    }

    public static function toApi(array $row): array
    {
        $owner = null;
        if (!empty($row['owner_username'])) {
            $owner = [
                'username' => (string) $row['owner_username'],
                'role' => (string) ($row['owner_role'] ?? Auth::ROLE_USER),
            ];
        }
        $storageDriver = (string) ($row['storage_driver'] ?? 'local');
        $integration = null;
        if (!empty($row['integration_id'])) {
            $integration = ['id' => (int) $row['integration_id']];
            if (array_key_exists('integration_name', $row) && $row['integration_name'] !== null && $row['integration_name'] !== '') {
                $integration['name'] = (string) $row['integration_name'];
            }
        }
        return [
            'id' => (int) $row['id'],
            'url' => image_url($row['storage_path'], $storageDriver),
            'thumb_url' => image_url($row['thumb_path'] ?: $row['storage_path'], $storageDriver),
            'original_name' => $row['original_name'],
            'mime' => $row['mime'],
            'ext' => $row['ext'],
            'width' => (int) $row['width'],
            'height' => (int) $row['height'],
            'size' => (int) $row['size'],
            'thumb_width' => (int) $row['thumb_width'],
            'thumb_height' => (int) $row['thumb_height'],
            'is_animated' => (bool) $row['is_animated'],
            'source' => $row['source'],
            'integration' => $integration,
            'created_at' => $row['created_at'],
            'owner' => $owner,
            'links' => self::links($row),
        ];
    }

    public static function links(array $row): array
    {
        $storageDriver = (string) ($row['storage_driver'] ?? 'local');
        $url = image_url($row['storage_path'], $storageDriver);
        $thumb = image_url($row['thumb_path'] ?: $row['storage_path'], $storageDriver);
        $name = str_replace(['[', ']', "\r", "\n"], ['\[', '\]', '', ''], (string) $row['original_name']);
        return [
            'url' => $url,
            'thumb_url' => $thumb,
            'markdown' => '![' . $name . '](' . $url . ')',
            'html' => '<img src="' . e($url) . '" alt="' . e($row['original_name']) . '">',
            'bbcode' => '[img]' . $url . '[/img]',
            'thumb_markdown' => '[![' . $name . '](' . $thumb . ')](' . $url . ')',
        ];
    }

    public static function recent(int $limit = 12, ?int $ownerId = null): array
    {
        $limit = max(1, min(48, $limit));
        if ($ownerId !== null) {
            $rows = Database::fetchAll(
                'SELECT * FROM images WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT ' . $limit,
                [$ownerId]
            );
        } else {
            $rows = Database::fetchAll(
                'SELECT i.*, u.username AS owner_username, u.role AS owner_role, g.name AS integration_name
                 FROM images i LEFT JOIN users u ON u.id = i.user_id LEFT JOIN integrations g ON g.id = i.integration_id
                 ORDER BY i.created_at DESC, i.id DESC LIMIT ' . $limit
            );
        }
        return array_map([self::class, 'toApi'], $rows);
    }

    public static function paginate(array $filters, ?int $ownerId = null): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $q = mb_substr($q, 0, 100, 'UTF-8');
        $format = strtolower(trim((string) ($filters['format'] ?? '')));
        if (!in_array($format, ImageProcessor::supported(), true)) {
            $format = '';
        }
        $source = strtolower(trim((string) ($filters['source'] ?? '')));
        if (!in_array($source, ['web', 'api', 'integration'], true)) {
            $source = '';
        }
        $integrationId = max(0, (int) ($filters['integration_id'] ?? 0));
        $sort = (string) ($filters['sort'] ?? 'newest');
        $order = match ($sort) {
            'oldest' => 'i.created_at ASC, i.id ASC',
            'largest' => '(i.size + i.thumb_size) DESC, i.id DESC',
            'name' => 'i.original_name COLLATE NOCASE ASC, i.id DESC',
            default => 'i.created_at DESC, i.id DESC',
        };

        $where = [];
        $params = [];
        if ($ownerId !== null) {
            $where[] = 'i.user_id = ?';
            $params[] = $ownerId;
        }
        if ($q !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
            if ($ownerId === null) {
                $where[] = "(i.original_name LIKE ? ESCAPE '\\' OR u.username LIKE ? ESCAPE '\\' OR g.name LIKE ? ESCAPE '\\')";
                $params[] = '%' . $escaped . '%';
                $params[] = '%' . $escaped . '%';
                $params[] = '%' . $escaped . '%';
            } else {
                $where[] = "i.original_name LIKE ? ESCAPE '\\'";
                $params[] = '%' . $escaped . '%';
            }
        }
        if ($format !== '') {
            $where[] = 'i.ext = ?';
            $params[] = $format;
        }
        if ($source !== '') {
            $where[] = 'i.source = ?';
            $params[] = $source;
        }
        if ($integrationId > 0) {
            $where[] = 'i.integration_id = ?';
            $params[] = $integrationId;
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $from = ' FROM images i LEFT JOIN users u ON u.id = i.user_id LEFT JOIN integrations g ON g.id = i.integration_id';

        $perPage = max(1, min(48, (int) ($filters['per_page'] ?? 24)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = (int) Database::value('SELECT COUNT(*)' . $from . $whereSql, $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        $rows = Database::fetchAll(
            'SELECT i.*, u.username AS owner_username, u.role AS owner_role, g.name AS integration_name' . $from . $whereSql . ' ORDER BY ' . $order . ' LIMIT ' . $perPage . ' OFFSET ' . $offset,
            $params
        );

        return [
            'items' => array_map([self::class, 'toApi'], $rows),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
        ];
    }

    /**
     * 按来源与接入项目统计图片数量，用于媒体库分组与来源标签计数。
     *
     * @return array{total:int,web:int,api:int,integration:int,integrations:array<string,int>}
     */
    public static function sourceCounts(?int $ownerId = null): array
    {
        $sql = 'SELECT i.source, i.integration_id, COUNT(*) AS c FROM images i';
        $params = [];
        if ($ownerId !== null) {
            $sql .= ' WHERE i.user_id = ?';
            $params[] = $ownerId;
        }
        $sql .= ' GROUP BY i.source, i.integration_id';

        $counts = [
            'total' => 0,
            'web' => 0,
            'api' => 0,
            'integration' => 0,
            'integrations' => [],
        ];
        foreach (Database::fetchAll($sql, $params) as $row) {
            $count = (int) ($row['c'] ?? 0);
            $source = (string) ($row['source'] ?? 'web');
            $integrationId = (int) ($row['integration_id'] ?? 0);
            $counts['total'] += $count;
            if ($source === 'api') {
                $counts['api'] += $count;
            } elseif ($source === 'integration' || $integrationId > 0) {
                if ($source === 'integration') {
                    $counts['integration'] += $count;
                }
                if ($integrationId > 0) {
                    $key = (string) $integrationId;
                    $counts['integrations'][$key] = ($counts['integrations'][$key] ?? 0) + $count;
                }
            } else {
                $counts['web'] += $count;
            }
        }
        return $counts;
    }

    public static function stats(?int $ownerId = null): array
    {
        $todayStart = date('Y-m-d 00:00:00');
        if ($ownerId !== null) {
            $row = Database::fetch(
                'SELECT COUNT(*) AS c, COALESCE(SUM(size + thumb_size), 0) AS b, COALESCE(SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END), 0) AS t FROM images WHERE user_id = ?',
                [$todayStart, $ownerId]
            );
            $last = Database::value('SELECT created_at FROM images WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$ownerId]);
        } else {
            $row = Database::fetch(
                'SELECT COUNT(*) AS c, COALESCE(SUM(size + thumb_size), 0) AS b, COALESCE(SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END), 0) AS t FROM images',
                [$todayStart]
            );
            $last = Database::value('SELECT created_at FROM images ORDER BY id DESC LIMIT 1');
        }
        $driverId = StorageService::activeDriverId();
        $isCloud = $driverId !== 'local';
        $free = $isCloud ? false : @disk_free_space(PUBLIC_PATH . '/uploads');
        $total = $isCloud ? false : @disk_total_space(PUBLIC_PATH . '/uploads');
        return [
            'count' => (int) ($row['c'] ?? 0),
            'bytes' => (int) ($row['b'] ?? 0),
            'today_count' => (int) ($row['t'] ?? 0),
            'last_upload' => $last ? (string) $last : null,
            'storage_driver' => $driverId,
            'storage_label' => StorageService::activeLabel(),
            'is_cloud' => $isCloud,
            'disk_free' => $free === false ? null : (int) $free,
            'disk_total' => $total === false ? null : (int) $total,
        ];
    }

    public static function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => '文件超过服务器允许的上传大小（upload_max_filesize = ' . ini_get('upload_max_filesize') . '，post_max_size = ' . ini_get('post_max_size') . '）。',
            UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重试。',
            UPLOAD_ERR_NO_FILE => '没有选择要上传的文件。',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录，请联系管理员检查 PHP 配置。',
            UPLOAD_ERR_CANT_WRITE => '服务器无法写入临时文件，请检查磁盘空间和权限。',
            UPLOAD_ERR_EXTENSION => '上传被 PHP 扩展中止。',
            default => '上传失败，请稍后重试。',
        };
    }
}
