<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\ImageService;
use Pixora\IntegrationService;

final class MediaController
{
    public function index(): void
    {
        $integration = $this->requireIntegration();
        $result = ImageService::paginate([
            'q' => $_GET['q'] ?? '',
            'format' => $_GET['format'] ?? '',
            'sort' => $_GET['sort'] ?? 'newest',
            'page' => $_GET['page'] ?? 1,
            'per_page' => $_GET['per_page'] ?? 24,
            'integration_id' => (int) $integration['id'],
        ], null);
        json_ok($result);
    }

    public function delete(int $id): void
    {
        $integration = $this->requireIntegration();
        $row = ImageService::find($id);
        if ($row === null || (int) ($row['integration_id'] ?? 0) !== (int) $integration['id']) {
            json_error('媒体不存在或无权操作。', 404);
        }
        if (!ImageService::delete($id)) {
            json_error('媒体不存在或已被删除。', 404);
        }
        json_ok(['deleted' => 1, 'id' => $id]);
    }

    private function requireIntegration(): array
    {
        $bearer = Auth::bearerToken();
        if ($bearer === null || $bearer === '') {
            json_error('缺少接入令牌，请使用 Authorization: Bearer pxi_…。', 401);
        }
        if (!str_starts_with($bearer, IntegrationService::TOKEN_PREFIX)) {
            json_error('请使用接入系统生成的接入令牌。', 401);
        }
        $integration = IntegrationService::findByPlain($bearer);
        if ($integration === null) {
            json_error('接入令牌无效或已被吊销。', 401);
        }
        if (($integration['status'] ?? 'active') !== 'active') {
            json_error('该接入站点已停用，请在后台重新启用。', 403);
        }
        if (IntegrationService::owner($integration) === null) {
            json_error('接入站点所属账号不可用。', 401);
        }
        return $integration;
    }
}
