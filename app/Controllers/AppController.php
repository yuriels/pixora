<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Database;
use Pixora\ImageService;

final class AppController
{
    public function uploadPage(): void
    {
        $this->requireAdmin();
        $formats = ImageService::allowedFormats();
        $maxMb = max(1, min((int) setting('max_upload_mb', 10), php_upload_limit_mb()));
        $labels = ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'];

        $data = $this->baseData('upload', '上传', '把图片拖进来，或从剪贴板粘贴。', [
            'recent' => ImageService::recent(10),
            'formats' => $formats,
            'formatLabels' => $labels,
            'maxUploadMb' => $maxMb,
            'libraryUrl' => route_url('/app/library'),
            'libraryLinkLabel' => '打开媒体库',
            'topbarAction' => [
                'label' => '打开媒体库',
                'href' => route_url('/app/library'),
                'icon' => 'image',
                'style' => 'ghost',
            ],
            'pageScript' => 'upload.js',
        ]);
        $data['introHtml'] = partial('app/partials/overview', [
            'stats' => $data['stats'],
            'userCount' => (int) Database::value('SELECT COUNT(*) FROM users'),
        ]);
        render('app/upload', $data);
    }

    public function libraryPage(): void
    {
        $this->requireAdmin();
        $formats = ImageService::allowedFormats();
        $labels = ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'];
        $integrations = Database::fetchAll('SELECT id, name, status FROM integrations ORDER BY id ASC');
        $sourceCounts = ImageService::sourceCounts(null);
        $initialSource = strtolower(trim((string) ($_GET['source'] ?? '')));
        if (!in_array($initialSource, ['web', 'api', 'integration'], true)) {
            $initialSource = '';
        }
        $initialIntegration = max(0, (int) ($_GET['integration'] ?? 0));
        if ($initialIntegration > 0) {
            $initialSource = 'integration';
        }

        render('app/library', $this->baseData('library', '媒体库', '搜索、筛选和整理所有图片，包括外部站点接入上传的媒体。', [
            'formats' => $formats,
            'formatLabels' => $labels,
            'searchPlaceholder' => '按文件名、上传者或接入站点搜索',
            'uploadUrl' => route_url('/app'),
            'integrations' => $integrations,
            'sourceCounts' => $sourceCounts,
            'showSourceFilter' => true,
            'initialSource' => $initialSource,
            'initialIntegration' => $initialIntegration,
            'topbarAction' => [
                'label' => '上传图片',
                'href' => route_url('/app'),
                'icon' => 'upload',
                'style' => 'primary',
            ],
            'pageScript' => 'library.js',
        ]));
    }

    private function baseData(string $active, string $title, string $subtitle, array $extra = []): array
    {
        $siteName = (string) setting('site_name', 'Pixora');
        return array_merge([
            'pageTitle' => $title . ' · ' . $siteName,
            'activeNav' => $active,
            'topbarTitle' => $title,
            'topbarSubtitle' => $subtitle,
            'topbarAction' => null,
            'user' => Auth::user(),
            'stats' => ImageService::stats(),
            'siteName' => $siteName,
            'pageScript' => null,
        ], $extra);
    }

    private function requireAdmin(): void
    {
        if (!Auth::check()) {
            if (request_wants_json()) {
                json_error('请先登录。', 401);
            }
            flash('error', '请先登录后再继续。');
            redirect(route_url('/login'));
        }
        if (!Auth::isAdmin()) {
            redirect(route_url('/u'));
        }
    }
}
