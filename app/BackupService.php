<?php
declare(strict_types=1);

namespace Pixora;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;
use ZipArchive;

final class BackupService
{
    public const FORMAT = 1;

    /** @var array<string, int> 同一请求内的可重入锁计数 */
    private static array $heldLocks = [];

    private const KINDS = [
        'manual' => '手动备份',
        'pre-update' => '更新前自动备份',
        'pre-restore' => '恢复前自动备份',
    ];

    public static function dir(): string
    {
        return DATA_PATH . '/backups';
    }

    public static function tmpDir(): string
    {
        return DATA_PATH . '/tmp';
    }

    public static function kindLabel(string $kind): string
    {
        return self::KINDS[$kind] ?? $kind;
    }

    public static function available(): bool
    {
        return ZipUtil::available();
    }

    /**
     * 在备份/恢复专用锁内执行回调（同一请求可重入），用于更新流程串行化维护操作。
     */
    public static function exclusive(callable $callback): mixed
    {
        $lock = self::acquireLock('backup');
        try {
            return $callback();
        } finally {
            self::releaseLock($lock, 'backup');
        }
    }

    /**
     * 创建完整备份：程序代码、配置、数据库快照与全部上传图片。
     */
    public static function create(string $kind = 'manual', array $extra = []): array
    {
        $lock = self::acquireLock('backup');
        try {
            return self::writeBackup($kind, $extra);
        } finally {
            self::releaseLock($lock);
        }
    }

    /**
     * 调用方需已持有备份锁。
     */
    private static function writeBackup(string $kind, array $extra): array
    {
        if (!isset(self::KINDS[$kind])) {
            throw new RuntimeException('不支持的备份类型。');
        }
        if (!self::available()) {
            throw new RuntimeException('当前 PHP 未启用 ZipArchive 扩展，无法创建备份。');
        }
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建备份目录，请检查 data/ 目录权限。');
        }
        if (!is_writable($dir)) {
            throw new RuntimeException('备份目录不可写，请检查 data/backups/ 权限。');
        }
        self::protectDirectory($dir);

