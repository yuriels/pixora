<?php
declare(strict_types=1);

namespace Pixora;

use PDO;
use RuntimeException;
use Throwable;

final class Installer
{
    public static function install(array $site, string $username, string $password): array
    {
        $configFile = CONFIG_PATH . '/config.php';
        $lockFile = CONFIG_PATH . '/install.lock';
        if (is_file($configFile) || is_file($lockFile)) {
            throw new RuntimeException('系统已经安装，或存在未清理的安装文件。');
        }

        self::ensureDirectories();

        $dbFile = DATA_PATH . '/pixora.sqlite';
        $tmpDb = DATA_PATH . '/.install-' . bin2hex(random_bytes(6)) . '.sqlite';
        $tmpConfig = CONFIG_PATH . '/.config-' . bin2hex(random_bytes(6)) . '.php';
        $backup = null;

        try {
            // 放在独立作用域里：返回后 PDO 与语句对象都会销毁，Windows 上才能重命名数据库文件。
            $adminId = (static function () use ($tmpDb, $site, $username, $password): int {
                $pdo = Database::connect($tmpDb, false);
                Schema::migrate($pdo);

                $now = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, role, status, password_set, created_at) VALUES (?, ?, 'admin', 'active', 1, ?)");
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $now]);
                $adminId = (int) $pdo->lastInsertId();

                $settings = array_merge(Settings::DEFAULTS, [
                    'site_name' => $site['site_name'],
                    'site_url' => $site['site_url'],
                    'max_upload_mb' => (string) $site['max_upload_mb'],
                    'allowed_formats' => implode(',', $site['allowed_formats']),
                    'thumb_edge' => (string) $site['thumb_edge'],
                ]);
                $stmt = $pdo->prepare('INSERT INTO settings (key, value) VALUES (?, ?)');
                foreach ($settings as $key => $value) {
                    $stmt->execute([$key, (string) $value]);
                }
                return $adminId;
            })();

            if (is_file($dbFile)) {
                $backup = $dbFile . '.bak-' . date('YmdHis');
                if (!@rename($dbFile, $backup)) {
                    throw new RuntimeException('无法备份旧数据库文件，请检查 data/ 目录权限。');
                }
            }
            foreach (['-wal', '-shm'] as $suffix) {
                @unlink($dbFile . $suffix);
            }
            if (!@rename($tmpDb, $dbFile)) {
                throw new RuntimeException('无法写入数据库文件，请检查 data/ 目录权限。');
            }

            $config = [
                'app_key' => bin2hex(random_bytes(32)),
                'debug' => false,
                'timezone' => 'Asia/Shanghai',
                'base_path' => app_base_path(),
                'pretty_urls' => !empty($site['pretty_urls']),
                'db_path' => 'data/pixora.sqlite',
                'upload_dir' => 'public/uploads',
            ];
            $content = "<?php\n// 由 Pixora 安装向导自动生成于 " . date('Y-m-d H:i:s') . "\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($tmpConfig, $content, LOCK_EX) === false) {
                throw new RuntimeException('无法写入配置文件，请检查 config/ 目录权限。');
            }
            @chmod($tmpConfig, 0640);
            if (!@rename($tmpConfig, $configFile)) {
                throw new RuntimeException('无法保存配置文件，请检查 config/ 目录权限。');
            }
            if (@file_put_contents($lockFile, date('c') . PHP_EOL, LOCK_EX) === false) {
                @unlink($configFile);
                throw new RuntimeException('无法写入安装锁文件，请检查 config/ 目录权限。');
            }
            @chmod($lockFile, 0640);
            @chmod($dbFile, 0660);

            return ['admin_id' => $adminId];
        } catch (Throwable $e) {
            foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpConfig] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            if ($backup !== null && is_file($backup) && !is_file($dbFile)) {
                @rename($backup, $dbFile);
            }
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('安装失败：' . $e->getMessage(), 0, $e);
        }
    }

    public static function ensureDirectories(): void
    {
        foreach ([CONFIG_PATH, DATA_PATH, DATA_PATH . '/logs', PUBLIC_PATH . '/uploads/i'] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('无法创建目录：' . $dir);
            }
            if (!is_writable($dir)) {
                throw new RuntimeException('目录不可写：' . $dir);
            }
        }
        foreach ([PUBLIC_PATH . '/uploads', PUBLIC_PATH . '/uploads/i'] as $dir) {
            if (!is_file($dir . '/index.html')) {
                @file_put_contents($dir . '/index.html', '');
            }
        }
        if (!is_file(PUBLIC_PATH . '/.htaccess')) {
            @file_put_contents(PUBLIC_PATH . '/.htaccess', implode("\n", [
                'DirectoryIndex index.php',
                '<IfModule mod_rewrite.c>',
                '    RewriteEngine On',
                '    RewriteCond %{REQUEST_FILENAME} !-f',
                '    RewriteCond %{REQUEST_FILENAME} !-d',
                '    RewriteRule ^ index.php [L,QSA]',
                '</IfModule>',
                '',
            ]));
        }
    }
}
