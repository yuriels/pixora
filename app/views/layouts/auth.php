<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? '登录 · Pixora', 'metaDescription' => $metaDescription ?? '登录自托管图床管理台']) ?>
</head>
<body class="auth-body">
<?= partial('partials/icons') ?>
<?= $content ?>
<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.PIXORA = <?= json_encode(['router' => route_url('/login')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
</body>
</html>
