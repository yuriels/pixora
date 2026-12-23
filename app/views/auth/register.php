<?php
$registrationOpen = !empty($registrationOpen);
$passwordRegistration = !empty($passwordRegistration);
$githubEnabled = !empty($githubEnabled) && !empty($methods['github']);
$iamEnabled = !empty($iamEnabled) && !empty($methods['iam']);
$socialEnabled = $githubEnabled || $iamEnabled;
$socialNames = array_values(array_filter([
    $githubEnabled ? 'GitHub' : '',
    $iamEnabled ? 'IAM' : '',
]));
$socialLabel = implode(' 或 ', $socialNames);
$errors = $errors ?? [];
$old = $old ?? ['username' => '', 'email' => ''];
?>
<div class="entry-shell">
    <?= partial('auth/partials/showcase') ?>

    <section class="entry-panel">
        <div class="entry-panel-top">
            <span class="entry-panel-site"><?= e($siteName) ?> <em>/ 注册</em></span>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                <span class="theme-icon-sun"><?= icon('sun') ?></span>
                <span class="theme-icon-moon"><?= icon('moon') ?></span>
            </button>
        </div>

        <div class="entry-card">
            <div class="flash-stack entry-flashes" aria-live="polite">
                <?= partial('partials/flashes') ?>
            </div>

            <?php if (!$registrationOpen): ?>
                <p class="entry-kicker entry-kicker-sm"><i></i> 注册已关闭</p>
                <h2 class="entry-title">暂时没有开放注册</h2>
                <p class="entry-lead-sm">站点目前仅限已有账号登录。如果你需要账号，请联系管理员开放注册，或由管理员在后台协助处理。</p>
                <div class="entry-closed">
                    <span class="entry-closed-icon"><?= icon('lock') ?></span>
                    <div>
                        <strong>已有账号？</strong>
                        <p>可以直接返回登录页，使用账号密码、邮箱验证码、GitHub 或 IAM 登录。</p>
                    </div>
                </div>
                <a class="btn btn-primary btn-lg btn-block entry-submit" href="<?= e($loginUrl) ?>">
                    <span>返回登录</span>
                    <?= icon('arrow-right') ?>
                </a>
            <?php else: ?>
                <p class="entry-kicker entry-kicker-sm"><i></i> 注册账号</p>
                <h2 class="entry-title">创建一个账号</h2>
                <p class="entry-lead-sm">注册后可以查看和管理自己的图片；上传权限由管理员在后台控制。</p>

                <?php if (!empty($errors['form'])): ?>
                    <div class="entry-form-error" role="alert"><?= icon('alert') ?><span><?= e($errors['form']) ?></span></div>
                <?php endif; ?>

                <?php if ($passwordRegistration): ?>
                    <form method="post" action="<?= e(route_url('/register')) ?>" class="entry-form form-stack" novalidate>
                        <?= \Pixora\Csrf::field() ?>
                        <label class="field">
                            <span class="field-label">用户名 <em>3–20 位字母、数字或下划线</em></span>
                            <span class="input-wrap<?= isset($errors['username']) ? ' has-error' : '' ?>">
                                <?= icon('user') ?>
                                <input type="text" name="username" value="<?= e($old['username'] ?? '') ?>" autocomplete="username" required minlength="3" maxlength="20" pattern="[A-Za-z0-9_]{3,20}" autofocus placeholder="例如：pixel_lee" spellcheck="false">
                            </span>
                            <?php if (isset($errors['username'])): ?><span class="field-error"><?= e($errors['username']) ?></span><?php endif; ?>
                        </label>
                        <label class="field">
                            <span class="field-label">邮箱</span>
                            <span class="input-wrap<?= isset($errors['email']) ? ' has-error' : '' ?>">
                                <?= icon('mail') ?>
                                <input type="email" name="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="email" required placeholder="you@example.com" spellcheck="false">
                            </span>
                            <?php if (isset($errors['email'])): ?><span class="field-error"><?= e($errors['email']) ?></span><?php endif; ?>
                        </label>
                        <div class="field-row">
                            <label class="field">
                                <span class="field-label">密码 <em>至少 8 位</em></span>
                                <span class="input-wrap<?= isset($errors['password']) ? ' has-error' : '' ?>">
                                    <?= icon('key') ?>
                                    <input type="password" name="password" autocomplete="new-password" required minlength="8" maxlength="72" placeholder="设置登录密码" data-password-input>
                                    <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                                </span>
                                <?php if (isset($errors['password'])): ?><span class="field-error"><?= e($errors['password']) ?></span><?php endif; ?>
                            </label>
                            <label class="field">
                                <span class="field-label">确认密码</span>
                                <span class="input-wrap<?= isset($errors['password_confirm']) ? ' has-error' : '' ?>">
                                    <?= icon('key') ?>
                                    <input type="password" name="password_confirm" autocomplete="new-password" required minlength="8" maxlength="72" placeholder="再输入一次" data-password-input>
                                </span>
                                <?php if (isset($errors['password_confirm'])): ?><span class="field-error"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-lg btn-block entry-submit">
                            <span>创建账号</span>
                            <?= icon('arrow-right') ?>
                        </button>
                    </form>
                <?php elseif ($socialEnabled): ?>
                    <div class="entry-closed">
                        <span class="entry-closed-icon"><?= $githubEnabled ? github_icon() : icon('shield') ?></span>
                        <div>
                            <strong>当前仅支持第三方账号注册</strong>
                            <p>管理员关闭了账号密码注册，直接使用 <?= e($socialLabel) ?> 登录即可自动创建普通用户账号。</p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="entry-closed">
                        <span class="entry-closed-icon"><?= icon('info') ?></span>
                        <div>
                            <strong>没有可用的注册方式</strong>
                            <p>管理员尚未开启账号密码注册、GitHub 或 IAM 登录，请联系管理员。</p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($socialEnabled): ?>
                    <?php if ($passwordRegistration): ?><div class="entry-divider"><span>或使用其他方式</span></div><?php endif; ?>
                    <div class="entry-social-list<?= $passwordRegistration ? '' : ' entry-social-list-spaced' ?>">
                        <?php if ($githubEnabled): ?>
                            <a class="entry-github" href="<?= e($githubUrl) ?>">
                                <?= github_icon() ?>
                                <span>使用 GitHub 登录 / 注册</span>
                                <?= icon('arrow-up-right') ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($iamEnabled): ?>
                            <a class="entry-github entry-iam" href="<?= e($iamUrl) ?>">
                                <span class="entry-iam-mark"><?= icon('shield') ?></span>
                                <span>使用 IAM 登录 / 注册</span>
                                <?= icon('arrow-up-right') ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <p class="entry-switch-link">已经有账号了？<a href="<?= e($loginUrl) ?>">返回登录</a></p>
            <?php endif; ?>
        </div>

        <footer class="entry-foot">
            <span><?= e($siteName) ?> 自托管图床</span>
            <span>Pixora <?= e(PIXORA_VERSION) ?></span>
        </footer>
    </section>
</div>
