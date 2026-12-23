<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\AdminTheme;
use Pixora\Auth;
use Pixora\BackupService;
use Pixora\Csrf;
use Pixora\Database;
use Pixora\GitHub;
use Pixora\Iam;
use Pixora\ImageProcessor;
use Pixora\ImageService;
use Pixora\Mailer;
use Pixora\Requirements;
use Pixora\Settings;
use Pixora\StorageService;
use Pixora\UpdateService;

final class SettingsController
{
    public function index(): void
    {
        $this->requireAdmin();
        $newToken = $_SESSION['_new_token'] ?? null;
        unset($_SESSION['_new_token']);

        $tokens = Database::fetchAll('SELECT id, name, prefix, created_at, last_used_at FROM api_tokens ORDER BY id DESC');
        $stats = ImageService::stats();
        $gd = function_exists('gd_info') ? gd_info() : [];
        $siteName = (string) setting('site_name', 'Pixora');
        $admin = Auth::user();
        $userCount = (int) Database::value('SELECT COUNT(*) FROM users');
        $activeUserCount = (int) Database::value("SELECT COUNT(*) FROM users WHERE status = 'active'");
        $disabledUserCount = $userCount - $activeUserCount;
        $githubSecretSaved = trim((string) setting('github_client_secret', '')) !== '';
        $iamSecretSaved = trim((string) setting('iam_client_secret', '')) !== '';
        $smtpPasswordSaved = (string) setting('smtp_password', '') !== '';
        $githubFlag = setting_on('allow_github_login');
        $iamFlag = setting_on('allow_iam_login');

        $update = UpdateService::check(false);
        $updateRequirements = UpdateService::requirements();
        $backups = BackupService::list();
        $backupTotalBytes = 0;
        foreach ($backups as $backup) {
            $backupTotalBytes += (int) $backup['size'];
        }

        $system = [
            ['label' => '当前版本', 'value' => 'v' . PIXORA_VERSION],
            ['label' => '后台主题', 'value' => AdminTheme::label(AdminTheme::current()) . ' · ' . AdminTheme::sidebarStyleLabel(AdminTheme::sidebarStyle()) . ' · ' . AdminTheme::sidebarColorLabel(AdminTheme::sidebarColor())],
            ['label' => 'PHP 版本', 'value' => PHP_VERSION],
            ['label' => 'SQLite 版本', 'value' => (string) Database::value('SELECT sqlite_version()')],
            ['label' => 'GD 图像库', 'value' => (string) ($gd['GD Version'] ?? '未知')],
            ['label' => 'cURL 扩展', 'value' => function_exists('curl_init') ? '已启用' : '未启用（GitHub / IAM 登录与云存储需要）'],
            ['label' => '图片存储', 'value' => StorageService::activeLabel() . (StorageService::isCloud() ? ' · 新上传写入云端' : ' · 新上传写入本地')],
            ['label' => 'PHP 上传限制', 'value' => ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size')],
            ['label' => '站点地址', 'value' => base_url()],
            ['label' => '链接形式', 'value' => !empty(config('pretty_urls')) ? '简洁链接' : '兼容链接（index.php?r=…）'],
            ['label' => 'SMTP 状态', 'value' => Mailer::configured() ? '已配置 · ' . setting('smtp_host', '') : '未配置或未完整'],
            ['label' => 'GitHub 登录', 'value' => GitHub::enabled() ? '已开启' : ($githubFlag ? '已开启但配置不完整' : '未开启')],
            ['label' => 'IAM 登录', 'value' => Iam::enabled() ? '已开启' : ($iamFlag ? '已开启但配置不完整' : '未开启')],
            ['label' => '数据库位置', 'value' => 'data/pixora.sqlite（公共目录之外）'],
            ['label' => '已用存储', 'value' => format_bytes($stats['bytes']) . ' · ' . $stats['count'] . ' 张图片'],
        ];

        render('app/settings', [
            'pageTitle' => '设置 · ' . $siteName,
            'activeNav' => 'settings',
            'topbarTitle' => '设置',
            'topbarSubtitle' => '管理站点、后台外观、上传规则、云存储、用户权限、登录方式、版本更新、备份与 API 令牌。',
            'topbarAction' => null,
            'user' => $admin,
            'stats' => $stats,
            'siteName' => $siteName,
            'pageScript' => null,
            'values' => [
                'site_name' => (string) setting('site_name', 'Pixora'),
                'site_url' => (string) setting('site_url', base_url()),
                'max_upload_mb' => (int) setting('max_upload_mb', 10),
                'allowed_formats' => ImageService::allowedFormats(),
                'thumb_edge' => (int) setting('thumb_edge', 640),
                'allow_registration' => setting_on('allow_registration'),
                'allow_user_upload' => setting_on('allow_user_upload'),
                'allow_password_login' => setting_on('allow_password_login', true),
                'allow_email_login' => setting_on('allow_email_login'),
                'allow_github_login' => $githubFlag,
                'github_client_id' => (string) setting('github_client_id', ''),
                'allow_iam_login' => $iamFlag,
                'iam_issuer' => Iam::issuer(),
                'iam_client_id' => (string) setting('iam_client_id', ''),
                'smtp_host' => (string) setting('smtp_host', ''),
                'smtp_port' => (int) setting('smtp_port', 465),
                'smtp_secure' => (string) setting('smtp_secure', 'ssl'),
                'smtp_username' => (string) setting('smtp_username', ''),
                'smtp_from_email' => (string) setting('smtp_from_email', ''),
                'smtp_from_name' => (string) setting('smtp_from_name', ''),
                'update_use_mirror' => UpdateService::mirrorEnabled(),
                'update_mirror_url' => UpdateService::mirrorBaseUrl(),
                'update_source_mode' => UpdateService::sourceMode(),
                'admin_theme' => AdminTheme::current(),
                'admin_sidebar_style' => AdminTheme::sidebarStyle(),
                'admin_sidebar_color' => AdminTheme::sidebarColor(),
            ],
            'adminThemes' => AdminTheme::all(),
            'sidebarStyles' => AdminTheme::sidebarStyles(),
            'sidebarColors' => AdminTheme::sidebarColors(),
            'updateSourceModes' => UpdateService::sourceModes(),
            'updateSourceSummary' => UpdateService::sourceModeSummary(),
            'hasGithubSecret' => $githubSecretSaved,
            'hasIamSecret' => $iamSecretSaved,
            'hasSmtpPassword' => $smtpPasswordSaved,
            'githubCallbackUrl' => GitHub::callbackUrl(),
            'githubEnabled' => GitHub::enabled(),
            'iamCallbackUrl' => Iam::callbackUrl(),
            'iamEnabled' => Iam::enabled(),
            'smtpConfigured' => Mailer::configured(),
            'hasCurl' => function_exists('curl_init'),
            'storage' => StorageService::viewData(),
            'userCount' => $userCount,
            'activeUserCount' => $activeUserCount,
            'disabledUserCount' => $disabledUserCount,
            'usersUrl' => route_url('/app/users'),
            'accountUrl' => route_url('/u/account'),
            'testEmailDefault' => (string) ($admin['email'] ?? ''),
            'phpLimitMb' => Requirements::uploadLimitMb(),
            'supportedFormats' => ImageProcessor::supported(),
            'formatLabels' => ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'],
            'tokens' => $tokens,
            'newToken' => is_array($newToken) ? $newToken : null,
            'system' => $system,
            'apiUploadUrl' => route_url('/api/v1/upload'),
            'update' => $update,
            'updateRequirements' => $updateRequirements,
            'releasesPageUrl' => UpdateService::releasesPageUrl(),
            'backups' => $backups,
            'backupTotalBytes' => $backupTotalBytes,
            'backupAvailable' => BackupService::available(),
            'backupDirLabel' => 'data/backups/',
        ], 'layouts/app');
    }

    public function update(): void
    {
        $this->requireAdmin();
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            $this->redirectSettings();
        }
        $action = (string) ($_POST['action'] ?? '');
        switch ($action) {
            case 'site':
                $this->updateSite();
                break;
            case 'appearance':
                $this->updateAppearance();
                break;
            case 'upload':
                $this->updateUpload();
                break;
            case 'access':
                $this->updateAccess();
                break;
            case 'auth_methods':
                $this->updateAuthMethods();
                break;
            case 'update_source':
                $this->updateSourceSettings();
                break;
            case 'storage':
                $this->updateStorage();
                break;
            case 'test_storage':
                $this->testStorage();
                break;
            case 'test_email':
                $this->testEmail();
                break;
            case 'password':
                $this->updatePassword();
                break;
            case 'token_create':
                $this->createToken();
                break;
            case 'token_delete':
                $this->deleteToken();
                break;
            default:
                flash('error', '未知的设置操作。');
                $this->redirectSettings();
        }
    }

