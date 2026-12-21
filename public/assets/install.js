(function () {
    'use strict';

    var form = document.querySelector('[data-install-site-form]');
    if (!form) {
        return;
    }
    var cfg = window.PIXORA || {};
    var input = form.querySelector('[data-pretty-input]');
    var card = form.querySelector('[data-rewrite-card]');
    var title = form.querySelector('[data-rewrite-title]');
    var desc = form.querySelector('[data-rewrite-desc]');
    var probeUrl = cfg.rewriteProbeUrl || '/__rewrite_check';

    function apply(pretty, note) {
        if (input) {
            input.value = pretty ? '1' : '0';
        }
        if (card) {
            card.classList.remove('is-good', 'is-warn', 'is-checking');
            card.classList.add(pretty ? 'is-good' : 'is-warn');
        }
        if (title) {
            title.textContent = pretty ? '简洁链接可用' : '将使用兼容链接';
        }
        if (desc) {
            desc.textContent = pretty
                ? '服务器支持 URL 重写，页面地址会像 example.com/app 一样干净。图片直链不受影响。'
                : '没有检测到 URL 重写，页面地址会带有 index.php?r=…。所有功能都能正常使用，稍后也可以修改服务器配置再切换。' + (note ? ' ' + note : '');
        }
    }

    if (card) {
        card.classList.add('is-checking');
    }

    fetch(probeUrl, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'text/plain' } })
        .then(function (response) {
            if (!response.ok) {
                throw new Error('probe failed');
            }
            return response.text();
        })
        .then(function (text) {
            apply(text.trim() === 'pixora-rewrite-ok');
        })
        .catch(function () {
            apply(false);
        });
})();
