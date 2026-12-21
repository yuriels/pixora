<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Csrf;
use Pixora\ImageProcessor;
use Pixora\Installer;
use Pixora\Requirements;
use Throwable;

final class InstallController
{
    public function handle(string $method, string $path): void
    {
        if (has_partial_install()) {
            http_response_code(500);
            render('errors/install-partial', ['pageTitle' => '安装未完成 · Pixora'], 'layouts/install');
            return;
        }

        if ($path === '/install' && $method === 'GET') {
            $this->index();
            return;
        }
        if ($path === '/install/site' && $method === 'POST') {
            $this->saveSite();
            return;
        }
        if ($path === '/install/finish' && $method === 'POST') {
            $this->finish();
            return;
        }

        http_response_code(404);
        render('errors/404', ['pageTitle' => '页面不存在 · Pixora'], 'layouts/plain');
    }

    private function index(): void
    {
        if (is_installed()) {
            redirect(route_url('/'));
        }
        $checks = Requirements::checks();
        $failures = Requirements::failures($checks);
        $step = (int) ($_GET['step'] ?? 1);
        if ($step < 1 || $step > 3) {
            $step = 1;
        }
        if ($step > 1 && $failures !== []) {
            flash('error', '请先解决环境检查中未通过的项目。');
            redirect(install_url('/install'));
        }
        $site = $_SESSION['install']['site'] ?? null;
        if ($step === 3 && !is_array($site)) {
            redirect(install_url('/install', ['step' => 2]));
        }
        if ($step === 2 && is_array($site)) {
            $old = $this->siteToOld($site);
        } else {
            $old = $this->defaultSite();
        }

        $this->renderPage($step, $checks, $failures, is_array($site) ? $site : null, [], $old);
    }

    private function saveSite(): void
    {
        $checks = Requirements::checks();
        $failures = Requirements::failures($checks);
        if ($failures !== []) {
            flash('error', '请先解决环境检查中未通过的项目。');
            redirect(install_url('/install'));
        }
        $old = $this->formOld($_POST);
        if (!Csrf::check()) {
            http_response_code(419);
            $this->renderPage(2, $checks, $failures, null, ['_form' => '页面已过期，请重新提交。'], $old);
            return;
        }
        [$site, $errors] = $this->validateSite($_POST);
        if ($errors !== []) {
            http_response_code(422);
            $this->renderPage(2, $checks, $failures, null, $errors, $old);
            return;
        }
        $_SESSION['install']['site'] = $site;
        redirect(install_url('/install', ['step' => 3]));
    }

    private function finish(): void
    {
        $checks = Requirements::checks();
        $failures = Requirements::failures($checks);
        $site = $_SESSION['install']['site'] ?? null;
        if (!is_array($site)) {
            redirect(install_url('/install', ['step' => 2]));
        }
        $old = ['username' => trim((string) ($_POST['username'] ?? 'admin'))];
        $errors = [];
        if (!Csrf::check()) {
            $errors['_form'] = '页面已过期，请重新提交。';
        }
        $username = $old['username'];
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $errors['username'] = '用户名需为 3–20 位字母、数字或下划线。';
        }
        if (strlen($password) < 10) {
            $errors['password'] = '密码至少需要 10 位字符。';
        } elseif (strlen($password) > 72) {
            $errors['password'] = '密码不能超过 72 个字节。';
        }
        if ($password !== $confirm) {
            $errors['password_confirm'] = '两次输入的密码不一致。';
        }

        if ($errors === []) {
            try {
                $result = Installer::install($site, $username, $password);
                unset($_SESSION['install']);
                Auth::login((int) $result['admin_id']);
                flash('success', '安装完成，欢迎来到你的图床。');
                redirect(route_url('/app'));
            } catch (Throwable $e) {
                app_log('install failed', ['message' => $e->getMessage()]);
                $errors['_form'] = $e->getMessage();
            }
        }

