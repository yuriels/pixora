<?php
$uploadHref = $uploadUrl ?? route_url('/app');
$showUploadCta = $showUploadCta ?? true;
$showSourceFilter = $showSourceFilter ?? false;
$integrations = is_array($integrations ?? null) ? $integrations : [];
$sourceCounts = is_array($sourceCounts ?? null) ? $sourceCounts : [];
$sourceCounts = array_merge(['total' => 0, 'web' => 0, 'api' => 0, 'integration' => 0, 'integrations' => []], $sourceCounts);
$sourceCounts['integrations'] = is_array($sourceCounts['integrations'] ?? null) ? $sourceCounts['integrations'] : [];
$initialSource = $initialSource ?? '';
$initialIntegration = max(0, (int) ($initialIntegration ?? 0));
if ($initialIntegration > 0) {
    $knownIntegrationIds = array_map('intval', array_column($integrations, 'id'));
    if (!in_array($initialIntegration, $knownIntegrationIds, true)) {
        $initialIntegration = 0;
        $initialSource = $initialSource === 'integration' ? 'integration' : '';
    } else {
        $initialSource = 'integration';
    }
}
$initialSourceValue = $initialIntegration > 0 ? 'integration:' . $initialIntegration : $initialSource;
if ($showSourceFilter && !in_array($initialSourceValue, ['', 'web', 'api', 'integration'], true) && !in_array($initialSourceValue, array_map(static fn (array $item): string => 'integration:' . (int) $item['id'], $integrations), true)) {
    $initialSourceValue = '';
}
?>
<?= $introHtml ?? '' ?>
<section class="library-head" data-library-initial-source="<?= e($initialSource) ?>" data-library-initial-integration="<?= e((string) $initialIntegration) ?>" data-library-counts="<?= e(json_encode($sourceCounts, JSON_UNESCAPED_UNICODE)) ?>">
    <div class="library-controls">
        <label class="search-box">
            <?= icon('search') ?>
            <input type="search" placeholder="<?= e($searchPlaceholder ?? '按文件名搜索') ?>" aria-label="<?= e($searchPlaceholder ?? '按文件名搜索') ?>" data-library-search autocomplete="off" spellcheck="false">
            <kbd>/</kbd>
        </label>

        <div class="filter-row" role="group" aria-label="按格式筛选">
            <button type="button" class="filter-chip is-active" data-format-filter="" aria-pressed="true">全部</button>
            <?php foreach ($formats as $format): ?>
                <button type="button" class="filter-chip" data-format-filter="<?= e($format) ?>" aria-pressed="false"><?= e($formatLabels[$format] ?? strtoupper($format)) ?></button>
            <?php endforeach; ?>
        </div>

        <div class="library-selects">
            <label class="select-wrap">
                <span class="visually-hidden">排序方式</span>
                <select data-library-sort>
                    <option value="newest">最新上传</option>
                    <option value="oldest">最早上传</option>
                    <option value="largest">文件最大</option>
                    <option value="name">按文件名</option>
                </select>
                <?= icon('chevron-down') ?>
            </label>
        </div>
    </div>

    <?php if ($showSourceFilter): ?>
        <div class="source-tabs" data-library-sources role="group" aria-label="按来源或接入项目筛选">
            <button type="button" class="source-tab<?= $initialSourceValue === '' ? ' is-active' : '' ?>" data-source-tab="" aria-pressed="<?= $initialSourceValue === '' ? 'true' : 'false' ?>">
                <span class="source-tab-label">全部媒体</span>
                <span class="source-tab-count" data-source-count><?= e((string) (int) $sourceCounts['total']) ?></span>
            </button>
            <button type="button" class="source-tab<?= $initialSourceValue === 'web' ? ' is-active' : '' ?>" data-source-tab="web" aria-pressed="<?= $initialSourceValue === 'web' ? 'true' : 'false' ?>">
                <span class="source-tab-label">网页上传</span>
                <span class="source-tab-count" data-source-count><?= e((string) (int) $sourceCounts['web']) ?></span>
            </button>
            <button type="button" class="source-tab<?= $initialSourceValue === 'api' ? ' is-active' : '' ?>" data-source-tab="api" aria-pressed="<?= $initialSourceValue === 'api' ? 'true' : 'false' ?>">
                <span class="source-tab-label">API 令牌</span>
                <span class="source-tab-count" data-source-count><?= e((string) (int) $sourceCounts['api']) ?></span>
            </button>
            <button type="button" class="source-tab source-tab-integration<?= $initialSourceValue === 'integration' ? ' is-active' : '' ?>" data-source-tab="integration" aria-pressed="<?= $initialSourceValue === 'integration' ? 'true' : 'false' ?>">
                <span class="source-tab-dot" aria-hidden="true"></span>
                <span class="source-tab-label">全部接入项目</span>
                <span class="source-tab-count" data-source-count><?= e((string) (int) $sourceCounts['integration']) ?></span>
            </button>
            <?php foreach ($integrations as $integration): ?>
                <?php
                $tabValue = 'integration:' . (int) $integration['id'];
                $tabActive = $initialSourceValue === $tabValue;
                $tabDisabled = ($integration['status'] ?? 'active') !== 'active';
                $tabCount = (int) ($sourceCounts['integrations'][(string) (int) $integration['id']] ?? 0);
                ?>
                <button type="button" class="source-tab source-tab-integration source-tab-project<?= $tabActive ? ' is-active' : '' ?><?= $tabDisabled ? ' is-disabled' : '' ?>" data-source-tab="<?= e($tabValue) ?>" data-source-name="<?= e((string) $integration['name']) ?>" aria-pressed="<?= $tabActive ? 'true' : 'false' ?>"<?= $tabDisabled ? ' title="该接入站点已停用"' : '' ?>>
                    <span class="source-tab-dot" aria-hidden="true"></span>
                    <span class="source-tab-label"><?= e((string) $integration['name']) ?></span>
                    <?php if ($tabDisabled): ?><span class="source-tab-off">已停用</span><?php endif; ?>
                    <span class="source-tab-count" data-source-count><?= e((string) $tabCount) ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="library-summary">
        <p data-library-count>正在读取媒体库…</p>
        <button type="button" class="btn btn-quiet btn-sm" data-select-page hidden>全选本页</button>
    </div>
