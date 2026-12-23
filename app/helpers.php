<?php
declare(strict_types=1);

use Pixora\Csrf;
use Pixora\Settings;

/**
 * 读取配置。未安装时返回空配置。
 */
function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = CONFIG_PATH . '/config.php';
        $loaded = is_file($file) ? require $file : [];
        $config = is_array($loaded) ? $loaded : [];
    }
    if ($key === null) {
        return $config;
    }
    return array_key_exists($key, $config) ? $config[$key] : $default;
}

function is_installed(): bool
{
    return is_file(CONFIG_PATH . '/config.php') && is_file(CONFIG_PATH . '/install.lock');
}

function has_partial_install(): bool
{
    return is_file(CONFIG_PATH . '/config.php') && !is_file(CONFIG_PATH . '/install.lock');
}

function setting(string $key, mixed $default = null): mixed
{
    return Settings::get($key, $default);
}

function setting_on(string $key, bool $default = false): bool
{
    $value = setting($key, $default ? '1' : '0');
    return in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes'], true);
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * 当前应用挂载的 URL 目录前缀，例如 "" 或 "/img"。
 */
function app_base_path(): string
{
    if (is_installed()) {
        $base = (string) config('base_path', '');
        return $base === '/' ? '' : rtrim($base, '/');
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    // 不使用 dirname()：Windows 上对 "/install" 返回反斜杠，会拼出 "//assets/..." 这样的协议相对地址。
    $slash = strrpos($script, '/');
    $dir = $slash === false ? '' : rtrim(substr($script, 0, $slash), '/');
    return $dir === '' ? '' : '/' . ltrim($dir, '/');
}

function base_url(): string
{
    if (is_installed()) {
        $url = trim((string) Settings::get('site_url', config('site_url', '')));
        if ($url !== '') {
            return rtrim($url, '/');
        }
    }
    return detect_site_url();
}

function detect_site_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $scheme = $https ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';
    return $scheme . '://' . $host . app_base_path();
}

/**
 * 生成站内页面 / API 地址。安装前一律走 index.php?r=... 兼容形式。
 */
function route_url(string $path, array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    if (!is_installed()) {
        return install_url($path, $query);
    }
    $base = base_url();
    if (!empty(config('pretty_urls'))) {
        $url = $base . $path;
        if ($query) {
            $url .= '?' . http_build_query($query);
        }
        return $url;
    }
    $params = array_merge(['r' => $path], $query);
    return $base . '/index.php?' . http_build_query($params);
}

function install_url(string $path = '/install', array $query = []): string
{
    $path = '/' . ltrim($path, '/');
    $params = array_merge(['r' => $path], $query);
    return app_base_path() . '/index.php?' . http_build_query($params);
}

function asset_url(string $path): string
{
    return app_base_path() . '/assets/' . ltrim($path, '/');
}

function image_url(?string $relativePath, ?string $storageDriver = 'local'): string
{
    if ($relativePath === null || $relativePath === '') {
        return '';
    }
    return \Pixora\StorageService::publicUrl($storageDriver ?? 'local', $relativePath);
}

function avatar_url(?array $user): string
{
    $relative = is_array($user) ? (string) ($user['avatar'] ?? '') : '';
    if ($relative === '' || !preg_match('~^avatars/[A-Za-z0-9._-]+$~', $relative)) {
        return '';
    }
    return image_url($relative);
}

/**
 * 输出用户头像 HTML：已上传头像显示图片，否则回退为首字母方块。
 */
function avatar_html(array $user, string $extraClass = ''): string
{
    $classes = trim('avatar ' . $extraClass);
    $url = avatar_url($user);
    if ($url !== '') {
        return '<span class="' . e($classes) . ' avatar-has-image" aria-hidden="true"><img src="' . e($url) . '" alt="" loading="lazy" decoding="async"></span>';
    }
    $initial = mb_strtoupper(mb_substr((string) ($user['username'] ?? 'U'), 0, 1, 'UTF-8'), 'UTF-8');
    return '<span class="' . e($classes) . '" aria-hidden="true">' . e($initial) . '</span>';
}

function redirect(string $url, int $status = 302): never
{
    header('Location: ' . $url, true, $status);
    exit;
}

function json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_ok(array $data = [], int $status = 200): never
{
    json_response(['ok' => true, 'data' => $data], $status);
}

function json_error(string $message, int $status = 400, array $extra = []): never
{
    json_response(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function request_wants_json(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $requested = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    return str_contains($accept, 'application/json')
        || strtolower($requested) === 'xmlhttprequest'
        || str_contains($uri, '/api/');
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($flashes) ? $flashes : [];
}

function format_bytes(int|float $bytes): string
{
    $bytes = max(0, (float) $bytes);
    if ($bytes < 1024) {
        return (int) $bytes . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $i = -1;
    do {
        $bytes /= 1024;
        $i++;
    } while ($bytes >= 1024 && $i < count($units) - 1);
    return ($bytes >= 100 ? number_format($bytes, 0) : number_format($bytes, 1)) . ' ' . $units[$i];
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('Y-m-d H:i', $ts) : $value;
}

function csp_nonce(): string
{
    static $nonce = null;
    if ($nonce === null) {
        $nonce = base64_encode(random_bytes(16));
    }
    return $nonce;
}

function send_security_headers(): void
{
    $nonce = csp_nonce();
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-" . $nonce . "'; connect-src 'self'; font-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'self'");
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
    $path = is_installed() ? (app_base_path() ?: '/') : '/';
    session_name('pixora_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $path,
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function icon(string $name, string $class = ''): string
{
    $cls = trim('icon ' . $class);
    return '<svg class="' . e($cls) . '" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"></use></svg>';
}

function github_icon(string $class = 'icon-github'): string
{
    return '<svg class="' . e(trim($class)) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 .5C5.65.5.5 5.65.5 12c0 5.08 3.29 9.39 7.86 10.91.58.11.79-.25.79-.56 0-.28-.01-1.2-.02-2.18-3.2.7-3.88-1.36-3.88-1.36-.52-1.33-1.28-1.68-1.28-1.68-1.04-.71.08-.7.08-.7 1.15.08 1.76 1.18 1.76 1.18 1.03 1.76 2.7 1.25 3.36.96.1-.75.4-1.25.73-1.54-2.55-.29-5.24-1.28-5.24-5.69 0-1.26.45-2.28 1.18-3.09-.12-.29-.51-1.46.11-3.05 0 0 .96-.31 3.15 1.18a10.9 10.9 0 0 1 5.74 0c2.19-1.49 3.15-1.18 3.15-1.18.62 1.59.23 2.76.11 3.05.73.81 1.18 1.83 1.18 3.09 0 4.42-2.69 5.39-5.25 5.68.41.35.78 1.05.78 2.12 0 1.53-.01 2.76-.01 3.14 0 .31.21.67.8.56A11.51 11.51 0 0 0 23.5 12C23.5 5.65 18.35.5 12 .5Z"/></svg>';
}

function brand_mark(string $class = 'brand-mark'): string
{
    return '<svg class="' . e($class) . '" viewBox="0 0 40 40" aria-hidden="true" focusable="false">'
        . '<rect width="40" height="40" rx="12" fill="#2B46F0"/>'
        . '<path d="M11 20V11h9" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>'
        . '<circle cx="23.5" cy="23.5" r="7" fill="none" stroke="#fff" stroke-width="3"/>'
        . '<circle cx="23.5" cy="23.5" r="2.6" fill="#FFB21A"/>'
        . '</svg>';
}

function brand_html(string $class = 'brand', bool $showTag = true): string
{
    $name = is_installed() ? (string) setting('site_name', 'Pixora') : 'Pixora';
    if (!is_installed() && is_file(CONFIG_PATH . '/config.php')) {
        $name = 'Pixora';
    }
    $html = '<span class="' . e($class) . '">' . brand_mark()
        . '<span class="brand-text"><span class="brand-name">' . e($name) . '</span>';
    if ($showTag) {
        $html .= '<span class="brand-tag">自托管图床</span>';
    }
    return $html . '</span></span>';
}

function partial(string $template, array $data = []): string
{
    $file = VIEW_PATH . '/' . $template . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('View not found: ' . $template);
    }
    extract($data, EXTR_SKIP);
    ob_start();
    require $file;
    return (string) ob_get_clean();
}

function render(string $template, array $data = [], ?string $layout = 'layouts/app'): void
{
    $content = partial($template, $data);
    if ($layout === null) {
        echo $content;
        return;
    }
    $vars = $data;
    $vars['content'] = $content;
    echo partial($layout, $vars);
}

function old(array $data, string $key, string $default = ''): string
{
    $value = $data[$key] ?? $default;
    return is_scalar($value) ? (string) $value : $default;
}

function parse_ini_size(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    $unit = strtolower(substr($value, -1));
    $number = (float) $value;
    return match ($unit) {
        'g' => (int) ($number * 1024 * 1024 * 1024),
        'm' => (int) ($number * 1024 * 1024),
        'k' => (int) ($number * 1024),
        default => (int) $number,
    };
}

function php_upload_limit_bytes(): int
{
    $upload = parse_ini_size((string) ini_get('upload_max_filesize'));
    $post = parse_ini_size((string) ini_get('post_max_size'));
    $upload = $upload > 0 ? $upload : 1024 * 1024 * 1024;
    $post = $post > 0 ? $post : 1024 * 1024 * 1024;
    return min($upload, $post);
}

function php_upload_limit_mb(): int
{
    return max(1, (int) floor(php_upload_limit_bytes() / (1024 * 1024)));
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function app_log(string $message, array $context = []): void
{
    $dir = DATA_PATH . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;
    if ($context) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    @file_put_contents($dir . '/app.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}
