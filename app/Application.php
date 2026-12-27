<?php
declare(strict_types=1);

namespace Pixora;

use Pixora\Controllers\AdminUserController;
use Pixora\Controllers\AppController;
use Pixora\Controllers\AuthController;
use Pixora\Controllers\ImageController;
use Pixora\Controllers\InstallController;
use Pixora\Controllers\IntegrationController;
use Pixora\Controllers\MaintenanceController;
use Pixora\Controllers\MediaController;
use Pixora\Controllers\OAuthController;
use Pixora\Controllers\SettingsController;
use Pixora\Controllers\UploadController;
use Pixora\Controllers\UserController;
use Throwable;

final class Application
{
    public function __construct(private string $nonce)
    {
    }

    public function run(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = $this->resolvePath();

        try {
            if ($path === '/__rewrite_check') {
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                echo 'pixora-rewrite-ok';
                return;
            }

            if (!is_installed()) {
                if ($path === '/install' || str_starts_with($path, '/install/')) {
                    (new InstallController())->handle($method, $path);
                    return;
                }
                if (request_wants_json() || str_starts_with($path, '/api/')) {
                    json_error('系统尚未安装，请先访问安装向导。', 503);
                }
                redirect(install_url('/install'));
            }

            $this->dispatch($method, $path);
        } catch (Throwable $e) {
            $this->handleException($e, $path);
        }
    }

    private function resolvePath(): string
    {
        $r = $_GET['r'] ?? null;
        if (is_string($r) && $r !== '') {
            $decoded = parse_url($r, PHP_URL_PATH);
            $path = '/' . trim((string) $decoded, '/');
            return $path === '/' ? '/' : $path;
        }

        $uri = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
        $uri = '/' . ltrim($uri, '/');
        $base = app_base_path();
        if ($base !== '' && ($uri === $base || str_starts_with($uri, $base . '/'))) {
            $uri = substr($uri, strlen($base));
        }
        $path = '/' . trim($uri, '/');
        if ($path === '/' || $path === '/index.php') {
            return '/';
        }
        return $path;
    }

