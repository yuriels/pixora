<?php
$methods = $methods ?? ['password' => true, 'email' => false, 'github' => false, 'iam' => false];
$initialMethod = $initialMethod ?? (!empty($methods['password']) ? 'password' : (!empty($methods['email']) ? 'email' : ''));
$prefill = $prefill ?? ['username' => '', 'email' => ''];
$tabbed = !empty($methods['password']) && !empty($methods['email']);
$hasCredentialForm = !empty($methods['password']) || !empty($methods['email']);
$hasSocialLogin = !empty($methods['github']) || !empty($methods['iam']);
$showSwitch = !empty($registerEnabled);
if ($hasCredentialForm) {
    $leadText = '使用已注册的账号登录，或选择其他登录方式。';
} elseif (!empty($methods['github']) && !empty($methods['iam'])) {
    $leadText = '使用已绑定的 GitHub 或 IAM 账号继续。';
} elseif (!empty($methods['github'])) {
    $leadText = '使用已绑定的 GitHub 账号继续。';
} else {
    $leadText = '使用已绑定的 IAM 账号继续。';
}
?>
<div class="entry-shell">
    <?= partial('auth/partials/showcase') ?>

    <section class="entry-panel">
        <div class="entry-panel-top">
            <span class="entry-panel-site"><?= e($siteName) ?> <em>/ 登录</em></span>
            <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                <span class="theme-icon-sun"><?= icon('sun') ?></span>
                <span class="theme-icon-moon"><?= icon('moon') ?></span>
            </button>
        </div>

        <div class="entry-card">
            <p class="entry-kicker entry-kicker-sm"><i></i> 欢迎回来</p>
            <h2 class="entry-title">登录你的 <?= e($siteName) ?> 账号</h2>
            <p class="entry-lead-sm"><?= e($leadText) ?></p>

            <div class="flash-stack entry-flashes" aria-live="polite">
                <?= partial('partials/flashes') ?>
            </div>

            <?php if ($tabbed): ?>
                <div class="entry-tabs" role="tablist" aria-label="登录方式">
                    <button type="button" class="entry-tab<?= $initialMethod === 'password' ? ' is-active' : '' ?>" data-auth-tab="password" role="tab" aria-selected="<?= $initialMethod === 'password' ? 'true' : 'false' ?>" aria-controls="panel-password">
                        账号密码
                    </button>
                    <button type="button" class="entry-tab<?= $initialMethod === 'email' ? ' is-active' : '' ?>" data-auth-tab="email" role="tab" aria-selected="<?= $initialMethod === 'email' ? 'true' : 'false' ?>" aria-controls="panel-email">
                        邮箱验证码
                    </button>
                </div>
            <?php endif; ?>

            <?php if (!empty($methods['password'])): ?>
                <div class="entry-tab-panel" id="panel-password" data-auth-panel="password"<?= ($tabbed && $initialMethod !== 'password') ? ' hidden' : '' ?>>
                    <form method="post" action="<?= e(route_url('/login')) ?>" class="entry-form form-stack" novalidate>
                        <?= \Pixora\Csrf::field() ?>
                        <label class="field">
                            <span class="field-label">用户名或邮箱</span>
                            <span class="input-wrap">
                                <?= icon('user') ?>
                                <input type="text" name="username" value="<?= e($prefill['username'] ?? '') ?>" autocomplete="username" required<?= $initialMethod === 'password' ? ' autofocus' : '' ?> placeholder="用户名或 you@example.com">
                            </span>
                        </label>
                        <label class="field">
                            <span class="field-label">密码</span>
                            <span class="input-wrap">
                                <?= icon('key') ?>
                                <input type="password" name="password" autocomplete="current-password" required placeholder="输入登录密码" data-password-input>
                                <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                            </span>
                        </label>
                        <button type="submit" class="btn btn-primary btn-lg btn-block entry-submit">
                            <span>进入图床</span>
                            <?= icon('arrow-right') ?>
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if (!empty($methods['email'])): ?>
                <div class="entry-tab-panel" id="panel-email" data-auth-panel="email"<?= $initialMethod === 'email' ? '' : ' hidden' ?>>
                    <form method="post" action="<?= e(route_url('/login/email')) ?>" class="entry-form form-stack" novalidate data-email-login-form>
                        <?= \Pixora\Csrf::field() ?>
                        <label class="field">
                            <span class="field-label">注册邮箱</span>
                            <span class="input-wrap">
                                <?= icon('mail') ?>
                                <input type="email" name="email" value="<?= e($prefill['email'] ?? '') ?>" autocomplete="email" required<?= $initialMethod === 'email' ? ' autofocus' : '' ?> placeholder="you@example.com" spellcheck="false" data-email-input>
                            </span>
                        </label>
                        <label class="field">
                            <span class="field-label">6 位验证码</span>
                            <span class="code-row">
                                <span class="input-wrap">
                                    <?= icon('shield') ?>
                                    <input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required placeholder="000000" data-code-input>
                                </span>
                                <button type="button" class="code-send" data-send-code>发送验证码</button>
                            </span>
                            <span class="entry-inline-msg" data-code-message aria-live="polite"></span>
                        </label>
                        <button type="submit" class="btn btn-primary btn-lg btn-block entry-submit">
                            <span>验证并登录</span>
                            <?= icon('arrow-right') ?>
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($hasSocialLogin): ?>
                <?php if ($hasCredentialForm): ?><div class="entry-divider"><span>或使用其他方式</span></div><?php endif; ?>
                <div class="entry-social-list">
                    <?php if (!empty($methods['github'])): ?>
                        <a class="entry-github" href="<?= e($githubUrl) ?>">
                            <?= github_icon() ?>
                            <span><?= !empty($registerEnabled) ? '使用 GitHub 登录 / 注册' : '使用 GitHub 登录' ?></span>
                            <?= icon('arrow-up-right') ?>
                        </a>
                    <?php endif; ?>
                    <?php if (!empty($methods['iam'])): ?>
                        <a class="entry-github entry-iam" href="<?= e($iamUrl) ?>">
                            <span class="entry-iam-mark"><?= icon('shield') ?></span>
                            <span><?= !empty($registerEnabled) ? '使用 IAM 登录 / 注册' : '使用 IAM 登录' ?></span>
                            <?= icon('arrow-up-right') ?>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($showSwitch): ?>
                <p class="entry-switch-link">还没有账号？<a href="<?= e($registerUrl) ?>">注册一个</a></p>
            <?php elseif (empty($allowRegistration)): ?>
                <p class="entry-switch-link entry-muted">当前仅限已有账号登录，注册已关闭。</p>
            <?php endif; ?>
        </div>

        <footer class="entry-foot">
            <span><?= e($siteName) ?> 自托管图床</span>
            <span>Pixora <?= e(PIXORA_VERSION) ?></span>
        </footer>
    </section>
</div>
