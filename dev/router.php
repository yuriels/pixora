<?php
declare(strict_types=1);

// 本地开发用路由脚本：静态文件交还给 PHP 内置服务器，其余请求进入 public/index.php。
$path = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
$public = dirname(__DIR__) . '/public';
$file = $public . '/' . ltrim($path, '/');

if ($path !== '/' && is_file($file)) {
    return false;
}

require $public . '/index.php';