    private function dispatch(string $method, string $path): void
    {
        if ($path === '/' && $method === 'GET') {
            redirect(Auth::check() ? Auth::homeUrl() : route_url('/login'));
        }

        if ($path === '/login') {
            $controller = new AuthController();
            if ($method === 'GET') {
                $controller->showLogin();
                return;
            }
            if ($method === 'POST') {
                $controller->login();
                return;
            }
        }
        if ($path === '/login/email' && $method === 'POST') {
            (new AuthController())->emailLogin();
            return;
        }
        if ($path === '/register') {
            $controller = new AuthController();
            if ($method === 'GET') {
                $controller->showRegister();
                return;
            }
            if ($method === 'POST') {
                $controller->register();
                return;
            }
        }
        if ($path === '/api/v1/auth/email-code' && $method === 'POST') {
            (new AuthController())->sendEmailCode();
            return;
        }
        if ($path === '/auth/github' && $method === 'GET') {
            (new OAuthController())->githubStart();
            return;
        }
        if ($path === '/auth/github/callback' && $method === 'GET') {
            (new OAuthController())->githubCallback();
            return;
        }
        if ($path === '/auth/iam' && $method === 'GET') {
            (new OAuthController())->iamStart();
            return;
        }
        if ($path === '/auth/iam/callback' && $method === 'GET') {
            (new OAuthController())->iamCallback();
            return;
        }

        if ($path === '/logout' && $method === 'POST') {
            (new AuthController())->logout();
            return;
        }

        if ($path === '/account' && $method === 'GET') {
            redirect(Auth::check() ? route_url('/u/account') : route_url('/login'));
        }
        if ($path === '/u' && $method === 'GET') {
            (new UserController())->uploadPage();
            return;
        }
        if ($path === '/u/library' && $method === 'GET') {
            (new UserController())->libraryPage();
            return;
        }
        if ($path === '/u/account') {
            $controller = new UserController();
            if ($method === 'GET') {
                $controller->accountPage();
                return;
            }
            if ($method === 'POST') {
                $controller->accountUpdate();
                return;
            }
        }

        if ($path === '/app' && $method === 'GET') {
            (new AppController())->uploadPage();
            return;
        }
        if ($path === '/app/library' && $method === 'GET') {
            (new AppController())->libraryPage();
            return;
        }
        if ($path === '/app/integrations') {
            $controller = new IntegrationController();
            if ($method === 'GET') {
                $controller->index();
                return;
            }
            if ($method === 'POST') {
                $controller->update();
                return;
            }
        }
        if ($path === '/app/users' && $method === 'GET') {
            (new AdminUserController())->index();
            return;
        }
        if ($path === '/app/users/action' && $method === 'POST') {
            (new AdminUserController())->action();
            return;
        }
        if ($path === '/app/update/check' && $method === 'POST') {
            (new MaintenanceController())->checkUpdate();
            return;
        }
        if ($path === '/app/update/apply' && $method === 'POST') {
            (new MaintenanceController())->applyUpdate();
            return;
        }
        if ($path === '/app/backup/create' && $method === 'POST') {
            (new MaintenanceController())->backupCreate();
            return;
        }
        if ($path === '/app/backup/download' && $method === 'GET') {
            (new MaintenanceController())->backupDownload();
            return;
        }
        if ($path === '/app/backup/delete' && $method === 'POST') {
            (new MaintenanceController())->backupDelete();
            return;
        }
        if ($path === '/app/backup/restore' && $method === 'POST') {
            (new MaintenanceController())->backupRestore();
            return;
        }
        if ($path === '/app/settings') {
            $controller = new SettingsController();
            if ($method === 'GET') {
                $controller->index();
                return;
            }
            if ($method === 'POST') {
                $controller->update();
                return;
            }
        }

        if ($path === '/api/v1/media') {
            if ($method === 'POST') {
                (new UploadController())->upload();
                return;
            }
            if ($method === 'GET') {
                (new MediaController())->index();
                return;
            }
        }
        if (preg_match('~^/api/v1/media/(\d+)$~', $path, $matches) && $method === 'DELETE') {
            (new MediaController())->delete((int) $matches[1]);
            return;
        }
        if ($path === '/api/v1/upload' && $method === 'POST') {
            (new UploadController())->upload();
            return;
        }
        if ($path === '/api/v1/stats' && $method === 'GET') {
            (new ImageController())->stats();
            return;
        }
        if ($path === '/api/v1/images' && $method === 'GET') {
            (new ImageController())->index();
            return;
        }
        if ($path === '/api/v1/images/batch-delete' && $method === 'POST') {
            (new ImageController())->batchDelete();
            return;
        }
        if (preg_match('~^/api/v1/images/(\d+)$~', $path, $matches) && $method === 'DELETE') {
            (new ImageController())->delete((int) $matches[1]);
            return;
        }

        if (str_starts_with($path, '/api/')) {
            json_error('接口不存在。', 404);
        }

        if (str_starts_with($path, '/install')) {
            redirect(route_url('/'));
        }

        http_response_code(404);
        render('errors/404', ['pageTitle' => '页面不存在 · ' . setting('site_name', 'Pixora')], 'layouts/plain');
    }

    private function handleException(Throwable $e, string $path): void
    {
        app_log('unhandled exception', [
            'message' => $e->getMessage(),
            'file' => $e->getFile() . ':' . $e->getLine(),
            'path' => $path,
        ]);
        if (!headers_sent()) {
            http_response_code(500);
        }
        if (request_wants_json() || str_starts_with($path, '/api/')) {
            json_error('服务器开小差了，请稍后重试。', 500);
        }
        if (!headers_sent() && headers_list() === []) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $siteName = is_installed() ? (string) setting('site_name', 'Pixora') : 'Pixora';
        try {
            render('errors/500', [
                'pageTitle' => '服务器错误 · ' . $siteName,
                'detail' => !empty(config('debug')) ? $e->getMessage() : null,
            ], 'layouts/plain');
        } catch (Throwable) {
            echo '服务器开小差了，请稍后重试。';
        }
    }
}
