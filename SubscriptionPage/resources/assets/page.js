(() => {
    'use strict';

    const logo = document.querySelector('.brand-logo');
    if (logo) {
        logo.addEventListener('error', () => { logo.hidden = true; });
        if (logo.complete && logo.naturalWidth === 0) logo.hidden = true;
    }

    const input = document.getElementById('subscription-url');
    const toast = document.querySelector('.toast');
    let toastTimer;
    let toastHideTimer;

    function hideMessage() {
        if (toast.hidden) return;
        toast.classList.add('is-out');
        toastHideTimer = setTimeout(() => {
            toast.hidden = true;
            toast.classList.remove('is-out');
        }, 200);
    }

    function showMessage(message) {
        clearTimeout(toastTimer);
        clearTimeout(toastHideTimer);
        toast.classList.remove('is-out');
        toast.textContent = message;
        toast.hidden = false;
        toastTimer = setTimeout(hideMessage, 3400);
    }

    // Count the remaining traffic up from zero, matching the card's entrance.
    const remaining = document.querySelector('.remaining');
    if (remaining && remaining.firstChild?.nodeType === Node.TEXT_NODE
        && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const node = remaining.firstChild;
        const raw = node.nodeValue;
        const target = Number(raw);
        if (raw.trim() !== '' && Number.isFinite(target) && target > 0) {
            const decimals = (raw.split('.')[1] || '').length;
            const started = performance.now();
            const duration = 900;
            const ease = t => 1 - Math.pow(1 - t, 3);
            const frame = now => {
                const progress = Math.min(1, (now - started) / duration);
                node.nodeValue = (target * ease(progress)).toFixed(decimals);
                if (progress < 1) requestAnimationFrame(frame);
                else node.nodeValue = raw;
            };
            requestAnimationFrame(frame);
        }
    }

    function markCopied(button) {
        const label = button.querySelector('.copy-label');
        const original = label ? label.textContent : '';
        button.classList.add('is-copied');
        if (label) label.textContent = '已复制';
        clearTimeout(button.copyTimer);
        button.copyTimer = setTimeout(() => {
            button.classList.remove('is-copied');
            if (label) label.textContent = original;
        }, 1800);
    }

    function detectPlatform() {
        const agent = navigator.userAgent || '';
        const platform = navigator.userAgentData?.platform || navigator.platform || '';
        if (/android/i.test(agent) || /android/i.test(platform)) return 'android';
        if (/iphone|ipad|ipod/i.test(agent)
            || ((/mac/i.test(platform) || /macintosh/i.test(agent)) && navigator.maxTouchPoints > 1)) return 'ios';
        if (/windows/i.test(agent) || /win/i.test(platform)) return 'windows';
        if (/macintosh|mac os x/i.test(agent) || /mac/i.test(platform)) return 'macos';
        if (/linux/i.test(agent) || /linux/i.test(platform)) return 'linux';
        return 'unknown';
    }

    const importControls = document.getElementById('import-controls');
    if (importControls) {
        const platform = detectPlatform();
        const names = { android: 'Android', ios: 'iOS', windows: 'Windows', macos: 'macOS', linux: 'Linux' };
        const buttons = Array.from(importControls.querySelectorAll('[data-client]'));
        const matches = buttons.filter(button => button.dataset.platforms.split(' ').includes(platform));
        document.getElementById('device-label').textContent = names[platform] || '';
        buttons.forEach(button => {
            button.hidden = platform !== 'unknown' && matches.length > 0 && !matches.includes(button);
            button.addEventListener('click', event => {
                if (!button.hasAttribute('href')) {
                    event.preventDefault();
                    showMessage(button.dataset.unavailable || '请使用复制链接导入');
                    return;
                }
                // Explicit navigation asks the OS to open this app, never guesses import success.
                showMessage('正在请求打开 ' + button.dataset.label + '，未打开可复制链接手动导入。');
            });
        });
        importControls.querySelector('.client-buttons').dataset.count = String(buttons.filter(button => !button.hidden).length);
    }

    input?.addEventListener('click', () => { input.select(); });

    document.querySelectorAll('[data-copy]').forEach((button) => {
        button.addEventListener('click', async () => {
            if (!input) return;
            const value = input.value;
            const previousFocus = document.activeElement;
            let copied = false;
            try {
                if (window.isSecureContext && navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(value);
                    copied = true;
                }
            } catch (_) {
                // Some embedded browsers deny clipboard permissions; try local selection.
            }
            if (!copied) {
                input.focus();
                input.select();
                input.setSelectionRange(0, value.length);
                try { copied = document.execCommand('copy'); } catch (_) { /* manual copy remains available */ }
            }
            if (copied) {
                if (previousFocus instanceof HTMLElement) previousFocus.focus();
                markCopied(button);
                showMessage('订阅链接已复制');
            } else {
                input.focus();
                input.select();
                showMessage('请长按或按 Ctrl/Cmd + C 复制已选中的链接。');
            }
        });
    });
})();