    private function updateSite(): void
    {
        $name = trim((string) ($_POST['site_name'] ?? ''));
        $nameLen = mb_strlen($name, 'UTF-8');
        if ($nameLen < 1 || $nameLen > 40) {
            flash('error', '站点名称需为 1–40 个字符。');
            $this->redirectSettings('site');
        }
        $url = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
        $urlError = $this->validateSiteUrl($url);
        if ($urlError !== null) {
            flash('error', $urlError);
            $this->redirectSettings('site');
        }
        Settings::setMany(['site_name' => $name, 'site_url' => $url]);
        flash('success', '站点信息已保存。');
        $this->redirectSettings('site');
    }

    private function updateAppearance(): void
    {
        $theme = (string) ($_POST['admin_theme'] ?? '');
        if (!AdminTheme::exists($theme)) {
            flash('error', '请选择有效的后台主题。');
            $this->redirectSettings('appearance');
        }
        $sidebarStyle = (string) ($_POST['admin_sidebar_style'] ?? '');
        if ($sidebarStyle === '') {
            $sidebarStyle = AdminTheme::sidebarStyle();
        }
        if (!AdminTheme::sidebarStyleExists($sidebarStyle)) {
            flash('error', '请选择有效的侧栏样式。');
            $this->redirectSettings('appearance');
        }
        $sidebarColor = (string) ($_POST['admin_sidebar_color'] ?? '');
        if ($sidebarColor === '') {
            $sidebarColor = AdminTheme::sidebarColor();
        }
        if (!AdminTheme::sidebarColorExists($sidebarColor)) {
            flash('error', '请选择有效的侧栏配色。');
            $this->redirectSettings('appearance');
        }
        Settings::setMany([
            'admin_theme' => $theme,
            'admin_sidebar_style' => $sidebarStyle,
            'admin_sidebar_color' => $sidebarColor,
        ]);
        flash('success', '后台外观已保存：' . AdminTheme::label($theme) . '，侧栏为「' . AdminTheme::sidebarStyleLabel($sidebarStyle) . ' · ' . AdminTheme::sidebarColorLabel($sidebarColor) . '」。');
        $this->redirectSettings('appearance');
    }

