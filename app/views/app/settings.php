<?php
$actionUrl = route_url('/app/settings');
$tokenMask = static fn (string $name): string => '吊销后使用该令牌的脚本将无法继续上传，确定吊销「' . $name . '」吗？';
$checked = static fn (bool $value): string => $value ? ' checked' : '';
$admin = $user ?? [];
$initial = mb_strtoupper(mb_substr((string) ($admin['username'] ?? 'A'), 0, 1, 'UTF-8'), 'UTF-8');
$secureOptions = ['ssl' => 'SSL（常用 465）', 'tls' => 'STARTTLS（常用 587）', 'none' => '不加密（仅内网 / 本地中继）'];
$storage = $storage ?? ['driver' => 'local', 'prefix' => '', 'providers' => [], 'has_curl' => function_exists('curl_init')];
$storageDriver = (string) ($storage['driver'] ?? 'local');
$storageProviders = (array) ($storage['providers'] ?? []);
$siteName = (string) ($siteName ?? 'Pixora');
$adminThemes = is_array($adminThemes ?? null) ? $adminThemes : [];
$sidebarStyles = is_array($sidebarStyles ?? null) ? $sidebarStyles : [];
$sidebarColors = is_array($sidebarColors ?? null) ? $sidebarColors : [];
$updateSourceModes = is_array($updateSourceModes ?? null) && $updateSourceModes !== []
    ? $updateSourceModes
    : \Pixora\UpdateService::sourceModes();
