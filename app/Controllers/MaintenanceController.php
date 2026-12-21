<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\BackupService;
use Pixora\Csrf;
use Pixora\UpdateService;
use Throwable;

final class MaintenanceController
{
    public function checkUpdate(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/app/settings') . '#update');
        }
        try {
            $status = UpdateService::check(true);
            if (!empty($status['ok'])) {
                if (!empty($status['has_update'])) {
                    $sourceLabel = (string) ($status['release']['source_label'] ?? 'GitHub Releases');
                    flash('success', '发现新版本 v' . (string) $status['latest'] . '（来源：' . $sourceLabel . '，当前 v' . PIXORA_VERSION . '）。');
                } else {
                    flash('success', '检查完成：当前 v' . PIXORA_VERSION . ' 已是最新版本。');
                }
            } else {
                flash('error', '检查更新失败：' . (string) ($status['error'] ?? '未知错误'));
            }
        } catch (Throwable $e) {
            app_log('manual update check failed', ['error' => $e->getMessage()]);
            flash('error', '检查更新失败：' . $e->getMessage());
        }
        redirect(route_url('/app/settings') . '#update');
    }

    public function applyUpdate(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/app/settings') . '#update');
        }
        try {
            $result = UpdateService::applyUpdate();
            flash('success', '已成功更新到 v' . $result['to'] . '，更新前备份已保存为 ' . $result['backup'] . '。新版本已生效，建议刷新页面确认。');
        } catch (Throwable $e) {
            app_log('auto update failed', ['error' => $e->getMessage()]);
            flash('error', $e->getMessage());
        }
        redirect(route_url('/app/settings') . '#update');
    }

    public function backupCreate(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/app/settings') . '#backup');
        }
        try {
            $backup = BackupService::create('manual');
            flash('success', '备份已创建：' . $backup['name'] . '（' . format_bytes((int) $backup['size']) . '）。建议下载一份保存到服务器之外。');
        } catch (Throwable $e) {
            app_log('manual backup failed', ['error' => $e->getMessage()]);
            flash('error', '创建备份失败：' . $e->getMessage());
        }
        redirect(route_url('/app/settings') . '#backup');
    }

    public function backupDelete(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/app/settings') . '#backup');
        }
        $name = (string) ($_POST['file'] ?? '');
        try {
            BackupService::delete($name);
            flash('success', '备份已删除：' . $name);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect(route_url('/app/settings') . '#backup');
    }

    public function backupRestore(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect(route_url('/app/settings') . '#backup');
        }
        $name = (string) ($_POST['file'] ?? '');
        try {
            $manifest = BackupService::restore($name, true);
            $version = (string) ($manifest['app_version'] ?? '');
            flash('success', '已从备份 ' . $name . ' 恢复完成' . ($version !== '' ? '（版本 v' . $version . '）' : '') . '。恢复前状态也已自动备份。');
        } catch (Throwable $e) {
            app_log('backup restore failed', ['file' => $name, 'error' => $e->getMessage()]);
            flash('error', $e->getMessage());
        }
        redirect(route_url('/app/settings') . '#backup');
    }

    public function backupDownload(): void
    {
        $this->requireAdmin();
        $name = (string) ($_GET['file'] ?? '');
        try {
            $path = BackupService::path($name);
        } catch (Throwable) {
            http_response_code(404);
            render('errors/404', ['pageTitle' => '备份不存在 · ' . setting('site_name', 'Pixora')], 'layouts/plain');
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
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