        $workDir = null;
        $tmpZip = null;
        try {
            $workDir = Filesystem::uniqueDir(self::tmpDir(), 'backup-');
            $snapshot = $workDir . '/pixora.sqlite';
            self::snapshotDatabase($snapshot);

            $now = time();
            $manifest = array_merge([
                'format' => self::FORMAT,
                'kind' => $kind,
                'kind_label' => self::kindLabel($kind),
                'app_version' => PIXORA_VERSION,
                'created_at' => date('c', $now),
                'created_at_local' => date('Y-m-d H:i:s', $now),
                'site_url' => base_url(),
                'image_count' => (int) Database::value('SELECT COUNT(*) FROM images'),
                'user_count' => (int) Database::value('SELECT COUNT(*) FROM users'),
                'db_size' => is_file($snapshot) ? (int) filesize($snapshot) : 0,
            ], $extra);

            $tmpZip = $dir . '/.backup-' . bin2hex(random_bytes(6)) . '.tmp';
            $zip = new ZipArchive();
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('无法创建备份压缩包，请检查磁盘空间与目录权限。');
            }
            $added = 0;
            try {
                $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                if ($json === false || !$zip->addFromString('manifest.json', $json)) {
                    throw new RuntimeException('无法写入备份清单。');
                }

                $snapshotEntry = 'data/pixora.sqlite';
                if (!$zip->addFile($snapshot, $snapshotEntry)) {
                    throw new RuntimeException('无法把数据库快照写入备份。');
                }
                $zip->setCompressionName($snapshotEntry, ZipArchive::CM_DEFLATE);
                $added++;

                foreach (['app', 'dev', 'public'] as $item) {
                    $added += self::addTreeToZip($zip, ROOT_PATH . '/' . $item, $item);
                }
                foreach (['README.md', '.gitignore', 'config/config.php', 'config/install.lock'] as $file) {
                    $source = ROOT_PATH . '/' . $file;
                    if (!is_file($source)) {
                        continue;
                    }
                    if (!$zip->addFile($source, $file)) {
                        throw new RuntimeException('无法把 ' . $file . ' 写入备份。');
                    }
                    $zip->setCompressionName($file, self::isAlreadyCompressed($file) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
                    $added++;
                }
            } catch (Throwable $e) {
                $zip->close();
                throw $e;
            }
            if (!$zip->close()) {
                throw new RuntimeException('保存备份压缩包失败，请检查磁盘空间。');
            }
            if (!is_file($tmpZip) || filesize($tmpZip) < 100) {
                throw new RuntimeException('备份文件生成异常，请检查磁盘空间。');
            }

            $stamp = date('Ymd-His', $now);
            $name = '';
            for ($i = 1; $i <= 100; $i++) {
                $candidate = 'pixora-backup-' . $stamp . '-' . $kind . ($i > 1 ? '-' . $i : '') . '.zip';
                if (!file_exists($dir . '/' . $candidate)) {
                    $name = $candidate;
                    break;
                }
            }
            if ($name === '') {
                throw new RuntimeException('无法生成唯一的备份文件名。');
            }
            if (!@rename($tmpZip, $dir . '/' . $name)) {
                throw new RuntimeException('无法保存备份文件，请检查目录权限。');
            }
            $tmpZip = null;
            @chmod($dir . '/' . $name, 0640);
            app_log('backup created', ['file' => $name, 'kind' => $kind, 'entries' => $added]);
            return self::describe($name);
        } finally {
            if ($tmpZip !== null && is_file($tmpZip)) {
                @unlink($tmpZip);
            }
            if ($workDir !== null) {
                Filesystem::deleteTree($workDir);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list(): array
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            return [];
        }
        $items = [];
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return [];
        }
        foreach ($entries as $entry) {
            if (!preg_match('/^pixora-backup-\d{8}-\d{6}-[a-z0-9-]+\.zip$/', $entry)) {
                continue;
            }
            if (!is_file($dir . '/' . $entry)) {
                continue;
            }
            try {
                $items[] = self::describe($entry);
            } catch (Throwable) {
                // 忽略损坏或无法读取的备份，不影响其余文件。
            }
        }
        usort($items, static fn (array $a, array $b): int => ($b['mtime'] <=> $a['mtime']) ?: strcmp((string) $b['name'], (string) $a['name']));
        return $items;
    }

    public static function path(string $name): string
    {
        if (!preg_match('/^pixora-backup-\d{8}-\d{6}-[a-z0-9-]+\.zip$/', $name)) {
            throw new RuntimeException('备份文件不存在或名称无效。');
        }
        $path = self::dir() . '/' . $name;
        if (!is_file($path)) {
            throw new RuntimeException('备份文件不存在。');
        }
        return $path;
    }

    public static function delete(string $name): void
    {
        $path = self::path($name);
        if (!@unlink($path)) {
            throw new RuntimeException('无法删除备份文件，请检查目录权限。');
        }
        app_log('backup deleted', ['file' => $name]);
    }

    /**
     * 从备份恢复代码、配置、数据库与上传图片。恢复前默认再自动备份当前状态。
     */
    public static function restore(string $name, bool $safetyBackup = true): array
    {
        $lock = self::acquireLock('backup');
        try {
            return self::restoreBackup($name, $safetyBackup);
        } finally {
            self::releaseLock($lock);
        }
    }

    /**
     * 调用方需已持有备份锁。
     */
    private static function restoreBackup(string $name, bool $safetyBackup): array
    {
        if (!self::available()) {
            throw new RuntimeException('当前 PHP 未启用 ZipArchive 扩展，无法恢复备份。');
        }
        $path = self::path($name);
        $manifest = self::readManifest($path);
        if ($manifest === null || (int) ($manifest['format'] ?? 0) !== self::FORMAT) {
            throw new RuntimeException('备份文件缺少有效的清单，无法恢复。');
        }

        $workDir = null;
        $safety = null;
        try {
            $workDir = Filesystem::uniqueDir(self::tmpDir(), 'restore-');
            $extractDir = $workDir . '/extract';
            ZipUtil::extractSafely($path, $extractDir);
            foreach (['app/bootstrap.php', 'public/index.php', 'config/config.php', 'data/pixora.sqlite'] as $required) {
                if (!is_file($extractDir . '/' . $required)) {
                    throw new RuntimeException('备份文件不完整，缺少 ' . $required . '，无法恢复。');
                }
            }

            if ($safetyBackup) {
                $safety = self::writeBackup('pre-restore', [
                    'note' => '恢复备份 ' . $name . ' 前自动备份',
                    'restore_source' => $name,
                ]);
            }

            try {
                $copied = 0;
                foreach (['app', 'dev'] as $dir) {
                    if (is_dir($extractDir . '/' . $dir)) {
                        $copied += Filesystem::copyTree($extractDir . '/' . $dir, ROOT_PATH . '/' . $dir);
                    }
                }
                if (is_dir($extractDir . '/public')) {
                    $copied += Filesystem::copyTree($extractDir . '/public', PUBLIC_PATH, static function (string $relative): bool {
                        return $relative === 'uploads' || str_starts_with($relative, 'uploads/');
                    });
                }
                foreach (['README.md', '.gitignore'] as $file) {
                    if (is_file($extractDir . '/' . $file)) {
                        Filesystem::copyFile($extractDir . '/' . $file, ROOT_PATH . '/' . $file);
                    }
                }
                Filesystem::copyFile($extractDir . '/config/config.php', CONFIG_PATH . '/config.php');
                if (is_file($extractDir . '/config/install.lock')) {
                    Filesystem::copyFile($extractDir . '/config/install.lock', CONFIG_PATH . '/install.lock');
                }
                if (is_dir($extractDir . '/public/uploads')) {
                    $copied += Filesystem::copyTree($extractDir . '/public/uploads', PUBLIC_PATH . '/uploads');
                }

                $dbPath = Database::path();
                Filesystem::ensureDir(dirname($dbPath));
                Database::reset();
                gc_collect_cycles();
                foreach (['-wal', '-shm'] as $suffix) {
                    if (is_file($dbPath . $suffix)) {
                        @unlink($dbPath . $suffix);
                    }
                }
                Filesystem::copyFile($extractDir . '/data/pixora.sqlite', $dbPath);
                @chmod($dbPath, 0660);
                Settings::refresh();
            } catch (Throwable $e) {
                if ($safety !== null) {
                    try {
                        self::restoreBackup((string) $safety['name'], false);
                    } catch (Throwable $rollbackError) {
                        app_log('backup restore rollback failed', ['error' => $rollbackError->getMessage()]);
                    }
                }
                throw new RuntimeException('恢复失败：' . $e->getMessage(), 0, $e);
            }

            clearstatcache(true);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            @unlink(DATA_PATH . '/update-check.json');
            app_log('backup restored', ['file' => $name, 'version' => (string) ($manifest['app_version'] ?? '')]);
            return $manifest;
        } finally {
            if ($workDir !== null) {
                Filesystem::deleteTree($workDir);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function describe(string $name): array
    {
        $path = self::path($name);
        $manifest = self::readManifest($path);
        $kind = is_array($manifest) ? (string) ($manifest['kind'] ?? 'manual') : 'unknown';
        return [
            'name' => $name,
            'size' => (int) filesize($path),
            'mtime' => (int) filemtime($path),
            'manifest' => $manifest,
            'valid' => $manifest !== null && (int) ($manifest['format'] ?? 0) === self::FORMAT,
            'kind' => $kind,
            'kind_label' => self::kindLabel($kind),
            'version' => (string) ($manifest['app_version'] ?? ''),
            'created_at' => (string) ($manifest['created_at_local'] ?? date('Y-m-d H:i:s', (int) filemtime($path))),
            'image_count' => (int) ($manifest['image_count'] ?? 0),
            'user_count' => (int) ($manifest['user_count'] ?? 0),
            'note' => (string) ($manifest['note'] ?? ''),
        ];
    }

    private static function readManifest(string $path): ?array
    {
        if (!self::available()) {
            return null;
        }
        $raw = ZipUtil::readEntry($path, 'manifest.json');
        if ($raw === null) {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private static function snapshotDatabase(string $destination): void
    {
        $pdo = Database::pdo();
        try {
            $pdo->exec('VACUUM INTO ' . $pdo->quote($destination));
        } catch (Throwable $e) {
            app_log('backup vacuum fallback', ['error' => $e->getMessage()]);
            $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            Filesystem::copyFile(Database::path(), $destination);
        }
        if (!is_file($destination) || filesize($destination) < 1) {
            throw new RuntimeException('无法生成数据库快照。');
        }
    }

    private static function addTreeToZip(ZipArchive $zip, string $sourceDir, string $entryPrefix, ?callable $skip = null): int
    {
        if (!is_dir($sourceDir)) {
            return 0;
        }
        $sourceDir = rtrim(str_replace('\\', '/', $sourceDir), '/');
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $full = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($full, strlen($sourceDir)), '/');
            if ($relative === '' || str_starts_with($relative, '__MACOSX/') || basename($relative) === '.DS_Store') {
                continue;
            }
            if ($skip !== null && $skip($relative)) {
                continue;
            }
            if ($item->isLink() || $item->isDir()) {
                continue;
            }
            $entry = $entryPrefix . '/' . $relative;
            if (!$zip->addFile($full, $entry)) {
                throw new RuntimeException('无法把 ' . $entry . ' 写入备份。');
            }
            $zip->setCompressionName($entry, self::isAlreadyCompressed($entry) ? ZipArchive::CM_STORE : ZipArchive::CM_DEFLATE);
            $count++;
        }
        return $count;
    }

    private static function isAlreadyCompressed(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'woff2', 'zip'], true);
    }

    private static function protectDirectory(string $dir): void
    {
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n");
        }
        $index = $dir . '/index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '');
        }
    }

    /**
     * @return resource
     */
    private static function acquireLock(string $name)
    {
        if (!empty(self::$heldLocks[$name])) {
            self::$heldLocks[$name]++;
            return null;
        }
        Filesystem::ensureDir(self::tmpDir());
        $fp = @fopen(self::tmpDir() . '/.' . $name . '.lock', 'c');
        if (!is_resource($fp) || !flock($fp, LOCK_EX | LOCK_NB)) {
            if (is_resource($fp)) {
                fclose($fp);
            }
            throw new RuntimeException('已有备份或更新任务正在进行，请稍后再试。');
        }
        self::$heldLocks[$name] = 1;
        return $fp;
    }

    /**
     * @param resource|null $fp
     */
    private static function releaseLock($fp, string $name = 'backup'): void
    {
        if (!empty(self::$heldLocks[$name])) {
            self::$heldLocks[$name]--;
            if (self::$heldLocks[$name] > 0) {
                return;
            }
            unset(self::$heldLocks[$name]);
        }
        if (is_resource($fp)) {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
