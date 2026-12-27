<?php
$actionUrl = $actionUrl ?? route_url('/app/integrations');
$integrations = is_array($integrations ?? null) ? $integrations : [];
$newToken = is_array($newToken ?? null) ? $newToken : null;
$totalIntegrations = (int) ($totalIntegrations ?? count($integrations));
$activeIntegrations = (int) ($activeIntegrations ?? 0);
$mediaCount = (int) ($mediaCount ?? 0);
$mediaBytes = (int) ($mediaBytes ?? 0);
$lastMediaAt = $lastMediaAt ?? null;
$mediaEndpoint = (string) ($mediaEndpoint ?? route_url('/api/v1/media'));
$legacyUploadEndpoint = (string) ($legacyUploadEndpoint ?? route_url('/api/v1/upload'));
$mediaLibraryUrl = (string) ($mediaLibraryUrl ?? route_url('/app/library'));
$maxUploadMb = (int) ($maxUploadMb ?? 10);
$rotateMask = static fn (string $name): string => '轮换后旧令牌立即失效，外部站点需要更新配置。确定轮换「' . $name . '」的接入令牌吗？';
$deleteMask = static fn (string $name): string => '删除「' . $name . '」后其令牌立即失效，外部站点将无法继续上传；已上传的媒体仍保留在媒体库。确定删除吗？';

