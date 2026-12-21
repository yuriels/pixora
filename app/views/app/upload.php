<?php
$acceptMap = [
    'jpg' => ['image/jpeg', '.jpg', '.jpeg'],
    'png' => ['image/png', '.png'],
    'webp' => ['image/webp', '.webp'],
    'gif' => ['image/gif', '.gif'],
];
$acceptParts = [];
foreach ($formats as $format) {
    foreach ($acceptMap[$format] ?? [] as $part) {
        $acceptParts[] = $part;
    }
}
$accept = implode(',', $acceptParts);
$libraryHref = $libraryUrl ?? route_url('/app/library');
$libraryLabel = $libraryLinkLabel ?? '打开图库';
?>
<?= $introHtml ?? '' ?>
<section class="upload-layout">
    <div class="dropzone" data-dropzone tabindex="0" role="button" aria-label="点击选择图片，或把图片拖到这里上传">
        <div class="dropzone-perf dropzone-perf-left" aria-hidden="true"></div>
        <div class="dropzone-perf dropzone-perf-right" aria-hidden="true"></div>
        <span class="crop-mark crop-tl" aria-hidden="true"></span>
        <span class="crop-mark crop-tr" aria-hidden="true"></span>
        <span class="crop-mark crop-bl" aria-hidden="true"></span>
        <span class="crop-mark crop-br" aria-hidden="true"></span>

        <div class="dropzone-inner">
            <span class="dropzone-icon"><?= icon('upload') ?></span>
            <h2 class="dropzone-title">把图片丢到光桌上。</h2>
            <p class="dropzone-lead">拖拽文件到这里，点击选择，或者直接按 <kbd>Ctrl</kbd> + <kbd>V</kbd> 粘贴截图。上传完成后立刻得到直链。</p>
            <div class="dropzone-actions">
                <button type="button" class="btn btn-primary btn-lg" data-pick-files><?= icon('plus') ?>选择图片</button>
                <span class="dropzone-limit">单张最大 <?= e($maxUploadMb) ?> MB</span>
            </div>
            <ul class="format-chips" aria-label="支持的图片格式">
                <?php foreach ($formats as $format): ?>
                    <li><?= e($formatLabels[$format] ?? strtoupper($format)) ?></li>
                <?php endforeach; ?>
                <li class="chip-note"><?= icon('aperture') ?> 自动生成缩略图</li>
            </ul>
        </div>

        <input type="file" class="visually-hidden" data-file-input multiple accept="<?= e($accept) ?>" tabindex="-1">
    </div>

    <section class="queue-section" data-queue-section hidden>
        <div class="section-head">
            <div>
                <h2 class="section-title">上传队列</h2>
                <p class="section-sub" data-queue-summary></p>
            </div>
            <button type="button" class="btn btn-quiet btn-sm" data-clear-finished>清除已完成</button>
        </div>
        <div class="queue-list" data-queue aria-live="polite"></div>
    </section>

    <section class="recent-section">
        <div class="section-head">
            <div>
                <h2 class="section-title">最近上传</h2>
                <p class="section-sub">刚放进来的图片会出现在这里。</p>
            </div>
            <a class="text-link" href="<?= e($libraryHref) ?>"><?= e($libraryLabel) ?> <?= icon('arrow-right') ?></a>
        </div>

        <?php if ($recent): ?>
            <div class="recent-grid">
                <?php foreach ($recent as $image): ?>
                    <article class="recent-card">
                        <a class="recent-thumb" href="<?= e($image['url']) ?>" target="_blank" rel="noopener" title="在新标签页打开原图">
                            <img src="<?= e($image['thumb_url']) ?>" alt="<?= e($image['original_name']) ?>" loading="lazy" decoding="async">
                            <?php if (!empty($image['is_animated'])): ?><span class="badge-animated">动图</span><?php endif; ?>
                        </a>
                        <div class="recent-meta">
                            <span class="recent-name" title="<?= e($image['original_name']) ?>"><?= e($image['original_name']) ?></span>
                            <button type="button" class="icon-btn recent-copy" data-copy-text="<?= e($image['links']['url']) ?>" aria-label="复制 <?= e($image['original_name']) ?> 的直链" title="复制直链"><?= icon('copy') ?></button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-inline">
                <span class="empty-glyph"><?= icon('image') ?></span>
                <p>还没有上传记录。第一张图片会出现在这里。</p>
            </div>
        <?php endif; ?>
    </section>
</section>
