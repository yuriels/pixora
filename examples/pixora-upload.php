<?php
declare(strict_types=1);

/**
 * Pixora 接入系统上传示例（PHP 8.2+，需要 curl 扩展）。
 *
 * 在外部站点（例如博客）的服务端引入本文件后调用 pixora_upload()，
 * 把本地头图或正文图片上传到 Pixora 媒体库，并拿到图片直链。
 *
 * 命令行测试：
 *   php examples/pixora-upload.php "https://img.example.com/api/v1/media" "pxi_你的接入令牌" /path/to/cover.jpg
 */

function pixora_upload(string $endpoint, string $token, string $filePath, int $timeout = 30): array
{
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new RuntimeException('文件不存在或不可读：' . $filePath);
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('需要启用 PHP curl 扩展。');
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => ['file' => new CURLFile($filePath)],
        CURLOPT_TIMEOUT => $timeout,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('上传请求失败：' . $error);
    }
    $payload = json_decode($body, true);
    if (!is_array($payload) || $status !== 201 || empty($payload['ok'])) {
        $message = is_array($payload) && isset($payload['error']) ? (string) $payload['error'] : 'HTTP ' . $status;
        throw new RuntimeException('Pixora 返回错误：' . $message);
    }
    return (array) $payload['data'];
}

if (PHP_SAPI === 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if ($argc !== 4) {
        fwrite(STDERR, "用法：php examples/pixora-upload.php <上传接口地址> <接入令牌> <图片路径>\n");
        exit(1);
    }
    try {
        $media = pixora_upload($argv[1], $argv[2], $argv[3]);
        echo ($media['url'] ?? '') . PHP_EOL;
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}
