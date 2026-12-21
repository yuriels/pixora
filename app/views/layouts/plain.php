<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? 'Pixora', 'metaDescription' => 'Pixora']) ?>
</head>
<body class="plain-body">
<?= partial('partials/icons') ?>
<header class="plain-top">
    <a class="brand" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= brand_html('brand') ?></a>
    <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
        <span class="theme-icon-sun"><?= icon('sun') ?></span>
        <span class="theme-icon-moon"><?= icon('moon') ?></span>
    </button>
</header>
<main class="plain-main">
    <div class="flash-stack plain-flashes" aria-live="polite"><?= partial('partials/flashes') ?></div>
    <?= $content ?>
</main>
<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.PIXORA = {};</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
</body>
</html>
