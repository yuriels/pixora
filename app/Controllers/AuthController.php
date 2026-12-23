<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Csrf;
use Pixora\Database;
use Pixora\GitHub;
use Pixora\Iam;
use Pixora\Mailer;
use Pixora\RateLimiter;
use Pixora\Settings;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect(Auth::homeUrl());
        }
        $methods = self::methods();
        $prefill = $_SESSION['_auth_prefill'] ?? [];
        unset($_SESSION['_auth_prefill']);
        if (!is_array($prefill)) {
            $prefill = [];
        }
        $initial = (string) ($prefill['method'] ?? '');
        if (!in_array($initial, ['password', 'email'], true) || empty($methods[$initial])) {
            $initial = !empty($methods['password']) ? 'password' : (!empty($methods['email']) ? 'email' : '');
        }
        $data = $this->entryBase('登录');
        $data['methods'] = $methods;
        $data['initialMethod'] = $initial;
        $data['prefill'] = [
            'username' => (string) ($prefill['username'] ?? ''),
            'email' => (string) ($prefill['email'] ?? ''),
        ];
        render('auth/login', $data, 'layouts/entry');
    }

    public function login(): void
    {
        Csrf::requireValid(false);
        if (!setting_on('allow_password_login', true)) {
            flash('error', '账号密码登录已关闭，请使用其他方式登录。');
            redirect(route_url('/login'));
        }
        $identifier = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($identifier === '' || $password === '') {
            $this->rememberPrefill('password', ['username' => $identifier]);
            flash('error', '请输入用户名和密码。');
            redirect(route_url('/login'));
        }

        $bucket = 'login:' . client_ip() . ':' . strtolower($identifier);
        if (RateLimiter::tooMany($bucket, 5)) {
            $minutes = max(1, (int) ceil(RateLimiter::retryAfter($bucket) / 60));
            $this->rememberPrefill('password', ['username' => $identifier]);
            flash('error', '尝试次数过多，请在 ' . $minutes . ' 分钟后再试。');
            redirect(route_url('/login'));
        }

        $lower = strtolower($identifier);
        $user = Database::fetch(
            'SELECT id, username, email, role, status, password_hash, password_set FROM users WHERE LOWER(username) = ? OR (email IS NOT NULL AND email = ?) LIMIT 1',
            [$lower, $lower]
        );
        $ok = $user !== null
            && ($user['status'] ?? 'active') === 'active'
            && (int) ($user['password_set'] ?? 1) === 1
            && password_verify($password, (string) $user['password_hash']);
        if (!$ok) {
            RateLimiter::hit($bucket, 900);
            $this->rememberPrefill('password', ['username' => $identifier]);
            flash('error', '账号或密码不正确。');
            redirect(route_url('/login'));
        }

        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        RateLimiter::clear($bucket);
        Database::run('UPDATE users SET last_login_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $user['id']]);
        Auth::login((int) $user['id']);
        flash('success', '欢迎回来，' . $user['username'] . '。');
        redirect(Auth::homeUrl());
    }

    public function showRegister(): void
    {
        if (Auth::check()) {
            redirect(Auth::homeUrl());
        }
        $this->renderRegister([], ['username' => '', 'email' => '']);
    }

    public function register(): void
    {
        Csrf::requireValid(false);
        if (!setting_on('allow_registration')) {
            flash('error', '站点当前未开放注册。');
            redirect(route_url('/register'));
        }
        if (!setting_on('allow_password_login', true)) {
            flash('error', '账号密码注册已关闭，请使用其他方式。');
            redirect(route_url('/register'));
        }

        $bucket = 'register:ip:' . client_ip();
        if (RateLimiter::tooMany($bucket, 10)) {
            $minutes = max(1, (int) ceil(RateLimiter::retryAfter($bucket) / 60));
            flash('error', '注册请求过于频繁，请在 ' . $minutes . ' 分钟后再试。');
            redirect(route_url('/register'));
        }
        RateLimiter::hit($bucket, 3600);

        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        $old = ['username' => $username, 'email' => $email];
        $errors = [];

        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $errors['username'] = '用户名需为 3–20 位字母、数字或下划线。';
        } elseif (Database::value('SELECT id FROM users WHERE LOWER(username) = ?', [strtolower($username)]) !== null) {
            $errors['username'] = '该用户名已被使用，换一个试试。';
        }
        if (!Mailer::isEmail($email) || strlen($email) > 190) {
            $errors['email'] = '请输入有效的邮箱地址。';
        } elseif (Database::value('SELECT id FROM users WHERE email = ?', [$email]) !== null) {
            $errors['email'] = '该邮箱已被注册，可直接登录或更换邮箱。';
        }
        if (strlen($password) < 8) {
            $errors['password'] = '密码至少需要 8 位字符。';
        } elseif (strlen($password) > 72) {
            $errors['password'] = '密码不能超过 72 个字节。';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = '两次输入的密码不一致。';
        }
        if ($errors) {
            http_response_code(422);
            $this->renderRegister($errors, $old);
            return;
        }

        $now = date('Y-m-d H:i:s');
        try {
            $id = Database::insert('users', [
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'email' => $email,
                'role' => Auth::ROLE_USER,
                'status' => 'active',
                'password_set' => 1,
                'created_at' => $now,
                'last_login_at' => $now,
            ]);
        } catch (\Throwable $e) {
            app_log('register failed', ['error' => $e->getMessage()]);
            http_response_code(422);
            $errors['form'] = '注册失败，用户名或邮箱可能已被占用，请更换后重试。';
            $this->renderRegister($errors, $old);
            return;
        }

        Auth::login($id);
        flash('success', '注册成功，欢迎加入 ' . (string) setting('site_name', 'Pixora') . '。');
        redirect(Auth::homeUrl());
    }

    public function sendEmailCode(): void
    {
        if (!Csrf::check()) {
            json_error('页面校验已过期，请刷新页面后重试。', 419);
        }
        if (!setting_on('allow_email_login')) {
            json_error('邮箱验证码登录未开启。', 403);
        }
        if (!Mailer::configured()) {
            json_error('管理员尚未完成 SMTP 配置。', 503);
        }
        $raw = file_get_contents('php://input');
        $payload = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $email = strtolower(trim((string) ($payload['email'] ?? $_POST['email'] ?? '')));
        if (!Mailer::isEmail($email)) {
            json_error('请输入有效的邮箱地址。', 422);
        }

        $cooldown = 'emailcode:cooldown:' . $email;
        $hourly = 'emailcode:hour:' . $email;
        $ipBucket = 'emailcode:ip:' . client_ip();
        if (RateLimiter::tooMany($cooldown, 1)) {
            $retry = max(1, RateLimiter::retryAfter($cooldown));
            header('Retry-After: ' . $retry);
            json_error('发送太频繁，请在 ' . $retry . ' 秒后再试。', 429, ['retry_after' => $retry]);
        }
        if (RateLimiter::tooMany($hourly, 5)) {
            $retry = max(1, RateLimiter::retryAfter($hourly));
            header('Retry-After: ' . $retry);
            json_error('该邮箱验证码发送次数过多，请在 ' . max(1, (int) ceil($retry / 60)) . ' 分钟后再试。', 429, ['retry_after' => $retry]);
        }
        if (RateLimiter::tooMany($ipBucket, 20)) {
            $retry = max(1, RateLimiter::retryAfter($ipBucket));
            header('Retry-After: ' . $retry);
            json_error('当前网络发送验证码过于频繁，请稍后再试。', 429, ['retry_after' => $retry]);
        }
        RateLimiter::hit($cooldown, 60);
        RateLimiter::hit($hourly, 3600);
        RateLimiter::hit($ipBucket, 3600);

        $user = Database::fetch('SELECT id, username, email, status FROM users WHERE email = ?', [$email]);
        if ($user !== null && ($user['status'] ?? 'active') === 'active') {
            $code = (string) random_int(100000, 999999);
            $hash = hash_hmac('sha256', $code, (string) config('app_key', ''));
            $now = time();
            Database::run('DELETE FROM email_codes WHERE email = ? AND purpose = ?', [$email, 'login']);
            Database::run('DELETE FROM email_codes WHERE expires_at < ?', [$now - 86400]);
            Database::insert('email_codes', [
                'email' => $email,
                'code_hash' => $hash,
                'purpose' => 'login',
                'expires_at' => $now + 600,
                'attempts' => 0,
                'ip' => client_ip(),
                'created_at' => $now,
            ]);
            $siteName = (string) setting('site_name', 'Pixora');
            $body = $siteName . " 登录验证码\n\n"
                . '你的登录验证码是：' . $code . "\n\n"
                . "验证码 10 分钟内有效，仅可使用一次。请勿转发给他人。\n"
                . "如果这不是你本人的操作，请忽略这封邮件。\n\n"
                . $siteName . "\n" . base_url() . "\n";
            try {
                Mailer::send($email, '[' . $siteName . '] 登录验证码', $body);
            } catch (\Throwable $e) {
                RateLimiter::clear($cooldown);
                Database::run('DELETE FROM email_codes WHERE email = ? AND purpose = ?', [$email, 'login']);
                app_log('send login code failed', ['email' => $email, 'error' => $e->getMessage()]);
                json_error('验证码邮件发送失败，请联系管理员检查 SMTP 配置。', 500);
            }
        }
        json_ok(['message' => '如果该邮箱已注册，验证码已发送，请查收邮件（10 分钟内有效）。']);
    }

    public function emailLogin(): void
    {
        Csrf::requireValid(false);
        if (!setting_on('allow_email_login') || !Mailer::configured()) {
            flash('error', '邮箱验证码登录未开启。');
            redirect(route_url('/login'));
        }
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $code = trim((string) ($_POST['code'] ?? ''));
        if (!Mailer::isEmail($email) || !preg_match('/^\d{6}$/', $code)) {
            $this->rememberPrefill('email', ['email' => $email]);
            flash('error', '请输入邮箱和 6 位验证码。');
            redirect(route_url('/login'));
        }

        $bucket = 'emailverify:' . client_ip() . ':' . $email;
        if (RateLimiter::tooMany($bucket, 10)) {
            $minutes = max(1, (int) ceil(RateLimiter::retryAfter($bucket) / 60));
            $this->rememberPrefill('email', ['email' => $email]);
            flash('error', '验证码尝试次数过多，请在 ' . $minutes . ' 分钟后再试。');
            redirect(route_url('/login'));
        }
        RateLimiter::hit($bucket, 900);

        $row = Database::fetch('SELECT * FROM email_codes WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1', [$email, 'login']);
        $expected = $row ? hash_hmac('sha256', $code, (string) config('app_key', '')) : '';
        $valid = $row !== null
            && (int) $row['expires_at'] > time()
            && (int) $row['attempts'] < 5
            && hash_equals((string) $row['code_hash'], $expected);
        if (!$valid) {
            if ($row !== null) {
                Database::run('UPDATE email_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
            }
            $this->rememberPrefill('email', ['email' => $email]);
            flash('error', '验证码不正确或已过期，请重新获取。');
            redirect(route_url('/login'));
        }

        Database::run('DELETE FROM email_codes WHERE email = ? AND purpose = ?', [$email, 'login']);
        $user = Database::fetch('SELECT id, username, role, status FROM users WHERE email = ?', [$email]);
        if ($user === null || ($user['status'] ?? 'active') !== 'active') {
            $this->rememberPrefill('email', ['email' => $email]);
            flash('error', '该邮箱对应的账号不可用，请联系管理员。');
            redirect(route_url('/login'));
        }
        RateLimiter::clear($bucket);
        Database::run('UPDATE users SET last_login_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $user['id']]);
        Auth::login((int) $user['id']);
        flash('success', '欢迎回来，' . $user['username'] . '。');
        redirect(Auth::homeUrl());
    }

    public function logout(): void
    {
        Csrf::requireValid(false);
        Auth::logout();
        flash('success', '已退出登录。');
        redirect(route_url('/login'));
    }

    /**
     * @return array{password:bool,email:bool,github:bool,iam:bool}
     */
    public static function methods(): array
    {
        $password = setting_on('allow_password_login', true);
        $email = setting_on('allow_email_login') && Mailer::configured();
        $github = GitHub::enabled();
        $iam = Iam::enabled();
        if (!$password && !$email && !$github && !$iam) {
            $password = true;
        }
        return ['password' => $password, 'email' => $email, 'github' => $github, 'iam' => $iam];
    }

    private function entryBase(string $title): array
    {
        $methods = self::methods();
        $allowRegistration = setting_on('allow_registration');
        return [
            'pageTitle' => $title . ' · ' . setting('site_name', 'Pixora'),
            'metaDescription' => '登录 Pixora 自托管图床。',
            'siteName' => (string) setting('site_name', 'Pixora'),
            'methods' => $methods,
            'allowRegistration' => $allowRegistration,
            'githubEnabled' => $methods['github'],
            'githubUrl' => route_url('/auth/github'),
            'iamEnabled' => $methods['iam'],
            'iamUrl' => route_url('/auth/iam'),
            'loginUrl' => route_url('/login'),
            'registerUrl' => route_url('/register'),
            'registerEnabled' => $allowRegistration && ($methods['password'] || $methods['github'] || $methods['iam']),
            'pageScript' => 'auth.js',
        ];
    }

    private function renderRegister(array $errors, array $old): void
    {
        $data = $this->entryBase('注册');
        $data['pageTitle'] = '注册 · ' . setting('site_name', 'Pixora');
        $data['metaDescription'] = '注册 Pixora 自托管图床账号。';
        $data['methods'] = self::methods();
        $data['registrationOpen'] = setting_on('allow_registration');
        $data['passwordRegistration'] = $data['registrationOpen'] && setting_on('allow_password_login', true);
        $data['errors'] = $errors;
        $data['old'] = $old;
        render('auth/register', $data, 'layouts/entry');
    }

    private function rememberPrefill(string $method, array $values): void
    {
        $_SESSION['_auth_prefill'] = array_merge(['method' => $method], $values);
    }
}
