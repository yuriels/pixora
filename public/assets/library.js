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
    var sourceTabs = document.querySelector('[data-library-sources]');
    var sourceButtons = sourceTabs ? Array.prototype.slice.call(sourceTabs.querySelectorAll('[data-source-tab]')) : [];
    var hasSourceFilter = !!sourceTabs;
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

    var initialCounts = { total: 0, web: 0, api: 0, integration: 0, integrations: {} };
    if (headEl) {
        try {
            var parsedCounts = JSON.parse(headEl.getAttribute('data-library-counts') || 'null');
            if (parsedCounts && typeof parsedCounts === 'object') {
                initialCounts = {
                    total: Number(parsedCounts.total) || 0,
                    web: Number(parsedCounts.web) || 0,
                    api: Number(parsedCounts.api) || 0,
                    integration: Number(parsedCounts.integration) || 0,
                    integrations: parsedCounts.integrations && typeof parsedCounts.integrations === 'object' ? parsedCounts.integrations : {}
                };
            }
        } catch (error) {
            initialCounts = { total: 0, web: 0, api: 0, integration: 0, integrations: {} };
        }
    }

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
        counts: initialCounts,
        items: [],
        selected: new Set(),
        loading: false,
        controller: null,
        detailId: null,
        failed: false
    };

    function applySourceValue(value) {
        var text = String(value || '');
        var parts = text.split(':');
        var source = parts[0] || '';
        var integrationId = parts[1] ? parseInt(parts[1], 10) || 0 : 0;
        if (['web', 'api', 'integration'].indexOf(source) === -1) {
            source = '';
            integrationId = 0;
        }
        state.source = source;
        state.integrationId = source === 'integration' ? integrationId : 0;
    }

    function sourceValue() {
        return state.source === 'integration' && state.integrationId > 0 ? 'integration:' + state.integrationId : state.source;
    }

    function findSourceButton(value) {
        for (var i = 0; i < sourceButtons.length; i++) {
            if (sourceButtons[i].getAttribute('data-source-tab') === value) {
                return sourceButtons[i];
            }
        }
        return null;
    }

    function sourceLabel(value) {
        var button = findSourceButton(value);
        if (!button) {
            return '';
        }
        var label = button.querySelector('.source-tab-label');
        return label ? label.textContent : '';
    }

    function formatCount(count) {
        return Number(count || 0).toLocaleString('zh-CN');
    }

    function setActiveSourceTab(value) {
        sourceButtons.forEach(function (button) {
            var active = button.getAttribute('data-source-tab') === value;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    }

    function updateSourceTabs() {
        if (!sourceTabs) {
            return;
        }
        var counts = state.counts || {};
        sourceButtons.forEach(function (button) {
            var value = button.getAttribute('data-source-tab') || '';
            var countElInTab = button.querySelector('[data-source-count]');
            if (!countElInTab) {
                return;
            }
            var count = 0;
            if (value === '') {
                count = Number(counts.total) || 0;
            } else if (value === 'web' || value === 'api' || value === 'integration') {
                count = Number(counts[value]) || 0;
            } else if (value.indexOf('integration:') === 0) {
                var id = value.slice('integration:'.length);
                count = Number(counts.integrations && counts.integrations[id]) || 0;
            }
            countElInTab.textContent = formatCount(count);
        });
    }

    function syncSourceUrl() {
        if (!hasSourceFilter || !window.history || !window.history.replaceState) {
            return;
        }
        var url = new URL(window.location.href);
        if (state.source === 'integration' && state.integrationId > 0) {
            url.searchParams.set('integration', String(state.integrationId));
            url.searchParams.delete('source');
        } else if (state.source) {
            url.searchParams.set('source', state.source);
            url.searchParams.delete('integration');
        } else {
            url.searchParams.delete('integration');
            url.searchParams.delete('source');
        }
        window.history.replaceState(null, '', url.toString());
    }

    (function initSourceFilter() {
        if (!sourceTabs) {
            applySourceValue('');
            return;
        }
        var initialSource = headEl ? (headEl.getAttribute('data-library-initial-source') || '') : '';
        var initialIntegration = headEl ? parseInt(headEl.getAttribute('data-library-initial-integration') || '0', 10) || 0 : 0;
        var initialValue = initialIntegration > 0 ? 'integration:' + initialIntegration : initialSource;
        if (initialValue && !findSourceButton(initialValue)) {
            initialValue = (initialIntegration > 0 || initialSource === 'integration') ? 'integration' : initialSource;
        }
        if (initialValue && !findSourceButton(initialValue)) {
            initialValue = '';
        }
        applySourceValue(initialValue);
        setActiveSourceTab(sourceValue());
        updateSourceTabs();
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

    function sourceTag(item) {
        var owner = item.owner && item.owner.username ? String(item.owner.username) : '';
        if (item.integration && item.integration.name) {
            return '<span class="photo-source photo-integration" title="接入站点：' + esc(item.integration.name) + '">' + icon('globe') + '<span>接入 · ' + esc(item.integration.name) + '</span></span>';
        }
        if (item.source === 'integration') {
            return '<span class="photo-source photo-integration" title="接入站点已删除">' + icon('globe') + '<span>接入媒体</span></span>';
        }
        if (item.source === 'api') {
            return '<span class="photo-source" title="通过 API 令牌上传">' + icon('key') + '<span>' + (owner ? '@' + esc(owner) + ' · ' : '') + 'API 令牌</span></span>';
        }
        if (cfg.showOwner && owner) {
            return '<span class="photo-source" title="上传者"><span>@' + esc(owner) + (item.owner && item.owner.role === 'admin' ? ' · 管理员' : '') + '</span></span>';
        }
        return '<span class="photo-source"><span>网页上传</span></span>';
    }

    function cardHtml(item) {
        var selected = state.selected.has(item.id);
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
                    '<p class="photo-facts"><span>' + esc(extLabel(item.ext)) + '</span><span>' + Number(item.width) + ' × ' + Number(item.height) + '</span><span>' + esc(fmtBytes(item.size)) + '</span></p>' +
                '</div>' +
                '<div class="photo-meta">' +
                    sourceTag(item) +
                    '<div class="photo-actions">' +
                        '<button type="button" class="photo-action" data-copy-url title="复制直链" aria-label="复制直链">' + icon('link') + '</button>' +
                        '<button type="button" class="photo-action" data-open title="查看详情" aria-label="查看详情">' + icon('eye') + '</button>' +
                        '<button type="button" class="photo-action photo-action-danger" data-delete title="删除" aria-label="删除">' + icon('trash') + '</button>' +
                    '</div>' +
                '</div>' +
            '</div>' +
        '</article>';
    }

    function itemGroupKey(item) {
        if (item.integration && item.integration.id) {
            return 'integration:' + item.integration.id;
        }
        if (item.source === 'integration') {
            return 'integration:0';
        }
        if (item.source === 'api') {
            return 'api';
        }
        return 'web';
    }

    function isGroupedView() {
        if (!hasSourceFilter) {
            return false;
        }
        if (!state.source) {
            return true;
        }
        return state.source === 'integration' && !state.integrationId;
    }

    function groupLabel(key) {
        if (key === 'web') {
            return '网页上传';
        }
        if (key === 'api') {
            return 'API 令牌';
        }
        if (key === 'integration:0') {
            return '已移除接入站点的媒体';
        }
        return sourceLabel(key) || '接入项目';
    }

    function groupTotal(key) {
        var counts = state.counts || {};
        if (key === 'web') {
            return Number(counts.web) || 0;
        }
        if (key === 'api') {
            return Number(counts.api) || 0;
        }
        if (key.indexOf('integration:') === 0) {
            var id = key.slice('integration:'.length);
            if (id === '0') {
                var named = 0;
                var list = counts.integrations || {};
                Object.keys(list).forEach(function (nameId) {
                    named += Number(list[nameId]) || 0;
                });
                return Math.max(0, (Number(counts.integration) || 0) - named);
            }
            return Number(counts.integrations && counts.integrations[id]) || 0;
        }
        return null;
    }

    function orderedGroupKeys(groups) {
        var order = [];
        sourceButtons.forEach(function (button) {
            var value = button.getAttribute('data-source-tab') || '';
            if (value && value !== 'integration' && order.indexOf(value) === -1) {
                order.push(value);
            }
        });
        ['web', 'api', 'integration:0'].forEach(function (key) {
            if (order.indexOf(key) === -1) {
                order.push(key);
            }
        });
        Object.keys(groups).forEach(function (key) {
            if (order.indexOf(key) === -1) {
                order.push(key);
            }
        });
        return order.filter(function (key) {
            return Object.prototype.hasOwnProperty.call(groups, key);
        });
    }

    function renderGrouped() {
        var groups = {};
        state.items.forEach(function (item) {
            var key = itemGroupKey(item);
            if (!groups[key]) {
                groups[key] = [];
            }
            groups[key].push(item);
        });
        var keys = orderedGroupKeys(groups);
        grid.innerHTML = keys.map(function (key) {
            var items = groups[key];
            var total = groupTotal(key);
            var canFocus = !!findSourceButton(key);
            var isIntegration = key.indexOf('integration:') === 0;
            var meta = total !== null && total >= items.length ? '共 ' + formatCount(total) + ' 张' : items.length + ' 张';
            return '<section class="library-group" data-group="' + esc(key) + '">' +
                '<header class="library-group-head">' +
                    '<h2 class="library-group-title">' + icon(groupIcon(key)) + '<span class="library-group-name">' + esc(groupLabel(key)) + '</span><span class="library-group-meta">' + esc(meta) + '</span></h2>' +
                    (canFocus ? '<button type="button" class="library-group-link" data-group-focus="' + esc(key) + '">' + (isIntegration ? '只看该项目' : '只看此类') + '</button>' : '') +
                '</header>' +
                '<div class="masonry masonry-grid">' + items.map(cardHtml).join('') + '</div>' +
            '</section>';
        }).join('');
    }

    function renderSingle() {
        var sparse = state.items.length > 0 && state.items.length <= 4 ? ' is-sparse' : '';
        grid.innerHTML = '<div class="masonry' + sparse + '">' + state.items.map(cardHtml).join('') + '</div>';
    }

    function groupIcon(key) {
        if (key === 'web') {
            return 'upload';
        }
        if (key === 'api') {
            return 'key';
        }
        return 'globe';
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
        var grouped = isGroupedView();
        if (state.failed) {
            countEl.textContent = '媒体库读取失败';
        } else if (state.total === 0) {
            countEl.textContent = hasFilter ? '没有找到匹配的媒体' : '媒体库还是空的';
        } else {
            var prefix = '';
            if (state.source === 'integration' && state.integrationId > 0) {
                prefix = '「' + sourceLabel('integration:' + state.integrationId) + '」';
            } else if (state.source === 'integration') {
                prefix = '全部接入项目 · ';
            } else if (state.source === 'web') {
                prefix = '网页上传 · ';
            } else if (state.source === 'api') {
                prefix = 'API 令牌 · ';
            }
            if (state.items.length < state.total) {
                countEl.textContent = prefix + '共 ' + formatCount(state.total) + ' 张图片，已显示 ' + formatCount(state.items.length) + ' 张';
            } else {
                countEl.textContent = prefix + '共 ' + formatCount(state.total) + ' 张图片' + (grouped ? '，已按来源与接入项目分开显示' : '');
            }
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
        if (isGroupedView()) {
            renderGrouped();
        } else {
            renderSingle();
        }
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
            if (data && data.source_counts && typeof data.source_counts === 'object') {
                state.counts = {
                    total: Number(data.source_counts.total) || 0,
                    web: Number(data.source_counts.web) || 0,
                    api: Number(data.source_counts.api) || 0,
                    integration: Number(data.source_counts.integration) || 0,
                    integrations: data.source_counts.integrations && typeof data.source_counts.integrations === 'object' ? data.source_counts.integrations : {}
                };
                updateSourceTabs();
            }
            if (reset) {
                state.items = data.items || [];
                state.total = data.total || 0;
                state.page = data.page || 1;
                state.pages = data.pages || 1;
                state.selectionReset = true;
            } else {
                var newItems = data.items || [];
                state.items = previousItems.concat(newItems);
                state.total = data.total || state.total;
                state.page = data.page || page;
                state.pages = data.pages || state.pages;
            }
            renderAll();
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
        var removedSources = { web: 0, api: 0, integration: 0, integrations: {} };
        var idSet = new Set(ids.map(Number));
        state.items = state.items.filter(function (item) {
            if (idSet.has(item.id)) {
                removed++;
                var src = item.source === 'api' ? 'api' : item.source === 'integration' ? 'integration' : 'web';
                removedSources[src]++;
                if (item.integration && item.integration.id) {
                    var key = String(item.integration.id);
                    removedSources.integrations[key] = (removedSources.integrations[key] || 0) + 1;
                }
                return false;
            }
            return true;
        });
        state.total = Math.max(0, state.total - removed);
        ids.forEach(function (id) {
            state.selected.delete(Number(id));
        });
        if (state.counts) {
            state.counts.total = Math.max(0, (Number(state.counts.total) || 0) - removed);
            state.counts.web = Math.max(0, (Number(state.counts.web) || 0) - removedSources.web);
            state.counts.api = Math.max(0, (Number(state.counts.api) || 0) - removedSources.api);
            state.counts.integration = Math.max(0, (Number(state.counts.integration) || 0) - removedSources.integration);
            state.counts.integrations = state.counts.integrations || {};
            Object.keys(removedSources.integrations).forEach(function (key) {
                state.counts.integrations[key] = Math.max(0, (Number(state.counts.integrations[key]) || 0) - removedSources.integrations[key]);
            });
            updateSourceTabs();
        }
        if (typeof UI.refreshStats === 'function') {
            UI.refreshStats();
        }
        if (state.items.length === 0 && state.total > 0) {
            load(true);
            return;
        }
        renderAll();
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
        var groupBtn = target.closest('[data-group-focus]');
        if (groupBtn) {
            var groupValue = groupBtn.getAttribute('data-group-focus') || '';
            if (groupValue && findSourceButton(groupValue)) {
                applySourceValue(groupValue);
                setActiveSourceTab(sourceValue());
                syncSourceUrl();
                load(true);
                if (headEl && headEl.scrollIntoView) {
                    headEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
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

    if (sourceTabs) {
        sourceTabs.addEventListener('click', function (event) {
            var target = event.target;
            if (!(target instanceof Element)) {
                return;
            }
            var button = target.closest('[data-source-tab]');
            if (!button) {
                return;
            }
            var value = button.getAttribute('data-source-tab') || '';
            if (value === sourceValue()) {
                return;
            }
            applySourceValue(value);
            setActiveSourceTab(sourceValue());
            syncSourceUrl();
            load(true);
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