$phpSnippet = <<<'PHP'
<?php
function pixoraUpload(string $filePath, string $token, string $endpoint): array
{
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => ['file' => new CURLFile($filePath)],
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($ch);
    if ($body === false) {
        throw new RuntimeException(curl_error($ch));
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $payload = json_decode($body, true);
    if ($status !== 201 || empty($payload['ok'])) {
        throw new RuntimeException($payload['error'] ?? '上传失败');
    }
    return $payload['data'];
}

// 博客保存或发布内容时，把本地上传的头图自动转存到 Pixora 媒体库：
// $media = pixoraUpload('/path/to/cover.jpg', 'pxi_你的接入令牌', '__ENDPOINT__');
// $coverUrl = $media['url'];
PHP;
$phpSnippet = str_replace('__ENDPOINT__', $mediaEndpoint, $phpSnippet);
?>
<div class="integrations-page">
<section class="overview-strip" aria-label="接入概览">
    <div class="overview-cell">
        <span class="overview-label">接入站点</span>
        <strong class="overview-value"><?= e(number_format($totalIntegrations)) ?></strong>
        <span class="overview-note"><?= e((string) $activeIntegrations) ?> 个启用中</span>
    </div>
    <div class="overview-cell">
        <span class="overview-label">媒体库接入图片</span>
        <strong class="overview-value"><?= e(number_format($mediaCount)) ?></strong>
        <span class="overview-note">来自外部站点上传</span>
    </div>
    <div class="overview-cell">
        <span class="overview-label">接入媒体占用</span>
        <strong class="overview-value"><?= e(format_bytes($mediaBytes)) ?></strong>
        <span class="overview-note">原图与缩略图</span>
    </div>
    <div class="overview-cell overview-cell-accent">
        <span class="overview-label">最近接入上传</span>
        <strong class="overview-value"><?= e($lastMediaAt ? date('m-d', (int) strtotime((string) $lastMediaAt)) : '—') ?></strong>
        <span class="overview-note"><?= e($lastMediaAt ? date('H:i', (int) strtotime((string) $lastMediaAt)) . ' 最近同步' : '尚未上传媒体') ?></span>
    </div>
</section>

<?php if ($newToken): ?>
    <div class="token-reveal integration-reveal" role="status">
        <div class="token-reveal-head">
            <span class="token-reveal-icon"><?= icon('check') ?></span>
            <div>
                <strong>接入站点「<?= e((string) ($newToken['name'] ?? '')) ?>」的令牌已生成</strong>
                <p>令牌明文只显示这一次，刷新或离开页面后无法再次查看。请立即复制并只保存在外部站点的服务端。</p>
            </div>
        </div>
        <div class="token-copy-row">
            <code data-token-plain><?= e((string) ($newToken['plain'] ?? '')) ?></code>
            <button type="button" class="btn btn-primary btn-sm" data-copy-text="<?= e((string) ($newToken['plain'] ?? '')) ?>"><?= icon('copy') ?>复制接入令牌</button>
        </div>
        <p class="integration-reveal-note">接口地址：<code><?= e($mediaEndpoint) ?></code> · 请求头：<code>Authorization: Bearer &lt;接入令牌&gt;</code></p>
    </div>
<?php endif; ?>

<section class="panel" id="create">
    <header class="panel-head">
        <span class="panel-icon"><?= icon('plus') ?></span>
        <div>
            <h2>创建接入站点</h2>
            <p>为每个外部站点创建独立令牌。站点通过接口上传的头图、配图会直接存入媒体库，并标记来源站点。</p>
        </div>
    </header>
    <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
        <?= \Pixora\Csrf::field() ?>
        <input type="hidden" name="action" value="create">
        <div class="field-row field-row-3 integration-create-fields">
            <label class="field">
                <span class="field-label">站点名称</span>
                <span class="input-wrap"><input type="text" name="integration_name" maxlength="40" placeholder="例如：博客主站" required></span>
                <span class="field-help">用于在媒体库中区分来源。</span>
            </label>
            <label class="field">
                <span class="field-label">站点地址 <em>可选</em></span>
                <span class="input-wrap"><input type="url" name="site_url" maxlength="200" placeholder="https://blog.example.com"></span>
                <span class="field-help">仅作记录，不会限制调用来源。</span>
            </label>
            <label class="field">
                <span class="field-label">用途说明 <em>可选</em></span>
                <span class="input-wrap"><input type="text" name="description" maxlength="200" placeholder="博客头图与正文配图"></span>
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= icon('plus') ?>创建接入站点</button>
            <span class="form-actions-note">创建后会生成一次性接入令牌。</span>
        </div>
    </form>
</section>

<section class="panel" id="sites">
    <header class="panel-head">
        <span class="panel-icon"><?= icon('globe') ?></span>
        <div>
            <h2>已接入站点</h2>
            <p>管理接入令牌、启停状态与媒体库归属。停用站点后令牌立即失效，已上传的媒体仍会保留。</p>
        </div>
    </header>

    <?php if ($integrations): ?>
        <div class="integration-grid">
            <?php foreach ($integrations as $integration): ?>
                <?php
                $integrationId = (int) $integration['id'];
                $isActive = ($integration['status'] ?? 'active') === 'active';
                $siteUrl = trim((string) ($integration['site_url'] ?? ''));
                $description = trim((string) ($integration['description'] ?? ''));
                $mediaCountCell = (int) ($integration['media_count'] ?? 0);
                $mediaBytesCell = (int) ($integration['media_bytes'] ?? 0);
                $siteMediaUrl = route_url('/app/library', ['integration' => $integrationId]);
                ?>
                <article class="integration-card<?= $isActive ? '' : ' is-disabled' ?>" id="integration-<?= $integrationId ?>">
                    <header class="integration-head">
                        <span class="integration-icon"><?= icon('globe') ?></span>
                        <div class="integration-title">
                            <h3><?= e((string) $integration['name']) ?></h3>
                            <?php if ($siteUrl !== ''): ?>
                                <p><a href="<?= e($siteUrl) ?>" target="_blank" rel="noopener"><?= e($siteUrl) ?></a></p>
                            <?php else: ?>
                                <p>未填写站点地址</p>
                            <?php endif; ?>
                        </div>
                        <span class="status-badge <?= $isActive ? 'status-active' : 'status-disabled' ?>"><i></i><?= $isActive ? '启用中' : '已停用' ?></span>
                    </header>
                    <p class="integration-desc"><?= e($description !== '' ? $description : '用于外部站点上传头图与内容图片。') ?></p>
                    <dl class="integration-facts">
                        <div>
                            <dt>接入令牌</dt>
                            <dd><code><?= e((string) $integration['prefix']) ?>…</code></dd>
                        </div>
                        <div>
                            <dt>媒体库</dt>
                            <dd><?= e(number_format($mediaCountCell)) ?> 张 · <?= e(format_bytes($mediaBytesCell)) ?></dd>
                        </div>
                        <div>
                            <dt>最近调用</dt>
                            <dd><?= e($integration['last_used_at'] ? format_datetime((string) $integration['last_used_at']) : '尚未调用') ?></dd>
                        </div>
                        <div>
                            <dt>最近上传</dt>
                            <dd><?= e(!empty($integration['last_media_at']) ? format_datetime((string) $integration['last_media_at']) : '暂无媒体') ?></dd>
                        </div>
                    </dl>
                    <?php $previewMedia = is_array($integration['preview_media'] ?? null) ? $integration['preview_media'] : []; ?>
                    <div class="integration-media">
                        <div class="integration-media-head">
                            <span><?= icon('image') ?>项目媒体 · 最近上传</span>
                            <?php if ($mediaCountCell > 0): ?>
                                <a class="text-link" href="<?= e($siteMediaUrl) ?>">查看全部 <?= e(number_format($mediaCountCell)) ?> 张</a>
                            <?php endif; ?>
                        </div>
                        <?php if ($previewMedia): ?>
                            <div class="integration-media-grid">
                                <?php foreach ($previewMedia as $media): ?>
                                    <a class="integration-media-thumb" href="<?= e($siteMediaUrl) ?>" title="<?= e($media['name']) ?>">
                                        <img src="<?= e($media['thumb_url']) ?>" alt="<?= e($media['name']) ?>" loading="lazy" decoding="async">
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="integration-media-empty">该项目还没有上传媒体，外部站点调用上传接口后会显示在这里。</p>
                        <?php endif; ?>
                    </div>
                    <div class="integration-actions">
                        <a class="btn btn-ghost btn-sm" href="<?= e($siteMediaUrl) ?>"><?= icon('image') ?>查看媒体</a>
                        <form method="post" action="<?= e($actionUrl) ?>">
                            <?= \Pixora\Csrf::field() ?>
                            <input type="hidden" name="action" value="rotate">
                            <input type="hidden" name="integration_id" value="<?= $integrationId ?>">
                            <button type="submit" class="btn btn-quiet btn-sm" data-confirm-submit="<?= e($rotateMask((string) $integration['name'])) ?>"><?= icon('rotate') ?>轮换令牌</button>
                        </form>
                        <form method="post" action="<?= e($actionUrl) ?>">
                            <?= \Pixora\Csrf::field() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="integration_id" value="<?= $integrationId ?>">
                            <button type="submit" class="btn btn-quiet btn-sm"<?= $isActive ? ' data-confirm-submit="' . e('停用后「' . $integration['name'] . '」的令牌将暂时无法调用接口，已上传的媒体仍会保留。确定停用吗？') . '"' : '' ?>><?= icon('refresh') ?><?= $isActive ? '停用' : '启用' ?></button>
                        </form>
                        <form method="post" action="<?= e($actionUrl) ?>">
                            <?= \Pixora\Csrf::field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="integration_id" value="<?= $integrationId ?>">
                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="<?= e($deleteMask((string) $integration['name'])) ?>"><?= icon('trash') ?>删除</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-inline empty-inline-left">
            <span class="empty-glyph"><?= icon('globe') ?></span>
            <p>还没有接入站点。创建一个之后，外部博客就可以在发布内容时自动把头图和配图上传到这里。</p>
        </div>
    <?php endif; ?>
</section>

<section class="panel" id="guide">
    <header class="panel-head">
        <span class="panel-icon"><?= icon('code') ?></span>
        <div>
            <h2>接入说明</h2>
            <p>外部站点在自己的服务端调用以下接口，使用接入令牌认证。上传成功后返回图片直链以及 Markdown、HTML、BBCode。</p>
        </div>
    </header>
    <div class="integration-guide">
        <ul class="integration-endpoints">
            <li>
                <span class="method-badge">POST</span>
                <code><?= e($mediaEndpoint) ?></code>
                <span>上传图片，<code>multipart/form-data</code> 字段名为 <code>file</code>；成功后自动进入媒体库（兼容地址 <code><?= e($legacyUploadEndpoint) ?></code> 同样可用）。</span>
            </li>
            <li>
                <span class="method-badge">GET</span>
                <code><?= e($mediaEndpoint) ?></code>
                <span>列出本站点已上传的媒体，支持 <code>q</code>、<code>format</code>、<code>sort</code>、<code>page</code>、<code>per_page</code> 参数。</span>
            </li>
            <li>
                <span class="method-badge">DELETE</span>
                <code><?= e($mediaEndpoint) ?>/{id}</code>
                <span>删除本站点上传的指定媒体，不会影响其他来源的图片。</span>
            </li>
        </ul>

        <div class="integration-doc-block">
            <h3><?= icon('code') ?> 用 curl 上传</h3>
            <pre class="code-block"><code>curl -X POST "<?= e($mediaEndpoint) ?>" \
  -H "Authorization: Bearer pxi_你的接入令牌" \
  -F "file=@cover.jpg"</code></pre>
        </div>

        <div class="integration-doc-block">
            <h3><?= icon('code') ?> 博客发布时自动上传（PHP 示例）</h3>
            <pre class="code-block"><code><?= e($phpSnippet) ?></code></pre>
        </div>

        <div class="callout callout-info callout-inline">
            <?= icon('info') ?>
            <span>请只在外部站点的服务端保存接入令牌，不要写入浏览器前端脚本或公开仓库。每个令牌每小时最多上传 120 张，单张最大 <?= e((string) $maxUploadMb) ?> MB。需要给 PicGo、ShareX 等个人工具创建令牌时，请前往 <a class="text-link" href="<?= e(route_url('/app/settings')) ?>#api">设置 → API 令牌</a>；外部站点上传的媒体可随时在 <a class="text-link" href="<?= e($mediaLibraryUrl) ?>">媒体库</a> 中查看与管理。</span>
        </div>
    </div>
</section>
</div>
