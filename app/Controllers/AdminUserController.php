<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\AvatarService;
use Pixora\Csrf;
use Pixora\Database;
use Pixora\ImageService;

final class AdminUserController
{
    public function index(): void
    {
        $this->requireAdmin();
        $users = Database::fetchAll(
            "SELECT u.id, u.username, u.email, u.role, u.status, u.password_set, u.github_login, u.iam_login, u.avatar, u.created_at, u.last_login_at,
                    COUNT(i.id) AS image_count, COALESCE(SUM(i.size + i.thumb_size), 0) AS storage_bytes
             FROM users u LEFT JOIN images i ON i.user_id = u.id
             GROUP BY u.id
             ORDER BY CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END, u.id ASC"
        );
        $active = 0;
        $disabled = 0;
        $regular = 0;
        $images = 0;
        $bytes = 0;
        foreach ($users as &$row) {
            $row['image_count'] = (int) $row['image_count'];
            $row['storage_bytes'] = (int) $row['storage_bytes'];
            $images += $row['image_count'];
            $bytes += $row['storage_bytes'];
            if (($row['status'] ?? 'active') === 'active') {
                $active++;
            } else {
                $disabled++;
            }
            if (($row['role'] ?? '') !== Auth::ROLE_ADMIN) {
                $regular++;
            }
        }
        unset($row);

        $siteName = (string) setting('site_name', 'Pixora');
        $stats = ImageService::stats();
        render('app/users', [
            'pageTitle' => '用户 · ' . $siteName,
            'activeNav' => 'users',
            'topbarTitle' => '用户',
            'topbarSubtitle' => '查看注册用户、管理账号状态与上传内容。',
            'topbarAction' => [
                'label' => '用户与登录设置',
                'href' => route_url('/app/settings') . '#access',
                'icon' => 'shield',
                'style' => 'ghost',
            ],
            'user' => Auth::user(),
            'stats' => $stats,
            'siteName' => $siteName,
            'pageScript' => null,
            'users' => $users,
            'summary' => [
                'total' => count($users),
                'regular' => $regular,
                'active' => $active,
                'disabled' => $disabled,
                'images' => $images,
                'bytes' => $bytes,
            ],
            'allowRegistration' => setting_on('allow_registration'),
            'allowUserUpload' => setting_on('allow_user_upload'),
        ], 'layouts/app');
    }

    public function action(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/app/users'));
        }
        $action = (string) ($_POST['action'] ?? '');
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $target = $targetId > 0
            ? Database::fetch('SELECT id, username, email, role, status, avatar FROM users WHERE id = ?', [$targetId])
            : null;
        if ($target === null) {
            flash('error', '用户不存在或已被删除。');
            redirect(route_url('/app/users'));
        }
        if ((int) $target['id'] === Auth::id()) {
            flash('error', '不能停用或删除当前登录的管理员账号。');
            redirect(route_url('/app/users'));
        }
        if (($target['role'] ?? '') === Auth::ROLE_ADMIN) {
            flash('error', '管理员账号不能在这里停用或删除。');
            redirect(route_url('/app/users'));
        }

        if ($action === 'toggle_status') {
            $next = ($target['status'] ?? 'active') === 'active' ? 'disabled' : 'active';
            Database::run('UPDATE users SET status = ? WHERE id = ?', [$next, $targetId]);
            if ($next === 'disabled') {
                flash('success', '已停用用户「' . $target['username'] . '」，该用户将无法继续登录。');
            } else {
                flash('success', '已恢复用户「' . $target['username'] . '」的登录权限。');
            }
        } elseif ($action === 'delete') {
            $count = ImageService::deleteAllForUser($targetId);
            $avatar = $target['avatar'] ?? null;
            Database::run('DELETE FROM users WHERE id = ?', [$targetId]);
            if (is_string($avatar) && $avatar !== '') {
                AvatarService::delete($avatar);
            }
            if (!empty($target['email'])) {
                Database::run('DELETE FROM email_codes WHERE email = ?', [$target['email']]);
            }
            flash('success', '已删除用户「' . $target['username'] . '」及其 ' . $count . ' 张图片。');
        } else {
            flash('error', '未知的用户操作。');
        }
        redirect(route_url('/app/users'));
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
