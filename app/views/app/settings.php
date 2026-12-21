<?php
$actionUrl = route_url('/app/settings');
$tokenMask = static fn (string $name): string => '吊销后使用该令牌的脚本将无法继续上传，确定吊销「' . $name . '」吗？';
$checked = static fn (bool $value): string => $value ? ' checked' : '';
$admin = $user ?? [];
$initial = mb_strtoupper(mb_substr((string) ($admin['username'] ?? 'A'), 0, 1, 'UTF-8'), 'UTF-8');
$secureOptions = ['ssl' => 'SSL（常用 465）', 'tls' => 'STARTTLS（常用 587）', 'none' => '不加密（仅内网 / 本地中继）'];
?>
<nav class="settings-tabs" aria-label="设置分区">
    <a href="#site">站点</a>
    <a href="#upload-rules">上传</a>
    <a href="#access">用户与访问</a>
    <a href="#auth">登录方式</a>
    <a href="#security">账号安全</a>
    <a href="#api">API 令牌</a>
</nav>

<div class="settings-layout">
    <div class="settings-main">

        <section class="panel" id="site">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('globe') ?></span>
                <div>
                    <h2>站点信息</h2>
                    <p>名称显示在标题和登录页；站点地址用于拼接每一张图片的直链。</p>
                </div>
            </header>
            <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="site">
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">站点名称</span>
                        <span class="input-wrap"><input type="text" name="site_name" value="<?= e($values['site_name']) ?>" maxlength="40" required></span>
                    </label>
                    <label class="field">
                        <span class="field-label">站点地址 <em>末尾不要加斜杠</em></span>
                        <span class="input-wrap"><input type="url" name="site_url" value="<?= e($values['site_url']) ?>" required spellcheck="false"></span>
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存站点信息</button>
                </div>
            </form>
        </section>

        <section class="panel" id="upload-rules">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('aperture') ?></span>
                <div>
                    <h2>上传规则</h2>
                    <p>控制单张图片的大小、支持的格式以及缩略图的清晰度。规则对管理员和普通用户一致，修改只影响之后上传的图片。</p>
                </div>
            </header>
            <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="upload">
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">单张大小上限</span>
                        <span class="input-wrap input-suffix">
                            <input type="number" name="max_upload_mb" value="<?= e($values['max_upload_mb']) ?>" min="1" max="<?= e($phpLimitMb) ?>" required inputmode="numeric">
                            <span>MB</span>
                        </span>
                        <span class="field-help">当前 PHP 最多允许 <?= e($phpLimitMb) ?> MB。</span>
                    </label>
                    <label class="field">
                        <span class="field-label">缩略图最长边</span>
                        <span class="input-wrap input-suffix">
                            <input type="number" name="thumb_edge" value="<?= e($values['thumb_edge']) ?>" min="160" max="1600" required inputmode="numeric">
                            <span>px</span>
                        </span>
                        <span class="field-help">160–1600，推荐 640。</span>
                    </label>
                </div>

                <div class="field">
                    <span class="field-label">允许上传的格式</span>
                    <div class="format-picks">
                        <?php foreach ($supportedFormats as $format): ?>
                            <label class="format-pick">
                                <input type="checkbox" name="formats[]" value="<?= e($format) ?>" <?= in_array($format, $values['allowed_formats'], true) ? 'checked' : '' ?>>
                                <span><?= e($formatLabels[$format] ?? strtoupper($format)) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存上传规则</button>
                </div>
            </form>
        </section>

        <section class="panel" id="access">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('users') ?></span>
                <div>
                    <h2>用户与访问</h2>
                    <p>控制站点是否开放注册，以及普通用户是否可以使用上传功能。管理员账号不受这些开关影响。</p>
                </div>
            </header>
            <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="access">
                <div class="toggle-list">
                    <label class="switch-row">
                        <span class="switch-copy">
                            <strong>允许新用户注册</strong>
                            <span>开启后，登录页会显示注册入口；通过 GitHub 首次登录时也会自动创建普通用户账号。关闭后，已有用户仍可正常登录。</span>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="allow_registration" value="1"<?= $checked((bool) $values['allow_registration']) ?>>
                            <span class="switch-ui" aria-hidden="true"></span>
                        </span>
                    </label>
                    <label class="switch-row">
                        <span class="switch-copy">
                            <strong>允许普通用户上传图片</strong>
                            <span>关闭后，普通用户仍然可以登录查看、复制直链和删除自己的已有图片，但上传入口与上传接口会被禁用。再次开启即可恢复。</span>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="allow_user_upload" value="1"<?= $checked((bool) $values['allow_user_upload']) ?>>
                            <span class="switch-ui" aria-hidden="true"></span>
                        </span>
                    </label>
                </div>
                <div class="access-summary-row">
                    <span><?= icon('users') ?> 当前共 <strong><?= e((string) $userCount) ?></strong> 个账号（<?= e((string) $activeUserCount) ?> 个正常<?php if ($disabledUserCount > 0): ?>，<?= e((string) $disabledUserCount) ?> 个停用<?php endif; ?>）</span>
                    <a class="text-link" href="<?= e($usersUrl) ?>">管理用户 <?= icon('arrow-right') ?></a>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存访问设置</button>
                </div>
            </form>
        </section>

        <section class="panel" id="auth">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('shield') ?></span>
                <div>
                    <h2>登录方式</h2>
                    <p>分别开启或关闭账号密码、邮箱验证码与 GitHub 登录，并配置对应的邮件和 OAuth 参数。至少保留一种登录方式。</p>
                </div>
            </header>

            <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="auth_methods">

                <div class="toggle-list">
                    <label class="switch-row">
                        <span class="switch-copy">
                            <strong>账号密码登录</strong>
                            <span>用户可使用用户名或邮箱加密码登录。关闭后，注册页的账号密码表单也会隐藏，普通用户仍可用已开启的其他方式登录。</span>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="allow_password_login" value="1"<?= $checked((bool) $values['allow_password_login']) ?>>
                            <span class="switch-ui" aria-hidden="true"></span>
                        </span>
                    </label>
                    <label class="switch-row">
                        <span class="switch-copy">
                            <strong>邮箱验证码登录</strong>
                            <span>向已注册邮箱发送 6 位验证码，10 分钟内有效、最多尝试 5 次。不会自动创建新账号，需要使用下方 SMTP 配置。</span>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="allow_email_login" value="1"<?= $checked((bool) $values['allow_email_login']) ?>>
                            <span class="switch-ui" aria-hidden="true"></span>
                        </span>
                    </label>
                    <label class="switch-row">
                        <span class="switch-copy">
                            <strong>GitHub 登录</strong>
                            <span>使用 GitHub OAuth 登录；开放注册时，首次 GitHub 登录会自动创建普通用户账号。需要下方的 OAuth App 配置。</span>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="allow_github_login" value="1"<?= $checked((bool) $values['allow_github_login']) ?>>
                            <span class="switch-ui" aria-hidden="true"></span>
                        </span>
                    </label>
                </div>

                <div class="method-config">
                    <div class="method-head">
                        <span class="method-badge">SMTP</span>
                        <div>
                            <strong>邮件发送配置</strong>
                            <p>用于发送登录验证码与测试邮件。密码字段留空表示保持已经保存的密码不变。</p>
                        </div>
                    </div>
                    <div class="field-row field-row-3">
                        <label class="field">
                            <span class="field-label">SMTP 服务器</span>
                            <span class="input-wrap"><input type="text" name="smtp_host" value="<?= e($values['smtp_host']) ?>" placeholder="smtp.example.com" spellcheck="false" autocomplete="off"></span>
                        </label>
                        <label class="field">
                            <span class="field-label">端口</span>
                            <span class="input-wrap"><input type="number" name="smtp_port" value="<?= e($values['smtp_port']) ?>" min="1" max="65535" inputmode="numeric"></span>
                        </label>
                        <label class="field">
                            <span class="field-label">加密方式</span>
                            <span class="select-wrap select-wrap-block">
                                <select name="smtp_secure">
                                    <?php foreach ($secureOptions as $key => $label): ?>
                                        <option value="<?= e($key) ?>"<?= $values['smtp_secure'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?= icon('chevron-down') ?>
                            </span>
                        </label>
                    </div>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">SMTP 用户名 <em>无认证可留空</em></span>
                            <span class="input-wrap"><input type="text" name="smtp_username" value="<?= e($values['smtp_username']) ?>" placeholder="通常与发件邮箱相同" spellcheck="false" autocomplete="off"></span>
                        </label>
                        <label class="field">
                            <span class="field-label">SMTP 密码 / 授权码</span>
                            <span class="input-wrap">
                                <input type="password" name="smtp_password" value="" placeholder="<?= $hasSmtpPassword ? '已保存，留空则不修改' : 'SMTP 认证密码或授权码' ?>" autocomplete="new-password">
                                <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                            </span>
                        </label>
                    </div>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">发件邮箱</span>
                            <span class="input-wrap"><input type="email" name="smtp_from_email" value="<?= e($values['smtp_from_email']) ?>" placeholder="no-reply@example.com" spellcheck="false" autocomplete="off"></span>
                        </label>
                        <label class="field">
                            <span class="field-label">发件人名称 <em>留空使用站点名称</em></span>
                            <span class="input-wrap"><input type="text" name="smtp_from_name" value="<?= e($values['smtp_from_name']) ?>" maxlength="60" placeholder="<?= e($siteName) ?>"></span>
                        </label>
                    </div>
                </div>

                <div class="method-config">
                    <div class="method-head">
                        <span class="method-badge method-badge-gh">GitHub</span>
                        <div>
                            <strong>GitHub OAuth App</strong>
                            <p>在 GitHub 的 Settings → Developer settings → OAuth Apps 新建应用，并把下方地址填入 Authorization callback URL。</p>
                        </div>
                    </div>
                    <div class="callback-box">
                        <div>
                            <span>Authorization callback URL</span>
                            <code><?= e($githubCallbackUrl) ?></code>
                        </div>
                        <button type="button" class="btn btn-quiet btn-sm" data-copy-text="<?= e($githubCallbackUrl) ?>" data-copy-label="已复制回调地址"><?= icon('copy') ?>复制</button>
                    </div>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">Client ID</span>
                            <span class="input-wrap"><input type="text" name="github_client_id" value="<?= e($values['github_client_id']) ?>" placeholder="Iv1.xxxxxxxxxxxx" spellcheck="false" autocomplete="off"></span>
                        </label>
                        <label class="field">
                            <span class="field-label">Client Secret</span>
                            <span class="input-wrap">
                                <input type="password" name="github_client_secret" value="" placeholder="<?= $hasGithubSecret ? '已保存，留空则不修改' : '输入 GitHub Client Secret' ?>" autocomplete="new-password">
                                <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                            </span>
                        </label>
                    </div>
                    <?php if (!$hasCurl): ?>
                        <div class="callout callout-warn callout-inline"><?= icon('alert') ?><span>当前 PHP 未启用 cURL 扩展，无法开启 GitHub 登录。请在服务器上安装或启用 curl 后再试。</span></div>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存登录设置</button>
                    <span class="form-actions-note">保存后立即对登录与注册页面生效。</span>
                </div>
            </form>

            <form method="post" action="<?= e($actionUrl) ?>" class="test-mail-form">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="test_email">
                <div class="test-mail-copy">
                    <strong><?= icon('send') ?> 发送测试邮件</strong>
                    <span>使用已保存的 SMTP 配置发送一封测试邮件，确认服务器可以正常发信。</span>
                </div>
                <div class="test-mail-fields">
                    <span class="input-wrap">
                        <?= icon('mail') ?>
                        <input type="email" name="test_email" value="<?= e($testEmailDefault) ?>" placeholder="接收测试的邮箱" required spellcheck="false">
                    </span>
                    <button type="submit" class="btn btn-ghost"><?= icon('send') ?>发送测试</button>
                </div>
            </form>
        </section>

        <section class="panel" id="security">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('lock') ?></span>
                <div>
                    <h2>管理员密码</h2>
                    <p>修改后当前会话保持登录，下次登录请使用新密码。登录邮箱和 GitHub 绑定请在账号中心管理。</p>
                </div>
            </header>
            <div class="account-bridge">
                <div class="account-bridge-info">
                    <span class="avatar" aria-hidden="true"><?= e($initial) ?></span>
                    <div>
                        <strong><?= e($admin['username'] ?? '') ?></strong>
                        <span>
                            <?= !empty($admin['email']) ? e($admin['email']) : '尚未设置登录邮箱' ?>
                            · <?= !empty($admin['github_login']) ? 'GitHub @' . e($admin['github_login']) : '未绑定 GitHub' ?>
                        </span>
                    </div>
                </div>
                <a class="btn btn-ghost btn-sm" href="<?= e($accountUrl) ?>"><?= icon('user') ?>打开账号中心</a>
            </div>
            <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="password">
                <label class="field">
                    <span class="field-label">当前密码</span>
                    <span class="input-wrap">
                        <input type="password" name="current_password" required autocomplete="current-password" placeholder="输入当前密码" data-password-input>
                        <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                    </span>
                </label>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">新密码 <em>至少 10 位</em></span>
                        <span class="input-wrap">
                            <input type="password" name="new_password" required minlength="10" maxlength="72" autocomplete="new-password" placeholder="设置新密码" data-password-input>
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">再输入一次新密码</span>
                        <span class="input-wrap">
                            <input type="password" name="new_password_confirm" required minlength="10" maxlength="72" autocomplete="new-password" placeholder="确认新密码" data-password-input>
                        </span>
                    </label>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">更新密码</button>
                </div>
            </form>
        </section>

        <section class="panel" id="api">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('key') ?></span>
                <div>
                    <h2>API 令牌</h2>
                    <p>给脚本、PicGo 或 ShareX 一类工具使用。令牌只能上传，不能管理或删除已有图片，上传的图片归属创建令牌的管理员。</p>
                </div>
            </header>

            <?php if ($newToken): ?>
                <div class="token-reveal" role="status">
                    <div class="token-reveal-head">
                        <span class="token-reveal-icon"><?= icon('check') ?></span>
                        <div>
                            <strong>令牌「<?= e($newToken['name']) ?>」已创建</strong>
                            <p>明文只显示这一次，刷新或离开页面后无法再次查看，请现在复制保存。</p>
                        </div>
                    </div>
                    <div class="token-copy-row">
                        <code data-token-plain><?= e($newToken['plain']) ?></code>
                        <button type="button" class="btn btn-primary btn-sm" data-copy-text="<?= e($newToken['plain']) ?>"><?= icon('copy') ?>复制令牌</button>
                    </div>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e($actionUrl) ?>" class="inline-form">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="token_create">
                <label class="field field-grow">
                    <span class="field-label">新建令牌</span>
                    <span class="input-wrap"><input type="text" name="token_name" maxlength="40" placeholder="例如：PicGo、博客部署脚本" required></span>
                </label>
                <button type="submit" class="btn btn-primary"><?= icon('plus') ?>创建令牌</button>
            </form>

            <?php if ($tokens): ?>
                <ul class="token-list">
                    <?php foreach ($tokens as $token): ?>
                        <li class="token-row">
                            <div class="token-id">
                                <span class="token-icon"><?= icon('key') ?></span>
                                <div>
                                    <strong><?= e($token['name']) ?></strong>
                                    <span class="token-prefix"><?= e($token['prefix']) ?>…</span>
                                </div>
                            </div>
                            <div class="token-meta">
                                <span>创建于 <?= e(format_datetime($token['created_at'])) ?></span>
                                <span>最近使用：<?= $token['last_used_at'] ? e(format_datetime($token['last_used_at'])) : '尚未使用' ?></span>
                            </div>
                            <form method="post" action="<?= e($actionUrl) ?>">
                                <?= \Pixora\Csrf::field() ?>
                                <input type="hidden" name="action" value="token_delete">
                                <input type="hidden" name="token_id" value="<?= (int) $token['id'] ?>">
                                <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="<?= e($tokenMask((string) $token['name'])) ?>">吊销</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <div class="empty-inline empty-inline-left">
                    <span class="empty-glyph"><?= icon('key') ?></span>
                    <p>还没有 API 令牌。创建一个之后，就可以用 curl 或其他工具直接上传。</p>
                </div>
            <?php endif; ?>

            <div class="api-docs">
                <h3><?= icon('code') ?> 用 curl 上传</h3>
                <pre class="code-block"><code>curl -X POST "<?= e($apiUploadUrl) ?>" \
  -H "Authorization: Bearer 你的令牌" \
  -F "file=@photo.jpg"</code></pre>
                <p>成功时返回 <code>201</code> 和 JSON，其中 <code>data.url</code> 是原图直链，<code>data.links</code> 里还有 Markdown、HTML 和 BBCode。每个令牌每小时最多上传 120 张，网页会话每小时最多 300 张。</p>
            </div>
        </section>
    </div>

    <aside class="settings-side">
        <section class="panel panel-compact side-account">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('user') ?></span>
                <div>
                    <h2>账号中心</h2>
                    <p>修改登录邮箱、密码或绑定 GitHub。</p>
                </div>
            </header>
            <dl class="fact-list">
                <div><dt>管理员</dt><dd><?= e($admin['username'] ?? '') ?></dd></div>
                <div><dt>登录邮箱</dt><dd><?= !empty($admin['email']) ? e($admin['email']) : '未设置' ?></dd></div>
                <div><dt>GitHub</dt><dd><?= !empty($admin['github_login']) ? '@' . e($admin['github_login']) : '未绑定' ?></dd></div>
            </dl>
            <a class="btn btn-ghost btn-sm btn-block" href="<?= e($accountUrl) ?>"><?= icon('user') ?>打开账号中心</a>
        </section>

        <section class="panel panel-compact">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('info') ?></span>
                <div>
                    <h2>系统信息</h2>
                    <p>排查问题时可以先看这里。</p>
                </div>
            </header>
            <dl class="fact-list">
                <?php foreach ($system as $item): ?>
                    <div>
                        <dt><?= e($item['label']) ?></dt>
                        <dd><?= e($item['value']) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>

        <section class="panel panel-compact side-tip">
            <span class="panel-icon"><?= icon('shield') ?></span>
            <h2>备份很简单</h2>
            <p>定期把 <code>data/</code> 和 <code>public/uploads/</code> 一起打包保存。换服务器时，带上项目目录并恢复这两个位置，再按原地址解析域名即可。</p>
        </section>
    </aside>
</div>
