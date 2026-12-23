<?php
declare(strict_types=1);

namespace Pixora\Controllers;

use Pixora\Auth;
use Pixora\Database;
use Pixora\GitHub;
use Pixora\Iam;
use RuntimeException;
use Throwable;

final class OAuthController
{
    public function githubStart(): void
    {
        if (!GitHub::enabled()) {
            flash('error', 'GitHub 登录未开启或尚未完成配置。');
            redirect(route_url('/login'));
        }
        $bind = isset($_GET['bind']) && (string) $_GET['bind'] === '1';
        if ($bind && !Auth::check()) {
            flash('error', '请先登录后再绑定 GitHub。');
            redirect(route_url('/login'));
        }
        $state = bin2hex(random_bytes(16));
        $_SESSION['_oauth_state'] = [
            'value' => $state,
            'time' => time(),
            'bind' => $bind ? Auth::id() : 0,
        ];
        redirect(GitHub::authorizeUrl($state));
    }

    public function githubCallback(): void
    {
        $pending = $_SESSION['_oauth_state'] ?? null;
        unset($_SESSION['_oauth_state']);
        $bindUserId = is_array($pending) ? (int) ($pending['bind'] ?? 0) : 0;
        $failUrl = $bindUserId > 0 ? route_url('/u/account') : route_url('/login');

        try {
            if (!GitHub::enabled()) {
                throw new RuntimeException('GitHub 登录未开启或尚未完成配置。');
            }
            if (isset($_GET['error'])) {
                $reason = trim((string) $_GET['error']);
                throw new RuntimeException($reason === 'access_denied' ? '你已取消 GitHub 授权。' : 'GitHub 授权未完成，请重试。');
            }
            $state = (string) ($_GET['state'] ?? '');
            $code = (string) ($_GET['code'] ?? '');
            if (!is_array($pending)
                || $state === ''
                || !hash_equals((string) ($pending['value'] ?? ''), $state)
                || time() - (int) ($pending['time'] ?? 0) > 600
            ) {
                throw new RuntimeException('登录请求已过期或校验失败，请重新发起 GitHub 登录。');
            }
            if ($code === '') {
                throw new RuntimeException('GitHub 未返回授权码，请重试。');
            }

            $tokenData = GitHub::exchangeCode($code);
            $profile = GitHub::fetchUser((string) $tokenData['access_token']);
            $githubId = $profile['id'];
            $githubLogin = $profile['login'];
            $email = $profile['email'];

            if ($bindUserId > 0) {
                $this->bindExisting($bindUserId, $githubId, $githubLogin, $email);
                flash('success', 'GitHub 账号已绑定，下次可直接使用 GitHub 登录。');
                redirect(route_url('/u/account'));
            }

            $user = Database::fetch(
                'SELECT id, username, email, role, status, github_id FROM users WHERE github_id = ?',
                [$githubId]
            );
            if ($user !== null) {
                if (($user['status'] ?? 'active') !== 'active') {
                    throw new RuntimeException('该账号已被停用，请联系管理员。');
                }
                $this->syncLinkedProfile($user, $githubLogin, $email);
                $now = date('Y-m-d H:i:s');
                Database::run('UPDATE users SET last_login_at = ? WHERE id = ?', [$now, $user['id']]);
                Auth::login((int) $user['id']);
                flash('success', '欢迎回来，' . $user['username'] . '。');
                redirect(Auth::homeUrl());
            }

            if (!setting_on('allow_registration')) {
                throw new RuntimeException('该 GitHub 账号尚未绑定账号，且站点当前未开放注册。');
            }
            $userId = $this->createGitHubUser($githubLogin, $email, $githubId);
            Auth::login($userId);
            $fresh = Database::fetch('SELECT username FROM users WHERE id = ?', [$userId]);
            flash('success', '已通过 GitHub 创建账号并登录，欢迎 ' . (string) ($fresh['username'] ?? '') . '。');
            redirect(Auth::homeUrl());
        } catch (RuntimeException $e) {
            app_log('github oauth failed', ['error' => $e->getMessage()]);
            flash('error', $e->getMessage());
            redirect($failUrl);
        } catch (Throwable $e) {
            app_log('github oauth error', ['error' => $e->getMessage()]);
            flash('error', 'GitHub 登录失败，请稍后重试。');
            redirect($failUrl);
        }
    }

