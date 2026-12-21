(function () {
    'use strict';

    var dropzone = document.querySelector('[data-dropzone]');
    if (!dropzone) {
        return;
    }

    var cfg = window.PIXORA || {};
    var UI = window.PixoraUI || {};
    var routes = cfg.routes || {};
    var fileInput = dropzone.querySelector('[data-file-input]');
    var pickButton = dropzone.querySelector('[data-pick-files]');
    var queueSection = document.querySelector('[data-queue-section]');
    var queueEl = document.querySelector('[data-queue]');
    var summaryEl = document.querySelector('[data-queue-summary]');
    var clearButton = document.querySelector('[data-clear-finished]');

    var maxBytes = (Number(cfg.maxUploadMb) || 10) * 1024 * 1024;
    var maxMb = Number(cfg.maxUploadMb) || 10;
    var allowed = Array.isArray(cfg.allowedFormats) ? cfg.allowedFormats : ['jpg', 'png', 'webp', 'gif'];
    var formatLabels = cfg.formatLabels || { jpg: 'JPG', png: 'PNG', webp: 'WebP', gif: 'GIF' };
    var mimeToExt = {
        'image/jpeg': 'jpg',
        'image/jpg': 'jpg',
        'image/pjpeg': 'jpg',
        'image/png': 'png',
        'image/webp': 'webp',
        'image/gif': 'gif'
    };
    var copyLabels = { url: '直链', markdown: 'Markdown', html: 'HTML', bbcode: 'BBCode' };

    var sequence = 0;
    var active = 0;
    var pending = [];
    var items = new Map();

    function icon(name) {
        return '<svg class="icon" aria-hidden="true"><use href="#i-' + name + '"></use></svg>';
    }

    function esc(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function fmtBytes(bytes) {
        bytes = Number(bytes) || 0;
        if (bytes < 1024) {
            return bytes + ' B';
        }
        if (bytes < 1024 * 1024) {
            return (bytes / 1024).toFixed(bytes < 10240 ? 1 : 0) + ' KB';
        }
        return (bytes / 1024 / 1024).toFixed(bytes < 10 * 1024 * 1024 ? 1 : 0) + ' MB';
    }

    function extOf(file) {
        var mime = String(file.type || '').toLowerCase();
        if (mimeToExt[mime]) {
            return mimeToExt[mime];
        }
        var match = /\.([A-Za-z0-9]+)$/.exec(file.name || '');
        var ext = (match ? match[1] : '').toLowerCase();
        return ext === 'jpeg' ? 'jpg' : ext;
    }

    function displayName(file) {
        if (file.name && file.name.trim() !== '') {
            return file.name;
        }
        return '粘贴的图片.' + (extOf(file) || 'png');
    }

    function validate(file) {
        var ext = extOf(file);
        if (!allowed.includes(ext)) {
            return '不支持这种格式，当前仅接受 ' + allowed.map(function (f) { return formatLabels[f] || f.toUpperCase(); }).join(' / ') + '。';
        }
        if ((Number(file.size) || 0) <= 0) {
            return '文件内容为空。';
        }
        if (file.size > maxBytes) {
            return '文件超过 ' + maxMb + ' MB 的上限。';
        }
        return null;
    }

    function updateSummary() {
        if (!items.size) {
            queueSection.hidden = true;
            return;
        }
        queueSection.hidden = false;
        var done = 0;
        var failed = 0;
        var running = 0;
        items.forEach(function (item) {
            if (item.status === 'done') {
                done++;
            } else if (item.status === 'error') {
                failed++;
            } else {
                running++;
            }
        });
        var text = '本次共 ' + items.size + ' 张';
        if (running > 0) {
            text += '，正在处理 ' + running + ' 张';
        }
        text += '，成功 ' + done + ' 张';
        if (failed > 0) {
            text += '，失败 ' + failed + ' 张';
        }
        summaryEl.textContent = text + '。';
        clearButton.hidden = (done + failed) === 0;
    }

    function setProgress(item, percent, text) {
        var bar = item.el.querySelector('.queue-progress');
        var fill = item.el.querySelector('.queue-progress > span');
        var clamped = Math.max(0, Math.min(100, Math.round(percent)));
        if (fill) {
            fill.style.width = clamped + '%';
        }
        if (bar) {
            bar.setAttribute('aria-valuenow', String(clamped));
        }
        if (text != null) {
            item.el.querySelector('.queue-status-text').textContent = text;
        }
    }

    function createItem(file, presetError) {
        var id = ++sequence;
        var item = {
            id: id,
            file: file,
            name: displayName(file),
            status: presetError ? 'error' : 'queued',
            error: presetError || null,
            data: null,
            xhr: null,
            objectUrl: null,
            el: null
        };
        if ((file.type || '').indexOf('image/') === 0) {
            try {
                item.objectUrl = URL.createObjectURL(file);
            } catch (err) {
                item.objectUrl = null;
            }
        }

        var el = document.createElement('article');
        el.className = 'queue-item' + (presetError ? ' is-error' : '');
        el.dataset.id = String(id);
        el.innerHTML =
            '<div class="queue-thumb">' +
                (item.objectUrl ? '<img alt="" src="' + esc(item.objectUrl) + '">' : '<span class="queue-thumb-fallback">' + icon('image') + '</span>') +
            '</div>' +
            '<div class="queue-main">' +
                '<div class="queue-top">' +
                    '<span class="queue-name"></span>' +
                    '<span class="queue-size">' + esc(fmtBytes(file.size)) + '</span>' +
                '</div>' +
                '<div class="queue-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>' +
                '<div class="queue-status"><span class="queue-status-text"></span></div>' +
                '<div class="queue-result" hidden></div>' +
            '</div>' +
            '<div class="queue-side">' +
                '<button type="button" class="icon-btn queue-remove" data-remove-item aria-label="从队列移除" title="从队列移除">' + icon('x') + '</button>' +
            '</div>';
        el.querySelector('.queue-name').textContent = item.name;
        item.el = el;

        if (presetError) {
            el.querySelector('.queue-status-text').textContent = presetError;
            el.querySelector('.queue-progress').hidden = true;
        } else {
            el.querySelector('.queue-status-text').textContent = '排队中';
        }

        items.set(id, item);
        queueEl.appendChild(el);
        return item;
    }

    function enqueue(fileList) {
        var files = Array.prototype.slice.call(fileList || []);
        if (!files.length) {
            return;
        }
        files.forEach(function (file) {
            var error = validate(file);
            var item = createItem(file, error);
            if (!error) {
                pending.push(item);
            }
        });
        updateSummary();
        pump();
    }

    function pump() {
        while (active < 2 && pending.length) {
            var item = pending.shift();
            if (item.status === 'queued') {
                startUpload(item);
            }
        }
        updateSummary();
    }

    function pushRecent(data) {
        var section = document.querySelector('.recent-section');
        if (!section) {
            return;
        }
        var grid = section.querySelector('.recent-grid');
        if (!grid) {
            var empty = section.querySelector('.empty-inline');
            if (empty) {
                empty.remove();
            }
            grid = document.createElement('div');
            grid.className = 'recent-grid';
            section.appendChild(grid);
        }
        var card = document.createElement('article');
        card.className = 'recent-card';
        card.innerHTML =
            '<a class="recent-thumb" target="_blank" rel="noopener" title="在新标签页打开原图">' +
                '<img alt="" loading="lazy" decoding="async">' +
                (data.is_animated ? '<span class="badge-animated">动图</span>' : '') +
            '</a>' +
            '<div class="recent-meta">' +
                '<span class="recent-name"></span>' +
                '<button type="button" class="icon-btn recent-copy" title="复制直链">' + icon('copy') + '</button>' +
            '</div>';
        var link = card.querySelector('.recent-thumb');
        link.href = data.url;
        var img = card.querySelector('img');
        img.src = data.thumb_url || data.url;
        img.alt = data.original_name || '图片';
        var name = card.querySelector('.recent-name');
        name.textContent = data.original_name || '图片';
        name.title = name.textContent;
        var copy = card.querySelector('.recent-copy');
        copy.setAttribute('data-copy-text', data.url);
        copy.setAttribute('aria-label', '复制 ' + name.textContent + ' 的直链');
        grid.insertBefore(card, grid.firstChild);
        while (grid.children.length > 10) {
            grid.removeChild(grid.lastElementChild);
        }
    }

    function finishItem(item, status, message, data) {
        if (active > 0) {
            active--;
        }
        item.xhr = null;
        item.status = status;
        if (status === 'done') {
            item.data = data;
            item.el.classList.remove('is-error', 'is-uploading');
            item.el.classList.add('is-done');
            setProgress(item, 100, '已上传，直链已生成');
            var box = item.el.querySelector('.queue-result');
            box.hidden = false;
            box.innerHTML =
                '<div class="queue-link-row">' +
                    '<code class="queue-url">' + esc(data.url) + '</code>' +
                    '<label class="queue-format"><span class="visually-hidden">复制格式</span>' +
                        '<select class="copy-format" data-copy-format>' +
                            '<option value="url">直链</option>' +
                            '<option value="markdown">Markdown</option>' +
                            '<option value="html">HTML</option>' +
                            '<option value="bbcode">BBCode</option>' +
                        '</select>' + icon('chevron-down') +
                    '</label>' +
                    '<button type="button" class="btn btn-primary btn-sm" data-copy-result>' + icon('copy') + '复制</button>' +
                    '<a class="icon-btn queue-open" href="' + esc(data.url) + '" target="_blank" rel="noopener" aria-label="打开原图" title="打开原图">' + icon('external') + '</a>' +
                '</div>';
            var removeButton = item.el.querySelector('.queue-remove');
            if (removeButton) {
                removeButton.setAttribute('aria-label', '从队列移除');
                removeButton.setAttribute('title', '从队列移除');
            }
            var link = item.el.querySelector('.queue-name');
            if (link) {
                link.title = item.name;
            }
            pushRecent(data);
            if (typeof UI.refreshStats === 'function') {
                UI.refreshStats();
            }
        } else {
            item.error = message;
            item.el.classList.remove('is-uploading');
            item.el.classList.add('is-error');
            setProgress(item, 0, message);
        }
    }

    function startUpload(item) {
        active++;
        item.status = 'uploading';
        item.el.classList.add('is-uploading');
        var removeButton = item.el.querySelector('.queue-remove');
        if (removeButton) {
            removeButton.setAttribute('aria-label', '取消上传');
            removeButton.setAttribute('title', '取消上传');
        }
        setProgress(item, 0, '上传中 0%');

        var xhr = new XMLHttpRequest();
        var settled = false;
        item.xhr = xhr;
        xhr.open('POST', routes.upload, true);
        xhr.setRequestHeader('X-CSRF-Token', cfg.csrf || '');
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.upload.onprogress = function (event) {
            if (settled || !event.lengthComputable) {
                return;
            }
            var percent = Math.round((event.loaded / event.total) * 100);
            setProgress(item, Math.min(99, percent), percent >= 100 ? '正在处理图片…' : '上传中 ' + percent + '%');
        };

        xhr.onload = function () {
            if (settled) {
                return;
            }
            settled = true;
            var data = null;
            try {
                data = JSON.parse(xhr.responseText);
            } catch (err) {
                data = null;
            }
            if (xhr.status === 401) {
                window.location.href = routes.login || '/login';
                return;
            }
            if (xhr.status >= 200 && xhr.status < 300 && data && data.ok && data.data) {
                finishItem(item, 'done', null, data.data);
            } else {
                var message = (data && data.error) ? data.error : ('上传失败（HTTP ' + xhr.status + '）');
                finishItem(item, 'error', message);
            }
            pump();
        };

        xhr.onerror = function () {
            if (settled) {
                return;
            }
            settled = true;
            finishItem(item, 'error', '网络连接中断，请检查网络后重试。');
            pump();
        };

        xhr.onabort = function () {
            if (settled) {
                return;
            }
            settled = true;
            finishItem(item, 'error', '已取消上传。');
            pump();
        };

        var form = new FormData();
        form.append('file', item.file, item.name);
        xhr.send(form);
    }

    function removeItem(item) {
        if (item.xhr) {
            item.xhr.abort();
        }
        pending = pending.filter(function (queued) {
            return queued !== item;
        });
        if (item.objectUrl) {
            URL.revokeObjectURL(item.objectUrl);
        }
        if (item.el && item.el.parentNode) {
            item.el.parentNode.removeChild(item.el);
        }
        items.delete(item.id);
        updateSummary();
    }

    queueEl.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        var card = target.closest('.queue-item');
        if (!card) {
            return;
        }
        var item = items.get(Number(card.dataset.id));
        if (!item) {
            return;
        }
        if (target.closest('[data-remove-item]')) {
            removeItem(item);
            return;
        }
        var copyButton = target.closest('[data-copy-result]');
        if (copyButton && item.data) {
            var select = card.querySelector('[data-copy-format]');
            var format = select ? select.value : 'url';
            var value = item.data.links && item.data.links[format] ? item.data.links[format] : item.data.url;
            UI.copy(value).then(function (ok) {
                UI.toast(ok ? '已复制' + (copyLabels[format] || '直链') : '复制失败，请手动选择后复制', ok ? 'success' : 'error');
            });
        }
    });

    if (clearButton) {
        clearButton.addEventListener('click', function () {
            items.forEach(function (item) {
                if (item.status === 'done' || item.status === 'error') {
                    removeItem(item);
                }
            });
        });
    }

    function openPicker() {
        if (fileInput) {
            fileInput.click();
        }
    }

    if (pickButton) {
        pickButton.addEventListener('click', function (event) {
            event.stopPropagation();
            openPicker();
        });
    }

    dropzone.addEventListener('click', function (event) {
        var target = event.target;
        if (target instanceof Element && target.closest('button, a, input, select, label')) {
            return;
        }
        openPicker();
    });

    dropzone.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openPicker();
        }
    });

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            enqueue(fileInput.files);
            fileInput.value = '';
        });
    }

    var dragDepth = 0;
    ['dragenter', 'dragover'].forEach(function (name) {
        dropzone.addEventListener(name, function (event) {
            event.preventDefault();
            if (event.dataTransfer) {
                event.dataTransfer.dropEffect = 'copy';
            }
            if (name === 'dragenter') {
                dragDepth++;
            }
            dropzone.classList.add('is-dragover');
        });
    });
    dropzone.addEventListener('dragleave', function (event) {
        event.preventDefault();
        dragDepth = Math.max(0, dragDepth - 1);
        if (dragDepth === 0) {
            dropzone.classList.remove('is-dragover');
        }
    });
    dropzone.addEventListener('drop', function (event) {
        event.preventDefault();
        dragDepth = 0;
        dropzone.classList.remove('is-dragover');
        if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length) {
            enqueue(event.dataTransfer.files);
        }
    });

    document.addEventListener('paste', function (event) {
        var target = event.target;
        if (target instanceof Element && target.closest('input, textarea, select, [contenteditable="true"]')) {
            return;
        }
        var data = event.clipboardData;
        if (!data) {
            return;
        }
        var files = [];
        if (data.files && data.files.length) {
            files = Array.prototype.slice.call(data.files);
        } else if (data.items) {
            Array.prototype.forEach.call(data.items, function (entry) {
                if (entry.kind === 'file') {
                    var file = entry.getAsFile();
                    if (file) {
                        files.push(file);
                    }
                }
            });
        }
        files = files.filter(function (file) {
            return (file.type || '').indexOf('image/') === 0 || validate(file) === null;
        });
        if (files.length) {
            event.preventDefault();
            enqueue(files);
        }
    });

    window.addEventListener('beforeunload', function (event) {
        if (active > 0 || pending.length > 0) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
})();
