<section class="plain-card error-card">
    <p class="error-code">500</p>
    <h1>服务器开小差了。</h1>
    <p>请求没有完成。请稍后重试；如果反复出现，请检查 <code>data/logs/app.log</code>。</p>
    <?php if (!empty($detail)): ?>
        <pre class="error-detail"><code><?= e($detail) ?></code></pre>
    <?php endif; ?>
    <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= icon('arrow-right') ?>返回首页</a>
</section>
