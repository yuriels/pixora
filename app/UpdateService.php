<?php
declare(strict_types=1);

namespace Pixora;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * 从 GitHub Releases 与可选的国内镜像（需管理员自行部署 cc-origir 并填写地址后启用）双源检测新版本，
 * 并支持一键下载、SHA-256 校验、自动备份与覆盖更新。
 */
final class UpdateService
{
    public const CACHE_TTL = 21600; // 成功结果缓存 6 小时
    public const ERROR_TTL = 900;   // 失败结果缓存 15 分钟
    public const CACHE_VERSION = 2;
    private const MAX_DOWNLOAD_BYTES = 83886080; // 80 MB
    private const MAX_RELEASE_BODY = 12000;

    private const ALLOWED_HOSTS = [
        'api.github.com',
        'github.com',
        'codeload.github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
        'raw.githubusercontent.com',
    ];

    private const SOURCE_MODES = [
        'auto' => [
            'label' => '自动（优先镜像）',
            'description' => '同时检测 GitHub 与国内镜像；版本更高者优先，版本相同时优先国内镜像。',
        ],
        'auto_github' => [
            'label' => '自动（优先 GitHub）',
            'description' => '同时检测 GitHub 与国内镜像；版本更高者优先，版本相同时优先 GitHub。',
        ],
        'github' => [
            'label' => '仅 GitHub Releases',
            'description' => '只查询 GitHub Releases，不使用国内镜像。',
        ],
        'mirror' => [
            'label' => '仅国内镜像',
            'description' => '只查询下方填写的国内镜像地址，适合无法稳定访问 GitHub 的服务器。',
        ],
    ];

    public static function currentVersion(): string
    {
        return PIXORA_VERSION;
    }

    public static function normalizeVersion(string $tag): ?string
    {
        $tag = trim($tag);
        if (!preg_match('/^v?(\d+\.\d+(?:\.\d+)?)$/i', $tag, $m)) {
            return null;
        }
        return $m[1];
    }

    public static function sourceMode(): string
    {
        $stored = (string) setting('update_source_mode', '');
        if (self::isSourceMode($stored)) {
            return $stored;
        }
        // 兼容 1.5.0 及更早版本只保存 update_use_mirror 的情况。
        if (setting_on('update_use_mirror', false)) {
            return 'auto';
        }
        return self::mirrorBaseUrl() === '' ? 'auto' : 'github';
    }

    public static function isSourceMode(string $mode): bool
    {
        return isset(self::SOURCE_MODES[$mode]);
    }

    public static function sourceModes(): array
    {
        return self::SOURCE_MODES;
    }

    public static function sourceModeLabel(string $mode): string
    {
        return (string) (self::SOURCE_MODES[$mode]['label'] ?? self::SOURCE_MODES['auto']['label']);
    }

    public static function sourceModeSummary(?string $mode = null): string
    {
        $mode = $mode ?? self::sourceMode();
        $hasMirror = self::mirrorBaseUrl() !== '';
        if ($mode === 'mirror') {
            return $hasMirror ? '仅国内镜像' : '仅国内镜像（未填写镜像地址）';
        }
        if ($mode === 'github') {
            return '仅 GitHub Releases';
        }
        if (!$hasMirror) {
            return 'GitHub Releases（未填写国内镜像地址）';
        }
        return $mode === 'auto_github'
            ? 'GitHub Releases + 国内镜像（同版本优先 GitHub）'
            : 'GitHub Releases + 国内镜像（同版本优先国内镜像）';
    }

    public static function releaseApiUrl(): string
    {
        $custom = trim((string) config('update_api_url', ''));
        return $custom !== '' ? $custom : 'https://api.github.com/repos/yuriels/pixora/releases/latest';
    }

    public static function releasesPageUrl(): string
    {
        $custom = trim((string) config('update_releases_page', ''));
        return $custom !== '' ? $custom : 'https://github.com/yuriels/pixora/releases';
    }

    public static function repoSlug(): string
    {
        if (preg_match('~^https?://[^/]+/repos/([^/]+)/([^/]+)/releases~i', self::releaseApiUrl(), $m)) {
            return $m[1] . '/' . $m[2];
        }
        return 'yuriels/pixora';
    }

    /**
     * 当前更新源模式是否使用国内镜像；仅填写地址但选择仅 GitHub 时不视为启用。
     */
    public static function usesMirror(?string $mode = null): bool
    {
        $mode = $mode ?? self::sourceMode();
        return in_array($mode, ['auto', 'auto_github', 'mirror'], true) && self::mirrorBaseUrl() !== '';
    }

    /**
     * 国内镜像默认关闭；只有选择了包含国内镜像的模式并填写地址后才会启用。
     */
    public static function mirrorEnabled(): bool
    {
        return self::usesMirror();
    }

