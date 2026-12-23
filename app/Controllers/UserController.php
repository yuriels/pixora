<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\AvatarService;
use Pixora\Csrf;
use Pixora\Database;
use Pixora\GitHub;
use Pixora\ImageService;
use Pixora\Mailer;
use Pixora\UploadException;

final class UserController
{
    public function uploadPage(): void
    {
        $this->requireUser();
        $user = Auth::user();
        $userId = (int) $user['id'];
        $canUpload = $this->canUpload($user);
        $stats = ImageService::stats($userId);
        $formats = ImageService::allowedFormats();
        $labels = ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'];
        $maxMb = max(1, min((int) setting('max_upload_mb', 10), php_upload_limit_mb()));
        $hour = (int) date('G');
        $greeting = $hour < 5 ? '夜深了' : ($hour < 11 ? '上午好' : ($hour < 14 ? '中午好' : ($hour < 18 ? '下午好' : '晚上好')));

        $data = $this->layoutData('upload', '上传', [
            'introHtml' => partial('user/partials/intro', [
                'user' => $user,
                'stats' => $stats,
                'greeting' => $greeting,
                'canUpload' => $canUpload,
            ]),
            'canUpload' => $canUpload,
            'recent' => ImageService::recent(10, $userId),
            'formats' => $formats,
            'formatLabels' => $labels,
            'maxUploadMb' => $maxMb,
            'libraryUrl' => route_url('/u/library'),
            'libraryLinkLabel' => '查看我的图片',
            'pageScript' => 'upload.js',
        ]);

        if ($canUpload) {
            render('app/upload', $data, 'layouts/user');
            return;
        }
        render('user/upload-off', $data, 'layouts/user');
    }

    public function libraryPage(): void
    {
        $this->requireUser();
        $user = Auth::user();
        $canUpload = $this->canUpload($user);
        $formats = ImageService::allowedFormats();
        $labels = ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'];

        render('app/library', $this->layoutData('library', '我的图片', [
            'pageHeadingTitle' => '我的图片',
            'pageHeadingSubtitle' => '这里只显示你自己上传的图片，可搜索、复制直链或删除。',
            'pageHeadingAction' => $canUpload ? [
                'label' => '上传图片',
                'href' => route_url('/u'),
                'icon' => 'upload',
                'style' => 'primary',
            ] : null,
            'formats' => $formats,
            'formatLabels' => $labels,
            'uploadUrl' => route_url('/u'),
            'showUploadCta' => $canUpload,
            'topbarAction' => null,
            'pageScript' => 'library.js',
        ]), 'layouts/user');
    }

    public function accountPage(): void
    {
        $this->requireUser();
        $user = Auth::user();
        $stats = ImageService::stats((int) $user['id']);
        $isAdmin = ($user['role'] ?? '') === Auth::ROLE_ADMIN;
        render('user/account', $this->layoutData('account', '账户', [
            'pageHeadingTitle' => '账户',
            'pageHeadingSubtitle' => '管理头像、登录邮箱、密码与第三方账号绑定。',
            'stats' => $stats,
            'githubEnabled' => GitHub::enabled(),
            'githubLoginEnabled' => setting_on('allow_github_login'),
            'bindUrl' => route_url('/auth/github', ['bind' => 1]),
            'iamLoginEnabled' => setting_on('allow_iam_login'),
            'bindIamUrl' => route_url('/auth/iam', ['bind' => 1]),
            'minPasswordLength' => $isAdmin ? 10 : 8,
            'avatarMaxMb' => AvatarService::maxMb(),
            'pageScript' => null,
        ]), 'layouts/user');
    }

    public function accountUpdate(): void
    {
        $this->requireUser();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/u/account'));
        }
        $action = (string) ($_POST['action'] ?? '');
        $user = Auth::user();
        $userId = (int) $user['id'];
        $isAdmin = ($user['role'] ?? '') === Auth::ROLE_ADMIN;

