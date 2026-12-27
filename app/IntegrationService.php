<?php
declare(strict_types=1);

namespace Pixora;

final class IntegrationService
{
    public const TOKEN_PREFIX = 'pxi_';

    public static function findByPlain(string $plain, bool $touch = true): ?array
    {
        if ($plain === '' || !str_starts_with($plain, self::TOKEN_PREFIX)) {
            return null;
        }
        $row = Database::fetch(
            'SELECT id, user_id, name, site_url, description, prefix, status, last_used_at, created_at FROM integrations WHERE token_hash = ?',
            [hash('sha256', $plain)]
        );
        if ($row === null) {
            return null;
        }
        if ($touch) {
            Database::run('UPDATE integrations SET last_used_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $row['id']]);
        }
        return $row;
    }

    /**
     * @return array{plain:string,prefix:string,hash:string}
     */
    public static function generateToken(): array
    {
        $plain = self::TOKEN_PREFIX . bin2hex(random_bytes(24));
        return [
            'plain' => $plain,
            'prefix' => substr($plain, 0, 12),
            'hash' => hash('sha256', $plain),
        ];
    }

    public static function owner(array $integration): ?array
    {
        $ownerId = (int) ($integration['user_id'] ?? 0);
        if ($ownerId <= 0) {
            return null;
        }
        $owner = Database::fetch('SELECT id, role, status FROM users WHERE id = ?', [$ownerId]);
        if ($owner === null || ($owner['status'] ?? 'active') !== 'active') {
            return null;
        }
        return $owner;
    }

    /**
     * 校验外部站点地址；允许留空，填写时只允许 http/https 且不能带查询参数或账号信息。
     */
    public static function validateSiteUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        if (strlen($url) > 200 || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '站点地址需为 200 个字符以内的完整网址，例如 https://blog.example.com。';
        }
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return '站点地址必须以 http:// 或 https:// 开头。';
        }
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            return '站点地址不能包含查询参数、锚点或账号信息。';
        }
        return null;
    }
}
