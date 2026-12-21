<section class="plain-card error-card">
    <p class="error-code">404</p>
    <h1>这一帧不存在。</h1>
    <p>链接可能已经失效，或者图片已经被删除。</p>
    <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= icon('arrow-right') ?>回到首页</a>
</section>