</section>

<section class="library-body">
    <div class="library-skeleton" data-library-skeleton aria-hidden="true">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="skeleton-card"><span></span><i></i><i></i></div>
        <?php endfor; ?>
    </div>

    <div class="library-groups" data-library-grid aria-live="polite"></div>

    <div class="empty-state" data-library-empty hidden>
        <span class="empty-glyph"><?= icon('aperture') ?></span>
        <h2 data-empty-title>媒体库还是空的</h2>
        <p data-empty-text>上传图片或接入站点同步后会显示在这里。</p>
        <?php if ($showUploadCta): ?>
            <a class="btn btn-primary" href="<?= e($uploadHref) ?>"><?= icon('upload') ?>去上传</a>
        <?php endif; ?>
    </div>

    <div class="load-more-wrap">
        <button type="button" class="btn btn-ghost" data-load-more hidden>加载更多</button>
    </div>
    <noscript><div class="callout callout-warn">媒体库管理需要启用 JavaScript。</div></noscript>
</section>

<div class="batch-bar" data-batch-bar hidden>
    <span class="batch-count"><strong data-batch-count>0</strong> 张已选</span>
    <button type="button" class="btn btn-danger btn-sm" data-batch-delete><?= icon('trash') ?>删除所选</button>
    <button type="button" class="btn btn-quiet btn-sm" data-batch-clear>取消选择</button>
</div>

<dialog class="modal detail-modal" data-detail-dialog aria-labelledby="detail-title">
    <div class="detail-layout">
        <div class="detail-visual">
            <img src="" alt="" data-detail-image>
        </div>
        <div class="detail-info">
            <header class="detail-head">
                <div>
                    <h2 id="detail-title" data-detail-name>图片详情</h2>
                    <p class="detail-sub" data-detail-meta></p>
                </div>
                <button type="button" class="icon-btn" data-detail-close aria-label="关闭详情"><?= icon('x') ?></button>
            </header>

            <div class="detail-links">
                <h3>复制为</h3>
                <div class="copy-grid" data-detail-copies></div>
            </div>

            <dl class="detail-facts" data-detail-facts></dl>

            <footer class="detail-actions">
                <a class="btn btn-ghost btn-sm" href="#" target="_blank" rel="noopener" data-detail-open><?= icon('external') ?>打开原图</a>
                <button type="button" class="btn btn-danger btn-sm" data-detail-delete><?= icon('trash') ?>删除图片</button>
            </footer>
        </div>
    </div>
</dialog>

<dialog class="modal confirm-modal" data-confirm-dialog aria-labelledby="confirm-title">
    <form method="dialog" class="confirm-box">
        <span class="confirm-icon"><?= icon('trash') ?></span>
        <h2 id="confirm-title" data-confirm-title>确认删除？</h2>
        <p data-confirm-message>删除后图片直链会立即失效，且无法恢复。</p>
        <div class="confirm-actions">
            <button type="submit" value="cancel" class="btn btn-quiet">取消</button>
            <button type="submit" value="confirm" class="btn btn-danger" data-confirm-ok>删除</button>
        </div>
    </form>
</dialog>