    private function updateUpload(): void
    {
        $limitMb = Requirements::uploadLimitMb();
        $maxMb = filter_var($_POST['max_upload_mb'] ?? null, FILTER_VALIDATE_INT);
        if ($maxMb === false || $maxMb < 1 || $maxMb > 200) {
            flash('error', '单张大小上限需为 1–200 之间的整数（MB）。');
            $this->redirectSettings('upload-rules');
        }
        if ($maxMb > $limitMb) {
            flash('error', '单张大小上限不能超过当前 PHP 上传限制（' . $limitMb . ' MB）。');
            $this->redirectSettings('upload-rules');
        }

        $supported = ImageProcessor::supported();
        $inputFormats = $_POST['formats'] ?? [];
        $formats = is_array($inputFormats) ? array_values(array_intersect($supported, array_map('strval', $inputFormats))) : [];
        if ($formats === []) {
            flash('error', '至少保留一种允许上传的图片格式。');
            $this->redirectSettings('upload-rules');
        }

        $thumbEdge = filter_var($_POST['thumb_edge'] ?? null, FILTER_VALIDATE_INT);
        if ($thumbEdge === false || $thumbEdge < 160 || $thumbEdge > 1600) {
            flash('error', '缩略图最长边需为 160–1600 之间的整数（像素）。');
            $this->redirectSettings('upload-rules');
        }

        Settings::setMany([
            'max_upload_mb' => (string) $maxMb,
            'allowed_formats' => implode(',', $formats),
            'thumb_edge' => (string) $thumbEdge,
        ]);
        flash('success', '上传规则已保存。');
        $this->redirectSettings('upload-rules');
    }

    private function updateAccess(): void
    {
        $registration = isset($_POST['allow_registration']);
        $userUpload = isset($_POST['allow_user_upload']);
        Settings::setMany([
            'allow_registration' => $registration ? '1' : '0',
            'allow_user_upload' => $userUpload ? '1' : '0',
        ]);
        $parts = [];
        $parts[] = $registration ? '已开放新用户注册' : '已关闭新用户注册';
        $parts[] = $userUpload ? '普通用户可以上传图片' : '普通用户只能查看已有图片';
        flash('success', implode('，', $parts) . '。');
        $this->redirectSettings('access');
    }

