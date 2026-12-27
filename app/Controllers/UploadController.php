<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Csrf;
use Pixora\Database;
use Pixora\ImageService;
use Pixora\IntegrationService;
use Pixora\RateLimiter;
use Pixora\UploadException;

final class UploadController
{
    public function upload(): void
    {
        $bearer = Auth::bearerToken();
        $integrationId = null;
        if ($bearer !== null) {
            if ($bearer === '') {
                json_error('Authorization 头格式不正确，应使用 Bearer 令牌。', 401);
            }
            if (str_starts_with($bearer, IntegrationService::TOKEN_PREFIX)) {
                $integration = IntegrationService::findByPlain($bearer);
                if ($integration === null) {
                    json_error('接入令牌无效或已被吊销。', 401);
                }
                if (($integration['status'] ?? 'active') !== 'active') {
                    json_error('该接入站点已停用，请在后台重新启用。', 403);
                }
                $owner = IntegrationService::owner($integration);
                if ($owner === null) {
                    json_error('接入站点所属账号不可用。', 401);
                }
                if (($owner['role'] ?? Auth::ROLE_USER) !== Auth::ROLE_ADMIN && !setting_on('allow_user_upload')) {
                    json_error('管理员已关闭普通用户上传功能。', 403);
                }
                $userId = (int) $owner['id'];
                $source = 'integration';
                $tokenId = null;
                $integrationId = (int) $integration['id'];
                $bucket = 'upload:integration:' . $integrationId;
                $limit = 120;
            } else {
                $token = Auth::tokenByPlain($bearer);
                if ($token === null) {
                    json_error('API 令牌无效或已被吊销。', 401);
                }
                $userId = (int) ($token['user_id'] ?? 0);
                $owner = $userId > 0 ? Database::fetch('SELECT id, role, status FROM users WHERE id = ?', [$userId]) : null;
                if ($owner === null || ($owner['status'] ?? 'active') !== 'active') {
                    json_error('API 令牌所属账号不可用。', 401);
                }
                if (($owner['role'] ?? Auth::ROLE_USER) !== Auth::ROLE_ADMIN && !setting_on('allow_user_upload')) {
                    json_error('管理员已关闭普通用户上传功能。', 403);
                }
                $source = 'api';
                $tokenId = (int) $token['id'];
                $bucket = 'upload:token:' . $tokenId;
                $limit = 120;
            }
        } else {
            if (!Auth::check()) {
                json_error('请先登录，或使用 API 令牌。', 401);
            }
            if (!Csrf::check()) {
                json_error('页面校验已过期，请刷新页面后重试。', 419);
            }
            $user = Auth::user();
            if (($user['role'] ?? Auth::ROLE_USER) !== Auth::ROLE_ADMIN && !setting_on('allow_user_upload')) {
                json_error('管理员已关闭普通用户上传功能。', 403);
            }
            $userId = (int) $user['id'];
            $source = 'web';
            $tokenId = null;
            $bucket = 'upload:web:' . $userId;
            $limit = 300;
        }

        $window = 3600;
        if (RateLimiter::tooMany($bucket, $limit)) {
            $retry = max(1, RateLimiter::retryAfter($bucket));
            header('Retry-After: ' . $retry);
            json_error('上传过于频繁，请在 ' . max(1, (int) ceil($retry / 60)) . ' 分钟后再试。', 429, ['retry_after' => $retry]);
        }
        RateLimiter::hit($bucket, $window);

        try {
            if ($_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                throw new UploadException('文件超过服务器允许的大小（post_max_size = ' . ini_get('post_max_size') . '），请调大 PHP 限制或上传更小的文件。');
            }
            $file = $_FILES['file'] ?? null;
            if (!is_array($file)) {
                throw new UploadException('请求中没有 file 文件字段。');
            }
            $row = ImageService::upload($file, $source, $tokenId, client_ip(), $userId, $integrationId);
            json_ok(ImageService::toApi($row), 201);
        } catch (UploadException $e) {
            json_error($e->getMessage(), 422);
        }
    }
}
