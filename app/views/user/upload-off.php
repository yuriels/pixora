<?= $introHtml ?? '' ?>
<section class="panel upload-off">
    <span class="upload-off-icon"><?= icon('lock') ?></span>
    <h2>普通用户上传暂未开放</h2>
    <p>管理员关闭了普通用户上传功能。你仍然可以查看、复制直链或删除自己之前上传的图片；需要上传时请联系管理员开启。</p>
    <div class="upload-off-actions">
        <a class="btn btn-primary" href="<?= e(route_url('/u/library')) ?>"><?= icon('image') ?>查看我的图片</a>
        <a class="btn btn-ghost" href="<?= e(route_url('/u/account')) ?>"><?= icon('user') ?>账户设置</a>
    </div>
</section>