    private function bindExisting(int $userId, string $githubId, string $githubLogin, ?string $email): void
    {
        if (!Auth::check() || Auth::id() !== $userId) {
            throw new RuntimeException('登录状态已变化，请重新登录后再绑定 GitHub。');
        }
        $used = Database::value('SELECT id FROM users WHERE github_id = ? AND id != ?', [$githubId, $userId]);
        if ($used !== null) {
            throw new RuntimeException('该 GitHub 账号已绑定到其他用户。');
        }
        $current = Database::fetch('SELECT email FROM users WHERE id = ?', [$userId]);
        $data = ['github_id' => $githubId, 'github_login' => $githubLogin];
        if ($current !== null && empty($current['email']) && $email !== null) {
            $emailOwner = Database::value('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $userId]);
            if ($emailOwner === null) {
                $data['email'] = $email;
            }
        }
        Database::run(
            'UPDATE users SET github_id = ?, github_login = ?, email = ? WHERE id = ?',
            [$data['github_id'], $data['github_login'], $data['email'] ?? ($current['email'] ?? null), $userId]
        );
    }

    private function syncLinkedProfile(array $user, string $githubLogin, ?string $email): void
    {
        $set = 'github_login = ?';
        $params = [$githubLogin];
        if (empty($user['email']) && $email !== null) {
            $emailOwner = Database::value('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $user['id']]);
            if ($emailOwner === null) {
                $set .= ', email = ?';
                $params[] = $email;
            }
        }
        $params[] = $user['id'];
        Database::run('UPDATE users SET ' . $set . ' WHERE id = ?', $params);
    }

    private function createGitHubUser(string $githubLogin, ?string $email, string $githubId): int
    {
        if ($email !== null) {
            $emailOwner = Database::value('SELECT id FROM users WHERE email = ?', [$email]);
            if ($emailOwner !== null) {
                // 邮箱已属于站内其他账号时不自动合并，仅创建不带邮箱的独立账号。
                $email = null;
            }
        }
        $base = preg_replace('/[^A-Za-z0-9_]/', '_', $githubLogin) ?? '';
        $base = trim((string) $base, '_');
        if (strlen($base) < 3) {
            $base = 'gh_' . ($base !== '' ? $base : 'user');
        }
        $base = substr($base, 0, 15);
        $candidate = $base;
        $attempt = 0;
        while (Database::value('SELECT id FROM users WHERE LOWER(username) = LOWER(?)', [$candidate]) !== null) {
            $attempt++;
            if ($attempt > 8) {
                $candidate = 'gh_' . bin2hex(random_bytes(5));
                break;
            }
            $suffix = (string) random_int(100, 9999);
            $candidate = substr($base, 0, max(1, 20 - strlen($suffix) - 1)) . '_' . $suffix;
        }
        if (strlen($candidate) > 20) {
            $candidate = substr($candidate, 0, 20);
        }

        $now = date('Y-m-d H:i:s');
        return Database::insert('users', [
            'username' => $candidate,
            'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            'email' => $email,
            'role' => Auth::ROLE_USER,
            'status' => 'active',
            'password_set' => 0,
            'github_id' => $githubId,
            'github_login' => $githubLogin,
            'last_login_at' => $now,
            'created_at' => $now,
        ]);
    }

    public function iamStart(): void
    {
        $bind = isset($_GET['bind']) && (string) $_GET['bind'] === '1';
        if (!Iam::enabled()) {
            flash('error', 'IAM 登录未开启或尚未完成配置。');
            redirect(route_url($bind ? '/u/account' : '/login'));
        }
        if ($bind && !Auth::check()) {
            flash('error', '请先登录后再绑定 IAM。');
            redirect(route_url('/login'));
        }
        try {
            $request = Iam::createAuthRequest();
        } catch (Throwable $e) {
            app_log('iam oauth start failed', ['error' => $e->getMessage()]);
            flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'IAM 登录暂时不可用，请稍后重试。');
            redirect(route_url($bind ? '/u/account' : '/login'));
        }
        $_SESSION['_iam_oauth_state'] = [
            'value' => $request['state'],
            'nonce' => $request['nonce'],
            'verifier' => $request['verifier'],
            'issuer' => $request['issuer'],
            'time' => time(),
            'bind' => $bind ? Auth::id() : 0,
        ];
        redirect($request['url']);
    }

    public function iamCallback(): void
    {
        $pending = $_SESSION['_iam_oauth_state'] ?? null;
        unset($_SESSION['_iam_oauth_state']);
        $bindUserId = is_array($pending) ? (int) ($pending['bind'] ?? 0) : 0;
        $failUrl = $bindUserId > 0 ? route_url('/u/account') : route_url('/login');

        try {
            if (!Iam::enabled()) {
                throw new RuntimeException('IAM 登录未开启或尚未完成配置。');
            }
            if (isset($_GET['error'])) {
                $reason = trim((string) $_GET['error']);
                throw new RuntimeException($reason === 'access_denied' ? '你已取消 IAM 授权。' : 'IAM 授权未完成，请重试。');
            }
            $state = (string) ($_GET['state'] ?? '');
            $code = (string) ($_GET['code'] ?? '');
            if (!is_array($pending)
                || $state === ''
                || !hash_equals((string) ($pending['value'] ?? ''), $state)
                || time() - (int) ($pending['time'] ?? 0) > 600
            ) {
                throw new RuntimeException('登录请求已过期或校验失败，请重新发起 IAM 登录。');
            }
            if ((string) ($pending['issuer'] ?? '') !== Iam::issuer()) {
                throw new RuntimeException('IAM 服务地址已变更，请重新发起登录。');
            }
            if ($code === '') {
                throw new RuntimeException('IAM 未返回授权码，请重试。');
            }

            $tokenData = Iam::exchangeCode($code, (string) ($pending['verifier'] ?? ''));
            $profile = Iam::fetchProfile($tokenData, (string) ($pending['nonce'] ?? ''));
            $issuer = Iam::issuer();
            $iamId = $profile['sub'];
            $iamLogin = $profile['login'];
            $email = $profile['email'];

            if ($bindUserId > 0) {
                $this->bindExistingIam($bindUserId, $issuer, $iamId, $iamLogin, $email);
                flash('success', 'IAM 账号已绑定，下次可直接使用 IAM 登录。');
                redirect(route_url('/u/account'));
            }

            $user = Database::fetch(
                'SELECT id, username, email, role, status, iam_id, iam_login FROM users WHERE iam_issuer = ? AND iam_id = ?',
                [$issuer, $iamId]
            );
            if ($user !== null) {
                if (($user['status'] ?? 'active') !== 'active') {
                    throw new RuntimeException('该账号已被停用，请联系管理员。');
                }
                $this->syncLinkedIamProfile($user, $iamLogin, $email);
                $now = date('Y-m-d H:i:s');
                Database::run('UPDATE users SET last_login_at = ? WHERE id = ?', [$now, $user['id']]);
                Auth::login((int) $user['id']);
                flash('success', '欢迎回来，' . $user['username'] . '。');
                redirect(Auth::homeUrl());
            }

            if (!setting_on('allow_registration')) {
                throw new RuntimeException('该 IAM 账号尚未绑定账号，且站点当前未开放注册。');
            }
            $userId = $this->createIamUser($iamLogin, $email, $issuer, $iamId);
            Auth::login($userId);
            $fresh = Database::fetch('SELECT username FROM users WHERE id = ?', [$userId]);
            flash('success', '已通过 IAM 创建账号并登录，欢迎 ' . (string) ($fresh['username'] ?? '') . '。');
            redirect(Auth::homeUrl());
        } catch (RuntimeException $e) {
            app_log('iam oauth failed', ['error' => $e->getMessage()]);
            flash('error', $e->getMessage());
            redirect($failUrl);
        } catch (Throwable $e) {
            app_log('iam oauth error', ['error' => $e->getMessage()]);
            flash('error', 'IAM 登录失败，请稍后重试。');
            redirect($failUrl);
        }
    }

    private function bindExistingIam(int $userId, string $issuer, string $iamId, string $iamLogin, ?string $email): void
    {
        if (!Auth::check() || Auth::id() !== $userId) {
            throw new RuntimeException('登录状态已变化，请重新登录后再绑定 IAM。');
        }
        $used = Database::value(
            'SELECT id FROM users WHERE iam_issuer = ? AND iam_id = ? AND id != ?',
            [$issuer, $iamId, $userId]
        );
        if ($used !== null) {
            throw new RuntimeException('该 IAM 账号已绑定到其他用户。');
        }
        $current = Database::fetch('SELECT email FROM users WHERE id = ?', [$userId]);
        $finalEmail = $current['email'] ?? null;
        if (empty($finalEmail) && $email !== null) {
            $emailOwner = Database::value('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $userId]);
            if ($emailOwner === null) {
                $finalEmail = $email;
            }
        }
        Database::run(
            'UPDATE users SET iam_issuer = ?, iam_id = ?, iam_login = ?, email = ? WHERE id = ?',
            [$issuer, $iamId, $iamLogin, $finalEmail, $userId]
        );
    }

    private function syncLinkedIamProfile(array $user, string $iamLogin, ?string $email): void
    {
        $set = 'iam_login = ?';
        $params = [$iamLogin];
        if (empty($user['email']) && $email !== null) {
            $emailOwner = Database::value('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $user['id']]);
            if ($emailOwner === null) {
                $set .= ', email = ?';
                $params[] = $email;
            }
        }
        $params[] = $user['id'];
        Database::run('UPDATE users SET ' . $set . ' WHERE id = ?', $params);
    }

    private function createIamUser(string $iamLogin, ?string $email, string $issuer, string $iamId): int
    {
        if ($email !== null) {
            $emailOwner = Database::value('SELECT id FROM users WHERE email = ?', [$email]);
            if ($emailOwner !== null) {
                // 邮箱已属于站内其他账号时不自动合并，仅创建不带邮箱的独立账号。
                $email = null;
            }
        }
        $base = preg_replace('/[^A-Za-z0-9_]/', '_', $iamLogin) ?? '';
        $base = trim((string) $base, '_');
        if (strlen($base) < 3) {
            $base = 'iam_' . ($base !== '' ? $base : 'user');
        }
        $base = substr($base, 0, 15);
        $candidate = $base;
        $attempt = 0;
        while (Database::value('SELECT id FROM users WHERE LOWER(username) = LOWER(?)', [$candidate]) !== null) {
            $attempt++;
            if ($attempt > 8) {
                $candidate = 'iam_' . bin2hex(random_bytes(5));
                break;
            }
            $suffix = (string) random_int(100, 9999);
            $candidate = substr($base, 0, max(1, 20 - strlen($suffix) - 1)) . '_' . $suffix;
        }
        if (strlen($candidate) > 20) {
            $candidate = substr($candidate, 0, 20);
        }

        $now = date('Y-m-d H:i:s');
        return Database::insert('users', [
            'username' => $candidate,
            'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
            'email' => $email,
            'role' => Auth::ROLE_USER,
            'status' => 'active',
            'password_set' => 0,
            'iam_issuer' => $issuer,
            'iam_id' => $iamId,
            'iam_login' => $iamLogin,
            'last_login_at' => $now,
            'created_at' => $now,
        ]);
    }
}
