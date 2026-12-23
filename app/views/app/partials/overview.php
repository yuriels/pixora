<section class="overview-strip" aria-label="站点概览">
    <div class="overview-cell">
        <span class="overview-label">全部图片</span>
        <strong class="overview-value"><?= e(number_format((int) ($stats['count'] ?? 0))) ?></strong>
        <span class="overview-note">所有用户上传的图片</span>
    </div>
    <div class="overview-cell">
        <span class="overview-label">注册用户</span>
        <strong class="overview-value"><?= e(number_format((int) $userCount)) ?></strong>
        <span class="overview-note">包含管理员账号</span>
    </div>
    <div class="overview-cell">
        <span class="overview-label">存储占用</span>
        <strong class="overview-value"><?= e(format_bytes((int) ($stats['bytes'] ?? 0))) ?></strong>
        <span class="overview-note"><?php if (!empty($stats['is_cloud'])): ?>存储于 <?= e((string) ($stats['storage_label'] ?? '云存储')) ?><?php elseif (($stats['disk_free'] ?? null) !== null): ?>磁盘剩余 <?= e(format_bytes((int) $stats['disk_free'])) ?><?php else: ?>原图与缩略图<?php endif; ?></span>
    </div>
    <div class="overview-cell overview-cell-accent">
        <span class="overview-label">今日新增</span>
        <strong class="overview-value"><?= e(number_format((int) ($stats['today_count'] ?? 0))) ?></strong>
        <span class="overview-note">今天上传的图片</span>
    </div>
</section>
