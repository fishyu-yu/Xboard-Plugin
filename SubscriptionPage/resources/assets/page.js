(() => {
    'use strict';

    const root = document.documentElement;
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    let appearance = readAppearance();

    function readAppearance() {
        let saved;
        try { saved = localStorage.getItem('whale-appearance'); } catch (_) {}
        return ['system', 'light', 'dark'].includes(saved) ? saved : root.dataset.defaultAppearance;
    }

    function applyAppearance() {
        const theme = appearance === 'system' ? (media.matches ? 'dark' : 'light') : appearance;
        root.dataset.appearance = appearance;
        root.dataset.theme = theme;
        document.querySelector('meta[name="theme-color"]').content = theme === 'dark' ? '#0a0a0a' : '#f5f5f5';
        document.querySelectorAll('[data-mode]').forEach(button => {
            const current = button.dataset.mode === appearance;
            button.setAttribute('aria-pressed', String(current));
            if (current) document.getElementById('theme-toggle').setAttribute('aria-label', '外观：' + button.textContent);
        });
        document.querySelectorAll('picture source').forEach(source => {
            source.media = theme === 'dark' ? 'all' : 'not all';
        });
    }
    applyAppearance();
    if (media.addEventListener) media.addEventListener('change', applyAppearance);
    else media.addListener(applyAppearance);
    window.addEventListener('storage', event => {
        if (event.key === 'whale-appearance' || event.key === null) {
            appearance = readAppearance();
            applyAppearance();
        }
    });

    function initAppearance() {
        const control = document.querySelector('.appearance');
        const toggle = document.getElementById('theme-toggle');
        const options = document.getElementById('appearance-options');
        control.hidden = false;
        applyAppearance();
        function show(open) {
            options.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
        }
        toggle.addEventListener('click', () => show(options.hidden));
        control.addEventListener('keydown', event => {
            if (event.key === 'Escape') { show(false); toggle.focus(); }
        });
        document.addEventListener('click', event => { if (!control.contains(event.target)) show(false); });
        control.addEventListener('focusout', event => { if (event.relatedTarget && !control.contains(event.relatedTarget)) show(false); });
        options.querySelectorAll('button').forEach(button => button.addEventListener('click', () => {
            appearance = button.dataset.mode;
            try { localStorage.setItem('whale-appearance', appearance); } catch (_) {}
            applyAppearance();
            show(false);
            toggle.focus();
        }));
    }

    async function detectAndroidClients(controls, buttons) {
        const download = controls.querySelector('.whale-download');
        if (download) download.hidden = false;
        if (!window.isSecureContext || !navigator.getInstalledRelatedApps || !controls.dataset.packages) return;
        // Only a positive match proves anything: browsers limit the number of verified associations.
        try {
            const apps = await navigator.getInstalledRelatedApps();
            const installed = new Set(apps.filter(app => app.platform === 'play').map(app => app.id));
            const packages = JSON.parse(controls.dataset.packages);
            const whale = installed.has(packages.whale);
            const matches = buttons.filter(button => !button.hidden && button.hasAttribute('href')
                && installed.has(packages[button.dataset.client]));
            if (!whale && !matches.length) return;
            if (download) download.hidden = true;
            const group = controls.querySelector('.client-buttons');
            for (const button of matches) button.dataset.installed = 'true';
            group.prepend(...matches);
            document.getElementById('import-hint').textContent = whale
                ? '已检测到 Whale Network，请打开应用登录，节点会自动同步。'
                : '已安装的客户端排在前面，点击即可请求导入。';
        } catch (_) { /* Missing associations or denied access leave all compatible choices intact. */ }
    }

    document.addEventListener('DOMContentLoaded', () => {
        initAppearance();
        const logo = document.querySelector('.brand-logo');
        if (logo) {
            const updateLogo = () => logo.parentElement.classList.toggle('has-custom-logo', logo.complete && logo.naturalWidth > 0);
            logo.addEventListener('load', updateLogo);
            logo.addEventListener('error', () => logo.parentElement.classList.remove('has-custom-logo'));
            updateLogo();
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

        function markCopied(button) {
            const label = button.querySelector('.copy-label');
            const original = input ? '复制链接' : '复制本页地址';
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

        const controls = document.getElementById('import-controls');
        if (controls) {
            const platform = detectPlatform();
            const names = { android: 'Android', ios: 'iOS / iPadOS', windows: 'Windows', macos: 'macOS', linux: 'Linux' };
            document.getElementById('device-label').textContent = names[platform] || '';
            const buttons = Array.from(controls.querySelectorAll('[data-client]'));
            for (const button of buttons) {
                button.hidden = platform !== 'unknown' && !button.dataset.platforms.split(' ').includes(platform);
                button.addEventListener('click', event => {
                    if (!button.hasAttribute('href')) {
                        event.preventDefault();
                        showMessage(button.dataset.unavailable);
                        return;
                    }
                    showMessage('正在请求打开 ' + button.dataset.label + '，未打开可复制链接手动导入。');
                });
            }
            controls.querySelector('.client-buttons').dataset.count = String(buttons.filter(button => !button.hidden).length);
            if (platform === 'android') detectAndroidClients(controls, buttons);
        }

        input?.addEventListener('click', () => { input.select(); });

        document.querySelectorAll('[data-copy]').forEach((button) => {
            button.hidden = false;
            button.addEventListener('click', async () => {
                const value = input ? input.value : window.location.href;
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
                if (!copied && !input) {
                    showMessage('请从浏览器菜单选择「复制链接」或「在浏览器中打开」。');
                    return;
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
                    showMessage(input ? '订阅链接已复制' : '本页地址已复制');
                } else {
                    input.focus();
                    input.select();
                    showMessage('请长按或按 Ctrl/Cmd + C 复制已选中的链接。');
                }
            });
        });
    }, { once: true });
})();
