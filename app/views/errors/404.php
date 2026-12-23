<section class="plain-card error-card">
    <p class="error-code">404</p>
    <h1>页面不存在。</h1>
    <p>链接可能已失效，或对应的资源不存在。</p>
    <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/install')) ?>"><?= icon('arrow-right') ?>回到首页</a>
</section>
