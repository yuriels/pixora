<?php
$pageTitle = $pageTitle ?? 'Pixora';
$metaDescription = $metaDescription ?? 'Pixora 自托管图床与图片管理服务';
$themeLocked = !empty($themeLocked);
$themeMode = in_array($themeMode ?? '', ['light', 'dark'], true) ? $themeMode : '';
$themeColor = (string) ($themeColor ?? '#1b2940');
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDescription) ?>">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="<?= e($themeColor) ?>">
<link rel="icon" href="<?= e(asset_url('favicon.svg')) ?>" type="image/svg+xml">
<script nonce="<?= e(csp_nonce()) ?>">(function(){try{var locked=<?= $themeLocked ? 'true' : 'false' ?>;var forced=<?= json_encode($themeMode, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;var t=forced;if(!locked||(t!=='light'&&t!=='dark')){t=localStorage.getItem('pixora-theme');if(t!=='light'&&t!=='dark'){t=window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}}document.documentElement.dataset.theme=t;}catch(e){document.documentElement.dataset.theme=<?= json_encode($themeMode ?: 'light') ?>;}})();</script>
<link rel="stylesheet" href="<?= e(asset_url('app.css')) ?>">
