<?php
$isAdmin = ($user['role'] ?? \Pixora\Auth::ROLE_USER) === \Pixora\Auth::ROLE_ADMIN;
$hasAvatar = avatar_url($user) !== '';
$avatarMaxMb = (int) ($avatarMaxMb ?? 5);
$githubLinked = !empty($user['github_id']);
$iamLinked = !empty($user['iam_id']);
$passwordSet = (int) ($user['password_set'] ?? 1) === 1;
$methods = [];
if ($passwordSet) {
    $methods[] = '账号密码';
}
if ($githubLinked) {
    $methods[] = 'GitHub';
}
if ($iamLinked) {
    $methods[] = 'IAM';
}
if (!empty($user['email'])) {
    $methods[] = '邮箱验证码';
}
if ($methods === []) {
    $methods[] = '未设置';
}
?>
<div class="account-layout">
    <div class="account-main">
        <section class="panel account-identity">
            <div class="account-identity-head">
                <?= avatar_html($user, 'account-avatar') ?>
                <div>
                    <h2><?= e($user['username'] ?? '') ?> <span class="role-badge<?= $isAdmin ? ' role-admin' : '' ?>"><?= $isAdmin ? '管理员' : '普通用户' ?></span></h2>
                    <p>加入于 <?= e(format_datetime($user['created_at'] ?? null)) ?> · 最近登录 <?= !empty($user['last_login_at']) ? e(format_datetime($user['last_login_at'])) : '—' ?></p>
                </div>
            </div>
            <dl class="account-facts">
                <div><dt>我的图片</dt><dd><?= e(number_format((int) ($stats['count'] ?? 0))) ?> 张</dd></div>
                <div><dt>已用空间</dt><dd><?= e(format_bytes((int) ($stats['bytes'] ?? 0))) ?></dd></div>
                <div><dt>可用方式</dt><dd><?= e(implode(' / ', array_unique($methods))) ?></dd></div>
            </dl>
        </section>

        <section class="panel" id="account-avatar">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('user') ?></span>
                <div>
                    <h2>个人头像</h2>
                    <p>上传一张图片作为账号头像，会显示在个人空间、管理台侧栏和用户列表中。</p>
                </div>
            </header>
            <div class="avatar-editor">
                <div class="avatar-preview" data-avatar-preview aria-label="当前头像预览"><?= avatar_html($user, 'avatar-xl') ?></div>
                <div class="avatar-editor-main">
                    <form method="post" action="<?= e(route_url('/u/account')) ?>" enctype="multipart/form-data" class="form-stack avatar-form">
                        <?= \Pixora\Csrf::field() ?>
                        <input type="hidden" name="action" value="avatar">
                        <label class="field">
                            <span class="field-label">选择图片 <em>JPG / PNG / WebP / GIF，最大 <?= e((string) $avatarMaxMb) ?> MB</em></span>
                            <input class="avatar-file-input" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required data-avatar-input data-avatar-max-mb="<?= e((string) $avatarMaxMb) ?>">
                            <span class="field-help">上传后会自动居中裁剪为正方形并压缩为 256×256 像素；保存成功后会替换当前头像，原头像文件将被清理。</span>
                        </label>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary"><?= icon('upload') ?>保存头像</button>
                        </div>
                    </form>
                    <?php if ($hasAvatar): ?>
                        <form method="post" action="<?= e(route_url('/u/account')) ?>" class="avatar-remove-form">
                            <?= \Pixora\Csrf::field() ?>
                            <input type="hidden" name="action" value="remove_avatar">
                            <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="移除后头像将恢复为用户名首字母，确定移除吗？">移除当前头像</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="panel" id="account-email">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('mail') ?></span>
                <div>
                    <h2>登录邮箱</h2>
                    <p>用于账号识别和邮箱验证码登录。管理员开启邮箱登录后，可用此邮箱接收验证码。</p>
                </div>
            </header>
            <form method="post" action="<?= e(route_url('/u/account')) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="email">
                <label class="field">
                    <span class="field-label">邮箱地址</span>
                    <span class="input-wrap">
                        <?= icon('mail') ?>
                        <input type="email" name="email" value="<?= e($user['email'] ?? '') ?>" required placeholder="you@example.com" autocomplete="email" spellcheck="false">
                    </span>
                    <span class="field-help">该邮箱需要唯一；修改后，下一次邮箱验证码会发送到新地址。</span>
                </label>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存邮箱</button>
                </div>
            </form>
        </section>

        <section class="panel" id="account-password">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('lock') ?></span>
                <div>
                    <h2>登录密码</h2>
                    <p><?= $passwordSet ? '修改后当前会话保持登录，下次登录请使用新密码。' : '你目前通过第三方账号登录，还没有设置密码；设置后也可以用账号密码登录。' ?></p>
                </div>
            </header>
            <form method="post" action="<?= e(route_url('/u/account')) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="password">
                <?php if ($passwordSet): ?>
                    <label class="field">
                        <span class="field-label">当前密码</span>
                        <span class="input-wrap">
                            <input type="password" name="current_password" required autocomplete="current-password" placeholder="输入当前密码" data-password-input>
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                        </span>
                    </label>
                <?php endif; ?>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label"><?= $passwordSet ? '新密码' : '设置密码' ?> <em>至少 <?= (int) $minPasswordLength ?> 位</em></span>
                        <span class="input-wrap">
                            <input type="password" name="new_password" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="<?= $passwordSet ? '设置新密码' : '设置登录密码' ?>" data-password-input>
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">确认密码</span>
                        <span class="input-wrap">
                            <input type="password" name="new_password_confirm" required minlength="<?= (int) $minPasswordLength ?>" maxlength="72" autocomplete="new-password" placeholder="再输入一次" data-password-input>
                        </span>
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?= $passwordSet ? '更新密码' : '设置密码' ?></button>
                </div>
            </form>
        </section>

        <section class="panel" id="account-github">
            <header class="panel-head">
                <span class="panel-icon"><?= github_icon('icon icon-github') ?></span>
                <div>
                    <h2>GitHub 绑定</h2>
                    <p>绑定后可直接使用 GitHub 登录；管理员开放注册时，首次 GitHub 登录会自动创建普通账号。</p>
                </div>
            </header>

            <?php if (empty($githubLoginEnabled)): ?>
                <div class="callout callout-inline">
                    <?= icon('info') ?>
                    <span>管理员尚未开启 GitHub 登录。<?php if ($githubLinked): ?>当前已绑定：<strong>@<?= e($user['github_login'] ?: 'GitHub') ?></strong><?php endif; ?></span>
                </div>
            <?php elseif ($githubLinked): ?>
                <div class="github-bind-row">
                    <div class="github-bind-info">
                        <span class="github-mark"><?= github_icon() ?></span>
                        <div>
                            <strong>@<?= e($user['github_login'] ?: '已绑定') ?></strong>
                            <span>已绑定 GitHub 账号</span>
                        </div>
                    </div>
                    <form method="post" action="<?= e(route_url('/u/account')) ?>">
                        <?= \Pixora\Csrf::field() ?>
                        <input type="hidden" name="action" value="unlink_github">
                        <button type="submit" class="btn btn-ghost btn-sm btn-danger-text" data-confirm-submit="解除绑定后将不能使用这个 GitHub 账号登录，确定解除吗？">解除绑定</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="github-bind-row">
                    <div class="github-bind-info">
                        <span class="github-mark"><?= github_icon() ?></span>
                        <div>
                            <strong>尚未绑定 GitHub</strong>
                            <span>绑定已有的 GitHub 账号用于快捷登录。</span>
                        </div>
                    </div>
                    <a class="btn btn-ghost btn-sm" href="<?= e($bindUrl) ?>"><?= github_icon('icon icon-github') ?>绑定 GitHub</a>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel" id="account-iam">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('shield') ?></span>
                <div>
                    <h2>IAM 绑定</h2>
                    <p>绑定后可直接使用统一身份中心（IAM）账号登录；管理员开放注册时，首次 IAM 登录会自动创建普通账号。</p>
                </div>
            </header>

            <?php if (empty($iamLoginEnabled)): ?>
                <div class="callout callout-inline">
                    <?= icon('info') ?>
                    <span>管理员尚未开启 IAM 登录。<?php if ($iamLinked): ?>当前已绑定：<strong><?= e($user['iam_login'] ?: 'IAM 账号') ?></strong><?php endif; ?></span>
                </div>
            <?php elseif ($iamLinked): ?>
                <div class="github-bind-row">
                    <div class="github-bind-info">
                        <span class="github-mark iam-mark"><?= icon('shield') ?></span>
                        <div>
                            <strong><?= e($user['iam_login'] ?: '已绑定') ?></strong>
                            <span>已绑定 IAM 账号</span>
                        </div>
                    </div>
                    <form method="post" action="<?= e(route_url('/u/account')) ?>">
                        <?= \Pixora\Csrf::field() ?>
                        <input type="hidden" name="action" value="unlink_iam">
                        <button type="submit" class="btn btn-ghost btn-sm btn-danger-text" data-confirm-submit="解除绑定后将不能使用这个 IAM 账号登录，确定解除吗？">解除绑定</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="github-bind-row">
                    <div class="github-bind-info">
                        <span class="github-mark iam-mark"><?= icon('shield') ?></span>
                        <div>
                            <strong>尚未绑定 IAM</strong>
                            <span>绑定已有的 IAM 账号用于快捷登录。</span>
                        </div>
                    </div>
                    <a class="btn btn-ghost btn-sm" href="<?= e($bindIamUrl) ?>"><?= icon('shield') ?>绑定 IAM</a>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="account-side">
        <section class="panel panel-compact account-tip">
            <span class="panel-icon"><?= icon('shield') ?></span>
            <h2>登录方式提示</h2>
            <p>使用 GitHub 或 IAM 自动创建的账号时，请先设置登录密码再解除绑定，避免失去所有登录方式。</p>
        </section>
        <section class="panel panel-compact account-links">
            <h2>快捷入口</h2>
            <a class="text-link" href="<?= e(route_url('/u')) ?>"><?= icon('upload') ?>上传图片</a>
            <a class="text-link" href="<?= e(route_url('/u/library')) ?>"><?= icon('image') ?>我的图片</a>
            <?php if ($isAdmin): ?>
                <a class="text-link" href="<?= e(route_url('/app/settings')) ?>"><?= icon('settings') ?>管理台设置</a>
            <?php endif; ?>
        </section>
    </aside>
</div>
