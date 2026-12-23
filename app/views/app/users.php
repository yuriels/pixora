<?php
$currentId = (int) ($user['id'] ?? 0);
$actionUrl = route_url('/app/users/action');
?>
<div class="users-page">
    <section class="user-summary-grid" aria-label="用户概览">
        <div class="summary-cell">
            <span>总用户</span>
            <strong><?= e(number_format((int) $summary['total'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>普通用户</span>
            <strong><?= e(number_format((int) $summary['regular'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>已停用</span>
            <strong><?= e(number_format((int) $summary['disabled'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>普通用户图片</span>
            <strong><?= e(number_format((int) $summary['images'])) ?></strong>
        </div>
        <div class="summary-cell">
            <span>用户图片占用</span>
            <strong><?= e(format_bytes((int) $summary['bytes'])) ?></strong>
        </div>
    </section>

    <div class="access-status-row">
        <span class="mini-status<?= $allowRegistration ? ' is-on' : '' ?>"><i></i>新用户注册：<?= $allowRegistration ? '已开放' : '已关闭' ?></span>
        <span class="mini-status<?= $allowUserUpload ? ' is-on' : '' ?>"><i></i>普通用户上传：<?= $allowUserUpload ? '已开启' : '已关闭' ?></span>
        <a class="text-link" href="<?= e(route_url('/app/settings')) ?>#access">调整这些开关 <?= icon('arrow-right') ?></a>
    </div>

    <section class="panel users-panel">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>用户</th>
                        <th>来源</th>
                        <th>状态</th>
                        <th>图片</th>
                        <th>占用</th>
                        <th>注册时间</th>
                        <th>最近登录</th>
                        <th class="th-actions">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $row): ?>
                        <?php
                        $rowId = (int) $row['id'];
                        $isSelf = $rowId === $currentId;
                        $isAdminRow = ($row['role'] ?? '') === \Pixora\Auth::ROLE_ADMIN;
                        $isActive = ($row['status'] ?? 'active') === 'active';
                        $initial = mb_strtoupper(mb_substr((string) $row['username'], 0, 1, 'UTF-8'), 'UTF-8');
                        $sourceParts = [];
                        if (!empty($row['github_login'])) {
                            $sourceParts[] = 'GitHub @' . $row['github_login'];
                        }
                        if (!empty($row['iam_login'])) {
                            $sourceParts[] = 'IAM ' . $row['iam_login'];
                        }
                        $sourceNote = $isAdminRow
                            ? '安装时创建'
                            : ($sourceParts !== [] ? implode(' · ', $sourceParts) : '账号密码');
                        if (!$isAdminRow && (int) ($row['password_set'] ?? 1) !== 1) {
                            $sourceNote .= ' · 未设置密码';
                        }
                        ?>
                        <tr class="<?= $isActive ? '' : 'is-disabled' ?>">
                            <td data-label="用户">
                                <div class="user-cell">
                                    <?= avatar_html($row) ?>
                                    <div>
                                        <strong><?= e($row['username']) ?><?php if ($isSelf): ?> <span class="self-tag">当前</span><?php endif; ?></strong>
                                        <span class="user-email"><?= !empty($row['email']) ? e($row['email']) : '未设置邮箱' ?></span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="来源">
                                <div class="source-cell">
                                    <span class="role-badge<?= $isAdminRow ? ' role-admin' : '' ?>"><?= $isAdminRow ? '管理员' : '普通用户' ?></span>
                                    <span class="source-note"><?= e($sourceNote) ?></span>
                                </div>
                            </td>
                            <td data-label="状态">
                                <span class="status-badge <?= $isActive ? 'status-active' : 'status-disabled' ?>"><i></i><?= $isActive ? '正常' : '已停用' ?></span>
                            </td>
                            <td data-label="图片"><?= e(number_format((int) $row['image_count'])) ?></td>
                            <td data-label="占用"><?= e(format_bytes((int) $row['storage_bytes'])) ?></td>
                            <td data-label="注册时间"><?= e(format_datetime($row['created_at'])) ?></td>
                            <td data-label="最近登录"><?= !empty($row['last_login_at']) ? e(format_datetime($row['last_login_at'])) : '从未登录' ?></td>
                            <td data-label="操作" class="td-actions">
                                <?php if ($isAdminRow): ?>
                                    <span class="table-note"><?= $isSelf ? '当前登录' : '不可停用/删除' ?></span>
                                <?php else: ?>
                                    <div class="row-actions">
                                        <form method="post" action="<?= e($actionUrl) ?>">
                                            <?= \Pixora\Csrf::field() ?>
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?= $rowId ?>">
                                            <button type="submit" class="btn btn-quiet btn-sm"<?= $isActive ? ' data-confirm-submit="停用后，用户「' . e($row['username']) . '」将无法继续登录，已上传的图片和直链不受影响。确定停用吗？"' : '' ?>><?= $isActive ? '停用' : '恢复' ?></button>
                                        </form>
                                        <form method="post" action="<?= e($actionUrl) ?>">
                                            <?= \Pixora\Csrf::field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="user_id" value="<?= $rowId ?>">
                                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="将永久删除用户「<?= e($row['username']) ?>」及其 <?= (int) $row['image_count'] ?> 张图片，操作无法恢复。确定继续吗？">删除</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
