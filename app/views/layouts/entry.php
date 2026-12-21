<?php
$pageScript = $pageScript ?? null;
$jsConfig = array_merge([
    'csrf' => \Pixora\Csrf::token(),
    'routes' => [
        'login' => route_url('/login'),
        'register' => route_url('/register'),
        'emailCode' => route_url('/api/v1/auth/email-code'),
    ],
], $jsConfig ?? []);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? '登录 · Pixora', 'metaDescription' => $metaDescription ?? '登录 Pixora 自托管图床']) ?>
</head>
<body class="entry-body">
<?= partial('partials/icons') ?>
<?= $content ?>
<div id="toast-stack" class="toast-stack" aria-live="polite" aria-atomic="false"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.PIXORA = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
<?php if ($pageScript): ?>
    <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
<?php endif; ?>
</body>
</html>
