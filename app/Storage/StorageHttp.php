<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

final class StorageHttp
{
    /**
     * @param array<int,string> $headers
     * @param array<string,mixed>|null $multipart
     * @return array{status:int,body:string}
     */
    public static function request(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        ?string $filePath = null,
        ?array $multipart = null,
        int $timeout = 45
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('当前 PHP 未启用 cURL 扩展，无法访问云存储。');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('无法初始化 HTTP 请求。');
        }
        $method = strtoupper($method);
        $headers[] = 'Expect:';
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERAGENT => 'Pixora/' . (defined('PIXORA_VERSION') ? PIXORA_VERSION : 'storage'),
        ];
        $fileHandle = null;
        if ($multipart !== null) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_CUSTOMREQUEST] = 'POST';
            $options[CURLOPT_POSTFIELDS] = $multipart;
        } elseif ($filePath !== null && $method === 'PUT') {
            $fileHandle = @fopen($filePath, 'rb');
            if ($fileHandle === false) {
                curl_close($ch);
                throw new RuntimeException('无法读取待上传的本地文件。');
            }
            $options[CURLOPT_UPLOAD] = true;
            $options[CURLOPT_CUSTOMREQUEST] = 'PUT';
            $options[CURLOPT_INFILE] = $fileHandle;
            $options[CURLOPT_INFILESIZE] = (int) filesize($filePath);
        } elseif ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        curl_setopt_array($ch, $options);
        $responseBody = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if (is_resource($fileHandle)) {
            fclose($fileHandle);
        }
        curl_close($ch);
        if ($responseBody === false || $errno !== 0) {
            throw new RuntimeException('网络请求失败：' . ($error !== '' ? $error : 'cURL 错误 ' . $errno));
        }
        return ['status' => $status, 'body' => (string) $responseBody];
    }

    /**
     * 从服务商响应中提取尽量简短、不含凭据的错误信息。
     *
     * @param array{status:int,body:string} $response
     */
    public static function errorMessage(array $response, string $fallback = '请求失败'): string
    {
        $status = (int) $response['status'];
        $body = trim((string) $response['body']);
        $decoded = $body !== '' ? json_decode($body, true) : null;
        if (is_array($decoded)) {
            foreach (['message', 'Message', 'error', 'Error', 'msg', 'errmsg'] as $key) {
                if (isset($decoded[$key]) && is_string($decoded[$key]) && trim($decoded[$key]) !== '') {
                    $message = trim($decoded[$key]);
                    if (isset($decoded['code']) && is_scalar($decoded['code'])) {
                        $message = (string) $decoded['code'] . ': ' . $message;
                    }
                    return $fallback . '（HTTP ' . $status . '：' . mb_substr($message, 0, 160, 'UTF-8') . '）';
                }
            }
        }
        if ($body !== '') {
            $snippet = preg_replace('/\s+/', ' ', strip_tags($body)) ?? '';
            if ($snippet !== '') {
                return $fallback . '（HTTP ' . $status . '：' . mb_substr($snippet, 0, 160, 'UTF-8') . '）';
            }
        }
        return $fallback . '（HTTP ' . $status . '）';
    }
}