    public static function mirrorBaseUrl(): string
    {
        return rtrim(trim((string) setting('update_mirror_url', '')), '/');
    }

    /**
     * 国内镜像的 GitHub 兼容 "latest release" 地址；未启用或未填写地址时返回 null。
     */
    public static function mirrorReleaseApiUrl(): ?string
    {
        if (!self::mirrorEnabled()) {
            return null;
        }
        $base = self::mirrorBaseUrl();
        if ($base === '') {
            return null;
        }
        if (preg_match('~/releases/latest/?$~i', $base)) {
            return $base;
        }
        return $base . '/repos/' . self::repoSlug() . '/releases/latest';
    }

    public static function clearCache(): void
    {
        $file = DATA_PATH . '/update-check.json';
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /**
     * @return array<int, array{key:string,label:string,url:string,kind:string}>
     */
    private static function configuredSources(): array
    {
        $mode = self::sourceMode();
        $sources = [];
        if ($mode !== 'mirror') {
            $sources[] = [
                'key' => 'github',
                'label' => 'GitHub Releases',
                'url' => self::releaseApiUrl(),
                'kind' => 'github',
            ];
        }
        $mirrorUrl = self::mirrorReleaseApiUrl();
        if ($mirrorUrl !== null) {
            $sources[] = [
                'key' => 'mirror',
                'label' => '国内镜像',
                'url' => $mirrorUrl,
                'kind' => 'mirror',
            ];
        }
        if ($sources === []) {
            // 配置异常时退回 GitHub，避免没有任何可用检测源。
            $sources[] = [
                'key' => 'github',
                'label' => 'GitHub Releases',
                'url' => self::releaseApiUrl(),
                'kind' => 'github',
            ];
        }
        return $sources;
    }

    private static function sourceFingerprint(): string
    {
        return hash('sha256', json_encode([
            self::sourceMode(),
            self::releaseApiUrl(),
            self::mirrorReleaseApiUrl(),
            self::releasesPageUrl(),
        ]) ?: '');
    }

    /**
     * 查询最新 Release：同时检测 GitHub 与国内镜像（如已启用），按版本号取高者；
     * 版本相同时优先使用国内镜像下载。默认使用缓存，force=true 时强制访问更新源。
     *
     * @return array<string, mixed>
     */
    public static function check(bool $force = false): array
    {
        $cache = self::readCache();
        $fingerprint = self::sourceFingerprint();
        if (!$force
            && is_array($cache)
            && (int) ($cache['cache_version'] ?? 0) === self::CACHE_VERSION
            && (string) ($cache['fingerprint'] ?? '') === $fingerprint
            && isset($cache['checked_at'])
        ) {
            $ttl = !empty($cache['ok']) ? self::CACHE_TTL : self::ERROR_TTL;
            if (time() - (int) $cache['checked_at'] < $ttl) {
                return self::decorate($cache, true);
            }
        }

        $candidates = [];
        $sourcesStatus = [];
        $errors = [];
        foreach (self::configuredSources() as $source) {
            $status = [
                'key' => $source['key'],
                'label' => $source['label'],
                'url' => $source['url'],
                'kind' => $source['kind'],
                'ok' => false,
                'version' => null,
                'tag' => null,
                'error' => null,
                'selected' => false,
            ];
            try {
                $release = self::fetchLatestRelease($source);
                $candidates[] = $release;
                $status['ok'] = true;
                $status['version'] = $release['version'];
                $status['tag'] = $release['tag'];
            } catch (Throwable $e) {
                $status['error'] = $e->getMessage();
                $errors[] = $source['label'] . '：' . $e->getMessage();
                app_log('update source failed', [
                    'source' => $source['key'],
                    'url' => $source['url'],
                    'error' => $e->getMessage(),
                ]);
            }
            $sourcesStatus[] = $status;
        }

        if ($candidates !== []) {
            $release = self::pickRelease($candidates);
            foreach ($sourcesStatus as &$status) {
                $status['selected'] = ($release['source'] ?? '') === $status['key'];
            }
            unset($status);
            $entry = [
                'checked_at' => time(),
                'ok' => true,
                'error' => null,
                'release' => $release,
                'sources' => $sourcesStatus,
            ];
        } else {
            $error = count($errors) === 1 ? $errors[0] : '所有更新源均无法访问：' . implode('；', $errors);
            $entry = [
                'checked_at' => time(),
                'ok' => false,
                'error' => $error,
                'release' => null,
                'sources' => $sourcesStatus,
            ];
        }
        $entry['cache_version'] = self::CACHE_VERSION;
        $entry['fingerprint'] = $fingerprint;
        self::writeCache($entry);
        return self::decorate($entry, false);
    }

    /**
     * @param array<int, array<string, mixed>> $candidates
     * @return array<string, mixed>
     */
    private static function pickRelease(array $candidates): array
    {
        $preferMirror = self::sourceMode() !== 'auto_github';
        $preferredSource = $preferMirror ? 'mirror' : 'github';
        usort($candidates, static function (array $a, array $b) use ($preferredSource): int {
            $cmp = version_compare((string) $b['version'], (string) $a['version']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $rank = static function (array $release) use ($preferredSource): int {
                return (($release['asset_source'] ?? '') === 'asset' ? 4 : 0)
                    + (($release['source'] ?? '') === $preferredSource ? 2 : 0)
                    + (!empty($release['sha256']) ? 1 : 0);
            };
            return $rank($b) <=> $rank($a);
        });
        $chosen = $candidates[0];
        if (empty($chosen['sha256'])) {
            foreach ($candidates as $other) {
                if ((string) $other['version'] === (string) $chosen['version']
                    && (string) ($other['asset_name'] ?? '') === (string) ($chosen['asset_name'] ?? '')
                    && !empty($other['sha256'])
                ) {
                    $chosen['sha256'] = (string) $other['sha256'];
                    $chosen['sha256_from'] = (string) ($other['source_label'] ?? $other['source'] ?? '');
                    break;
                }
            }
        }
        return $chosen;
    }

    /**
     * 仅读取已有缓存，不发起网络请求；供后台侧栏提示使用。
     *
     * @return array<string, mixed>|null
     */
    public static function cachedPeek(): ?array
    {
        $cache = self::readCache();
        if (!is_array($cache) || empty($cache['ok'])) {
            return null;
        }
        if ((int) ($cache['cache_version'] ?? 0) !== self::CACHE_VERSION || (string) ($cache['fingerprint'] ?? '') !== self::sourceFingerprint()) {
            return null;
        }
        if (time() - (int) ($cache['checked_at'] ?? 0) > 7 * 86400) {
            return null;
        }
        return self::decorate($cache, true);
    }

    /**
     * @param array<string, mixed> $status
     */
    public static function hasUpdate(array $status): bool
    {
        $release = $status['release'] ?? null;
        if (!is_array($release) || empty($release['version'])) {
            return false;
        }
        return version_compare((string) $release['version'], PIXORA_VERSION, '>');
    }

    /**
     * @return array{zip:bool,curl:bool,http:bool,writable:bool,non_writable:array<int,string>,ready:bool}
     */
    public static function requirements(): array
    {
        $nonWritable = [];
        foreach ([APP_PATH, ROOT_PATH . '/dev', PUBLIC_PATH, DATA_PATH] as $dir) {
            if (is_dir($dir) ? !is_writable($dir) : !is_writable(dirname($dir))) {
                $relative = str_starts_with(str_replace('\\', '/', $dir), str_replace('\\', '/', ROOT_PATH) . '/')
                    ? substr(str_replace('\\', '/', $dir), strlen(str_replace('\\', '/', ROOT_PATH)) + 1)
                    : $dir;
                $nonWritable[] = $relative;
            }
        }
        $zip = ZipUtil::available();
        $curl = function_exists('curl_init');
        $http = $curl || filter_var((string) ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN);
        $writable = $nonWritable === [];
        return [
            'zip' => $zip,
            'curl' => $curl,
            'http' => $http,
            'writable' => $writable,
            'non_writable' => $nonWritable,
            'ready' => $zip && $http && $writable,
        ];
    }

    /**
     * 下载、校验并覆盖更新到 GitHub 最新 Release。更新前自动创建完整备份，失败时自动回滚。
     *
     * @return array<string, mixed>
     */
    public static function applyUpdate(): array
    {
        if (!ZipUtil::available()) {
            throw new RuntimeException('当前 PHP 未启用 ZipArchive 扩展，无法执行自动更新。');
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        return BackupService::exclusive(static function (): array {
            $status = self::check(true);
            if (empty($status['ok'])) {
                throw new RuntimeException((string) ($status['error'] ?? '检查更新失败，请稍后重试。'));
            }
            if (empty($status['has_update']) || !is_array($status['release'])) {
                throw new RuntimeException('当前已经是最新版本，无需更新。');
            }
            $release = $status['release'];
            $targetVersion = (string) ($release['version'] ?? '');
            if ($targetVersion === '') {
                throw new RuntimeException('Release 缺少有效的版本号。');
            }

            $workDir = Filesystem::uniqueDir(DATA_PATH . '/tmp', 'update-');
            try {
                $zipPath = $workDir . '/package.zip';
                self::downloadRelease(
                    (string) ($release['download_url'] ?? ''),
                    $zipPath,
                    isset($release['expected_size']) ? (int) $release['expected_size'] : null,
                    (string) ($release['sha256'] ?? '')
                );

                $extractDir = $workDir . '/extract';
                ZipUtil::extractSafely($zipPath, $extractDir);
                $sourceRoot = self::findReleaseRoot($extractDir);
                if ($sourceRoot === null) {
                    throw new RuntimeException('更新包结构不正确，未找到 app/bootstrap.php。');
                }
                foreach (['app/Application.php', 'public/index.php'] as $required) {
                    if (!is_file($sourceRoot . '/' . $required)) {
                        throw new RuntimeException('更新包不完整，缺少 ' . $required . '。');
                    }
                }
                $packageVersion = self::readPackageVersion($sourceRoot);
                if ($packageVersion === null) {
                    throw new RuntimeException('无法读取更新包中的版本号。');
                }
                if ($packageVersion !== $targetVersion) {
                    throw new RuntimeException('更新包版本（' . $packageVersion . '）与 Release 版本（' . $targetVersion . '）不一致，已中止更新。');
                }
                if (!version_compare($packageVersion, PIXORA_VERSION, '>')) {
                    throw new RuntimeException('更新包版本不高于当前版本，已中止更新。');
                }

                self::assertWritableTargets($sourceRoot);

                $backup = BackupService::create('pre-update', [
                    'note' => '更新到 v' . $targetVersion . ' 前自动备份',
                    'from_version' => PIXORA_VERSION,
                    'to_version' => $targetVersion,
                ]);
                $backupName = (string) $backup['name'];
                app_log('update backup created', ['backup' => $backupName, 'to' => $targetVersion]);

                try {
                    $files = self::copyPackage($sourceRoot);
                } catch (Throwable $e) {
                    app_log('update copy failed, rolling back', ['error' => $e->getMessage(), 'backup' => $backupName]);
                    try {
                        BackupService::restore($backupName, false);
                    } catch (Throwable $rollbackError) {
                        app_log('update rollback failed', ['error' => $rollbackError->getMessage()]);
                        throw new RuntimeException('更新失败，且自动回滚失败：' . $rollbackError->getMessage() . '。请用备份 ' . $backupName . ' 手动恢复。', 0, $e);
                    }
                    throw new RuntimeException('更新失败，已自动回滚到更新前版本：' . $e->getMessage(), 0, $e);
                }

                @unlink(DATA_PATH . '/update-check.json');
                clearstatcache(true);
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                app_log('update applied', [
                    'from' => PIXORA_VERSION,
                    'to' => $targetVersion,
                    'backup' => $backupName,
                    'files' => $files,
                ]);
                return [
                    'from' => PIXORA_VERSION,
                    'to' => $targetVersion,
                    'backup' => $backupName,
                    'files' => $files,
                    'release' => $release,
                ];
            } finally {
                Filesystem::deleteTree($workDir);
            }
        });
    }

    /**
     * @param array{key:string,label:string,url:string,kind:string} $source
     * @return array<string, mixed>
     */
    private static function fetchLatestRelease(array $source): array
    {
        $label = $source['label'];
        $kind = $source['kind'];
        $response = self::requestWithRedirects(
            $source['url'],
            [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
                'User-Agent: Pixora/' . PIXORA_VERSION,
            ],
            2097152,
            8,
            4
        );
        $status = (int) $response['status'];
        $body = (string) ($response['body'] ?? '');
        if ($status === 404) {
            throw new RuntimeException($kind === 'github' ? 'GitHub 仓库还没有发布可用的 Release。' : $label . '尚未同步该项目的 Release。');
        }
        if ($status === 403 || $status === 429) {
            $data = json_decode($body, true);
            $message = is_array($data) && isset($data['message']) ? (string) $data['message'] : '';
            if ($kind === 'github' && stripos($message, 'rate limit') !== false) {
                throw new RuntimeException('GitHub API 请求次数暂时受限，请稍后再试。');
            }
            throw new RuntimeException($label . '拒绝了请求（HTTP ' . $status . '）。');
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException($label . '返回异常状态（HTTP ' . $status . '）。');
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException($label . '返回了无法解析的数据。');
        }
        $tag = (string) ($data['tag_name'] ?? '');
        $version = self::normalizeVersion($tag);
        if ($version === null) {
            throw new RuntimeException($label . '最新 Release 的版本号格式无法识别：' . $tag);
        }

        $bodyText = is_string($data['body'] ?? null) ? (string) $data['body'] : '';
        if (mb_strlen($bodyText, 'UTF-8') > self::MAX_RELEASE_BODY) {
            $bodyText = mb_substr($bodyText, 0, self::MAX_RELEASE_BODY, 'UTF-8') . "\n…";
        }

        $assetUrl = null;
        $assetName = null;
        $expectedSize = null;
        $sha256 = null;
        $sourceType = 'zipball';
        $assets = is_array($data['assets'] ?? null) ? $data['assets'] : [];
        $preferred = null;
        $fallback = null;
        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = is_string($asset['name'] ?? null) ? (string) $asset['name'] : '';
            $url = is_string($asset['browser_download_url'] ?? null) ? (string) $asset['browser_download_url'] : '';
            if ($name === '' || $url === '' || !preg_match('/\.zip$/i', $name)) {
                continue;
            }
            $item = [
                'name' => $name,
                'url' => $url,
                'size' => isset($asset['size']) ? (int) $asset['size'] : null,
                'sha256' => self::normalizeDigest($asset['digest'] ?? null) ?? self::normalizeDigest($asset['sha256'] ?? null),
            ];
            if (strcasecmp($name, 'pixora-' . $version . '.zip') === 0) {
                $preferred = $item;
                break;
            }
            if ($preferred === null && preg_match('/^pixora-.*\.zip$/i', $name)) {
                $preferred = $item;
            } elseif ($fallback === null) {
                $fallback = $item;
            }
        }
        $chosen = $preferred ?? $fallback;
        if ($chosen !== null) {
            $assetUrl = $chosen['url'];
            $assetName = $chosen['name'];
            $expectedSize = $chosen['size'];
            $sha256 = $chosen['sha256'];
            $sourceType = 'asset';
        } else {
            $zipball = is_string($data['zipball_url'] ?? null) ? (string) $data['zipball_url'] : '';
            if ($zipball === '') {
                throw new RuntimeException('Release 中没有可下载的 ZIP 附件。');
            }
            $assetUrl = $zipball;
            $assetName = '源码压缩包（zipball）';
        }
        self::assertAllowedUrl((string) $assetUrl);

        $htmlUrl = is_string($data['html_url'] ?? null) && preg_match('~^https?://~i', (string) $data['html_url'])
            ? (string) $data['html_url']
            : self::releasesPageUrl();

        return [
            'tag' => $tag,
            'version' => $version,
            'name' => is_string($data['name'] ?? null) && $data['name'] !== '' ? (string) $data['name'] : $tag,
            'html_url' => $htmlUrl,
            'published_at' => is_string($data['published_at'] ?? null) ? (string) $data['published_at'] : '',
            'body' => $bodyText,
            'download_url' => (string) $assetUrl,
            'asset_name' => (string) $assetName,
            'asset_source' => $sourceType,
            'expected_size' => $expectedSize,
            'sha256' => $sha256,
            'source' => $source['key'],
            'source_label' => $label,
        ];
    }

    private static function normalizeDigest(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));
        if (preg_match('/^(?:sha256:)?([0-9a-f]{64})$/', $value, $m)) {
            return $m[1];
        }
        return null;
    }

