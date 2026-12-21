<?php
declare(strict_types=1);

/**
 * 生成可上传到 GitHub Release 的发布包。
 * 用法：php dev/package.php [输出路径]
 * 默认输出到当前目录下的 pixora-<版本>.zip；压缩包内顶层目录为 pixora/。
 */

if (PHP_SAPI !== 'cli') {
    exit("仅支持命令行运行。\n");
}

$root = dirname(__DIR__);
$bootstrap = (string) file_get_contents($root . '/app/bootstrap.php');
if (!preg_match("~define\\('PIXORA_VERSION',\\s*'([^']+)'\\)~", $bootstrap, $m)) {
    fwrite(STDERR, "无法读取 app/bootstrap.php 中的 PIXORA_VERSION。\n");
    exit(1);
}
$version = $m[1];
$output = $argv[1] ?? (getcwd() . '/pixora-' . $version . '.zip');
$output = str_replace('\\', '/', $output);
$outputDir = dirname($output);
if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
    fwrite(STDERR, "无法创建输出目录：{$outputDir}\n");
    exit(1);
}
@unlink($output);

if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "当前 PHP 未启用 ZipArchive 扩展，无法打包。\n");
    exit(1);
}
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "无法创建发布包：{$output}\n");
    exit(1);
}

$excludePrefixes = [
    '.git/',
    '.claude/',
    '.idea/',
    '.vscode/',
    'config/config.php',
    'config/install.lock',
    'config/.config-',
    'data/backups',
    'data/tmp',
    'data/logs/app.log',
    'data/update-check.json',
    'data/pixora.sqlite',
    'data/.install-',
    'public/uploads/i/',
    'public/uploads/avatars/',
    'data/',
];
$rootNorm = rtrim(str_replace('\\', '/', $root), '/');
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST
);
$files = 0;
foreach ($iterator as $item) {
    $full = str_replace('\\', '/', $item->getPathname());
    $rel = ltrim(substr($full, strlen($rootNorm)), '/');
    if ($rel === '' || basename($rel) === '.DS_Store' || basename($rel) === 'Thumbs.db') {
        continue;
    }
    if ($rel === 'data' || str_starts_with($rel, 'data/')) {
        // 只保留空目录占位文件，不带数据库、日志、备份与缓存。
        if (!in_array($rel, ['data/.gitkeep', 'data/logs/.gitkeep', 'data/backups/.gitkeep', 'data/backups/.htaccess', 'data/backups/index.html'], true)) {
            continue;
        }
    } elseif (in_array($rel, ['public/uploads/i/index.html'], true)) {
        // 保留占位文件，但不带任何用户图片。
    } else {
        $skip = false;
        foreach ($excludePrefixes as $prefix) {
            if (str_starts_with($rel, $prefix)) {
                $skip = true;
                break;
            }
        }
        if ($skip) {
            continue;
        }
    }
    $entry = 'pixora/' . $rel;
    if ($item->isDir()) {
        $zip->addEmptyDir($entry);
    } else {
        $zip->addFile($item->getPathname(), $entry);
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (in_array($ext, ['woff2', 'png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
            $zip->setCompressionName($entry, ZipArchive::CM_STORE);
        }
        $files++;
    }
}
$zip->close();

if (!is_file($output)) {
    fwrite(STDERR, "发布包生成失败。\n");
    exit(1);
}
echo "已生成 {$output}\n版本：{$version}\n文件数：{$files}\n大小：" . filesize($output) . " 字节\n";