        switch ($action) {
            case 'avatar':
                if ($_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                    flash('error', '头像图片超过服务器允许的上传大小（post_max_size = ' . ini_get('post_max_size') . '），请换一张更小的图片。');
                    redirect(route_url('/u/account') . '#account-avatar');
                }
                $file = $_FILES['avatar'] ?? null;
                if (!is_array($file)) {
                    flash('error', '请选择一张头像图片。');
                    redirect(route_url('/u/account') . '#account-avatar');
                }
                try {
                    $newAvatar = AvatarService::upload($file, $userId);
                } catch (UploadException $e) {
                    flash('error', $e->getMessage());
                    redirect(route_url('/u/account') . '#account-avatar');
                } catch (\Throwable $e) {
                    app_log('avatar upload failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
                    flash('error', '头像上传失败，请稍后重试。');
                    redirect(route_url('/u/account') . '#account-avatar');
                }
                $oldAvatar = (string) (Database::value('SELECT avatar FROM users WHERE id = ?', [$userId]) ?? '');
                try {
                    Database::run('UPDATE users SET avatar = ? WHERE id = ?', [$newAvatar, $userId]);
                } catch (\Throwable $e) {
                    AvatarService::delete($newAvatar);
                    app_log('avatar save failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
                    flash('error', '头像保存失败，请稍后重试。');
                    redirect(route_url('/u/account') . '#account-avatar');
                }
                if ($oldAvatar !== '' && $oldAvatar !== $newAvatar) {
                    AvatarService::delete($oldAvatar);
                }
                flash('success', '头像已更新。');
                redirect(route_url('/u/account') . '#account-avatar');

            case 'remove_avatar':
                $oldAvatar = (string) (Database::value('SELECT avatar FROM users WHERE id = ?', [$userId]) ?? '');
                if ($oldAvatar === '') {
                    flash('info', '当前还没有设置头像。');
                    redirect(route_url('/u/account') . '#account-avatar');
                }
                Database::run('UPDATE users SET avatar = NULL WHERE id = ?', [$userId]);
                AvatarService::delete($oldAvatar);
                flash('success', '头像已移除，已恢复为用户名首字母头像。');
                redirect(route_url('/u/account') . '#account-avatar');

            case 'email':
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                if (!Mailer::isEmail($email) || strlen($email) > 190) {
                    flash('error', '请输入有效的邮箱地址。');
                    redirect(route_url('/u/account'));
                }
                $owner = Database::value('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $userId]);
                if ($owner !== null) {
                    flash('error', '该邮箱已被其他账号使用。');
                    redirect(route_url('/u/account'));
                }
                Database::run('UPDATE users SET email = ? WHERE id = ?', [$email, $userId]);
                flash('success', '登录邮箱已更新为 ' . $email . '。');
                redirect(route_url('/u/account'));

            case 'password':
                $row = Database::fetch('SELECT password_hash, password_set FROM users WHERE id = ?', [$userId]);
                if ($row === null) {
                    flash('error', '账号不存在。');
                    redirect(route_url('/u/account'));
                }
                $current = (string) ($_POST['current_password'] ?? '');
                $new = (string) ($_POST['new_password'] ?? '');
                $confirm = (string) ($_POST['new_password_confirm'] ?? '');
                if ((int) ($row['password_set'] ?? 1) === 1) {
                    if ($current === '' || !password_verify($current, (string) $row['password_hash'])) {
                        flash('error', '当前密码不正确。');
                        redirect(route_url('/u/account'));
                    }
                }
                $min = $isAdmin ? 10 : 8;
                if (strlen($new) < $min) {
                    flash('error', '新密码至少需要 ' . $min . ' 位字符。');
                    redirect(route_url('/u/account'));
                }
                if (strlen($new) > 72) {
                    flash('error', '新密码不能超过 72 个字节。');
                    redirect(route_url('/u/account'));
                }
                if ($new !== $confirm) {
                    flash('error', '两次输入的新密码不一致。');
                    redirect(route_url('/u/account'));
                }
                Database::run('UPDATE users SET password_hash = ?, password_set = 1 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $userId]);
                session_regenerate_id(true);
                flash('success', '登录密码已更新。');
                redirect(route_url('/u/account'));

            case 'unlink_github':
                $row = Database::fetch('SELECT password_set FROM users WHERE id = ?', [$userId]);
                if ($row === null) {
                    flash('error', '账号不存在。');
                    redirect(route_url('/u/account'));
                }
                if ((int) ($row['password_set'] ?? 1) !== 1) {
                    flash('error', '请先设置登录密码，再解除 GitHub 绑定，避免无法登录。');
                    redirect(route_url('/u/account'));
                }
                Database::run('UPDATE users SET github_id = NULL, github_login = NULL WHERE id = ?', [$userId]);
                flash('success', '已解除 GitHub 绑定。');
                redirect(route_url('/u/account'));

            case 'unlink_iam':
                $row = Database::fetch('SELECT password_set FROM users WHERE id = ?', [$userId]);
                if ($row === null) {
                    flash('error', '账号不存在。');
                    redirect(route_url('/u/account'));
                }
                if ((int) ($row['password_set'] ?? 1) !== 1) {
                    flash('error', '请先设置登录密码，再解除 IAM 绑定，避免无法登录。');
                    redirect(route_url('/u/account'));
                }
                Database::run('UPDATE users SET iam_issuer = NULL, iam_id = NULL, iam_login = NULL WHERE id = ?', [$userId]);
                flash('success', '已解除 IAM 绑定。');
                redirect(route_url('/u/account'));

            default:
                flash('error', '未知的账户操作。');
                redirect(route_url('/u/account'));
        }
    }

    private function canUpload(array $user): bool
    {
        return ($user['role'] ?? Auth::ROLE_USER) === Auth::ROLE_ADMIN || setting_on('allow_user_upload');
    }

    private function layoutData(string $active, string $title, array $extra = []): array
    {
        $siteName = (string) setting('site_name', 'Pixora');
        return array_merge([
            'pageTitle' => $title . ' · ' . $siteName,
            'activeUserNav' => $active,
            'user' => Auth::user(),
            'siteName' => $siteName,
            'pageHeadingTitle' => null,
            'pageHeadingSubtitle' => null,
            'pageHeadingAction' => null,
            'pageScript' => null,
        ], $extra);
    }

    private function requireUser(): void
    {
        if (Auth::check()) {
            return;
        }
        if (request_wants_json()) {
            json_error('请先登录。', 401);
        }
        flash('error', '请先登录后再继续。');
        redirect(route_url('/login'));
    }
}