        http_response_code(422);
        $this->renderPage(3, $checks, $failures, $site, $errors, $old);
    }

    /**
     * @return array{0:array<string,mixed>,1:array<string,string>}
     */
    private function validateSite(array $input): array
    {
        $errors = [];
        $name = trim((string) ($input['site_name'] ?? ''));
        $nameLen = mb_strlen($name, 'UTF-8');
        if ($nameLen < 1 || $nameLen > 40) {
            $errors['site_name'] = '站点名称需为 1–40 个字符。';
        }

        $url = rtrim(trim((string) ($input['site_url'] ?? '')), '/');
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            $errors['site_url'] = '请填写完整的站点地址，例如 https://img.example.com。';
        } else {
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = (string) ($parts['host'] ?? '');
            $path = rtrim((string) ($parts['path'] ?? ''), '/');
            $expectedBase = app_base_path();
            if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                $errors['site_url'] = '站点地址必须以 http:// 或 https:// 开头。';
            } elseif (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
                $errors['site_url'] = '站点地址不能包含查询参数、锚点或账号信息。';
            } elseif ($path !== $expectedBase) {
                $suffix = $expectedBase === '' ? '域名根目录（末尾不要带路径）' : '需要以 ' . $expectedBase . ' 结尾';
                $errors['site_url'] = '站点地址的路径与当前访问位置不一致，' . $suffix . '。';
            }
        }

        $phpLimit = Requirements::uploadLimitMb();
        $maxMb = filter_var($input['max_upload_mb'] ?? null, FILTER_VALIDATE_INT);
        if ($maxMb === false || $maxMb < 1 || $maxMb > 200) {
            $errors['max_upload_mb'] = '单张大小上限需为 1–200 之间的整数（MB）。';
        } elseif ($maxMb > $phpLimit) {
            $errors['max_upload_mb'] = '不能超过当前 PHP 上传限制（' . $phpLimit . ' MB），请先在 php.ini 中调大 upload_max_filesize 和 post_max_size。';
        }

        $supported = ImageProcessor::supported();
        $formatsInput = $input['formats'] ?? [];
        $formatsInput = is_array($formatsInput) ? $formatsInput : [];
        $formats = array_values(array_intersect($supported, array_map('strval', $formatsInput)));
        if ($formats === []) {
            $errors['formats'] = '至少选择一种允许上传的图片格式。';
        }

        $thumbEdge = filter_var($input['thumb_edge'] ?? null, FILTER_VALIDATE_INT);
        if ($thumbEdge === false || $thumbEdge < 160 || $thumbEdge > 1600) {
            $errors['thumb_edge'] = '缩略图最长边需为 160–1600 之间的整数（像素）。';
        }

        $pretty = (string) ($input['pretty_urls'] ?? '0') === '1';

        return [[
            'site_name' => $name,
            'site_url' => $url,
            'max_upload_mb' => (int) $maxMb,
            'allowed_formats' => $formats,
            'thumb_edge' => (int) $thumbEdge,
            'pretty_urls' => $pretty,
        ], $errors];
    }

    private function defaultSite(): array
    {
        $supported = ImageProcessor::supported();
        return [
            'site_name' => 'Pixora',
            'site_url' => detect_site_url(),
            'max_upload_mb' => (string) min(10, Requirements::uploadLimitMb()),
            'formats' => array_values(array_intersect(['jpg', 'png', 'webp', 'gif'], $supported)),
            'thumb_edge' => '640',
            'pretty_urls' => '0',
        ];
    }

    private function formOld(array $input): array
    {
        $formats = $input['formats'] ?? [];
        return [
            'site_name' => trim((string) ($input['site_name'] ?? '')),
            'site_url' => trim((string) ($input['site_url'] ?? '')),
            'max_upload_mb' => trim((string) ($input['max_upload_mb'] ?? '')),
            'formats' => is_array($formats) ? array_map('strval', $formats) : [],
            'thumb_edge' => trim((string) ($input['thumb_edge'] ?? '')),
            'pretty_urls' => (string) ($input['pretty_urls'] ?? '0') === '1' ? '1' : '0',
        ];
    }

    private function siteToOld(array $site): array
    {
        return [
            'site_name' => (string) $site['site_name'],
            'site_url' => (string) $site['site_url'],
            'max_upload_mb' => (string) $site['max_upload_mb'],
            'formats' => (array) $site['allowed_formats'],
            'thumb_edge' => (string) $site['thumb_edge'],
            'pretty_urls' => !empty($site['pretty_urls']) ? '1' : '0',
        ];
    }

    private function renderPage(int $step, array $checks, array $failures, ?array $site, array $errors, array $old): void
    {
        $formats = ImageProcessor::supported();
        render('install/index', [
            'pageTitle' => '安装向导 · Pixora',
            'step' => $step,
            'checks' => $checks,
            'failures' => $failures,
            'site' => $site,
            'errors' => $errors,
            'old' => $old,
            'phpLimitMb' => Requirements::uploadLimitMb(),
            'supportedFormats' => $formats,
            'formatLabels' => ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'],
            'pageScript' => 'install.js',
            'jsConfig' => [
                'rewriteProbeUrl' => app_base_path() . '/__rewrite_check',
            ],
        ], 'layouts/install');
    }
}
