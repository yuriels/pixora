<?php
declare(strict_types=1);

namespace Pixora;

use RuntimeException;

final class GitHub
{
    public static function enabled(): bool
    {
        return setting_on('allow_github_login') && self::clientId() !== '' && self::clientSecret() !== '';
    }

    public static function clientId(): string
    {
        return trim((string) Settings::get('github_client_id', ''));
    }

    public static function clientSecret(): string
    {
        return trim((string) Settings::get('github_client_secret', ''));
    }

    public static function callbackUrl(): string
    {
        return route_url('/auth/github/callback');
    }

    public static function authorizeUrl(string $state): string
    {
        $base = (string) config('github_authorize_url', 'https://github.com/login/oauth/authorize');
        $query = http_build_query([
            'client_id' => self::clientId(),
            'redirect_uri' => self::callbackUrl(),
            'scope' => 'read:user user:email',
            'state' => $state,
            'allow_signup' => 'true',
        ]);
        return $base . (str_contains($base, '?') ? '&' : '?') . $query;
    }

    public static function exchangeCode(string $code): array
    {
        $url = (string) config('github_token_url', 'https://github.com/login/oauth/access_token');
        $payload = json_encode([
            'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(),
            'code' => $code,
            'redirect_uri' => self::callbackUrl(),
        ], JSON_UNESCAPED_SLASHES);
        $raw = self::request('POST', $url, [
            'Accept: application/json',
            'Content-Type: application/json',
        ], $payload === false ? '' : $payload);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('GitHub 返回了无法解析的令牌响应。');
        }
        if (!empty($data['error']) || empty($data['access_token'])) {
            $reason = (string) ($data['error_description'] ?? $data['error'] ?? '未获得访问令牌');
            throw new RuntimeException('GitHub 授权失败：' . $reason);
        }
        return $data;
    }

    /**
     * @return array{id:string,login:string,name:string,email:?string}
     */
    public static function fetchUser(string $token): array
    {
        $apiBase = rtrim((string) config('github_api_url', 'https://api.github.com'), '/');
        $user = self::requestJson('GET', $apiBase . '/user', $token);
        $id = (string) ($user['id'] ?? '');
        $login = (string) ($user['login'] ?? '');
        if ($id === '' || $login === '') {
            throw new RuntimeException('无法读取 GitHub 用户信息。');
        }
        $name = is_string($user['name'] ?? null) ? (string) $user['name'] : $login;
        $email = null;
        try {
            $emails = self::requestJson('GET', $apiBase . '/user/emails', $token);
            if (is_array($emails)) {
                $primary = null;
                $firstVerified = null;
                foreach ($emails as $item) {
                    if (!is_array($item) || empty($item['verified']) || empty($item['email'])) {
                        continue;
                    }
                    $candidate = strtolower(trim((string) $item['email']));
                    if (!Mailer::isEmail($candidate)) {
                        continue;
                    }
                    if (!empty($item['primary'])) {
                        $primary = $candidate;
                        break;
                    }
                    if ($firstVerified === null) {
                        $firstVerified = $candidate;
                    }
                }
                $email = $primary ?? $firstVerified;
            }
        } catch (\Throwable $e) {
            app_log('github emails fetch failed', ['error' => $e->getMessage()]);
        }
        if ($email === null && is_string($user['email'] ?? null)) {
            $candidate = strtolower(trim((string) $user['email']));
            if (Mailer::isEmail($candidate)) {
                $email = $candidate;
            }
        }
        return ['id' => $id, 'login' => $login, 'name' => $name, 'email' => $email];
    }

    private static function requestJson(string $method, string $url, string $token): array
    {
        $raw = self::request($method, $url, [
            'Accept: application/vnd.github+json',
            'Authorization: Bearer ' . $token,
            'X-GitHub-Api-Version: 2022-11-28',
        ]);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('GitHub 返回了无法解析的数据。');
        }
        return $data;
    }

    private static function request(string $method, string $url, array $headers, ?string $body = null): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 PHP cURL 扩展，无法使用 GitHub 登录。');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('无法初始化 GitHub 请求。');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Expect:', 'User-Agent: Pixora']),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'Pixora',
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body ?? '');
        }
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('请求 GitHub 失败：' . ($err !== '' ? $err : '网络错误'));
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('GitHub 返回异常状态（HTTP ' . $status . '）。');
        }
        return (string) $raw;
    }
}
