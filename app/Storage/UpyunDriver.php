<?php
declare(strict_types=1);

namespace Pixora\Storage;

use RuntimeException;

final class UpyunDriver extends BaseDriver
{
    public function id(): string
    {
        return 'upyun';
    }

    public function label(): string
    {
        return '又拍云';
    }

    public function put(string $key, string $localFile, string $mime): void
    {
        $url = $this->objectUrl(ltrim($key, '/'));
        $headers = [
            'Date: ' . $this->dateHeader(),
            'Authorization: ' . $this->authorization('PUT', $url),
            'Content-Type: ' . $mime,
        ];
        $response = StorageHttp::request('PUT', $url, $headers, null, $localFile);
        if (!in_array($response['status'], [200, 201, 204], true)) {
            throw new RuntimeException(StorageHttp::errorMessage($response, '又拍云上传失败'));
        }
    }

    public function delete(string $key): bool
    {
        $url = $this->objectUrl(ltrim($key, '/'));
        $headers = [
            'Date: ' . $this->dateHeader(),
            'Authorization: ' . $this->authorization('DELETE', $url),
        ];
        $response = StorageHttp::request('DELETE', $url, $headers);
        if (in_array($response['status'], [200, 204, 404], true)) {
            return true;
        }
        throw new RuntimeException(StorageHttp::errorMessage($response, '又拍云删除失败'));
    }

    public function publicUrl(string $key): string
    {
        $key = ltrim($key, '/');
        $domain = trim((string) ($this->config['domain'] ?? ''));
        if ($domain === '') {
            $domain = 'https://' . $this->bucket() . '.test.upcdn.net';
        }
        return self::joinUrl($domain, self::encodePath($key));
    }

    private function objectUrl(string $key): string
    {
        $endpoint = rtrim((string) (($this->config['endpoint'] ?? '') ?: 'https://v0.api.upyun.com'), '/');
        return $endpoint . '/' . rawurlencode($this->bucket()) . '/' . self::encodePath($key);
    }

    private function authorization(string $method, string $url): string
    {
        $operator = $this->need('operator', '操作员');
        $password = $this->need('password', '操作员密码');
        $uri = parse_url($url, PHP_URL_PATH);
        $signature = md5(md5($password) . '&' . $method . '&' . ($uri ?: '/') . '&' . $this->dateHeader());
        return 'UPYUN ' . $operator . ':' . $signature;
    }

    private function dateHeader(): string
    {
        return gmdate('D, d M Y H:i:s \G\M\T');
    }

    private function bucket(): string
    {
        return $this->need('bucket', 'Bucket');
    }
}
