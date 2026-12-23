(function () {
    'use strict';

    var root = document.documentElement;
    var UI = window.PixoraUI = window.PixoraUI || {};

    function iconMarkup(name) {
        return '<svg class="icon" aria-hidden="true"><use href="#i-' + name + '"></use></svg>';
    }

    function setTheme(theme, persist) {
        root.dataset.theme = theme === 'dark' ? 'dark' : 'light';
        if (persist) {
            try {
                localStorage.setItem('pixora-theme', root.dataset.theme);
            } catch (err) {
                /* 忽略隐私模式下的存储错误 */
            }
        }
        var toggles = document.querySelectorAll('[data-theme-toggle]');
        toggles.forEach(function (button) {
            button.setAttribute('aria-label', root.dataset.theme === 'dark' ? '切换到浅色模式' : '切换到深色模式');
            button.setAttribute('title', root.dataset.theme === 'dark' ? '切换到浅色模式' : '切换到深色模式');
        });
    }

    setTheme(root.dataset.theme || 'light', false);

    UI.toast = function (message, type) {
        var stack = document.getElementById('toast-stack');
        if (!stack) {
            return;
        }
        var tone = type === 'error' ? 'error' : (type === 'info' ? 'info' : 'success');
        var toast = document.createElement('div');
        toast.className = 'toast toast-' + tone;
        toast.setAttribute('role', tone === 'error' ? 'alert' : 'status');
        toast.innerHTML = iconMarkup(tone === 'success' ? 'check' : (tone === 'error' ? 'alert' : 'info')) + '<span class="toast-text"></span>';
        toast.querySelector('.toast-text').textContent = String(message || '');
        while (stack.children.length >= 3) {
            stack.removeChild(stack.firstElementChild);
        }
        stack.appendChild(toast);
        window.setTimeout(function () {
            toast.classList.add('is-leaving');
            window.setTimeout(function () {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 220);
        }, 2800);
    };

    function legacyCopy(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (err) {
            ok = false;
        }
        document.body.removeChild(area);
        return ok;
    }

    UI.copy = function (text) {
        var value = String(text == null ? '' : text);
        if (!value) {
            return Promise.resolve(false);
        }
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(value).then(function () {
                return true;
            }).catch(function () {
                return legacyCopy(value);
            });
        }
        return Promise.resolve(legacyCopy(value));
    };

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        var themeButton = target.closest('[data-theme-toggle]');
        if (themeButton) {
            setTheme(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
            return;
        }

        var dismiss = target.closest('[data-dismiss="flash"]');
        if (dismiss) {
            var flash = dismiss.closest('.flash');
            if (flash) {
                flash.remove();
            }
            return;
        }

        var passwordToggle = target.closest('[data-toggle-password]');
        if (passwordToggle) {
            var wrap = passwordToggle.closest('.input-wrap');
            var input = wrap ? wrap.querySelector('[data-password-input]') : null;
            if (input) {
                var showing = input.type === 'text';
                input.type = showing ? 'password' : 'text';
                passwordToggle.classList.toggle('is-visible', !showing);
                passwordToggle.setAttribute('aria-label', showing ? '显示密码' : '隐藏密码');
                passwordToggle.setAttribute('title', showing ? '显示密码' : '隐藏密码');
            }
            return;
        }

        var copyButton = target.closest('[data-copy-text]');
        if (copyButton) {
            var text = copyButton.getAttribute('data-copy-text') || '';
            var label = copyButton.getAttribute('data-copy-label') || '已复制到剪贴板';
            UI.copy(text).then(function (ok) {
                UI.toast(ok ? label : '复制失败，请手动选择后复制', ok ? 'success' : 'error');
            });
        }
    });

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        var trigger = event.submitter || form.querySelector('[data-confirm-submit]');
        if (trigger && trigger.hasAttribute('data-confirm-submit')) {
            var message = trigger.getAttribute('data-confirm-submit') || '确定继续吗？';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        }
    });

    UI.iconMarkup = iconMarkup;

    // 账户中心：选择头像后即时预览（实际裁剪与保存由服务端完成）。
    var avatarInputs = document.querySelectorAll('[data-avatar-input]');
    if (avatarInputs.length) {
        var avatarPreviewUrl = null;
        avatarInputs.forEach(function (input) {
            input.addEventListener('change', function () {
                var file = input.files && input.files[0];
                if (!file) {
                    return;
                }
                var allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                var maxMb = parseFloat(input.getAttribute('data-avatar-max-mb') || '5') || 5;
                if (allowed.indexOf(file.type) === -1) {
                    UI.toast('头像仅支持 JPG、PNG、WebP 或 GIF 图片', 'error');
                    input.value = '';
                    return;
                }
                if (file.size <= 0) {
                    UI.toast('头像文件为空，请重新选择', 'error');
                    input.value = '';
                    return;
                }
                if (file.size > maxMb * 1024 * 1024) {
                    UI.toast('头像图片不能超过 ' + maxMb + ' MB', 'error');
                    input.value = '';
                    return;
                }
                var preview = document.querySelector('[data-avatar-preview]');
                if (!preview) {
                    return;
                }
                if (avatarPreviewUrl && window.URL && URL.revokeObjectURL) {
                    URL.revokeObjectURL(avatarPreviewUrl);
                }
                avatarPreviewUrl = URL.createObjectURL(file);
                var img = document.createElement('img');
                img.src = avatarPreviewUrl;
                img.alt = '头像预览';
                preview.innerHTML = '';
                preview.appendChild(img);
                UI.toast('已选择图片，点击“保存头像”生效', 'info');
            });
        });
    }

    // 设置页：切换存储驱动时显示对应的配置面板。
    var storageRadios = document.querySelectorAll('[data-storage-driver]');
    if (storageRadios.length) {
        var syncStorageProfiles = function () {
            var selected = document.querySelector('[data-storage-driver]:checked');
            var value = selected ? selected.value : 'local';
            document.querySelectorAll('[data-storage-profile]').forEach(function (panel) {
                panel.hidden = panel.getAttribute('data-storage-profile') !== value;
            });
            document.querySelectorAll('.storage-driver-card').forEach(function (card) {
                var input = card.querySelector('[data-storage-driver]');
                card.classList.toggle('is-selected', !!(input && input.checked));
            });
        };
        storageRadios.forEach(function (radio) {
            radio.addEventListener('change', syncStorageProfiles);
        });
        syncStorageProfiles();
    }

    // 设置页：选择后台主题时更新卡片状态并即时预览。
    var adminThemeOptions = document.querySelectorAll('[data-admin-theme-option]');
    if (adminThemeOptions.length) {
        var syncAdminThemes = function (preview) {
            var selected = document.querySelector('[data-admin-theme-option]:checked');
            document.querySelectorAll('[data-admin-theme-card]').forEach(function (card) {
                var input = card.querySelector('[data-admin-theme-option]');
                card.classList.toggle('is-selected', !!(input && input.checked));
            });
            if (preview && selected) {
                root.dataset.adminTheme = selected.value;
                var mode = selected.getAttribute('data-theme-mode');
                root.dataset.theme = mode === 'dark' ? 'dark' : 'light';
            }
        };
        adminThemeOptions.forEach(function (option) {
            option.addEventListener('change', function () {
                syncAdminThemes(true);
            });
        });
        syncAdminThemes(true);
    }

    // 设置页：切换侧栏样式时更新选项卡片并即时预览。
    var adminSidebarOptions = document.querySelectorAll('[data-admin-sidebar-style-option]');
    if (adminSidebarOptions.length) {
        var syncAdminSidebarStyles = function (preview) {
            var selected = document.querySelector('[data-admin-sidebar-style-option]:checked');
            document.querySelectorAll('[data-admin-sidebar-style-card]').forEach(function (card) {
                var input = card.querySelector('[data-admin-sidebar-style-option]');
                card.classList.toggle('is-selected', !!(input && input.checked));
            });
            if (preview && selected) {
                root.dataset.sidebarStyle = selected.value;
            }
        };
        adminSidebarOptions.forEach(function (option) {
            option.addEventListener('change', function () {
                syncAdminSidebarStyles(true);
            });
        });
        syncAdminSidebarStyles(true);
    }

    // 设置页：选择侧栏配色时更新选项卡片并即时预览。
    var adminSidebarColorOptions = document.querySelectorAll('[data-admin-sidebar-color-option]');
    if (adminSidebarColorOptions.length) {
        var syncAdminSidebarColors = function (preview) {
            var selected = document.querySelector('[data-admin-sidebar-color-option]:checked');
            document.querySelectorAll('[data-admin-sidebar-color-card]').forEach(function (card) {
                var input = card.querySelector('[data-admin-sidebar-color-option]');
                card.classList.toggle('is-selected', !!(input && input.checked));
            });
            if (preview && selected) {
                root.dataset.sidebarColor = selected.value;
            }
        };
        adminSidebarColorOptions.forEach(function (option) {
            option.addEventListener('change', function () {
                syncAdminSidebarColors(true);
            });
        });
        syncAdminSidebarColors(true);
    }

    // 设置页：选择更新源模式时更新选项卡片状态。
    var updateModeOptions = document.querySelectorAll('[data-update-mode-option]');
    if (updateModeOptions.length) {
        var syncUpdateModes = function () {
            document.querySelectorAll('[data-update-mode-card]').forEach(function (card) {
                var input = card.querySelector('[data-update-mode-option]');
                card.classList.toggle('is-selected', !!(input && input.checked));
            });
        };
        updateModeOptions.forEach(function (option) {
            option.addEventListener('change', syncUpdateModes);
        });
        syncUpdateModes();
    }

    // 上传或删除后刷新侧栏里的图片数量与存储占用。
    UI.refreshStats = function () {
        var cfg = window.PIXORA || {};
        var url = cfg.routes && cfg.routes.stats;
        if (!url || typeof window.fetch !== 'function') {
            return;
        }
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (json) {
                if (!json || !json.ok || !json.data) {
                    return;
                }
                var data = json.data;
                var numberEl = document.querySelector('.storage-number');
                if (numberEl) {
                    var countText = Number(data.count || 0).toLocaleString('zh-CN');
                    if (numberEl.firstChild && numberEl.firstChild.nodeType === 3) {
                        numberEl.firstChild.nodeValue = countText + ' ';
                    } else {
                        numberEl.textContent = countText;
                    }
                }
                var metaEl = document.querySelector('.storage-meta');
                if (metaEl) {
                    metaEl.textContent = '已用 ' + data.bytes_label + (data.disk_free_label ? '，磁盘剩余 ' + data.disk_free_label : '');
                }
                var storageLabelEl = document.querySelector('[data-storage-label]');
                if (storageLabelEl && data.storage_label) {
                    storageLabelEl.textContent = data.storage_label;
                }
                var userCountEl = document.querySelector('[data-user-image-count]');
                if (userCountEl) {
                    userCountEl.textContent = Number(data.count || 0).toLocaleString('zh-CN');
                }
                var userBytesEl = document.querySelector('[data-user-storage-bytes]');
                if (userBytesEl) {
                    userBytesEl.textContent = data.bytes_label;
                }
            })
            .catch(function () {
                /* 统计刷新失败不影响主要操作 */
            });
    };
})();
