<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Csrf;
use Pixora\Database;
use Pixora\ImageService;
use Pixora\IntegrationService;
use Throwable;

final class IntegrationController
{
    public function index(): void
    {
        $this->requireAdmin();
        $newToken = $_SESSION['_new_integration_token'] ?? null;
        unset($_SESSION['_new_integration_token']);

        $integrations = Database::fetchAll(
            "SELECT g.id, g.user_id, g.name, g.site_url, g.description, g.prefix, g.status, g.last_used_at, g.created_at,
                    (SELECT COUNT(*) FROM images i WHERE i.integration_id = g.id) AS media_count,
                    COALESCE((SELECT SUM(i.size + i.thumb_size) FROM images i WHERE i.integration_id = g.id), 0) AS media_bytes,
                    (SELECT MAX(i.created_at) FROM images i WHERE i.integration_id = g.id) AS last_media_at
             FROM integrations g
             ORDER BY g.id DESC"
        );
        // 每个接入项目只取最近 4 张媒体作为卡片预览，避免把整库图片读入内存。
        $previewRows = Database::fetchAll(
            "SELECT id, integration_id, original_name, thumb_path, storage_path, storage_driver FROM (
                SELECT i.id, i.integration_id, i.original_name, i.thumb_path, i.storage_path, i.storage_driver,
                       ROW_NUMBER() OVER (PARTITION BY i.integration_id ORDER BY i.created_at DESC, i.id DESC) AS rn
                FROM images i
                WHERE i.integration_id IS NOT NULL
            ) WHERE rn <= 4"
        );
        $previews = [];
        foreach ($previewRows as $row) {
            $id = (int) $row['integration_id'];
            $previews[$id][] = [
                'name' => (string) $row['original_name'],
                'thumb_url' => image_url($row['thumb_path'] ?: $row['storage_path'], (string) ($row['storage_driver'] ?? 'local')),
            ];
        }
        $activeCount = 0;
        foreach ($integrations as &$integration) {
            if (($integration['status'] ?? '') === 'active') {
                $activeCount++;
            }
            $integration['preview_media'] = $previews[(int) $integration['id']] ?? [];
        }
        unset($integration);
        $mediaStats = Database::fetch(
            "SELECT COUNT(*) AS c, COALESCE(SUM(size + thumb_size), 0) AS b, MAX(created_at) AS last_at
             FROM images WHERE source = 'integration'"
        ) ?? ['c' => 0, 'b' => 0, 'last_at' => null];
        $siteName = (string) setting('site_name', 'Pixora');

