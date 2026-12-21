<?php
declare(strict_types=1);

namespace Pixora;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::token()) . '">';
    }

    public static function check(?string $token = null): bool
    {
        if ($token === null) {
            $token = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        }
        $expected = $_SESSION['_csrf'] ?? '';
        return is_string($token) && $token !== '' && is_string($expected) && $expected !== ''
            && hash_equals($expected, $token);
    }

    public static function requireValid(bool $json = false): void
    {
        if (self::check()) {
            return;
        }
        if ($json) {
            json_error('页面校验已过期，请刷新页面后重试。', 419);
        }
        http_response_code(419);
        render('errors/419', ['pageTitle' => '请求已过期'], 'layouts/plain');
        exit;
    }
}
