(function () {
    'use strict';

    var cfg = window.PIXORA || {};
    var routes = cfg.routes || {};
    var UI = window.PixoraUI || {};

    var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-auth-tab]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-auth-panel]'));

    function activateTab(name, focus) {
        tabs.forEach(function (tab) {
            var active = tab.getAttribute('data-auth-tab') === name;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.setAttribute('tabindex', active ? '0' : '-1');
        });
        panels.forEach(function (panel) {
            var active = panel.getAttribute('data-auth-panel') === name;
            panel.hidden = !active;
            if (active && focus) {
                var input = panel.querySelector('input:not([type="hidden"]):not([disabled])');
                if (input) {
                    input.focus();
                }
            }
        });
    }

    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () {
            activateTab(tab.getAttribute('data-auth-tab'), false);
        });
        tab.addEventListener('keydown', function (event) {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                return;
            }
            event.preventDefault();
            var nextIndex = event.key === 'ArrowRight' ? (index + 1) % tabs.length : (index - 1 + tabs.length) % tabs.length;
            var next = tabs[nextIndex];
            activateTab(next.getAttribute('data-auth-tab'), false);
            next.focus();
        });
    });

    var sendBtn = document.querySelector('[data-send-code]');
    if (sendBtn) {
        var emailInput = document.querySelector('[data-email-input]');
        var codeInput = document.querySelector('[data-code-input]');
        var messageEl = document.querySelector('[data-code-message]');
        var timer = null;

        var setMessage = function (text, tone) {
            if (!messageEl) {
                return;
            }
            messageEl.textContent = text || '';
            messageEl.classList.toggle('is-error', tone === 'error');
            messageEl.classList.toggle('is-ok', tone === 'ok');
        };

        var startCountdown = function (seconds) {
            var remaining = Math.max(1, Math.ceil(Number(seconds) || 60));
            window.clearInterval(timer);
            sendBtn.disabled = true;
            sendBtn.textContent = '重新发送 (' + remaining + 's)';
            timer = window.setInterval(function () {
                remaining -= 1;
                if (remaining <= 0) {
                    window.clearInterval(timer);
                    sendBtn.disabled = false;
                    sendBtn.textContent = '重新发送验证码';
                    return;
                }
                sendBtn.textContent = '重新发送 (' + remaining + 's)';
            }, 1000);
        };

        sendBtn.addEventListener('click', function () {
            var email = emailInput ? emailInput.value.trim() : '';
            if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                setMessage('请先输入有效的邮箱地址。', 'error');
                if (emailInput) {
                    emailInput.focus();
                }
                return;
            }
            if (!routes.emailCode) {
                setMessage('当前页面无法发送验证码，请刷新后重试。', 'error');
                return;
            }
            sendBtn.disabled = true;
            sendBtn.textContent = '发送中…';
            setMessage('', '');
            fetch(routes.emailCode, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': cfg.csrf || ''
                },
                body: JSON.stringify({ email: email })
            }).then(function (response) {
                return response.json().then(function (json) {
                    return { response: response, json: json };
                });
            }).then(function (result) {
                var json = result.json || {};
                if (result.response.ok && json.ok) {
                    var text = (json.data && json.data.message) ? json.data.message : '验证码已发送，请查收邮件。';
                    setMessage(text, 'ok');
                    if (UI.toast) {
                        UI.toast('验证码邮件已发送，请查收', 'success');
                    }
                    startCountdown(60);
                    if (codeInput) {
                        codeInput.focus();
                    }
                    return;
                }
                var retry = Number(json.retry_after || 0);
                if (result.response.status === 429 && retry > 0) {
                    setMessage(json.error || '发送太频繁，请稍后再试。', 'error');
                    startCountdown(retry);
                    return;
                }
                sendBtn.disabled = false;
                sendBtn.textContent = '发送验证码';
                setMessage(json.error || '验证码发送失败，请稍后重试。', 'error');
            }).catch(function () {
                sendBtn.disabled = false;
                sendBtn.textContent = '发送验证码';
                setMessage('网络连接失败，请检查网络后重试。', 'error');
            });
        });
    }
})();
