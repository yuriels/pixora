<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Csrf;
use Pixora\ImageService;

final class ImageController
{
    public function index(): void
    {
        $this->requireSession();
        $result = ImageService::paginate([
            'q' => $_GET['q'] ?? '',
            'format' => $_GET['format'] ?? '',
            'sort' => $_GET['sort'] ?? 'newest',
            'page' => $_GET['page'] ?? 1,
            'per_page' => $_GET['per_page'] ?? 24,
            'source' => $_GET['source'] ?? '',
            'integration_id' => $_GET['integration_id'] ?? 0,
        ], $this->ownerScope());
        $result['source_counts'] = ImageService::sourceCounts($this->ownerScope());
        json_ok($result);
    }

    public function stats(): void
    {
        $this->requireSession();
        $stats = ImageService::stats($this->ownerScope());
        json_ok([
            'count' => $stats['count'],
            'bytes' => $stats['bytes'],
            'bytes_label' => format_bytes($stats['bytes']),
            'today_count' => $stats['today_count'],
            'storage_driver' => $stats['storage_driver'],
            'storage_label' => $stats['storage_label'],
            'disk_free' => $stats['disk_free'],
            'disk_free_label' => $stats['disk_free'] !== null ? format_bytes($stats['disk_free']) : null,
        ]);
    }

    public function delete(int $id): void
    {
        $this->requireSession();
        $this->requireCsrf();
        if (!ImageService::delete($id, $this->ownerScope())) {
            json_error('图片不存在或无权操作。', 404);
        }
        json_ok(['deleted' => 1, 'id' => $id]);
    }

    public function batchDelete(): void
    {
        $this->requireSession();
        $this->requireCsrf();
        $raw = file_get_contents('php://input');
        $payload = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $ids = is_array($payload) ? ($payload['ids'] ?? []) : ($_POST['ids'] ?? []);
        if (!is_array($ids)) {
            json_error('请选择要删除的图片。', 422);
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            json_error('请选择要删除的图片。', 422);
        }
        if (count($ids) > 100) {
            json_error('一次最多删除 100 张图片。', 422);
        }
        $deleted = [];
        $scope = $this->ownerScope();
        foreach ($ids as $id) {
            if (ImageService::delete($id, $scope)) {
                $deleted[] = $id;
            }
        }
        if ($deleted === []) {
            json_error('没有可删除的图片，可能已被删除或不属于当前账号。', 404);
        }
        json_ok(['deleted' => count($deleted), 'ids' => $deleted]);
    }

    /**
     * 管理员可操作全部图片；普通用户只能操作自己的图片。
     */
    private function ownerScope(): ?int
    {
        return Auth::isAdmin() ? null : Auth::id();
    }

    private function requireSession(): void
    {
        if (!Auth::check()) {
            json_error('请先登录。', 401);
        }
    }

    private function requireCsrf(): void
    {
        if (!Csrf::check()) {
            json_error('页面校验已过期，请刷新页面后重试。', 419);
        }
    }
}