    private function updateAuthMethods(): void
    {
        $password = isset($_POST['allow_password_login']);
        $email = isset($_POST['allow_email_login']);
        $github = isset($_POST['allow_github_login']);
        $iam = isset($_POST['allow_iam_login']);

        $smtpHost = trim((string) ($_POST['smtp_host'] ?? ''));
        $smtpPortRaw = trim((string) ($_POST['smtp_port'] ?? '465'));
        $smtpSecure = (string) ($_POST['smtp_secure'] ?? 'ssl');
        $smtpUsername = trim((string) ($_POST['smtp_username'] ?? ''));
        $smtpPasswordInput = (string) ($_POST['smtp_password'] ?? '');
        $smtpFromEmail = strtolower(trim((string) ($_POST['smtp_from_email'] ?? '')));
        $smtpFromName = trim((string) ($_POST['smtp_from_name'] ?? ''));
        $githubClientId = trim((string) ($_POST['github_client_id'] ?? ''));
        $githubSecretInput = trim((string) ($_POST['github_client_secret'] ?? ''));
        $iamIssuerRaw = trim((string) ($_POST['iam_issuer'] ?? ''));
        $iamIssuer = Iam::normalizeIssuer($iamIssuerRaw);
        $iamClientId = trim((string) ($_POST['iam_client_id'] ?? ''));
        $iamSecretInput = trim((string) ($_POST['iam_client_secret'] ?? ''));

        $existingSmtpPassword = (string) Settings::get('smtp_password', '');
        $existingGithubSecret = trim((string) Settings::get('github_client_secret', ''));
        $existingIamSecret = trim((string) Settings::get('iam_client_secret', ''));
        $smtpPassword = $smtpPasswordInput !== '' ? $smtpPasswordInput : $existingSmtpPassword;
        $githubSecret = $githubSecretInput !== '' ? $githubSecretInput : $existingGithubSecret;
        $iamSecret = $iamSecretInput !== '' ? $iamSecretInput : $existingIamSecret;

        if (!$password && !$email && !$github && !$iam) {
            flash('error', '至少保留一种登录方式，避免所有账号都无法登录。');
            $this->redirectSettings('auth');
        }
        $smtpPort = filter_var($smtpPortRaw, FILTER_VALIDATE_INT);
        if ($smtpPort === false || $smtpPort < 1 || $smtpPort > 65535) {
            flash('error', 'SMTP 端口需为 1–65535 之间的整数。');
            $this->redirectSettings('auth');
        }
        if (!in_array($smtpSecure, ['ssl', 'tls', 'none'], true)) {
            flash('error', 'SMTP 加密方式无效。');
            $this->redirectSettings('auth');
        }
        if ($smtpHost !== '' && !preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $smtpHost)) {
            flash('error', 'SMTP 服务器地址格式不正确。');
            $this->redirectSettings('auth');
        }
        if ($smtpFromEmail !== '' && !Mailer::isEmail($smtpFromEmail)) {
            flash('error', 'SMTP 发件邮箱格式不正确。');
            $this->redirectSettings('auth');
        }
        if ($email) {
            if ($smtpHost === '' || !Mailer::isEmail($smtpFromEmail)) {
                flash('error', '开启邮箱验证码登录前，请填写 SMTP 服务器和有效的发件邮箱（端口与加密方式也要正确）。');
                $this->redirectSettings('auth');
            }
        }
        if ($github) {
            if (!function_exists('curl_init')) {
                flash('error', '当前 PHP 未启用 cURL 扩展，无法开启 GitHub 登录。请先在服务器上安装或启用 curl。');
                $this->redirectSettings('auth');
            }
            if ($githubClientId === '' || $githubSecret === '') {
                flash('error', '开启 GitHub 登录前，请填写 Client ID 和 Client Secret。');
                $this->redirectSettings('auth');
            }
        }
        if ($iamIssuer !== '' && !Iam::isValidIssuer($iamIssuer)) {
            flash('error', 'IAM 服务地址格式不正确：请填写以 https:// 开头的站点根地址（本机调试可使用 http://127.0.0.1 或 http://localhost）。');
            $this->redirectSettings('auth');
        }
        if ($iam) {
            if (!function_exists('curl_init')) {
                flash('error', '当前 PHP 未启用 cURL 扩展，无法开启 IAM 登录。请先在服务器上安装或启用 curl。');
                $this->redirectSettings('auth');
            }
            if ($iamIssuer === '' || $iamClientId === '') {
                flash('error', '开启 IAM 登录前，请填写 IAM 服务地址和 Client ID。');
                $this->redirectSettings('auth');
            }
        }

