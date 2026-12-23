<?php
$pageTitle = $pageTitle ?? 'Pixora';
$metaDescription = $metaDescription ?? 'Pixora 自托管图床与图片管理服务';
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDescription) ?>">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0f1822">
<link rel="icon" href="<?= e(asset_url('favicon.svg')) ?>" type="image/svg+xml">
<script nonce="<?= e(csp_nonce()) ?>">(function(){try{var t=localStorage.getItem('pixora-theme');if(t!=='light'&&t!=='dark'){t=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}document.documentElement.dataset.theme=t;}catch(e){document.documentElement.dataset.theme='light';}})();</script>
<link rel="stylesheet" href="<?= e(asset_url('app.css')) ?>">
