<?php
declare(strict_types=1);

namespace Pixora;

use RuntimeException;

/**
 * 统一身份中心（IAM）/ OpenID Connect 登录客户端。
 * 通过 Discovery 获取端点，使用授权码 + PKCE（S256），并校验 RS256 ID Token。
 */
final class Iam
{
    /** @var array{issuer:string,endpoints:array<string,string>}|null */
    private static ?array $discoveryCache = null;

    /** @var array<string,array<int,array<string,mixed>>> */
    private static array $jwksCache = [];

    public static function enabled(): bool
    {
        $issuer = self::issuer();
        return setting_on('allow_iam_login')
            && $issuer !== ''
            && self::clientId() !== ''
            && self::isValidIssuer($issuer);
    }

    public static function issuer(): string
    {
        return self::normalizeIssuer((string) Settings::get('iam_issuer', ''));
    }

    public static function normalizeIssuer(string $issuer): string
    {
        return rtrim(trim($issuer), '/');
    }

    public static function isValidIssuer(string $issuer): bool
    {
        $issuer = self::normalizeIssuer($issuer);
        if ($issuer === '' || strlen($issuer) > 500 || preg_match('/[\s\x00-\x1f]/', $issuer)) {
            return false;
        }
        $parts = parse_url($issuer);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }
        return self::allowedUrl($issuer);
    }

    public static function clientId(): string
    {
        return trim((string) Settings::get('iam_client_id', ''));
    }

    public static function clientSecret(): string
    {
        return trim((string) Settings::get('iam_client_secret', ''));
    }

    public static function callbackUrl(): string
    {
        return route_url('/auth/iam/callback');
    }

    /**
     * 读取 Discovery 文档中的授权、令牌、UserInfo 与 JWKS 端点。
     *
     * @return array<string,string>
     */
    public static function discovery(bool $refresh = false): array
    {
        $issuer = self::issuer();
        if (!self::isValidIssuer($issuer)) {
            throw new RuntimeException('IAM 服务地址未配置或格式不正确。');
        }
        if (!$refresh && self::$discoveryCache !== null && self::$discoveryCache['issuer'] === $issuer) {
            return self::$discoveryCache['endpoints'];
        }
        // 标准路径优先；若 IAM 站点未启用 URL 重写（/\.well-known 被 Web 服务器直接返回 404），
        // 回退到 IAM 自带的 index.php?r= 兼容地址。
        $candidates = [
            $issuer . '/.well-known/openid-configuration',
            $issuer . '/index.php?' . http_build_query(['r' => '/.well-known/openid-configuration']),
        ];
        $data = null;
        $errors = [];
        foreach ($candidates as $url) {
            try {
                $data = self::requestJson('GET', $url, ['Accept: application/json'], null, 'Discovery');
                break;
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if (!is_array($data)) {
            throw new RuntimeException('IAM Discovery 获取失败：' . implode('；', $errors) . '。请确认 IAM 服务地址正确，且 IAM 站点允许访问 /.well-known/openid-configuration 或 index.php?r= 兼容地址。');
        }
        $discoveredIssuer = self::normalizeIssuer((string) ($data['issuer'] ?? ''));
        if ($discoveredIssuer !== $issuer) {
            throw new RuntimeException('IAM Discovery 返回的 issuer 与后台填写的服务地址不一致。');
        }
        $endpoints = [];
        foreach (['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri'] as $key) {
            $value = trim((string) ($data[$key] ?? ''));
            if ($value === '') {
                throw new RuntimeException('IAM Discovery 缺少必需的端点：' . $key . '。');
            }
            if (!self::allowedUrl($value) || !self::sameOrigin($value, $issuer)) {
                throw new RuntimeException('IAM Discovery 返回的端点地址不安全或与配置的服务地址不一致。');
            }
            $endpoints[$key] = $value;
        }
        self::$discoveryCache = ['issuer' => $issuer, 'endpoints' => $endpoints];
        return $endpoints;
    }

    /**
     * 生成授权请求地址与一次性校验参数。
     *
     * @return array{url:string,state:string,nonce:string,verifier:string,issuer:string}
     */
    public static function createAuthRequest(): array
    {
        $discovery = self::discovery();
        $state = bin2hex(random_bytes(24));
        $nonce = bin2hex(random_bytes(24));
        $verifier = self::base64url(random_bytes(48));
        $challenge = self::base64url(hash('sha256', $verifier, true));
        $params = [
            'response_type' => 'code',
            'client_id' => self::clientId(),
            'redirect_uri' => self::callbackUrl(),
            'scope' => 'openid profile email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];
        $base = $discovery['authorization_endpoint'];
        $url = $base . (str_contains($base, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return ['url' => $url, 'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'issuer' => self::issuer()];
    }

    /**
     * 使用授权码与 PKCE verifier 换取令牌。
     *
     * @return array<string,mixed>
     */
    public static function exchangeCode(string $code, string $verifier): array
    {
        if ($code === '' || $verifier === '') {
            throw new RuntimeException('IAM 登录缺少授权码或校验参数，请重新发起登录。');
        }
        $discovery = self::discovery();
        $params = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => self::callbackUrl(),
            'client_id' => self::clientId(),
            'code_verifier' => $verifier,
        ];
        $secret = self::clientSecret();
        if ($secret !== '') {
            $params['client_secret'] = $secret;
        }
        $data = self::requestJson(
            'POST',
            $discovery['token_endpoint'],
            ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
            http_build_query($params, '', '&', PHP_QUERY_RFC3986),
            '令牌交换'
        );
        if (empty($data['access_token']) || !is_string($data['access_token'])) {
            throw new RuntimeException('IAM 未返回访问令牌。');
        }
        return $data;
    }

    /**
     * 校验 ID Token 并读取 UserInfo，返回登录所需的用户资料。
     *
     * @param array<string,mixed> $tokenData
     * @return array{sub:string,login:string,name:string,email:?string}
     */
    public static function fetchProfile(array $tokenData, string $expectedNonce): array
    {
        $idToken = is_string($tokenData['id_token'] ?? null) ? $tokenData['id_token'] : '';
        if ($idToken === '') {
            throw new RuntimeException('IAM 未返回 ID Token，无法确认登录身份。');
        }
        $claims = self::verifyIdToken($idToken, $expectedNonce);

        $discovery = self::discovery();
        $userinfo = self::requestJson(
            'GET',
            $discovery['userinfo_endpoint'],
            ['Accept: application/json', 'Authorization: Bearer ' . (string) $tokenData['access_token']],
            null,
            '用户信息'
        );
        $sub = trim((string) ($userinfo['sub'] ?? ''));
        if ($sub === '' || !hash_equals((string) ($claims['sub'] ?? ''), $sub)) {
            throw new RuntimeException('IAM 用户标识不一致，请重新登录。');
        }

        $login = self::firstString($userinfo, $claims, ['preferred_username', 'name']);
        if ($login === '') {
            $login = 'IAM 用户';
        }
        $login = mb_substr($login, 0, 100, 'UTF-8');
        $name = self::firstString($userinfo, $claims, ['name', 'preferred_username']);
        if ($name === '') {
            $name = $login;
        }

        $email = null;
        $emailVerified = self::truthy($userinfo['email_verified'] ?? false)
            || self::truthy($claims['email_verified'] ?? false);
        if ($emailVerified) {
            $candidate = strtolower(trim((string) ($userinfo['email'] ?? $claims['email'] ?? '')));
            if ($candidate !== '' && strlen($candidate) <= 190 && Mailer::isEmail($candidate)) {
                $email = $candidate;
            }
        }
        return ['sub' => $sub, 'login' => $login, 'name' => $name, 'email' => $email];
    }

    /**
     * 校验 RS256 ID Token 的签名与基本声明。
     *
     * @return array<string,mixed>
     */
    private static function verifyIdToken(string $idToken, string $expectedNonce): array
    {
        if (!function_exists('openssl_verify')) {
            throw new RuntimeException('服务器未启用 PHP openssl 扩展，无法验证 IAM 登录令牌。');
        }
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('IAM ID Token 格式不正确。');
        }
        [$headerB64, $payloadB64, $signatureB64] = $parts;
        $header = json_decode(self::base64urlDecode($headerB64), true);
        $claims = json_decode(self::base64urlDecode($payloadB64), true);
        if (!is_array($header) || !is_array($claims)) {
            throw new RuntimeException('IAM ID Token 无法解析。');
        }
        if (($header['alg'] ?? '') !== 'RS256') {
            throw new RuntimeException('IAM ID Token 仅支持 RS256 签名。');
        }
        if (self::normalizeIssuer((string) ($claims['iss'] ?? '')) !== self::issuer()) {
            throw new RuntimeException('IAM ID Token 的 iss 与配置不一致。');
        }
        $aud = $claims['aud'] ?? [];
        $audList = is_array($aud) ? $aud : [$aud];
        if (!in_array(self::clientId(), array_map('strval', $audList), true)) {
            throw new RuntimeException('IAM ID Token 的 aud 与 Client ID 不匹配。');
        }
        $now = time();
        if (isset($claims['exp']) && (int) $claims['exp'] + 60 < $now) {
            throw new RuntimeException('IAM ID Token 已过期，请重新登录。');
        }
        if (isset($claims['nbf']) && (int) $claims['nbf'] - 60 > $now) {
            throw new RuntimeException('IAM ID Token 尚未生效。');
        }
        if ($expectedNonce === '' || !hash_equals($expectedNonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('IAM ID Token 的 nonce 校验失败，请重新登录。');
        }

        $kid = is_string($header['kid'] ?? null) ? $header['kid'] : '';
        $jwk = null;
        foreach (self::jwks() as $key) {
            if (is_array($key) && ($kid === '' || (string) ($key['kid'] ?? '') === $kid)) {
                $jwk = $key;
                break;
            }
        }
        if ($jwk === null || empty($jwk['n']) || empty($jwk['e'])) {
            throw new RuntimeException('找不到匹配的 IAM 签名公钥。');
        }
        $pem = self::rsaPublicKeyToPem((string) $jwk['n'], (string) $jwk['e']);
        $signature = self::base64urlDecode($signatureB64);
        $ok = openssl_verify($headerB64 . '.' . $payloadB64, $signature, $pem, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new RuntimeException('IAM ID Token 签名校验失败。');
        }
        return $claims;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private static function jwks(bool $refresh = false): array
    {
        $issuer = self::issuer();
        if (!$refresh && isset(self::$jwksCache[$issuer])) {
            return self::$jwksCache[$issuer];
        }
        $discovery = self::discovery();
        $data = self::requestJson('GET', $discovery['jwks_uri'], ['Accept: application/json'], null, '公钥获取');
        $keys = is_array($data['keys'] ?? null) ? array_values($data['keys']) : [];
        if ($keys === []) {
            throw new RuntimeException('IAM 未提供可用的签名公钥。');
        }
        self::$jwksCache[$issuer] = $keys;
        return $keys;
    }

    /**
     * @param array<string,mixed> $response
     * @return array<string,mixed>
     */
    private static function requestJson(string $method, string $url, array $headers, ?string $body, string $context): array
    {
        $response = self::http($method, $url, $headers, $body);
        $data = json_decode($response['body'], true);
        if ($response['status'] < 200 || $response['status'] >= 300) {
            $description = is_array($data)
                ? trim((string) ($data['error_description'] ?? $data['error'] ?? ''))
                : '';
            if ($description === '') {
                $description = 'HTTP ' . $response['status'];
            }
            if (mb_strlen($description, 'UTF-8') > 200) {
                $description = mb_substr($description, 0, 200, 'UTF-8') . '…';
            }
            throw new RuntimeException('IAM ' . $context . '失败：' . $description);
        }
        if (!is_array($data)) {
            throw new RuntimeException('IAM 返回了无法解析的响应（' . $context . '）。');
        }
        return $data;
    }

    /**
     * @param array<int,string> $headers
     * @return array{status:int,body:string}
     */
    private static function http(string $method, string $url, array $headers, ?string $body): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('服务器未启用 PHP cURL 扩展，无法使用 IAM 登录。');
        }
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('无法初始化 IAM 请求。');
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
            throw new RuntimeException('请求 IAM 失败：' . ($err !== '' ? $err : '网络错误'));
        }
        return ['status' => $status, 'body' => (string) $raw];
    }

    private static function allowedUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 1000 || preg_match('/[\s\x00-\x1f]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        $scheme = strtolower((string) $parts['scheme']);
        if ($scheme === 'https') {
            return true;
        }
        if ($scheme !== 'http') {
            return false;
        }
        $host = strtolower(trim((string) $parts['host'], '[]'));
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }

    private static function sameOrigin(string $url, string $issuer): bool
    {
        $a = parse_url($url);
        $b = parse_url($issuer);
        if (!is_array($a) || !is_array($b)) {
            return false;
        }
        $schemeA = strtolower((string) ($a['scheme'] ?? ''));
        $schemeB = strtolower((string) ($b['scheme'] ?? ''));
        if ($schemeA === '' || $schemeA !== $schemeB) {
            return false;
        }
        $hostA = strtolower(trim((string) ($a['host'] ?? ''), '[]'));
        $hostB = strtolower(trim((string) ($b['host'] ?? ''), '[]'));
        if ($hostA === '' || $hostA !== $hostB) {
            return false;
        }
        $defaultPort = $schemeA === 'https' ? 443 : 80;
        $portA = (int) ($a['port'] ?? $defaultPort);
        $portB = (int) ($b['port'] ?? $defaultPort);
        return $portA === $portB;
    }

    /**
     * @param array<string,mixed> $primary
     * @param array<string,mixed> $fallback
     * @param array<int,string> $keys
     */
    private static function firstString(array $primary, array $fallback, array $keys): string
    {
        foreach ([$primary, $fallback] as $source) {
            foreach ($keys as $key) {
                $value = $source[$key] ?? null;
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }
        return '';
    }

    private static function truthy(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    private static function base64url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64urlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    private static function rsaPublicKeyToPem(string $n, string $e): string
    {
        $modulus = self::base64urlDecode($n);
        $exponent = self::base64urlDecode($e);
        $intModulus = self::derInteger($modulus);
        $intExponent = self::derInteger($exponent);
        $rsaPublicKey = "\x30" . self::derLength(strlen($intModulus) + strlen($intExponent)) . $intModulus . $intExponent;
        $bitString = "\x03" . self::derLength(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $algorithmId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $subjectPublicKeyInfo = "\x30" . self::derLength(strlen($algorithmId) + strlen($bitString)) . $algorithmId . $bitString;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . self::derLength(strlen($bytes)) . $bytes;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $encoded = ltrim(pack('N', $length), "\x00");
        return chr(0x80 | strlen($encoded)) . $encoded;
    }
}
