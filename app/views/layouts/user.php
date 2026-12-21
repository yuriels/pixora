<?php
$siteName = $siteName ?? 'Pixora';
$user = $user ?? ['username' => 'user', 'role' => 'user'];
$activeUserNav = $activeUserNav ?? '';
$pageScript = $pageScript ?? null;
$pageHeadingTitle = $pageHeadingTitle ?? null;
$pageHeadingSubtitle = $pageHeadingSubtitle ?? null;
$pageHeadingAction = $pageHeadingAction ?? null;
$isAdmin = ($user['role'] ?? \Pixora\Auth::ROLE_USER) === \Pixora\Auth::ROLE_ADMIN;
$initial = mb_strtoupper(mb_substr((string) ($user['username'] ?? 'U'), 0, 1, 'UTF-8'), 'UTF-8');
$jsConfig = array_merge([
    'csrf' => \Pixora\Csrf::token(),
    'routes' => [
        'app' => route_url('/u'),
        'library' => route_url('/u/library'),
        'settings' => route_url('/u/account'),
        'account' => route_url('/u/account'),
        'login' => route_url('/login'),
        'upload' => route_url('/api/v1/upload'),
        'stats' => route_url('/api/v1/stats'),
        'images' => route_url('/api/v1/images'),
        'batchDelete' => route_url('/api/v1/images/batch-delete'),
    ],
    'maxUploadMb' => max(1, min((int) setting('max_upload_mb', 10), php_upload_limit_mb())),
    'allowedFormats' => \Pixora\ImageService::allowedFormats(),
    'formatLabels' => ['jpg' => 'JPG', 'png' => 'PNG', 'webp' => 'WebP', 'gif' => 'GIF'],
    'showOwner' => false,
], $jsConfig ?? []);
$navItems = [
    ['key' => 'upload', 'label' => '上传', 'href' => route_url('/u'), 'icon' => 'upload'],
    ['key' => 'library', 'label' => '我的图片', 'href' => route_url('/u/library'), 'icon' => 'image'],
    ['key' => 'account', 'label' => '账户', 'href' => route_url('/u/account'), 'icon' => 'user'],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => 'Pixora 个人图片空间']) ?>
</head>
<body class="user-body">
<?= partial('partials/icons') ?>
<a class="skip-link" href="#main-content">跳到主要内容</a>
<header class="user-header">
    <div class="user-header-inner">
        <a class="user-brand" href="<?= e($isAdmin ? route_url('/app') : route_url('/u')) ?>" aria-label="<?= e($siteName) ?> 个人空间">
            <?= brand_html('brand', false) ?>
            <span class="user-space-tag">个人空间</span>
        </a>

        <nav class="user-nav" aria-label="个人空间导航">
            <?php foreach ($navItems as $item): ?>
                <a class="user-nav-item<?= $activeUserNav === $item['key'] ? ' is-active' : '' ?>" href="<?= e($item['href']) ?>"<?= $activeUserNav === $item['key'] ? ' aria-current="page"' : '' ?>>
                    <?= icon($item['icon']) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="user-header-actions">
            <?php if ($isAdmin): ?>
                <a class="user-admin-link" href="<?= e(route_url('/app')) ?>" title="返回管理台"><?= icon('shield') ?><span>管理台</span></a>
            <?php endif; ?>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                <span class="theme-icon-sun"><?= icon('sun') ?></span>
                <span class="theme-icon-moon"><?= icon('moon') ?></span>
            </button>
            <a class="user-chip" href="<?= e(route_url('/u/account')) ?>" title="账号中心">
                <span class="avatar" aria-hidden="true"><?= e($initial) ?></span>
                <span class="user-chip-name"><?= e($user['username'] ?? '') ?></span>
            </a>
            <form method="post" action="<?= e(route_url('/logout')) ?>" class="logout-form">
                <?= \Pixora\Csrf::field() ?>
                <button type="submit" class="icon-btn" aria-label="退出登录" title="退出登录"><?= icon('logout') ?></button>
            </form>
        </div>
    </div>
</header>

<main class="user-main" id="main-content">
    <?php if ($pageHeadingTitle): ?>
        <header class="user-page-head">
            <div>
                <p class="user-page-kicker"><?= icon('aperture') ?>个人空间</p>
                <h1 class="user-page-title"><?= e($pageHeadingTitle) ?></h1>
                <?php if ($pageHeadingSubtitle): ?><p class="user-page-sub"><?= e($pageHeadingSubtitle) ?></p><?php endif; ?>
            </div>
            <?php if (is_array($pageHeadingAction)): ?>
                <a class="btn btn-<?= e($pageHeadingAction['style'] ?? 'ghost') ?> btn-sm" href="<?= e($pageHeadingAction['href'] ?? '#') ?>">
                    <?= icon($pageHeadingAction['icon'] ?? 'arrow-right') ?>
                    <span><?= e($pageHeadingAction['label'] ?? '') ?></span>
                </a>
            <?php endif; ?>
        </header>
    <?php endif; ?>

    <div class="flash-stack user-flash" aria-live="polite">
        <?= partial('partials/flashes') ?>
    </div>

    <?= $content ?>
</main>

<div id="toast-stack" class="toast-stack" aria-live="polite" aria-atomic="false"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.PIXORA = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if ($pageScript): ?>
    <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
<?php endif; ?>
</body>
</html>
