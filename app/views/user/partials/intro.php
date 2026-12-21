<section class="user-intro">
    <div class="user-intro-copy">
        <span class="user-intro-kicker"><?= icon('aperture') ?> 个人空间</span>
        <h1 class="user-greeting"><?= e($greeting) ?>，<?= e($user['username'] ?? '') ?>。</h1>
        <p class="user-intro-lead"><?= !empty($canUpload) ? '把想分享的画面放进来，直链会立刻准备好。' : '管理员暂时关闭了普通用户上传，你仍可以查看和管理已有图片。' ?></p>
    </div>
    <div class="user-intro-stats" aria-label="我的图片统计">
        <div>
            <strong data-user-image-count><?= e(number_format((int) ($stats['count'] ?? 0))) ?></strong>
            <span>我的图片</span>
        </div>
        <div>
            <strong data-user-storage-bytes><?= e(format_bytes((int) ($stats['bytes'] ?? 0))) ?></strong>
            <span>已用空间</span>
        </div>
        <div>
            <strong><?= e(number_format((int) ($stats['today_count'] ?? 0))) ?></strong>
            <span>今日上传</span>
        </div>
    </div>
</section>
