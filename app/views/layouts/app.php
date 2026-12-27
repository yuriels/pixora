<?php
$siteName = $siteName ?? 'Pixora';
$stats = $stats ?? ['count' => 0, 'bytes' => 0, 'disk_free' => null, 'storage_label' => '本地'];
$user = $user ?? ['username' => 'admin'];
$activeNav = $activeNav ?? '';
$topbarAction = $topbarAction ?? null;
$pageScript = $pageScript ?? null;
$initial = mb_strtoupper(mb_substr((string) ($user['username'] ?? 'A'), 0, 1, 'UTF-8'), 'UTF-8');
$navUserCount = (int) \Pixora\Database::value("SELECT COUNT(*) FROM users WHERE role != 'admin'");
$updateNotice = \Pixora\UpdateService::cachedPeek();
$hasUpdateNotice = is_array($updateNotice) && !empty($updateNotice['has_update']);
$jsConfig = array_merge([
    'csrf' => \Pixora\Csrf::token(),
    'adminTheme' => \Pixora\AdminTheme::current(),
    'adminSidebarStyle' => \Pixora\AdminTheme::sidebarStyle(),
    'adminSidebarColor' => \Pixora\AdminTheme::sidebarColor(),
    'routes' => [
        'app' => route_url('/app'),
        'library' => route_url('/app/library'),
        'integrations' => route_url('/app/integrations'),
        'users' => route_url('/app/users'),
        'settings' => route_url('/app/settings'),
        'account' => route_url('/u/account'),
        'login' => route_url('/login'),
        'upload' => route_url('/api/v1/upload'),
        'stats' => route_url('/api/v1/stats'),
        'images' => route_url('/api/v1/images'),
        'batchDelete' => route_url('/api/v1/images/batch-delete'),
        'media' => route_url('/api/v1/media'),
    ],
    'maxUploadMb' => max(1, min((int) setting('max_upload_mb', 10), php_upload_limit_mb())),
    'allowedFormats' => \Pixora\ImageService::allowedFormats(),
    'formatLabels' => ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'],
    'showOwner' => true,
], $jsConfig ?? []);
$navItems = [
    ['key' => 'upload', 'label' => '上传', 'href' => route_url('/app'), 'icon' => 'upload'],
    ['key' => 'library', 'label' => '媒体库', 'href' => route_url('/app/library'), 'icon' => 'image'],
    ['key' => 'integrations', 'label' => '接入系统', 'href' => route_url('/app/integrations'), 'icon' => 'globe'],
    ['key' => 'users', 'label' => '用户', 'href' => route_url('/app/users'), 'icon' => 'users', 'count' => $navUserCount],
    ['key' => 'settings', 'label' => '设置', 'href' => route_url('/app/settings'), 'icon' => 'settings'],
];
$adminThemeId = \Pixora\AdminTheme::current();
$adminThemeMeta = \Pixora\AdminTheme::meta($adminThemeId);
$adminThemeMode = (string) ($adminThemeMeta['mode'] ?? 'light');
$adminSidebarStyle = \Pixora\AdminTheme::sidebarStyle();
$adminSidebarColor = \Pixora\AdminTheme::sidebarColor();
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= e($adminThemeMode) ?>" data-admin-theme="<?= e($adminThemeId) ?>" data-sidebar-style="<?= e($adminSidebarStyle) ?>" data-sidebar-color="<?= e($adminSidebarColor) ?>">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => 'Pixora 自托管图床管理台', 'themeLocked' => true, 'themeMode' => $adminThemeMode, 'themeColor' => (string) ($adminThemeMeta['browser_color'] ?? '#1b2940')]) ?>
</head>
<body class="app-body">
<?= partial('partials/icons') ?>
<a class="skip-link" href="#main-content">跳到主要内容</a>
<div class="app-shell">
    <aside class="sidebar">
        <a class="sidebar-brand" href="<?= e(route_url('/app')) ?>" aria-label="<?= e($siteName) ?> 上传页">
            <?= brand_html('brand brand-dark') ?>
        </a>

        <nav class="nav" aria-label="主导航">
            <?php foreach ($navItems as $item): ?>
                <a class="nav-item<?= $activeNav === $item['key'] ? ' is-active' : '' ?>" href="<?= e($item['href']) ?>" aria-label="<?= e($item['label']) ?>"<?= $activeNav === $item['key'] ? ' aria-current="page"' : '' ?>>
                    <?= icon($item['icon']) ?>
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['count'])): ?><span class="nav-count"><?= e((string) $item['count']) ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <?php if ($hasUpdateNotice): ?>
                <a class="sidebar-update" href="<?= e(route_url('/app/settings')) ?>#update" title="发现新版本">
                    <span class="sidebar-update-dot" aria-hidden="true"></span>
                    <span class="sidebar-update-copy">
                        <strong>发现新版本 v<?= e((string) $updateNotice['latest']) ?></strong>
                        <small>当前 v<?= e(PIXORA_VERSION) ?> · 点击查看更新</small>
                    </span>
                    <?= icon('arrow-right') ?>
                </a>
            <?php endif; ?>
            <div class="storage-card">
                <div class="storage-head">
                    <span><?= icon('hard-drive') ?> 存储</span>
                    <span class="storage-live"><i></i> <span data-storage-label><?= e((string) ($stats['storage_label'] ?? '本地')) ?></span></span>
                </div>
                <p class="storage-number"><?= e(number_format($stats['count'])) ?> <small>张图片</small></p>
                <p class="storage-meta">已用 <?= e(format_bytes($stats['bytes'])) ?><?php if (($stats['disk_free'] ?? null) !== null): ?>，磁盘剩余 <?= e(format_bytes($stats['disk_free'])) ?><?php endif; ?></p>
            </div>

            <div class="account">
                <?= avatar_html($user) ?>
                <span class="account-name" title="<?= e($user['username'] ?? '') ?>"><?= e($user['username'] ?? '') ?></span>
                <div class="account-actions">
                    <a class="icon-btn" href="<?= e(route_url('/app/settings')) ?>#appearance" aria-label="后台主题" title="后台主题"><?= icon('palette') ?></a>
                    <a class="icon-btn" href="<?= e(route_url('/u/account')) ?>" aria-label="账号中心" title="账号中心"><?= icon('user') ?></a>
                    <form method="post" action="<?= e(route_url('/logout')) ?>" class="logout-form">
                        <?= \Pixora\Csrf::field() ?>
                        <button type="submit" class="icon-btn" aria-label="退出登录" title="退出登录"><?= icon('logout') ?></button>
                    </form>
                </div>
            </div>
        </div>
    </aside>

    <main class="main" id="main-content">
        <header class="topbar">
            <div class="topbar-copy">
                <h1 class="topbar-title"><?= e($topbarTitle ?? '') ?></h1>
                <p class="topbar-subtitle"><?= e($topbarSubtitle ?? '') ?></p>
            </div>
            <?php if (is_array($topbarAction)): ?>
                <a class="btn btn-<?= e($topbarAction['style'] ?? 'ghost') ?> btn-sm topbar-action" href="<?= e($topbarAction['href'] ?? '#') ?>">
                    <?= icon($topbarAction['icon'] ?? 'arrow-right') ?>
                    <span><?= e($topbarAction['label'] ?? '') ?></span>
                </a>
            <?php endif; ?>
        </header>

        <div class="flash-stack" aria-live="polite">
            <?= partial('partials/flashes') ?>
        </div>

        <div class="page-content">
            <?= $content ?>
        </div>
    </main>
</div>

<div id="toast-stack" class="toast-stack" aria-live="polite" aria-atomic="false"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.PIXORA = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if ($pageScript): ?>
    <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
<?php endif; ?>
</body>
</html>