$updateSourceSummary = (string) ($updateSourceSummary ?? \Pixora\UpdateService::sourceModeSummary());
$iamCallbackUrl = (string) ($iamCallbackUrl ?? \Pixora\Iam::callbackUrl());
$hasIamSecret = !empty($hasIamSecret);
$values = array_merge([
    'site_name' => $siteName,
    'site_url' => '',
    'max_upload_mb' => 10,
    'allowed_formats' => [],
    'thumb_edge' => 640,
    'allow_registration' => false,
    'allow_user_upload' => false,
    'allow_password_login' => true,
    'allow_email_login' => false,
    'allow_github_login' => false,
    'github_client_id' => '',
    'allow_iam_login' => false,
    'iam_issuer' => '',
    'iam_client_id' => '',
    'smtp_host' => '',
    'smtp_port' => 465,
    'smtp_secure' => 'ssl',
    'smtp_username' => '',
    'smtp_from_email' => '',
    'smtp_from_name' => '',
    'update_use_mirror' => false,
    'update_mirror_url' => '',
    'update_source_mode' => 'auto',
    'admin_theme' => 'ink',
    'admin_sidebar_style' => 'floating',
    'admin_sidebar_color' => 'glass',
], is_array($values ?? null) ? $values : []);
$adminTheme = (string) ($values['admin_theme'] ?? 'ink');
$adminSidebarStyle = (string) ($values['admin_sidebar_style'] ?? 'floating');
$adminSidebarColor = (string) ($values['admin_sidebar_color'] ?? 'glass');
?>
<nav class="settings-tabs" aria-label="设置分区">
    <a href="#site">站点</a>
    <a href="#appearance">后台外观</a>
    <a href="#upload-rules">上传</a>
    <a href="#storage">云存储</a>
    <a href="#access">用户与访问</a>
    <a href="#auth">登录方式</a>
    <a href="#update">版本更新</a>
    <a href="#backup">备份</a>
    <a href="#security">管理员密码</a>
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

        <section class="panel" id="appearance">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('palette') ?></span>
                <div>
                    <h2>后台外观</h2>
                    <p>选择后台管理界面主题、左侧栏样式与侧栏配色。这些设置只影响管理台，不会改变登录页、个人空间和图片页面。</p>
                </div>
            </header>
            <?php if ($adminThemes === []): ?>
                <div class="callout callout-warn callout-inline"><?= icon('alert') ?><span>未加载到可用的后台主题。</span></div>
            <?php else: ?>
                <form method="post" action="<?= e($actionUrl) ?>" class="form-stack">
                    <?= \Pixora\Csrf::field() ?>
                    <input type="hidden" name="action" value="appearance">
                    <div class="theme-grid" role="radiogroup" aria-label="后台主题">
                        <?php foreach ($adminThemes as $themeId => $theme): ?>
                            <?php
                            $themeId = (string) $themeId;
                            $selected = $adminTheme === $themeId;
                            $themeMode = (string) ($theme['mode'] ?? 'light');
                            $preview = (array) ($theme['preview'] ?? []);
                            ?>
                            <label class="theme-option<?= $selected ? ' is-selected' : '' ?>" data-admin-theme-card style="--swatch-bg: <?= e((string) ($preview['bg'] ?? '#edf1f6')) ?>; --swatch-panel: <?= e((string) ($preview['panel'] ?? '#ffffff')) ?>; --swatch-side: <?= e((string) ($preview['sidebar'] ?? '#1b2940')) ?>; --swatch-accent: <?= e((string) ($preview['accent'] ?? '#2f55e8')) ?>;">
                                <input type="radio" name="admin_theme" value="<?= e($themeId) ?>" data-admin-theme-option data-theme-mode="<?= e($themeMode) ?>"<?= $selected ? ' checked' : '' ?>>
                                <span class="theme-preview" aria-hidden="true">
                                    <span class="theme-preview-side">
                                        <i class="theme-preview-logo"></i>
                                        <i class="theme-preview-nav is-active"></i>
                                        <i class="theme-preview-nav"></i>
                                        <i class="theme-preview-nav"></i>
                                        <i class="theme-preview-card"></i>
                                    </span>
                                    <span class="theme-preview-main">
                                        <i class="theme-preview-title"></i>
                                        <i class="theme-preview-panel theme-preview-panel-wide"></i>
                                        <span class="theme-preview-row">
                                            <i class="theme-preview-panel"></i>
                                            <i class="theme-preview-panel"></i>
                                        </span>
                                    </span>
                                </span>
                                <span class="theme-option-body">
                                    <span class="theme-option-head">
                                        <strong><?= e((string) ($theme['label'] ?? $themeId)) ?></strong>
                                        <em><?= $themeMode === 'dark' ? '深色' : '浅色' ?></em>
                                    </span>
                                    <span><?= e((string) ($theme['description'] ?? '')) ?></span>
                                </span>
                                <span class="theme-option-check" aria-hidden="true"><?= icon('check') ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($sidebarStyles !== []): ?>
                        <div class="sidebar-style-section">
                            <div class="sidebar-style-head">
                                <strong>侧栏样式</strong>
                                <span>选择左侧栏贴靠页面边缘，或以圆角卡片悬浮显示；默认使用圆角悬浮。</span>
                            </div>
                            <div class="sidebar-style-grid" role="radiogroup" aria-label="侧栏样式">
                                <?php foreach ($sidebarStyles as $styleId => $style): ?>
                                    <?php
                                    $styleId = (string) $styleId;
                                    $styleSelected = $adminSidebarStyle === $styleId;
                                    ?>
                                    <label class="sidebar-style-option<?= $styleSelected ? ' is-selected' : '' ?>" data-admin-sidebar-style-card>
                                        <input type="radio" name="admin_sidebar_style" value="<?= e($styleId) ?>" data-admin-sidebar-style-option<?= $styleSelected ? ' checked' : '' ?>>
                                        <span class="sidebar-style-preview is-<?= e($styleId) ?>" aria-hidden="true"><i></i></span>
                                        <span class="sidebar-style-copy">
                                            <strong><?= e((string) ($style['label'] ?? $styleId)) ?></strong>
                                            <span><?= e((string) ($style['description'] ?? '')) ?></span>
                                        </span>
                                        <span class="sidebar-style-check" aria-hidden="true"><?= icon('check') ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($sidebarColors !== []): ?>
                        <div class="sidebar-color-section">
                            <div class="sidebar-style-head">
                                <strong>侧栏配色</strong>
                                <span>给左侧栏单独选择配色，默认使用毛玻璃白；也可以跟随当前后台主题或固定为其他颜色。</span>
                            </div>
                            <div class="sidebar-color-grid" role="radiogroup" aria-label="侧栏配色">
                                <?php foreach ($sidebarColors as $colorId => $color): ?>
                                    <?php
                                    $colorId = (string) $colorId;
                                    $colorSelected = $adminSidebarColor === $colorId;
                                    $colorPreview = (array) ($color['preview'] ?? []);
                                    ?>
                                    <label class="sidebar-color-option<?= $colorSelected ? ' is-selected' : '' ?>" data-admin-sidebar-color-card title="<?= e((string) ($color['description'] ?? '')) ?>">
                                        <input type="radio" name="admin_sidebar_color" value="<?= e($colorId) ?>" data-admin-sidebar-color-option<?= $colorSelected ? ' checked' : '' ?>>
                                        <span class="sidebar-color-swatch<?= $colorId === 'glass' ? ' is-glass' : '' ?>" style="--swatch-from: <?= e((string) ($colorPreview['from'] ?? '#4d6dff')) ?>; --swatch-to: <?= e((string) ($colorPreview['to'] ?? '#1b2940')) ?>;" aria-hidden="true"><i></i></span>
                                        <span class="sidebar-color-name"><?= e((string) ($color['label'] ?? $colorId)) ?></span>
                                        <span class="sidebar-color-check" aria-hidden="true"><?= icon('check') ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><?= icon('palette') ?>保存外观设置</button>
                        <span class="form-actions-note">保存后立即生效；主题、侧栏样式与配色仅作用于后台管理台。</span>
                    </div>
                </form>
            <?php endif; ?>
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

        <section class="panel" id="storage">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('cloud') ?></span>
                <div>
                    <h2>云存储</h2>
                    <p>选择图片的存储位置。支持本地磁盘、阿里云 OSS、腾讯云 COS、七牛云 Kodo、又拍云，以及兼容 AWS S3 / Cloudflare R2 / MinIO 的 S3 协议服务。切换后新上传的图片写入所选后端，已有图片继续使用原存储位置与链接。</p>
                </div>
            </header>

            <?php if (empty($storage['has_curl'])): ?>
                <div class="callout callout-warn callout-inline storage-curl-warn"><?= icon('alert') ?><span>当前 PHP 未启用 cURL 扩展，只能使用本地存储；启用 curl 后才能配置云存储与测试连接。</span></div>
            <?php endif; ?>

            <form method="post" action="<?= e($actionUrl) ?>" class="form-stack storage-form">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="storage">

                <div class="storage-driver-grid" role="radiogroup" aria-label="存储驱动">
                    <?php foreach ($storageProviders as $providerId => $provider): ?>
                        <?php
                        $providerId = (string) $providerId;
                        $meta = (array) ($provider['meta'] ?? []);
                        $selected = $storageDriver === $providerId;
                        $ready = !empty($provider['ready']);
                        ?>
                        <label class="storage-driver-card<?= $selected ? ' is-selected' : '' ?>">
                            <input type="radio" name="storage_driver" value="<?= e($providerId) ?>" data-storage-driver<?= $selected ? ' checked' : '' ?>>
                            <span class="storage-driver-body">
                                <span class="storage-driver-top">
                                    <strong><?= e((string) ($meta['label'] ?? $providerId)) ?></strong>
                                    <span class="storage-driver-badge<?= $ready ? ' is-ready' : '' ?>"><?= $ready ? '已配置' : ($providerId === 'local' ? '默认' : '待配置') ?></span>
                                </span>
                                <span class="storage-driver-desc"><?= e((string) ($meta['description'] ?? '')) ?></span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <label class="field">
                    <span class="field-label">对象键前缀 <em>可选</em></span>
                    <span class="input-wrap"><input type="text" name="storage_prefix" value="<?= e((string) ($storage['prefix'] ?? '')) ?>" placeholder="例如 pixora 或 images/pixora" maxlength="128" spellcheck="false" autocomplete="off"></span>
                    <span class="field-help">写入云存储时，对象键会加上此前缀（如 <code>pixora/i/2026/12/…</code>）；本地存储不受影响，已有图片的键不会改变。</span>
                </label>

                <?php foreach ($storageProviders as $providerId => $provider): ?>
                    <?php
                    $providerId = (string) $providerId;
                    if ($providerId === 'local') {
                        continue;
                    }
                    $meta = (array) ($provider['meta'] ?? []);
                    $providerValues = (array) ($provider['values'] ?? []);
                    $hasSecrets = (array) ($provider['has_secrets'] ?? []);
                    $fields = (array) ($meta['fields'] ?? []);
                    ?>
                    <div class="method-config storage-profile" data-storage-profile="<?= e($providerId) ?>"<?= $storageDriver !== $providerId ? ' hidden' : '' ?>>
                        <div class="method-head">
                            <span class="method-badge"><?= e((string) ($meta['badge'] ?? strtoupper($providerId))) ?></span>
                            <div>
                                <strong><?= e((string) ($meta['label'] ?? $providerId)) ?></strong>
                                <p><?= e((string) ($meta['help'] ?? '')) ?></p>
                            </div>
                        </div>
                        <div class="storage-field-grid">
                            <?php foreach ($fields as $fieldName => $field): ?>
                                <?php
                                $fieldName = (string) $fieldName;
                                $type = (string) ($field['type'] ?? 'text');
                                $inputName = 'storage_' . $providerId . '_' . $fieldName;
                                $value = (string) ($providerValues[$fieldName] ?? '');
                                $fieldLabel = (string) ($field['label'] ?? $fieldName);
                                $help = (string) ($field['help'] ?? '');
                                ?>
                                <?php if ($type === 'checkbox'): ?>
                                    <label class="storage-check-row">
                                        <span class="switch-copy">
                                            <strong><?= e($fieldLabel) ?></strong>
                                            <span><?= e($help) ?></span>
                                        </span>
                                        <span class="switch">
                                            <input type="checkbox" name="<?= e($inputName) ?>" value="1"<?= $value === '1' ? ' checked' : '' ?>>
                                            <span class="switch-ui" aria-hidden="true"></span>
                                        </span>
                                    </label>
                                <?php elseif ($type === 'secret'): ?>
                                    <label class="field">
                                        <span class="field-label"><?= e($fieldLabel) ?></span>
                                        <span class="input-wrap">
                                            <input type="password" name="<?= e($inputName) ?>" value="" placeholder="<?= !empty($hasSecrets[$fieldName]) ? '已保存，留空则不修改' : e((string) ($field['placeholder'] ?? '')) ?>" autocomplete="new-password">
                                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                                        </span>
                                        <span class="field-help">敏感信息不会回显；留空表示保持已保存的值不变。</span>
                                    </label>
                                <?php else: ?>
                                    <label class="field<?= $type === 'url' ? ' storage-field-wide' : '' ?>">
                                        <span class="field-label"><?= e($fieldLabel) ?></span>
                                        <span class="input-wrap">
                                            <input type="<?= $type === 'url' ? 'url' : 'text' ?>" name="<?= e($inputName) ?>" value="<?= e($value) ?>" placeholder="<?= e((string) ($field['placeholder'] ?? '')) ?>" spellcheck="false" autocomplete="<?= e((string) ($field['autocomplete'] ?? 'off')) ?>"<?= $type === 'url' ? ' inputmode="url"' : '' ?>>
                                        </span>
                                        <?php if ($help !== ''): ?><span class="field-help"><?= e($help) ?></span><?php endif; ?>
                                    </label>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="callout callout-info callout-inline">
                    <?= icon('info') ?>
                    <span>图片会按记录保存所属存储驱动：切换后端只影响之后上传的图片，旧图片仍从原位置加载与删除。建议 Bucket 设置为公共读，或通过 CDN/自定义域名提供公开访问；云端图片不包含在站内本地备份 ZIP 中，请自行在云服务商侧备份。</span>
                </div>

                <div class="form-actions">
                    <span class="form-actions-note">保存后立即对之后上传的图片生效；切换驱动不会移动已有的图片文件。</span>
                    <button type="submit" class="btn btn-primary">保存云存储设置</button>
                </div>
            </form>

            <form method="post" action="<?= e($actionUrl) ?>" class="test-mail-form">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="test_storage">
                <div class="test-mail-copy">
                    <strong><?= icon('cloud') ?> 测试已保存的存储连接</strong>
                    <span>使用当前已保存的存储配置上传一个极小的测试对象再删除，确认凭据、Bucket 权限与网络可用。切换驱动或修改配置后请先保存，再测试连接。</span>
                </div>
                <div class="test-mail-fields storage-test-action">
                    <button type="submit" class="btn btn-ghost"><?= icon('check') ?>测试连接</button>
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
                    <p>分别开启或关闭账号密码、邮箱验证码、GitHub 与 IAM 登录，并配置对应的邮件和 OAuth / OIDC 参数。至少保留一种登录方式。</p>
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
                    <label class="switch-row">
                        <span class="switch-copy">
                            <strong>IAM 统一身份登录</strong>
                            <span>使用统一身份中心（IAM）/ OpenID Connect 登录；开放注册时，首次 IAM 登录会自动创建普通用户账号。需要下方的 IAM 应用配置。</span>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="allow_iam_login" value="1"<?= $checked((bool) $values['allow_iam_login']) ?>>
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

                <div class="method-config">
                    <div class="method-head">
                        <span class="method-badge method-badge-iam">IAM</span>
                        <div>
                            <strong>统一身份中心（IAM）/ OIDC 应用</strong>
                            <p>在 IAM 管理台的「应用接入」新建应用（推荐机密客户端），将下方回调地址原样填入回调地址列表，并授予 openid、profile、email 范围。服务地址需能访问 <code>/.well-known/openid-configuration</code>。</p>
                        </div>
                    </div>
                    <div class="callback-box">
                        <div>
                            <span>IAM 回调地址（Redirect URI）</span>
                            <code><?= e($iamCallbackUrl) ?></code>
                        </div>
                        <button type="button" class="btn btn-quiet btn-sm" data-copy-text="<?= e($iamCallbackUrl) ?>" data-copy-label="已复制回调地址"><?= icon('copy') ?>复制</button>
                    </div>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">服务地址（Issuer URL）</span>
                            <span class="input-wrap"><input type="url" name="iam_issuer" value="<?= e($values['iam_issuer']) ?>" placeholder="https://iam.example.com" spellcheck="false" autocomplete="off"></span>
                            <span class="field-help">填写 IAM 站点根地址（不加末尾斜杠）；生产环境需使用 HTTPS，本机调试可使用 127.0.0.1 或 localhost。</span>
                        </label>
                    </div>
                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">Client ID</span>
                            <span class="input-wrap"><input type="text" name="iam_client_id" value="<?= e($values['iam_client_id']) ?>" placeholder="app_xxxxxxxxxxxx" spellcheck="false" autocomplete="off"></span>
                        </label>
                        <label class="field">
                            <span class="field-label">Client Secret <em>公共客户端可留空</em></span>
                            <span class="input-wrap">
                                <input type="password" name="iam_client_secret" value="" placeholder="<?= $hasIamSecret ? '已保存，留空则不修改' : '输入 IAM Client Secret' ?>" autocomplete="new-password">
                                <button type="button" class="input-action" data-toggle-password aria-label="显示密码"><?= icon('eye') ?></button>
                            </span>
                        </label>
                    </div>
                    <p class="field-help">登录流程始终使用授权码 + PKCE（S256）并校验 ID Token。公共客户端可不填 Client Secret；更换服务地址后，原有 IAM 绑定不会自动迁移。</p>
                    <?php if (!$hasCurl): ?>
                        <div class="callout callout-warn callout-inline"><?= icon('alert') ?><span>当前 PHP 未启用 cURL 扩展，无法开启 IAM 登录。请在服务器上安装或启用 curl 后再试。</span></div>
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

        <?php
        $updateOk = !empty($update['ok']);
        $release = is_array($update['release'] ?? null) ? $update['release'] : null;
        $hasUpdate = !empty($update['has_update']) && $release !== null;
        $updateReady = !empty($updateRequirements['ready']);
        $updateSources = is_array($update['sources'] ?? null) ? $update['sources'] : [];
        $updateMirrorUrl = (string) ($values['update_mirror_url'] ?? '');
        $updateSourceMode = (string) ($values['update_source_mode'] ?? 'auto');
        $releaseSourceLabel = $release !== null ? (string) ($release['source_label'] ?? '') : '';
        $releaseSha = $release !== null ? (string) ($release['sha256'] ?? '') : '';
        $updateMissing = [];
        if (empty($updateRequirements['zip'])) {
            $updateMissing[] = 'PHP ZipArchive 扩展未启用';
        }
        if (empty($updateRequirements['http'])) {
            $updateMissing[] = 'cURL 扩展未启用且 allow_url_fopen 被禁用';
        }
        if (!empty($updateRequirements['non_writable'])) {
            $updateMissing[] = '以下目录不可写：' . implode('、', (array) $updateRequirements['non_writable']);
        }
        $confirmUpdate = '将先自动创建完整备份，再从 ' . ($releaseSourceLabel !== '' ? $releaseSourceLabel : '更新源')
            . ' 下载并校验更新包，覆盖程序文件到 v'
            . ($hasUpdate ? (string) $release['version'] : '最新版')
            . '。更新期间请勿关闭页面，确定继续吗？';
        ?>
        <section class="panel" id="update">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('refresh') ?></span>
                <div>
                    <h2>版本更新</h2>
                    <p>在下方“更新源设置”中选择检测方式：可同时检测 GitHub Releases 与你自己部署的 cc-origir 国内镜像并按优先级取源，也可只使用其中一个。下载后校验压缩包与 SHA-256，更新只覆盖程序文件，保留配置、数据库和已上传图片。</p>
                </div>
            </header>

            <div class="update-hero">
                <div class="update-version-col">
                    <span class="update-label">当前版本</span>
                    <strong class="update-version">v<?= e(PIXORA_VERSION) ?></strong>
                    <span class="update-checked">上次检查：<?= e((string) ($update['checked_at_label'] ?? '尚未检查')) ?><?= !empty($update['from_cache']) ? '（缓存）' : '' ?></span>
                </div>
                <span class="update-hero-arrow" aria-hidden="true"><?= icon('arrow-right') ?></span>
                <div class="update-version-col">
                    <span class="update-label">最新可用版本</span>
                    <?php if ($updateOk && $release !== null): ?>
                        <strong class="update-version<?= $hasUpdate ? ' is-new' : '' ?>">v<?= e((string) $release['version']) ?></strong>
                        <span class="update-checked">发布于 <?= e(format_datetime((string) ($release['published_at'] ?? ''))) ?><?php if ($releaseSourceLabel !== ''): ?> · 取自 <?= e($releaseSourceLabel) ?><?php endif; ?></span>
                    <?php else: ?>
                        <strong class="update-version is-muted">—</strong>
                        <span class="update-checked">暂时无法获取</span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($updateSources !== []): ?>
                <div class="update-sources" aria-label="更新源状态">
                    <?php foreach ($updateSources as $source): ?>
                        <div class="update-source<?= !empty($source['ok']) ? ' is-ok' : ' is-fail' ?><?= !empty($source['selected']) ? ' is-selected' : '' ?>">
                            <span class="update-source-dot" aria-hidden="true"></span>
                            <div class="update-source-copy">
                                <strong><?= e((string) ($source['label'] ?? '')) ?><?php if (!empty($source['selected'])): ?> <span class="update-source-tag">已选用</span><?php endif; ?></strong>
                                <span class="update-source-url"><?= e((string) ($source['url'] ?? '')) ?></span>
                                <?php if (!empty($source['ok'])): ?>
                                    <span class="update-source-result">当前 v<?= e((string) ($source['version'] ?? '')) ?></span>
                                <?php else: ?>
                                    <span class="update-source-result is-error"><?= e((string) ($source['error'] ?? '无法访问')) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($hasUpdate && $release !== null): ?>
                <div class="update-status update-status-new">
                    <div class="update-status-head">
                        <span class="update-status-icon"><?= icon('arrow-up-right') ?></span>
                        <div>
                            <strong>发现新版本 v<?= e((string) $release['version']) ?></strong>
                            <p>
                                <?= e((string) ($release['name'] ?? '')) ?> · 更新包：<?= e((string) ($release['asset_name'] ?? '')) ?>
                                <?php if ($releaseSourceLabel !== ''): ?> · 下载来源：<?= e($releaseSourceLabel) ?><?php endif; ?>
                            </p>
                            <?php if ($releaseSha !== ''): ?>
                                <p class="update-sha">SHA-256：<code><?= e(substr($releaseSha, 0, 16)) ?>…</code> <span>下载后自动校验</span></p>
                            <?php else: ?>
                                <p>该更新源未提供 SHA-256，将校验文件大小、版本号与压缩包结构。</p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php $releaseBody = trim((string) ($release['body'] ?? '')); ?>
                    <?php if ($releaseBody !== ''): ?>
                        <div class="release-notes"><?= nl2br(e($releaseBody)) ?></div>
                    <?php else: ?>
                        <p class="release-empty">该 Release 没有填写更新说明。</p>
                    <?php endif; ?>
                </div>
            <?php elseif ($updateOk): ?>
                <div class="callout callout-ok callout-inline"><?= icon('check') ?><span>当前已是最新版本（v<?= e(PIXORA_VERSION) ?>），无需更新。</span></div>
            <?php else: ?>
                <div class="callout callout-warn callout-inline"><?= icon('alert') ?><span>检查更新失败：<?= e((string) ($update['error'] ?? '未知错误')) ?>。仍可手动重新检查，或前往 GitHub Releases 查看。</span></div>
            <?php endif; ?>

            <?php if ($updateMissing !== []): ?>
                <div class="callout callout-warn update-requirements">
                    <?= icon('alert') ?>
                    <div>
                        <strong>当前环境暂不满足自动更新条件</strong>
                        <ul>
                            <?php foreach ($updateMissing as $missing): ?><li><?= e($missing) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <div class="update-actions">
                <form method="post" action="<?= e(route_url('/app/update/check')) ?>">
                    <?= \Pixora\Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost"><?= icon('refresh') ?>检查更新</button>
                </form>
                <?php if ($hasUpdate && $release !== null): ?>
                    <form method="post" action="<?= e(route_url('/app/update/apply')) ?>">
                        <?= \Pixora\Csrf::field() ?>
                        <button type="submit" class="btn btn-primary"<?= $updateReady ? '' : ' disabled' ?> data-confirm-submit="<?= e($confirmUpdate) ?>"><?= icon('download') ?>更新到 v<?= e((string) $release['version']) ?></button>
                    </form>
                <?php endif; ?>
                <a class="btn btn-quiet" href="<?= e((string) ($release['html_url'] ?? $releasesPageUrl)) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?>查看 Release</a>
            </div>

            <div class="update-foot">
                <span><?= icon('shield') ?> 更新前会自动创建完整备份；下载后校验文件大小、版本号与 SHA-256（提供时），覆盖失败时自动回滚。</span>
                <span>检测来源：<?= e($updateSourceSummary) ?> · 自动缓存 6 小时</span>
            </div>

            <form method="post" action="<?= e($actionUrl) ?>" class="update-source-form">
                <?= \Pixora\Csrf::field() ?>
                <input type="hidden" name="action" value="update_source">
                <div class="update-source-form-head">
                    <strong><?= icon('globe') ?> 更新源设置</strong>
                    <span>选择更新检测与下载来源。国内镜像需先在你自己的服务器部署 cc-origir 并填写下方地址；公共镜像不由本项目提供，请只填写你自行部署并信任的地址。</span>
                </div>
                <div class="update-mode-grid" role="radiogroup" aria-label="更新源选择">
                    <?php foreach ($updateSourceModes as $modeId => $mode): ?>
                        <?php
                        $modeId = (string) $modeId;
                        $modeSelected = $updateSourceMode === $modeId;
                        ?>
                        <label class="update-mode-option<?= $modeSelected ? ' is-selected' : '' ?>" data-update-mode-card>
                            <input type="radio" name="update_source_mode" value="<?= e($modeId) ?>" data-update-mode-option<?= $modeSelected ? ' checked' : '' ?>>
                            <span class="update-mode-copy">
                                <strong><?= e((string) ($mode['label'] ?? $modeId)) ?></strong>
                                <span><?= e((string) ($mode['description'] ?? '')) ?></span>
                            </span>
                            <span class="update-mode-check" aria-hidden="true"><?= icon('check') ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="update-source-fields">
                    <label class="field field-grow">
                        <span class="field-label">国内镜像地址 <em>使用国内镜像时需要填写</em></span>
                        <span class="input-wrap">
                            <?= icon('globe') ?>
                            <input type="url" name="update_mirror_url" value="<?= e($updateMirrorUrl) ?>" placeholder="https://cc.example.com" spellcheck="false">
                        </span>
                        <span class="field-help">填写你自己部署的 cc-origir 站点根地址（如 <code>https://cc.example.com</code>），或完整的 <code>…/repos/{owner}/{repo}/releases/latest</code> 地址；生产环境必须使用 HTTPS。选择“仅 GitHub Releases”时可留空。</span>
                    </label>
                    <button type="submit" class="btn btn-ghost"><?= icon('check') ?>保存更新源</button>
                </div>
            </form>
        </section>

        <section class="panel" id="backup">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('archive') ?></span>
                <div>
                    <h2>备份与恢复</h2>
                    <p>创建包含程序代码、配置、数据库快照和本地图片文件的完整 ZIP 备份。备份保存在服务器数据目录（public 之外）；云存储中的图片不包含在备份 ZIP 内。</p>
                </div>
            </header>

            <div class="backup-toolbar">
                <div class="backup-toolbar-copy">
                    <strong><?= icon('archive') ?> 完整备份</strong>
                    <span>共 <strong><?= e((string) count($backups)) ?></strong> 份备份，占用 <?= e(format_bytes((int) $backupTotalBytes)) ?> · 存储目录 <code><?= e($backupDirLabel) ?></code></span>
                </div>
                <form method="post" action="<?= e(route_url('/app/backup/create')) ?>">
                    <?= \Pixora\Csrf::field() ?>
                    <button type="submit" class="btn btn-primary"<?= $backupAvailable ? '' : ' disabled' ?>><?= icon('archive') ?>立即备份</button>
                </form>
            </div>

            <?php if (!$backupAvailable): ?>
                <div class="callout callout-warn callout-inline"><?= icon('alert') ?><span>当前 PHP 未启用 ZipArchive 扩展，无法创建、下载或恢复备份。</span></div>
            <?php endif; ?>

            <?php if (!$backups): ?>
                <div class="empty-inline empty-inline-left backup-empty">
                    <span class="empty-glyph"><?= icon('archive') ?></span>
                    <p>还没有备份。点击“立即备份”创建第一份完整备份；每次自动更新前系统也会自动备份。</p>
                </div>
            <?php else: ?>
                <div class="backup-list">
                    <?php foreach ($backups as $backup): ?>
                        <?php $backupValid = !empty($backup['valid']); ?>
                        <article class="backup-item<?= $backupValid ? '' : ' is-invalid' ?>">
                            <span class="backup-icon"><?= icon('archive') ?></span>
                            <div class="backup-main">
                                <div class="backup-title">
                                    <strong><?= e((string) $backup['name']) ?></strong>
                                    <span class="backup-kind kind-<?= e((string) $backup['kind']) ?>"><?= e((string) $backup['kind_label']) ?></span>
                                    <?php if (!$backupValid): ?><span class="backup-kind kind-invalid">清单无效</span><?php endif; ?>
                                </div>
                                <div class="backup-meta">
                                    <span><?= icon('clock') ?><?= e((string) $backup['created_at']) ?></span>
                                    <span><?= icon('hard-drive') ?><?= e(format_bytes((int) $backup['size'])) ?></span>
                                    <?php if ((string) $backup['version'] !== ''): ?><span>版本 v<?= e((string) $backup['version']) ?></span><?php endif; ?>
                                    <span><?= e((string) $backup['image_count']) ?> 张图片 · <?= e((string) $backup['user_count']) ?> 个用户</span>
                                </div>
                                <?php if ((string) $backup['note'] !== ''): ?><p class="backup-note"><?= e((string) $backup['note']) ?></p><?php endif; ?>
                            </div>
                            <div class="backup-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/app/backup/download', ['file' => $backup['name']])) ?>"><?= icon('download') ?>下载</a>
                                <?php if ($backupValid): ?>
                                    <form method="post" action="<?= e(route_url('/app/backup/restore')) ?>">
                                        <?= \Pixora\Csrf::field() ?>
                                        <input type="hidden" name="file" value="<?= e((string) $backup['name']) ?>">
                                        <button type="submit" class="btn btn-quiet btn-sm" data-confirm-submit="<?= e('将用备份「' . $backup['name'] . '」覆盖当前程序、配置、数据库与上传图片（数据库会回退到备份时状态）。恢复前会自动再备份当前状态。确定恢复吗？') ?>"><?= icon('rotate') ?>恢复</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= e(route_url('/app/backup/delete')) ?>">
                                    <?= \Pixora\Csrf::field() ?>
                                    <input type="hidden" name="file" value="<?= e((string) $backup['name']) ?>">
                                    <button type="submit" class="btn btn-quiet btn-sm btn-danger-text" data-confirm-submit="<?= e('确定删除备份「' . $backup['name'] . '」吗？删除后无法找回。') ?>"><?= icon('trash') ?>删除</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="callout callout-info backup-tip">
                <?= icon('info') ?>
                <div>
                    <strong>备份说明</strong>
                    <ul>
                        <li>手动备份包含程序代码、<code>config/config.php</code>、数据库快照与 <code>public/uploads/</code> 下的本地图片文件；使用云存储后上传的图片保存在对象存储中，不包含在备份 ZIP 内，请同时在云服务商侧做好备份。</li>
                        <li>自动更新前会创建“更新前自动备份”，恢复备份前会创建“恢复前自动备份”，可用于回滚。</li>
                        <li>恢复不会删除备份之后新增的图片文件，但数据库会回退到备份时的状态；建议恢复后检查图片列表。</li>
                        <li>备份文件可能包含数据库与配置信息，请仅下载到自己信任的设备保存，不要公开分享。</li>
                    </ul>
                </div>
            </div>
        </section>

        <section class="panel" id="security">
            <header class="panel-head">
                <span class="panel-icon"><?= icon('lock') ?></span>
                <div>
                    <h2>管理员密码</h2>
                    <p>修改后当前会话保持登录，下次登录请使用新密码。登录邮箱、GitHub 与 IAM 绑定请在账号中心管理。</p>
                </div>
            </header>
            <div class="account-bridge">
                <div class="account-bridge-info">
                    <?= avatar_html($admin) ?>
                    <div>
                        <strong><?= e($admin['username'] ?? '') ?></strong>
                        <span>
                            <?= !empty($admin['email']) ? e($admin['email']) : '尚未设置登录邮箱' ?>
                            · <?= !empty($admin['github_login']) ? 'GitHub @' . e($admin['github_login']) : '未绑定 GitHub' ?>
                            · <?= !empty($admin['iam_login']) ? 'IAM ' . e($admin['iam_login']) : '未绑定 IAM' ?>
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
                    <p>给脚本、PicGo 或 ShareX 一类工具使用。令牌只能上传，不能管理或删除已有图片，上传的图片归属创建令牌的管理员。需要让其他网站接入并把图片自动存入媒体库？前往 <a class="text-link" href="<?= e(route_url('/app/integrations')) ?>">接入系统</a>。</p>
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
                    <p>还没有 API 令牌。创建一个之后，就可以用 curl 或其他工具直接上传；外部网站接入请使用 <a class="text-link" href="<?= e(route_url('/app/integrations')) ?>">接入系统</a>。</p>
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
                    <p>修改头像、登录邮箱、密码或绑定 GitHub。</p>
                </div>
            </header>
            <dl class="fact-list">
                <div><dt>管理员</dt><dd><?= e($admin['username'] ?? '') ?></dd></div>
                <div><dt>登录邮箱</dt><dd><?= !empty($admin['email']) ? e($admin['email']) : '未设置' ?></dd></div>
                <div><dt>GitHub</dt><dd><?= !empty($admin['github_login']) ? '@' . e($admin['github_login']) : '未绑定' ?></dd></div>
                <div><dt>IAM</dt><dd><?= !empty($admin['iam_login']) ? e($admin['iam_login']) : '未绑定' ?></dd></div>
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
            <h2>备份提示</h2>
            <p>在“备份”分区可以创建包含程序代码、配置、数据库与本地图片的备份，并下载到本地保存。自动更新前系统也会创建一份完整备份。</p>
        </section>
    </aside>
</div>