        render('app/integrations', [
            'pageTitle' => '接入系统 · ' . $siteName,
            'activeNav' => 'integrations',
            'topbarTitle' => '接入系统',
            'topbarSubtitle' => '让外部站点通过 API 把博客头图与内容图片自动上传到媒体库。',
            'topbarAction' => [
                'label' => '打开媒体库',
                'href' => route_url('/app/library'),
                'icon' => 'image',
                'style' => 'ghost',
            ],
            'user' => Auth::user(),
            'stats' => ImageService::stats(),
            'siteName' => $siteName,
            'pageScript' => null,
            'integrations' => $integrations,
            'newToken' => is_array($newToken) ? $newToken : null,
            'totalIntegrations' => count($integrations),
            'activeIntegrations' => $activeCount,
            'mediaCount' => (int) ($mediaStats['c'] ?? 0),
            'mediaBytes' => (int) ($mediaStats['b'] ?? 0),
            'lastMediaAt' => $mediaStats['last_at'] ?? null,
            'actionUrl' => route_url('/app/integrations'),
            'mediaEndpoint' => route_url('/api/v1/media'),
            'legacyUploadEndpoint' => route_url('/api/v1/upload'),
            'mediaLibraryUrl' => route_url('/app/library'),
            'maxUploadMb' => max(1, min((int) setting('max_upload_mb', 10), php_upload_limit_mb())),
        ], 'layouts/app');
    }

    public function update(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            $this->redirectIntegrations();
        }
        $action = (string) ($_POST['action'] ?? '');
        switch ($action) {
            case 'create':
                $this->create();
                break;
            case 'rotate':
                $this->rotate();
                break;
            case 'toggle':
                $this->toggle();
                break;
            case 'delete':
                $this->delete();
                break;
            default:
                flash('error', '未知的接入操作。');
                $this->redirectIntegrations();
        }
    }

    private function create(): void
    {
        $name = trim((string) ($_POST['integration_name'] ?? ''));
        $nameLen = mb_strlen($name, 'UTF-8');
        if ($nameLen < 1 || $nameLen > 40) {
            flash('error', '站点名称需为 1–40 个字符。');
            $this->redirectIntegrations();
        }
        $siteUrl = trim((string) ($_POST['site_url'] ?? ''));
        $urlError = IntegrationService::validateSiteUrl($siteUrl);
        if ($urlError !== null) {
            flash('error', $urlError);
            $this->redirectIntegrations();
        }
        $description = trim((string) ($_POST['description'] ?? ''));
        if (mb_strlen($description, 'UTF-8') > 200) {
            flash('error', '用途说明不能超过 200 个字符。');
            $this->redirectIntegrations();
        }
        if (Database::value('SELECT id FROM integrations WHERE LOWER(name) = LOWER(?) LIMIT 1', [$name]) !== null) {
            flash('error', '已存在同名接入站点，请换一个名称。');
            $this->redirectIntegrations();
        }

        $token = IntegrationService::generateToken();
        try {
            Database::insert('integrations', [
                'user_id' => Auth::id(),
                'name' => $name,
                'site_url' => $siteUrl,
                'description' => $description,
                'token_hash' => $token['hash'],
                'prefix' => $token['prefix'],
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            app_log('integration create failed', ['message' => $e->getMessage()]);
            flash('error', '接入站点创建失败，请稍后重试。');
            $this->redirectIntegrations();
        }

        $_SESSION['_new_integration_token'] = [
            'plain' => $token['plain'],
            'prefix' => $token['prefix'],
            'name' => $name,
        ];
        flash('success', '接入站点已创建。接入令牌明文只显示这一次，请立即复制保存。');
        $this->redirectIntegrations();
    }

    private function rotate(): void
    {
        $integration = $this->findIntegration((int) ($_POST['integration_id'] ?? 0));
        if ($integration === null) {
            flash('error', '接入站点不存在。');
            $this->redirectIntegrations();
        }
        $token = IntegrationService::generateToken();
        Database::run(
            'UPDATE integrations SET token_hash = ?, prefix = ?, last_used_at = NULL WHERE id = ?',
            [$token['hash'], $token['prefix'], (int) $integration['id']]
        );
        $_SESSION['_new_integration_token'] = [
            'plain' => $token['plain'],
            'prefix' => $token['prefix'],
            'name' => (string) $integration['name'],
        ];
        flash('success', '接入令牌已轮换，旧令牌立即失效。请更新外部站点的配置。');
        $this->redirectIntegrations();
    }

    private function toggle(): void
    {
        $integration = $this->findIntegration((int) ($_POST['integration_id'] ?? 0));
        if ($integration === null) {
            flash('error', '接入站点不存在。');
            $this->redirectIntegrations();
        }
        $status = ($integration['status'] ?? 'active') === 'active' ? 'disabled' : 'active';
        Database::run('UPDATE integrations SET status = ? WHERE id = ?', [$status, (int) $integration['id']]);
        flash('success', $status === 'active'
            ? '接入站点「' . $integration['name'] . '」已启用。'
            : '接入站点「' . $integration['name'] . '」已停用，其令牌暂时无法调用接口。');
        $this->redirectIntegrations();
    }

    private function delete(): void
    {
        $integration = $this->findIntegration((int) ($_POST['integration_id'] ?? 0));
        if ($integration === null) {
            flash('error', '接入站点不存在。');
            $this->redirectIntegrations();
        }
        $id = (int) $integration['id'];
        Database::transaction(static function () use ($id): void {
            Database::run('UPDATE images SET integration_id = NULL WHERE integration_id = ?', [$id]);
            Database::run('DELETE FROM integrations WHERE id = ?', [$id]);
        });
        flash('success', '接入站点「' . $integration['name'] . '」已删除，已上传的媒体仍保留在媒体库。');
        $this->redirectIntegrations();
    }

    private function findIntegration(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return Database::fetch('SELECT * FROM integrations WHERE id = ?', [$id]);
    }

    private function redirectIntegrations(): never
    {
        redirect(route_url('/app/integrations'));
    }

    private function requireAdmin(): void
    {
        if (!Auth::check()) {
            flash('error', '请先登录后再继续。');
            redirect(route_url('/login'));
        }
        if (!Auth::isAdmin()) {
            redirect(route_url('/u'));
        }
    }
}