        if (!$password) {
            $admin = Database::fetch('SELECT email, github_id, iam_id, iam_issuer FROM users WHERE id = ?', [Auth::id()]);
            $canEmail = $email && $admin !== null && !empty($admin['email']);
            $canGithub = $github && $admin !== null && !empty($admin['github_id']);
            $canIam = $iam && $admin !== null && !empty($admin['iam_id']) && (string) ($admin['iam_issuer'] ?? '') === $iamIssuer;
            if (!$canEmail && !$canGithub && !$canIam) {
                flash('error', '关闭账号密码登录前，请先到账号中心为当前管理员填写登录邮箱、绑定 GitHub 或绑定 IAM，并开启对应登录方式，避免把自己锁在门外。');
                $this->redirectSettings('auth');
            }
        }

        if ($smtpFromName === '') {
            $smtpFromName = (string) setting('site_name', 'Pixora');
        }
        $save = [
            'allow_password_login' => $password ? '1' : '0',
            'allow_email_login' => $email ? '1' : '0',
            'allow_github_login' => $github ? '1' : '0',
            'allow_iam_login' => $iam ? '1' : '0',
            'iam_issuer' => $iamIssuer,
            'iam_client_id' => $iamClientId,
            'smtp_host' => $smtpHost,
            'smtp_port' => (string) $smtpPort,
            'smtp_secure' => $smtpSecure,
            'smtp_username' => $smtpUsername,
            'smtp_from_email' => $smtpFromEmail,
            'smtp_from_name' => $smtpFromName,
            'github_client_id' => $githubClientId,
        ];
        if ($smtpPasswordInput !== '') {
            $save['smtp_password'] = $smtpPasswordInput;
        }
        if ($githubSecretInput !== '') {
            $save['github_client_secret'] = $githubSecretInput;
        }
        if ($iamSecretInput !== '') {
            $save['iam_client_secret'] = $iamSecretInput;
        }
        Settings::setMany($save);
        flash('success', '登录方式设置已保存。');
        $this->redirectSettings('auth');
    }

    private function updateSourceSettings(): void
    {
        $mode = (string) ($_POST['update_source_mode'] ?? '');
        if (!UpdateService::isSourceMode($mode)) {
            flash('error', '请选择有效的更新源模式。');
            $this->redirectSettings('update');
        }
        $url = rtrim(trim((string) ($_POST['update_mirror_url'] ?? '')), '/');
        $usesMirror = in_array($mode, ['auto', 'auto_github', 'mirror'], true);
        if ($url === '' && $mode === 'mirror') {
            flash('error', '仅国内镜像模式需要填写国内镜像地址。');
            $this->redirectSettings('update');
        }
        if ($url !== '') {
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                flash('error', '国内镜像地址格式不正确，请填写完整的 http(s) 地址。');
                $this->redirectSettings('update');
            }
            $parts = parse_url($url);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
                flash('error', '国内镜像地址必须以 https:// 开头。');
                $this->redirectSettings('update');
            }
            if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
                flash('error', '国内镜像地址不能包含查询参数、锚点或账号信息。');
                $this->redirectSettings('update');
            }
            if ($scheme !== 'https' && !in_array($host, ['127.0.0.1', 'localhost'], true)) {
                flash('error', '国内镜像地址必须使用 HTTPS（本机地址除外）。');
                $this->redirectSettings('update');
            }
        }
        Settings::setMany([
            'update_source_mode' => $mode,
            'update_use_mirror' => ($usesMirror && $url !== '') ? '1' : '0',
            'update_mirror_url' => $url,
        ]);
        UpdateService::clearCache();
        $summary = UpdateService::sourceModeSummary($mode);
        flash('success', '更新源设置已保存：' . $summary . '。');
        $this->redirectSettings('update');
    }

    private function updateStorage(): void
    {
        try {
            $save = StorageService::prepareSettings($_POST);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
            $this->redirectSettings('storage');
        }
        Settings::setMany($save);
        flash('success', '云存储设置已保存：新上传的图片将使用“' . StorageService::activeLabel() . '”，已有图片继续使用原存储位置与链接。');
        $this->redirectSettings('storage');
    }

    private function testStorage(): void
    {
        try {
            $label = StorageService::testActive();
            flash('success', '存储连接测试通过（' . $label . '）：已成功上传并删除测试对象。');
        } catch (\Throwable $e) {
            app_log('storage test failed', ['error' => $e->getMessage()]);
            flash('error', '存储连接测试失败：' . mb_substr($e->getMessage(), 0, 240, 'UTF-8'));
        }
        $this->redirectSettings('storage');
    }

    private function testEmail(): void
    {
        $target = strtolower(trim((string) ($_POST['test_email'] ?? '')));
        if (!Mailer::isEmail($target)) {
            flash('error', '请输入有效的测试收件邮箱。');
            $this->redirectSettings('auth');
        }
        if (!Mailer::configured()) {
            flash('error', '请先保存完整有效的 SMTP 配置，再发送测试邮件。');
            $this->redirectSettings('auth');
        }
        $siteName = (string) setting('site_name', 'Pixora');
        $body = "这是一封来自 {$siteName} 的 SMTP 测试邮件。\n\n"
            . "如果你收到了这封邮件，说明发信配置可以使用。\n"
            . '站点地址：' . base_url() . "\n"
            . '发送时间：' . date('Y-m-d H:i:s') . "\n";
        try {
            Mailer::send($target, '[' . $siteName . '] SMTP 测试邮件', $body);
            flash('success', '测试邮件已发送到 ' . $target . '，请查收（也检查一下垃圾箱）。');
        } catch (\Throwable $e) {
            app_log('smtp test failed', ['target' => $target, 'error' => $e->getMessage()]);
            flash('error', '测试邮件发送失败：' . $e->getMessage());
        }
        $this->redirectSettings('auth');
    }

    private function updatePassword(): void
    {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        $user = Auth::user();
        $row = $user ? Database::fetch('SELECT password_hash FROM users WHERE id = ?', [$user['id']]) : null;
        if ($row === null || !password_verify($current, (string) $row['password_hash'])) {
            flash('error', '当前密码不正确。');
            $this->redirectSettings('security');
        }
        if (strlen($new) < 10) {
            flash('error', '新密码至少需要 10 位字符。');
            $this->redirectSettings('security');
        }
        if (strlen($new) > 72) {
            flash('error', '新密码不能超过 72 个字节。');
            $this->redirectSettings('security');
        }
        if ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致。');
            $this->redirectSettings('security');
        }
        Database::run('UPDATE users SET password_hash = ?, password_set = 1 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        flash('success', '登录密码已更新，下次登录请使用新密码。');
        $this->redirectSettings('security');
    }

    private function createToken(): void
    {
        $name = trim((string) ($_POST['token_name'] ?? ''));
        $len = mb_strlen($name, 'UTF-8');
        if ($len < 1 || $len > 40) {
            flash('error', '令牌名称需为 1–40 个字符。');
            $this->redirectSettings('api');
        }
        $plain = 'pxr_' . bin2hex(random_bytes(20));
        $prefix = substr($plain, 0, 10);
        Database::insert('api_tokens', [
            'user_id' => Auth::id(),
            'name' => $name,
            'token_hash' => hash('sha256', $plain),
            'prefix' => $prefix,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $_SESSION['_new_token'] = ['plain' => $plain, 'name' => $name, 'prefix' => $prefix];
        flash('success', 'API 令牌已创建。明文只显示这一次，请立即复制保存。');
        $this->redirectSettings('api');
    }

    private function deleteToken(): void
    {
        $id = (int) ($_POST['token_id'] ?? 0);
        if ($id <= 0) {
            flash('error', '令牌不存在。');
            $this->redirectSettings('api');
        }
        Database::run('DELETE FROM api_tokens WHERE id = ?', [$id]);
        flash('success', 'API 令牌已吊销，使用它的脚本将无法继续上传。');
        $this->redirectSettings('api');
    }

    private function validateSiteUrl(string $url): ?string
    {
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '请填写完整的站点地址，例如 https://img.example.com。';
        }
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $expectedBase = app_base_path();
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return '站点地址必须以 http:// 或 https:// 开头。';
        }
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return '站点地址不能包含查询参数、锚点或账号信息。';
        }
        if ($path !== $expectedBase) {
            $suffix = $expectedBase === '' ? '域名根目录（末尾不要带路径）' : '需要以 ' . $expectedBase . ' 结尾';
            return '站点地址的路径与当前安装位置不一致，' . $suffix . '。';
        }
        return null;
    }

    private function redirectSettings(string $anchor = ''): never
    {
        redirect(route_url('/app/settings') . ($anchor !== '' ? '#' . $anchor : ''));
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
