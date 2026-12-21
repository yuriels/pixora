<?php
$pageScript = $pageScript ?? null;
$jsConfig = array_merge([
    'rewriteProbeUrl' => app_base_path() . '/__rewrite_check',
], $jsConfig ?? []);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? '安装向导 · Pixora', 'metaDescription' => 'Pixora 自托管图床安装向导']) ?>
</head>
<body class="install-body">
<?= partial('partials/icons') ?>
<header class="install-top">
    <a class="brand" href="<?= e(install_url('/install')) ?>"><?= brand_html('brand') ?></a>
    <div class="install-top-right">
        <span class="install-top-note">约 2 分钟完成</span>
        <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
            <span class="theme-icon-sun"><?= icon('sun') ?></span>
            <span class="theme-icon-moon"><?= icon('moon') ?></span>
        </button>
    </div>
</header>
<main class="install-main">
    <?= $content ?>
</main>
<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.PIXORA = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if ($pageScript): ?>
    <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
<?php endif; ?>
</body>
</html>
