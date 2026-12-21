<?php
$err = static function (string $key) use ($errors): string {
    return isset($errors[$key])
        ? '<span class="field-error">' . icon('alert') . e($errors[$key]) . '</span>'
        : '';
};
$groupedChecks = [];
foreach ($checks as $check) {
    $groupedChecks[$check['group']][] = $check;
}
$steps = [1 => '环境检查', 2 => '站点信息', 3 => '管理员'];
$site = is_array($site) ? $site : [];
?>
<div class="install-shell">
    <nav class="stepper" aria-label="安装步骤">
        <?php foreach ($steps as $number => $label): ?>
            <?php
            $state = $number < $step ? 'is-done' : ($number === $step ? 'is-active' : '');
            ?>
            <div class="step <?= $state ?>"<?= $number === $step ? ' aria-current="step"' : '' ?>>
                <span class="step-num"><?= $number < $step ? icon('check') : $number ?></span>
                <span class="step-label"><?= e($label) ?></span>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="flash-stack"><?= partial('partials/flashes') ?></div>

    <?php if ($step === 1): ?>
        <section class="install-card">
            <header class="install-heading">
                <span class="chip"><?= icon('aperture') ?> 第 1 步，共 3 步</span>
                <h1>先确认服务器准备好了。</h1>
                <p>Pixora 只需要 PHP 8.2+、SQLite 和 GD，不用装 Composer，也不用 Node。下面标红的项目必须解决后才能继续。</p>
            </header>

            <?php if ($errors): ?>
                <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>请先处理下面的问题。</strong><?php if (!empty($errors['_form'])): ?><p><?= e($errors['_form']) ?></p><?php endif; ?></div></div>
            <?php endif; ?>

            <div class="check-groups">
                <?php foreach ($groupedChecks as $group => $items): ?>
                    <div class="check-group">
                        <h2 class="check-group-title"><?= e($group) ?></h2>
                        <ul class="check-list">
                            <?php foreach ($items as $check): ?>
                                <?php
                                $stateClass = $check['ok'] ? 'is-ok' : ($check['required'] ? 'is-fail' : 'is-warn');
                                $stateIcon = $check['ok'] ? 'check' : ($check['required'] ? 'x' : 'alert');
                                ?>
                                <li class="check-row <?= $stateClass ?>">
                                    <span class="check-icon"><?= icon($stateIcon) ?></span>
                                    <div class="check-copy">
                                        <span class="check-label"><?= e($check['label']) ?><?php if (!$check['required']): ?><em>建议</em><?php endif; ?></span>
                                        <span class="check-detail"><?= e($check['detail']) ?></span>
                                        <?php if (!$check['ok']): ?><span class="check-hint"><?= e($check['hint']) ?></span><?php endif; ?>
                                    </div>
                                    <span class="check-state"><?= $check['ok'] ? '通过' : ($check['required'] ? '未通过' : '注意') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>

            <footer class="install-actions">
                <a class="btn btn-ghost" href="<?= e(install_url('/install')) ?>"><?= icon('refresh') ?>重新检测</a>
                <div class="install-actions-right">
                    <?php if ($failures): ?>
                        <span class="action-note">还有 <?= count($failures) ?> 项必须解决</span>
                        <button type="button" class="btn btn-primary btn-lg" disabled>下一步</button>
                    <?php else: ?>
                        <a class="btn btn-primary btn-lg" href="<?= e(install_url('/install', ['step' => 2])) ?>">下一步：站点信息 <?= icon('arrow-right') ?></a>
                    <?php endif; ?>
                </div>
            </footer>
        </section>

    <?php elseif ($step === 2): ?>
        <form method="post" action="<?= e(install_url('/install/site')) ?>" class="install-card install-grid" novalidate data-install-site-form>
            <?= \Pixora\Csrf::field() ?>
            <input type="hidden" name="pretty_urls" value="<?= e($old['pretty_urls'] ?? '0') ?>" data-pretty-input>

            <div class="install-form-col">
                <header class="install-heading">
                    <span class="chip"><?= icon('globe') ?> 第 2 步，共 3 步</span>
                    <h1>你的图床叫什么，放在哪里？</h1>
                    <p>站点地址用来拼接每一张图片的直链，之后也可以在设置里修改。</p>
                </header>

                <?php if ($errors): ?>
                    <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>还有内容需要修正。</strong><?php if (!empty($errors['_form'])): ?><p><?= e($errors['_form']) ?></p><?php endif; ?></div></div>
                <?php endif; ?>

                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">站点名称 <em>显示在浏览器标题和登录页</em></span>
                        <span class="input-wrap">
                            <input type="text" name="site_name" value="<?= e($old['site_name'] ?? '') ?>" maxlength="40" required placeholder="Pixora" autocomplete="off">
                        </span>
                        <?= $err('site_name') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">站点地址 <em>末尾不要加斜杠</em></span>
                        <span class="input-wrap">
                            <input type="url" name="site_url" value="<?= e($old['site_url'] ?? '') ?>" required placeholder="https://img.example.com" autocomplete="url" spellcheck="false">
                        </span>
                        <span class="field-help">如果图床装在子目录，请把子目录也写进去，例如 https://example.com/img。</span>
                        <?= $err('site_url') ?>
                    </label>

                    <div class="field-row">
                        <label class="field">
                            <span class="field-label">单张大小上限 <em>MB</em></span>
                            <span class="input-wrap input-suffix">
                                <input type="number" name="max_upload_mb" value="<?= e($old['max_upload_mb'] ?? '') ?>" min="1" max="<?= e($phpLimitMb) ?>" required inputmode="numeric">
                                <span>MB</span>
                            </span>
                            <span class="field-help">当前 PHP 最多允许 <?= e($phpLimitMb) ?> MB。</span>
                            <?= $err('max_upload_mb') ?>
                        </label>
                        <label class="field">
                            <span class="field-label">缩略图最长边 <em>像素</em></span>
                            <span class="input-wrap input-suffix">
                                <input type="number" name="thumb_edge" value="<?= e($old['thumb_edge'] ?? '') ?>" min="160" max="1600" required inputmode="numeric">
                                <span>px</span>
                            </span>
                            <span class="field-help">160–1600，推荐 640。</span>
                            <?= $err('thumb_edge') ?>
                        </label>
                    </div>

                    <div class="field">
                        <span class="field-label">允许上传的格式</span>
                        <div class="format-picks">
                            <?php foreach ($supportedFormats as $format): ?>
                                <label class="format-pick">
                                    <input type="checkbox" name="formats[]" value="<?= e($format) ?>" <?= in_array($format, (array) ($old['formats'] ?? []), true) ? 'checked' : '' ?>>
                                    <span><?= e($formatLabels[$format] ?? strtoupper($format)) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <span class="field-help">GIF 与动态 WebP 会保留动画，其余位图会重新编码并清除 EXIF 信息。</span>
                        <?= $err('formats') ?>
                    </div>

                    <div class="rewrite-card" data-rewrite-card>
                        <span class="rewrite-indicator" aria-hidden="true"></span>
                        <div>
                            <strong data-rewrite-title>正在检测链接重写…</strong>
                            <p data-rewrite-desc>如果服务器支持 URL 重写，会生成 example.com/app 这样的简洁地址；否则自动改用 index.php?r=… 兼容地址。两种方式功能完全一致。</p>
                        </div>
                    </div>
                </div>

                <footer class="install-actions">
                    <a class="btn btn-ghost" href="<?= e(install_url('/install')) ?>">上一步</a>
                    <button type="submit" class="btn btn-primary btn-lg">下一步：创建管理员 <?= icon('arrow-right') ?></button>
                </footer>
            </div>

            <aside class="install-side">
                <div class="side-note">
                    <h3>安装时会创建</h3>
                    <ul class="plain-list">
                        <li><code>config/config.php</code><span>站点与安全配置</span></li>
                        <li><code>data/pixora.sqlite</code><span>图片索引和管理员信息</span></li>
                        <li><code>public/uploads/i/</code><span>按年月归档的图片文件</span></li>
                    </ul>
                </div>
                <div class="side-note side-note-accent">
                    <h3>为什么图片放在 public 里？</h3>
                    <p>数据库和配置都在公共目录之外；只有图片放在 <code>public/uploads/</code>，让 Web 服务器直接返回文件，访问时不必经过 PHP，速度更快也更省资源。</p>
                </div>
            </aside>
        </form>

    <?php else: ?>
        <form method="post" action="<?= e(install_url('/install/finish')) ?>" class="install-card install-grid" novalidate>
            <?= \Pixora\Csrf::field() ?>

            <div class="install-form-col">
                <header class="install-heading">
                    <span class="chip"><?= icon('lock') ?> 第 3 步，共 3 步</span>
                    <h1>最后，创建管理员账号。</h1>
                    <p>这是进入管理台的唯一账号，也是上传和管理图片的凭据。请使用不少于 10 位的密码。</p>
                </header>

                <?php if ($errors): ?>
                    <div class="form-alert" role="alert"><?= icon('alert') ?><div><strong>还不能完成安装。</strong><?php if (!empty($errors['_form'])): ?><p><?= e($errors['_form']) ?></p><?php endif; ?></div></div>
                <?php endif; ?>

                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">管理员用户名 <em>3–20 位字母、数字或下划线</em></span>
                        <span class="input-wrap">
                            <input type="text" name="username" value="<?= e($old['username'] ?? 'admin') ?>" maxlength="20" required autocomplete="username" spellcheck="false" placeholder="admin">
                        </span>
                        <?= $err('username') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">登录密码 <em>至少 10 位</em></span>
                        <span class="input-wrap">
                            <input type="password" name="password" required minlength="10" autocomplete="new-password" placeholder="设置一个足够长的密码" data-password-input>
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                        </span>
                        <?= $err('password') ?>
                    </label>

                    <label class="field">
                        <span class="field-label">再输入一次密码</span>
                        <span class="input-wrap">
                            <input type="password" name="password_confirm" required minlength="10" autocomplete="new-password" placeholder="确认密码" data-password-input>
                            <button type="button" class="input-action" data-toggle-password aria-label="显示密码" title="显示或隐藏密码"><?= icon('eye') ?></button>
                        </span>
                        <?= $err('password_confirm') ?>
                    </label>
                </div>

                <footer class="install-actions">
                    <a class="btn btn-ghost" href="<?= e(install_url('/install', ['step' => 2])) ?>">上一步</a>
                    <button type="submit" class="btn btn-primary btn-lg"><?= icon('check') ?>完成安装并进入工作台</button>
                </footer>
            </div>

            <aside class="install-side">
                <div class="side-note">
                    <h3>安装摘要</h3>
                    <dl class="summary-list">
                        <div><dt>站点名称</dt><dd><?= e($site['site_name'] ?? 'Pixora') ?></dd></div>
                        <div><dt>站点地址</dt><dd><?= e($site['site_url'] ?? '') ?></dd></div>
                        <div><dt>单张上限</dt><dd><?= e($site['max_upload_mb'] ?? '10') ?> MB</dd></div>
                        <div><dt>支持格式</dt><dd><?php
                            $labels = [];
                            foreach ((array) ($site['allowed_formats'] ?? []) as $format) {
                                $labels[] = $formatLabels[$format] ?? strtoupper((string) $format);
                            }
                            echo e(implode(' / ', $labels));
                        ?></dd></div>
                        <div><dt>缩略图</dt><dd>最长边 <?= e($site['thumb_edge'] ?? '640') ?> px</dd></div>
                        <div><dt>链接形式</dt><dd><?= !empty($site['pretty_urls']) ? '简洁链接' : '兼容链接' ?></dd></div>
                    </dl>
                </div>
                <div class="side-note side-note-accent">
                    <h3>完成后</h3>
                    <p>系统会自动创建数据库、写入配置并锁定安装向导，然后直接以管理员身份进入工作台。你可以在设置里随时修改站点信息、上传规则和密码。</p>
                </div>
            </aside>
        </form>
    <?php endif; ?>
</div>
