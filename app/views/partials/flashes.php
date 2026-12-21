<?php foreach (pull_flashes() as $flash): ?>
    <?php
    $type = in_array($flash['type'] ?? 'info', ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
    $iconName = $type === 'success' ? 'check' : ($type === 'error' ? 'alert' : 'info');
    ?>
    <div class="flash flash-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
        <span class="flash-icon"><?= icon($iconName) ?></span>
        <span class="flash-text"><?= e($flash['message'] ?? '') ?></span>
        <button type="button" class="flash-close" data-dismiss="flash" aria-label="关闭提示"><?= icon('x') ?></button>
    </div>
<?php endforeach; ?>