    private static function downloadRelease(string $url, string $destination, ?int $expectedSize, string $expectedSha256 = ''): void
    {
        if ($url === '') {
            throw new RuntimeException('Release 缺少下载地址。');
        }
        $response = self::requestWithRedirects(
            $url,
            ['User-Agent: Pixora/' . PIXORA_VERSION],
            self::MAX_DOWNLOAD_BYTES,
            120,
            10,
            $destination
        );
        if ((int) $response['status'] !== 200) {
            throw new RuntimeException('下载更新包失败（HTTP ' . (int) $response['status'] . '）。');
        }
        clearstatcache(true, $destination);
        if (!is_file($destination) || filesize($destination) < 100) {
            throw new RuntimeException('下载更新包失败，文件为空或不完整。');
        }
        $size = (int) filesize($destination);
        if ($expectedSize !== null && $expectedSize > 0 && $size !== $expectedSize) {
            throw new RuntimeException('下载的更新包大小与 Release 记录不一致，已中止更新。');
        }
        $head = @file_get_contents($destination, false, null, 0, 4);
        if (!is_string($head) || !str_starts_with($head, 'PK')) {
            throw new RuntimeException('下载的文件不是有效的 ZIP 压缩包。');
        }
        if ($expectedSha256 !== '') {
            $actualSha = hash_file('sha256', $destination);
            if (!is_string($actualSha) || !hash_equals(strtolower($expectedSha256), strtolower($actualSha))) {
                throw new RuntimeException('下载的更新包 SHA-256 校验失败，已中止更新。');
            }
        }
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string, url:string}
     */
    private static function requestWithRedirects(string $url, array $headers, int $maxBytes, int $timeout, int $connectTimeout, ?string $saveTo = null): array
    {
        $current = $url;
        for ($hop = 0; $hop <= 5; $hop++) {
            self::assertAllowedUrl($current);
            $result = function_exists('curl_init')
                ? self::curlOnce($current, $headers, $maxBytes, $timeout, $connectTimeout, $saveTo)
                : self::streamOnce($current, $headers, $maxBytes, $timeout, $saveTo);
            $status = (int) $result['status'];
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = (string) ($result['headers']['location'] ?? '');
                if ($location === '') {
                    throw new RuntimeException('更新地址返回了无效的重定向响应。');
                }
                $current = self::resolveUrl($current, $location);
                continue;
            }
            $result['url'] = $current;
            return $result;
        }
        throw new RuntimeException('更新地址重定向次数过多。');
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    private static function curlOnce(string $url, array $headers, int $maxBytes, int $timeout, int $connectTimeout, ?string $saveTo): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('无法初始化网络请求。');
        }
        $responseHeaders = [];
        $status = 0;
        $buffer = '';
        $received = 0;
        $tooBig = false;
        $file = null;
        if ($saveTo !== null) {
            $file = @fopen($saveTo, 'wb');
            if (!is_resource($file)) {
                curl_close($ch);
                throw new RuntimeException('无法写入下载文件，请检查 data/ 目录权限。');
            }
        }
        $writeFn = static function ($handle, string $data) use (&$buffer, &$received, &$tooBig, $file, $maxBytes): int {
            $len = strlen($data);
            $received += $len;
            if ($received > $maxBytes) {
                $tooBig = true;
                return 0;
            }
            if (is_resource($file)) {
                $written = fwrite($file, $data);
                return $written === false ? 0 : $written;
            }
            $buffer .= $data;
            return $len;
        };
        $headerFn = static function ($handle, string $line) use (&$responseHeaders, &$status): int {
            $length = strlen($line);
            $trimmed = trim($line);
            if ($trimmed === '') {
                return $length;
            }
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $trimmed, $m)) {
                $status = (int) $m[1];
                $responseHeaders = [];
                return $length;
            }
            $pos = strpos($trimmed, ':');
            if ($pos !== false) {
                $name = strtolower(trim(substr($trimmed, 0, $pos)));
                $value = trim(substr($trimmed, $pos + 1));
                $responseHeaders[$name] = $value;
            }
            return $length;
        };
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => $writeFn,
            CURLOPT_HEADERFUNCTION => $headerFn,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Expect:']),
            CURLOPT_USERAGENT => 'Pixora/' . PIXORA_VERSION,
        ];
        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        $ok = curl_exec($ch);
        $error = curl_error($ch);
        $infoStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (is_resource($file)) {
            fclose($file);
        }
        if ($tooBig) {
            throw new RuntimeException('下载内容超过允许的大小上限，已中止。');
        }
        if ($ok === false) {
            throw new RuntimeException('网络请求失败：' . ($error !== '' ? $error : '连接超时'));
        }
        return [
            'status' => $status > 0 ? $status : $infoStatus,
            'headers' => $responseHeaders,
            'body' => $buffer,
        ];
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    private static function streamOnce(string $url, array $headers, int $maxBytes, int $timeout, ?string $saveTo): array
    {
        if (!filter_var((string) ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('服务器未启用 cURL 扩展且禁用了 allow_url_fopen，无法访问更新源。');
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
                'timeout' => $timeout,
                'protocol_version' => 1.1,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $fp = @fopen($url, 'rb', false, $context);
        if (!is_resource($fp)) {
            $last = error_get_last();
            $message = is_array($last) && !empty($last['message']) ? preg_replace('~^fopen\([^)]*\):\s*~', '', (string) $last['message']) : '连接超时';
            throw new RuntimeException('网络请求失败：' . ($message ?: '请检查服务器网络连接'));
        }
        $rawHeaders = $http_response_header ?? [];
        $status = 0;
        $responseHeaders = [];
        foreach ($rawHeaders as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $line, $m)) {
                $status = (int) $m[1];
                $responseHeaders = [];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $responseHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        $file = null;
        if ($saveTo !== null) {
            $file = @fopen($saveTo, 'wb');
            if (!is_resource($file)) {
                fclose($fp);
                throw new RuntimeException('无法写入下载文件，请检查 data/ 目录权限。');
            }
        }
        $buffer = '';
        $received = 0;
        try {
            while (!feof($fp)) {
                $chunk = fread($fp, 8192);
                if ($chunk === false) {
                    break;
                }
                if ($chunk === '') {
                    $meta = stream_get_meta_data($fp);
                    if (!empty($meta['timed_out'])) {
                        throw new RuntimeException('网络请求超时，请稍后重试。');
                    }
                    break;
                }
                $received += strlen($chunk);
                if ($received > $maxBytes) {
                    throw new RuntimeException('下载内容超过允许的大小上限，已中止。');
                }
                if (is_resource($file)) {
                    if (fwrite($file, $chunk) === false) {
                        throw new RuntimeException('写入下载文件失败，请检查磁盘空间。');
                    }
                } else {
                    $buffer .= $chunk;
                }
            }
        } finally {
            fclose($fp);
            if (is_resource($file)) {
                fclose($file);
            }
        }
        return [
            'status' => $status,
            'headers' => $responseHeaders,
            'body' => $buffer,
        ];
    }

    private static function assertAllowedUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('更新地址格式无效。');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $port = $parts['port'] ?? null;
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('更新地址格式无效。');
        }
        $extraHosts = self::extraHosts();
        $mirrorHosts = self::mirrorHosts();
        $allowed = array_values(array_unique(array_merge(self::ALLOWED_HOSTS, $extraHosts, $mirrorHosts)));
        if (!in_array($host, $allowed, true)) {
            throw new RuntimeException('更新地址不在允许的更新源域名内（' . $host . '）。');
        }
        if ($scheme === 'https') {
            if ($port !== null && (int) $port !== 443 && !in_array($host, array_merge($extraHosts, $mirrorHosts), true)) {
                throw new RuntimeException('更新地址使用了不允许的端口。');
            }
            return;
        }
        if (!in_array($host, ['127.0.0.1', 'localhost'], true) || !in_array($host, $extraHosts, true)) {
            throw new RuntimeException('更新地址必须使用 HTTPS。');
        }
    }

    /**
     * 当前配置的国内镜像主机名（仅在启用镜像时放行）。
     *
     * @return array<int, string>
     */
    private static function mirrorHosts(): array
    {
        if (!self::mirrorEnabled()) {
            return [];
        }
        $host = strtolower((string) parse_url(self::mirrorBaseUrl(), PHP_URL_HOST));
        return $host !== '' ? [$host] : [];
    }

    /**
     * @return array<int, string>
     */
    private static function extraHosts(): array
    {
        $extra = config('update_extra_hosts', []);
        if (!is_array($extra)) {
            return [];
        }
        $hosts = [];
        foreach ($extra as $host) {
            if (is_string($host) && trim($host) !== '') {
                $hosts[] = strtolower(trim($host));
            }
        }
        return array_values(array_unique($hosts));
    }

    private static function resolveUrl(string $base, string $location): string
    {
        if (preg_match('~^https?://~i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $scheme = (string) ($parts['scheme'] ?? 'https');
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }
        $origin = $scheme . '://' . $host . $port;
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = (string) ($parts['path'] ?? '/');
        $dir = rtrim(substr($path, 0, (int) strrpos($path, '/') + 1), '/');
        return $origin . ($dir === '' ? '' : $dir) . '/' . $location;
    }

    private static function findReleaseRoot(string $extractDir): ?string
    {
        $found = [];
        $walk = static function (string $dir, int $depth) use (&$walk, &$found): void {
            if (is_file($dir . '/app/bootstrap.php')) {
                $found[] = rtrim(str_replace('\\', '/', $dir), '/');
                return;
            }
            if ($depth >= 2) {
                return;
            }
            $items = @scandir($dir);
            if (!is_array($items)) {
                return;
            }
            foreach ($items as $item) {
                if ($item === '.' || $item === '..' || $item === '__MACOSX') {
                    continue;
                }
                $path = $dir . '/' . $item;
                if (is_dir($path) && !is_link($path)) {
                    $walk($path, $depth + 1);
                }
            }
        };
        $walk(rtrim(str_replace('\\', '/', $extractDir), '/'), 0);
        if (count($found) === 1) {
            return $found[0];
        }
        if (count($found) > 1) {
            throw new RuntimeException('更新包中包含多个应用目录，无法确定覆盖目标。');
        }
        return null;
    }

    private static function readPackageVersion(string $sourceRoot): ?string
    {
        $file = $sourceRoot . '/app/bootstrap.php';
        if (!is_file($file)) {
            return null;
        }
        $content = @file_get_contents($file);
        if (!is_string($content) || !preg_match('~define\(\s*[\'"]PIXORA_VERSION[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)~', $content, $m)) {
            return null;
        }
        return self::normalizeVersion($m[1]);
    }

    private static function assertWritableTargets(string $sourceRoot): void
    {
        $bad = [];
        foreach (['app', 'dev'] as $dir) {
            $bad = array_merge($bad, self::collectBadTargets($sourceRoot . '/' . $dir, ROOT_PATH . '/' . $dir, null));
        }
        $bad = array_merge($bad, self::collectBadTargets(
            $sourceRoot . '/public',
            PUBLIC_PATH,
            static fn (string $relative): bool => $relative === 'uploads' || str_starts_with($relative, 'uploads/')
        ));
        foreach (['README.md', '.gitignore'] as $file) {
            $source = $sourceRoot . '/' . $file;
            if (is_file($source)) {
                $target = ROOT_PATH . '/' . $file;
                if (!Filesystem::isWritablePath($target)) {
                    $bad[] = $file;
                }
            }
        }
        if ($bad !== []) {
            throw new RuntimeException('以下文件或目录不可写，无法覆盖更新：' . implode('、', array_slice(array_unique($bad), 0, 8)) . '。请检查文件所有者与目录权限。');
        }
    }

    /**
     * @return array<int, string>
     */
    private static function collectBadTargets(string $sourceDir, string $targetDir, ?callable $skip): array
    {
        $bad = [];
        if (!is_dir($sourceDir)) {
            return $bad;
        }
        $sourceDir = rtrim(str_replace('\\', '/', $sourceDir), '/');
        $targetDir = rtrim(str_replace('\\', '/', $targetDir), '/');
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $full = str_replace('\\', '/', $item->getPathname());
            $relative = ltrim(substr($full, strlen($sourceDir)), '/');
            if ($skip !== null && $skip($relative)) {
                continue;
            }
            if ($item->isLink()) {
                $bad[] = $relative;
                continue;
            }
            $target = $targetDir . '/' . $relative;
            if ($item->isDir()) {
                if (is_dir($target) && !is_writable($target)) {
                    $bad[] = $relative . '/';
                }
                continue;
            }
            if (!Filesystem::isWritablePath($target)) {
                $bad[] = $relative;
            }
        }
        return $bad;
    }

    private static function copyPackage(string $sourceRoot): int
    {
        $count = 0;
        foreach (['app', 'dev'] as $dir) {
            if (is_dir($sourceRoot . '/' . $dir)) {
                $count += Filesystem::copyTree($sourceRoot . '/' . $dir, ROOT_PATH . '/' . $dir);
            }
        }
        if (is_dir($sourceRoot . '/public')) {
            $count += Filesystem::copyTree($sourceRoot . '/public', PUBLIC_PATH, static function (string $relative): bool {
                return $relative === 'uploads' || str_starts_with($relative, 'uploads/');
            });
        }
        foreach (['README.md', '.gitignore'] as $file) {
            if (is_file($sourceRoot . '/' . $file)) {
                Filesystem::copyFile($sourceRoot . '/' . $file, ROOT_PATH . '/' . $file);
                $count++;
            }
        }
        return $count;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function readCache(): ?array
    {
        $file = DATA_PATH . '/update-check.json';
        if (!is_file($file)) {
            return null;
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    private static function writeCache(array $entry): void
    {
        if (!is_dir(DATA_PATH)) {
            return;
        }
        $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            @file_put_contents(DATA_PATH . '/update-check.json', $json, LOCK_EX);
        }
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private static function decorate(array $entry, bool $fromCache): array
    {
        $release = is_array($entry['release'] ?? null) ? $entry['release'] : null;
        $sources = [];
        foreach ((array) ($entry['sources'] ?? []) as $source) {
            if (!is_array($source)) {
                continue;
            }
            $sources[] = [
                'key' => (string) ($source['key'] ?? ''),
                'label' => (string) ($source['label'] ?? ''),
                'url' => (string) ($source['url'] ?? ''),
                'kind' => (string) ($source['kind'] ?? ''),
                'ok' => !empty($source['ok']),
                'version' => isset($source['version']) && $source['version'] !== null ? (string) $source['version'] : null,
                'tag' => isset($source['tag']) && $source['tag'] !== null ? (string) $source['tag'] : null,
                'error' => isset($source['error']) && $source['error'] !== '' ? (string) $source['error'] : null,
                'selected' => !empty($source['selected']),
            ];
        }
        $checkedAt = (int) ($entry['checked_at'] ?? 0);
        $status = [
            'ok' => (bool) ($entry['ok'] ?? false),
            'error' => isset($entry['error']) && $entry['error'] !== '' ? (string) $entry['error'] : null,
            'current' => PIXORA_VERSION,
            'latest' => is_array($release) ? (string) ($release['version'] ?? '') : null,
            'release' => $release,
            'sources' => $sources,
            'checked_at' => $checkedAt,
            'checked_at_label' => $checkedAt > 0 ? date('Y-m-d H:i', $checkedAt) : '尚未检查',
            'from_cache' => $fromCache,
        ];
        $status['has_update'] = self::hasUpdate($status);
        return $status;
    }
}
