<section class="install-card">
    <header class="install-heading">
        <span class="chip"><?= icon('alert') ?> 安装中断</span>
        <h1>检测到未完成的安装。</h1>
        <p><code>config/config.php</code> 已经存在，但安装锁还没有写入。这通常发生在写入权限异常或安装中途被打断的时候。</p>
    </header>
    <div class="callout callout-warn">
        <p>为避免覆盖可能的已有数据，向导不会自动继续。请先通过文件管理器或 SSH 删除 <code>config/config.php</code>，然后刷新本页重新安装。</p>
    </div>
    <pre class="code-block"><code>rm -f config/config.php</code></pre>
    <p class="muted">如果之前已经成功安装过，请不要删除；检查 <code>config/install.lock</code> 是否存在以及文件权限是否正确。</p>
    <footer class="install-actions">
        <a class="btn btn-primary" href="<?= e(install_url('/install')) ?>"><?= icon('refresh') ?>删除后重新检测</a>
    </footer>
</section>
