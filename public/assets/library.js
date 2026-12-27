(function () {
    'use strict';

    var grid = document.querySelector('[data-library-grid]');
    if (!grid) {
        return;
    }

    var cfg = window.PIXORA || {};
    var UI = window.PixoraUI || {};
    var routes = cfg.routes || {};

    var searchInput = document.querySelector('[data-library-search]');
    var formatButtons = Array.prototype.slice.call(document.querySelectorAll('[data-format-filter]'));
    var sortSelect = document.querySelector('[data-library-sort]');
    var sourceSelect = document.querySelector('[data-library-source]');
    var headEl = document.querySelector('.library-head');
    var countEl = document.querySelector('[data-library-count]');
    var selectPageBtn = document.querySelector('[data-select-page]');
    var emptyEl = document.querySelector('[data-library-empty]');
    var emptyTitle = document.querySelector('[data-empty-title]');
    var emptyText = document.querySelector('[data-empty-text]');
    var loadMoreBtn = document.querySelector('[data-load-more]');
    var skeleton = document.querySelector('[data-library-skeleton]');
    var batchBar = document.querySelector('[data-batch-bar]');
    var batchCount = document.querySelector('[data-batch-count]');
    var batchDeleteBtn = document.querySelector('[data-batch-delete]');
    var batchClearBtn = document.querySelector('[data-batch-clear]');

    var detailDialog = document.querySelector('[data-detail-dialog]');
    var detailImage = detailDialog.querySelector('[data-detail-image]');
    var detailName = detailDialog.querySelector('[data-detail-name]');
    var detailMeta = detailDialog.querySelector('[data-detail-meta]');
    var detailCopies = detailDialog.querySelector('[data-detail-copies]');
    var detailFacts = detailDialog.querySelector('[data-detail-facts]');
    var detailOpen = detailDialog.querySelector('[data-detail-open]');
    var detailDelete = detailDialog.querySelector('[data-detail-delete]');
    var detailClose = detailDialog.querySelector('[data-detail-close]');

    var confirmDialog = document.querySelector('[data-confirm-dialog]');
    var confirmTitle = confirmDialog.querySelector('[data-confirm-title]');
    var confirmMessage = confirmDialog.querySelector('[data-confirm-message]');
    var confirmOk = confirmDialog.querySelector('[data-confirm-ok]');

    var formatLabels = cfg.formatLabels || { jpg: 'JPG', png: 'PNG', webp: 'WebP', gif: 'GIF' };
    var copyLabels = {
        url: '直链',
        thumb_url: '缩略图直链',
        markdown: 'Markdown',
        html: 'HTML',
        bbcode: 'BBCode'
    };

    var state = {
        q: '',
        format: '',
        source: '',
        integrationId: 0,
        sort: 'newest',
        page: 1,
        pages: 1,
        perPage: 24,
        total: 0,
        items: [],
        selected: new Set(),
        loading: false,
        controller: null,
        detailId: null,
        failed: false
    };

    function applySourceValue(value) {
        var parts = String(value || '').split(':');
        var source = parts[0] || '';
        var integrationId = parts[1] ? parseInt(parts[1], 10) || 0 : 0;
        if (['web', 'api', 'integration'].indexOf(source) === -1) {
            source = '';
            integrationId = 0;
        }
        state.source = source;
        state.integrationId = source === 'integration' ? integrationId : 0;
    }

    (function initSourceFilter() {
        if (!sourceSelect) {
            applySourceValue('');
            return;
        }
        var initialSource = headEl ? (headEl.getAttribute('data-library-initial-source') || '') : '';
        var initialIntegration = headEl ? parseInt(headEl.getAttribute('data-library-initial-integration') || '0', 10) || 0 : 0;
        var hasOption = function (value) {
            return Array.prototype.some.call(sourceSelect.options, function (option) {
                return option.value === value;
            });
        };
        var initialValue = initialIntegration > 0 ? 'integration:' + initialIntegration : initialSource;
        if (initialValue && !hasOption(initialValue)) {
            initialValue = (initialIntegration > 0 || initialSource === 'integration') ? 'integration' : initialSource;
        }
        if (initialValue && !hasOption(initialValue)) {
            initialValue = '';
        }
        sourceSelect.value = initialValue;
        applySourceValue(sourceSelect.value);
    })();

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

    function extLabel(ext) {
        return formatLabels[ext] || String(ext || '').toUpperCase();
    }

    function findItem(id) {
        for (var i = 0; i < state.items.length; i++) {
            if (state.items[i].id === id) {
                return state.items[i];
            }
        }
        return null;
    }

    function cardHtml(item) {
        var selected = state.selected.has(item.id);
        var ownerTag = '';
        if (item.integration && item.integration.name) {
            ownerTag = '<span class="photo-owner photo-integration" title="接入站点">接入 · ' + esc(item.integration.name) + '</span>';
        } else if (item.source === 'integration') {
            ownerTag = '<span class="photo-owner photo-integration" title="接入站点">接入媒体</span>';
        } else if (cfg.showOwner && item.owner && item.owner.username) {
            ownerTag = '<span class="photo-owner" title="上传者">@' + esc(item.owner.username) + (item.owner.role === 'admin' ? ' · 管理员' : '') + '</span>';
        }
        return '<article class="photo-card' + (selected ? ' is-selected' : '') + '" data-id="' + item.id + '">' +
            '<label class="photo-check" title="选择这张图片">' +
                '<input type="checkbox" data-select aria-label="选择 ' + esc(item.original_name) + '"' + (selected ? ' checked' : '') + '>' +
                '<span class="photo-check-ui">' + icon('check') + '</span>' +
            '</label>' +
            (item.is_animated ? '<span class="photo-badge">动图</span>' : '') +
            '<button type="button" class="photo-media" data-open aria-label="查看 ' + esc(item.original_name) + ' 的详情">' +
                '<img class="photo-img" src="' + esc(item.thumb_url) + '" alt="' + esc(item.original_name) + '" loading="lazy" decoding="async" width="' + Number(item.width) + '" height="' + Number(item.height) + '">' +
            '</button>' +
            '<div class="photo-body">' +
                '<div class="photo-copy">' +
                    '<p class="photo-name" title="' + esc(item.original_name) + '">' + esc(item.original_name) + '</p>' +
                    '<p class="photo-facts"><span>' + esc(extLabel(item.ext)) + '</span><span>' + Number(item.width) + ' × ' + Number(item.height) + '</span><span>' + esc(fmtBytes(item.size)) + '</span>' + ownerTag + '</p>' +
                '</div>' +
                '<div class="photo-actions">' +
                    '<button type="button" class="photo-action" data-copy-url title="复制直链" aria-label="复制直链">' + icon('link') + '</button>' +
                    '<button type="button" class="photo-action" data-open title="查看详情" aria-label="查看详情">' + icon('eye') + '</button>' +
                    '<button type="button" class="photo-action photo-action-danger" data-delete title="删除" aria-label="删除">' + icon('trash') + '</button>' +
                '</div>' +
            '</div>' +
        '</article>';
    }

    function updateBatchBar() {
        var count = state.selected.size;
        batchCount.textContent = String(count);
        batchBar.hidden = count === 0;
        var currentIds = state.items.map(function (item) { return item.id; });
        var selectedOnPage = currentIds.filter(function (id) { return state.selected.has(id); }).length;
        selectPageBtn.hidden = currentIds.length === 0;
        selectPageBtn.textContent = (currentIds.length > 0 && selectedOnPage === currentIds.length) ? '取消全选本页' : '全选本页';
    }

    function updateSummary() {
        var hasFilter = !!(state.q || state.format || state.source);
        grid.classList.toggle('is-sparse', state.items.length > 0 && state.items.length <= 3);
        if (state.failed) {
            countEl.textContent = '媒体库读取失败';
        } else if (state.total === 0) {
            countEl.textContent = hasFilter ? '没有找到匹配的媒体' : '媒体库还是空的';
        } else if (state.items.length < state.total) {
            countEl.textContent = '共 ' + state.total + ' 张图片，已显示 ' + state.items.length + ' 张';
        } else {
            countEl.textContent = '共 ' + state.total + ' 张图片';
        }

        var isEmpty = state.items.length === 0;
        emptyEl.hidden = !isEmpty;
        grid.hidden = isEmpty;
        if (isEmpty) {
            if (state.failed) {
                emptyTitle.textContent = '没能读取媒体库';
                emptyText.textContent = '请检查网络连接，或者刷新页面再试一次。';
            } else if (hasFilter) {
                emptyTitle.textContent = '没有找到匹配的媒体';
                emptyText.textContent = '换一个关键词、格式或来源筛选试试，也可以直接上传新的图片。';
            } else {
                emptyTitle.textContent = '媒体库还是空的';
                emptyText.textContent = '上传图片或接入站点同步后会显示在这里。';
            }
        }
        loadMoreBtn.hidden = isEmpty || state.page >= state.pages;
        updateBatchBar();
    }

    function renderAll() {
        grid.innerHTML = state.items.map(cardHtml).join('');
    }

    function appendItems(newItems) {
        grid.insertAdjacentHTML('beforeend', newItems.map(cardHtml).join(''));
    }

    function setSkeleton(show) {
        skeleton.hidden = !show;
        if (show) {
            grid.innerHTML = '';
            grid.hidden = true;
            emptyEl.hidden = true;
            loadMoreBtn.hidden = true;
            selectPageBtn.hidden = true;
        }
    }

    function buildQuery(page) {
        var params = new URLSearchParams();
        params.set('page', String(page));
        params.set('per_page', String(state.perPage));
        params.set('sort', state.sort);
        if (state.q) {
            params.set('q', state.q);
        }
        if (state.format) {
            params.set('format', state.format);
        }
        if (state.source) {
            params.set('source', state.source);
        }
        if (state.integrationId) {
            params.set('integration_id', String(state.integrationId));
        }
        return params.toString();
    }

    function load(reset) {
        reset = reset !== false;
        if (!reset && (state.loading || state.page >= state.pages)) {
            return;
        }
        if (reset && state.loading && state.controller) {
            state.controller.abort();
        }
        if (state.controller) {
            state.controller.abort();
        }
        var controller = new AbortController();
        state.controller = controller;
        state.loading = true;
        var page = reset ? 1 : state.page + 1;
        var previousItems = reset ? [] : state.items.slice();

        if (reset) {
            state.failed = false;
            state.total = 0;
            state.page = 1;
            state.pages = 1;
            state.selected.clear();
            setSkeleton(true);
        } else {
            loadMoreBtn.disabled = true;
            loadMoreBtn.textContent = '加载中…';
        }

        fetch(routes.images + '?' + buildQuery(page), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: controller.signal
        }).then(function (response) {
            if (response.status === 401) {
                window.location.href = routes.login || '/login';
                throw new Error('unauthorized');
            }
            return response.json().then(function (json) {
                if (!response.ok || !json.ok) {
                    throw new Error((json && json.error) || '读取图库失败');
                }
                return json.data;
            });
        }).then(function (data) {
            if (controller !== state.controller) {
                return;
            }
            if (reset) {
                state.items = data.items || [];
                state.total = data.total || 0;
                state.page = data.page || 1;
                state.pages = data.pages || 1;
                state.selectionReset = true;
                renderAll();
            } else {
                var newItems = data.items || [];
                state.items = previousItems.concat(newItems);
                state.total = data.total || state.total;
                state.page = data.page || page;
                state.pages = data.pages || state.pages;
                appendItems(newItems);
            }
            state.failed = false;
        }).catch(function (error) {
            if (error && error.name === 'AbortError') {
                return;
            }
            if (controller !== state.controller) {
                return;
            }
            if (reset) {
                state.failed = true;
                state.items = [];
                state.total = 0;
                renderAll();
            } else if (UI.toast) {
                UI.toast(error.message || '加载更多失败，请重试。', 'error');
            }
        }).finally(function () {
            if (controller === state.controller) {
                state.loading = false;
                setSkeleton(false);
                loadMoreBtn.disabled = false;
                loadMoreBtn.textContent = '加载更多';
                updateSummary();
            }
        });
    }

    function syncCard(card, item) {
        var selected = state.selected.has(item.id);
        card.classList.toggle('is-selected', selected);
        var checkbox = card.querySelector('[data-select]');
        if (checkbox) {
            checkbox.checked = selected;
        }
    }

    function askConfirm(title, message, okText) {
        return new Promise(function (resolve) {
            confirmTitle.textContent = title;
            confirmMessage.textContent = message;
            confirmOk.textContent = okText || '删除';
            var form = confirmDialog.querySelector('form');
            var settled = false;

            function cleanup() {
                form.removeEventListener('submit', onSubmit);
                confirmDialog.removeEventListener('cancel', onCancel);
                confirmDialog.removeEventListener('click', onBackdrop);
            }

            function finish(confirmed) {
                if (settled) {
                    return;
                }
                settled = true;
                cleanup();
                // 不依赖 dialog 的 close 事件：部分 Chromium 在 form method="dialog" 关闭时不会触发它。
                if (confirmDialog.open) {
                    confirmDialog.close(confirmed ? 'confirm' : 'cancel');
                }
                resolve(confirmed);
            }

            function onSubmit(event) {
                event.preventDefault();
                var submitter = event.submitter || confirmOk;
                finish(Boolean(submitter && submitter.value === 'confirm'));
            }

            function onCancel(event) {
                event.preventDefault();
                finish(false);
            }

            function onBackdrop(event) {
                if (event.target === confirmDialog) {
                    finish(false);
                }
            }

            form.addEventListener('submit', onSubmit);
            confirmDialog.addEventListener('cancel', onCancel);
            confirmDialog.addEventListener('click', onBackdrop);
            confirmDialog.returnValue = '';
            if (!confirmDialog.open) {
                confirmDialog.showModal();
            }
        });
    }

    function openDetail(id) {
        var item = findItem(id);
        if (!item) {
            return;
        }
        state.detailId = id;
        detailImage.src = item.url;
        detailImage.alt = item.original_name;
        detailName.textContent = item.original_name;
        detailMeta.textContent = extLabel(item.ext) + ' / ' + item.width + ' × ' + item.height + ' / ' + fmtBytes(item.size) + ' / ' + item.created_at;
        detailOpen.href = item.url;

        var copyKeys = ['url', 'thumb_url', 'markdown', 'html', 'bbcode'];
        detailCopies.innerHTML = copyKeys.map(function (key) {
            var value = item.links && item.links[key] ? item.links[key] : '';
            return '<button type="button" class="copy-tile" data-detail-copy="' + key + '">' +
                '<span class="copy-tile-head"><span>' + esc(copyLabels[key]) + '</span>' + icon('copy') + '</span>' +
                '<code>' + esc(value) + '</code>' +
            '</button>';
        }).join('');

        var sourceLabel = item.source === 'api'
            ? 'API 令牌'
            : item.source === 'integration'
                ? ('接入站点' + (item.integration && item.integration.name ? ' · ' + item.integration.name : ''))
                : '网页上传';
        var facts = [
            ['文件名', item.original_name],
            ['格式', extLabel(item.ext)],
            ['尺寸', item.width + ' × ' + item.height + ' 像素'],
            ['大小', fmtBytes(item.size)],
            ['上传时间', item.created_at],
            ['上传来源', sourceLabel],
            ['图片编号', '#' + item.id]
        ];
        if (cfg.showOwner && item.owner && item.owner.username && item.source !== 'integration') {
            facts.splice(5, 0, ['上传者', '@' + item.owner.username + (item.owner.role === 'admin' ? '（管理员）' : '')]);
        }
        detailFacts.innerHTML = facts.map(function (pair) {
            return '<div><dt>' + esc(pair[0]) + '</dt><dd>' + esc(pair[1]) + '</dd></div>';
        }).join('');

        if (!detailDialog.open) {
            detailDialog.showModal();
        }
    }

    function removeLocal(ids) {
        var removed = 0;
        var idSet = new Set(ids.map(Number));
        state.items = state.items.filter(function (item) {
            if (idSet.has(item.id)) {
                removed++;
                return false;
            }
            return true;
        });
        state.total = Math.max(0, state.total - removed);
        ids.forEach(function (id) {
            state.selected.delete(Number(id));
        });
        grid.querySelectorAll('.photo-card').forEach(function (card) {
            if (idSet.has(Number(card.dataset.id))) {
                card.remove();
            }
        });
        if (typeof UI.refreshStats === 'function') {
            UI.refreshStats();
        }
        if (state.items.length === 0 && state.total > 0) {
            load(true);
            return;
        }
        updateSummary();
    }

    function deleteOne(item) {
        askConfirm('删除这张图片？', '「' + item.original_name + '」的直链和缩略图会立即失效，且无法恢复。', '删除').then(function (confirmed) {
            if (!confirmed) {
                return;
            }
            return fetch(routes.images + '/' + item.id, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': cfg.csrf || ''
                }
            }).then(function (response) {
                if (response.status === 401) {
                    window.location.href = routes.login || '/login';
                    throw new Error('unauthorized');
                }
                return response.json().then(function (json) {
                    if (!response.ok || !json.ok) {
                        throw new Error((json && json.error) || '删除失败');
                    }
                    return json;
                });
            }).then(function () {
                if (detailDialog.open) {
                    detailDialog.close();
                }
                removeLocal([item.id]);
                UI.toast('图片已删除');
            }).catch(function (error) {
                if (error.message !== 'unauthorized') {
                    UI.toast(error.message || '删除失败，请稍后重试。', 'error');
                }
            });
        });
    }

    function batchDelete() {
        var ids = Array.from(state.selected);
        if (!ids.length) {
            return;
        }
        askConfirm('删除选中的 ' + ids.length + ' 张图片？', '这些图片的直链和缩略图会立即失效，且无法恢复。', '删除所选').then(function (confirmed) {
            if (!confirmed) {
                return;
            }
            return fetch(routes.batchDelete, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': cfg.csrf || ''
                },
                body: JSON.stringify({ ids: ids })
            }).then(function (response) {
                if (response.status === 401) {
                    window.location.href = routes.login || '/login';
                    throw new Error('unauthorized');
                }
                return response.json().then(function (json) {
                    if (!response.ok || !json.ok) {
                        throw new Error((json && json.error) || '批量删除失败');
                    }
                    return json.data;
                });
            }).then(function (data) {
                var deleted = (data && data.ids) || [];
                removeLocal(deleted);
                UI.toast('已删除 ' + deleted.length + ' 张图片');
            }).catch(function (error) {
                if (error.message !== 'unauthorized') {
                    UI.toast(error.message || '批量删除失败，请稍后重试。', 'error');
                }
            });
        });
    }

    grid.addEventListener('change', function (event) {
        var target = event.target;
        if (!(target instanceof HTMLInputElement) || !target.matches('[data-select]')) {
            return;
        }
        var card = target.closest('.photo-card');
        if (!card) {
            return;
        }
        var item = findItem(Number(card.dataset.id));
        if (!item) {
            return;
        }
        if (target.checked) {
            state.selected.add(item.id);
        } else {
            state.selected.delete(item.id);
        }
        syncCard(card, item);
        updateBatchBar();
    });

    grid.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        var card = target.closest('.photo-card');
        if (!card) {
            return;
        }
        var item = findItem(Number(card.dataset.id));
        if (!item) {
            return;
        }
        if (target.closest('[data-copy-url]')) {
            UI.copy(item.links.url).then(function (ok) {
                UI.toast(ok ? '已复制图片直链' : '复制失败，请手动复制', ok ? 'success' : 'error');
            });
            return;
        }
        if (target.closest('[data-delete]')) {
            deleteOne(item);
            return;
        }
        if (target.closest('[data-open]')) {
            openDetail(item.id);
        }
    });

    grid.addEventListener('error', function (event) {
        var img = event.target;
        if (!(img instanceof HTMLImageElement) || !img.classList.contains('photo-img')) {
            return;
        }
        if (img.dataset.fallback === '1') {
            return;
        }
        var card = img.closest('.photo-card');
        var item = card ? findItem(Number(card.dataset.id)) : null;
        if (item) {
            img.dataset.fallback = '1';
            img.src = item.url;
        }
    }, true);

    selectPageBtn.addEventListener('click', function () {
        var currentIds = state.items.map(function (item) { return item.id; });
        if (!currentIds.length) {
            return;
        }
        var allSelected = currentIds.every(function (id) { return state.selected.has(id); });
        currentIds.forEach(function (id) {
            if (allSelected) {
                state.selected.delete(id);
            } else {
                state.selected.add(id);
            }
        });
        grid.querySelectorAll('.photo-card').forEach(function (card) {
            var item = findItem(Number(card.dataset.id));
            if (item) {
                syncCard(card, item);
            }
        });
        updateBatchBar();
    });

    batchClearBtn.addEventListener('click', function () {
        state.selected.clear();
        grid.querySelectorAll('.photo-card').forEach(function (card) {
            var item = findItem(Number(card.dataset.id));
            if (item) {
                syncCard(card, item);
            }
        });
        updateBatchBar();
    });

    batchDeleteBtn.addEventListener('click', batchDelete);

    formatButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            var format = button.getAttribute('data-format-filter') || '';
            if (format === state.format) {
                return;
            }
            state.format = format;
            formatButtons.forEach(function (other) {
                var active = other === button;
                other.classList.toggle('is-active', active);
                other.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
            load(true);
        });
    });

    sortSelect.addEventListener('change', function () {
        state.sort = sortSelect.value || 'newest';
        load(true);
    });

    if (sourceSelect) {
        sourceSelect.addEventListener('change', function () {
            var value = sourceSelect.value || '';
            var previous = state.integrationId > 0 ? 'integration:' + state.integrationId : state.source;
            applySourceValue(value);
            if (value !== previous) {
                load(true);
            }
        });
    }

    var searchTimer = null;
    searchInput.addEventListener('input', function () {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () {
            var value = searchInput.value.trim();
            if (value === state.q) {
                return;
            }
            state.q = value;
            load(true);
        }, 260);
    });

    loadMoreBtn.addEventListener('click', function () {
        load(false);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }
        var target = event.target;
        if (target instanceof Element && target.closest('input, textarea, select, [contenteditable="true"]')) {
            return;
        }
        if (detailDialog.open || confirmDialog.open) {
            return;
        }
        event.preventDefault();
        searchInput.focus();
    });

    detailClose.addEventListener('click', function () {
        detailDialog.close();
    });

    detailDialog.addEventListener('click', function (event) {
        if (event.target === detailDialog) {
            detailDialog.close();
        }
    });

    detailDialog.addEventListener('close', function () {
        state.detailId = null;
        detailImage.removeAttribute('src');
    });

    detailCopies.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        var button = target.closest('[data-detail-copy]');
        if (!button || state.detailId == null) {
            return;
        }
        var item = findItem(state.detailId);
        if (!item) {
            return;
        }
        var key = button.getAttribute('data-detail-copy');
        var value = item.links && item.links[key] ? item.links[key] : '';
        UI.copy(value).then(function (ok) {
            UI.toast(ok ? '已复制' + (copyLabels[key] || '内容') : '复制失败，请手动选择后复制', ok ? 'success' : 'error');
        });
    });

    detailDelete.addEventListener('click', function () {
        if (state.detailId == null) {
            return;
        }
        var item = findItem(state.detailId);
        if (item) {
            deleteOne(item);
        }
    });

    load(true);
})();
