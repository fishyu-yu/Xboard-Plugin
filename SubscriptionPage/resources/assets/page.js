(() => {
    'use strict';

    const root = document.documentElement;
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const byId = id => document.getElementById(id);
    let appearance = readAppearance();
    let toastTimer;

    function readAppearance() {
        let saved;
        try { saved = localStorage.getItem('whale-appearance'); } catch (_) {}
        return ['system', 'light', 'dark'].includes(saved) ? saved : root.dataset.defaultAppearance;
    }

    function applyAppearance() {
        const theme = appearance === 'system' ? (media.matches ? 'dark' : 'light') : appearance;
        root.dataset.appearance = appearance;
        root.dataset.theme = theme;
        document.querySelector('meta[name="theme-color"]').content = theme === 'dark' ? '#0b0b0b' : '#f9f9f7';
        document.querySelectorAll('[data-mode]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.mode === appearance));
        });
        document.querySelectorAll('picture source').forEach(source => {
            source.media = theme === 'dark' ? 'all' : 'not all';
        });
    }

    function initHeader() {
        applyAppearance();
        if (media.addEventListener) media.addEventListener('change', applyAppearance);
        else media.addListener(applyAppearance);
        window.addEventListener('storage', event => {
            if (event.key === 'whale-appearance' || event.key === null) {
                appearance = readAppearance();
                applyAppearance();
            }
        });
        const control = document.querySelector('.appearance');
        control.hidden = false;
        control.querySelectorAll('[data-mode]').forEach(button => button.addEventListener('click', () => {
            appearance = button.dataset.mode;
            try { localStorage.setItem('whale-appearance', appearance); } catch (_) {}
            applyAppearance();
        }));
        const logo = document.querySelector('.brand-logo');
        if (logo) {
            const update = () => logo.parentElement.classList.toggle('has-custom-logo', logo.complete && logo.naturalWidth > 0);
            logo.addEventListener('load', update);
            logo.addEventListener('error', update);
            update();
        }
    }

    function notify(message) {
        const toast = document.querySelector('.toast');
        clearTimeout(toastTimer);
        toast.textContent = message;
        toast.classList.add('visible');
        toastTimer = setTimeout(() => toast.classList.remove('visible'), 3400);
    }

    function initCopy() {
        const input = byId('subscription-url');
        const reveal = byId('reveal-link');
        const button = document.querySelector('[data-copy]');
        const label = button.querySelector('.copy-label');
        const original = label.textContent;
        let resetTimer;

        function setVisible(visible) {
            input.closest('.address').classList.toggle('is-revealed', visible);
            reveal.title = visible ? '隐藏订阅链接' : '显示订阅链接';
            reveal.setAttribute('aria-label', reveal.title);
        }
        function selectLink() {
            setVisible(true);
            input.focus();
            input.select();
            input.setSelectionRange(0, input.value.length);
        }
        if (input) {
            reveal.hidden = false;
            reveal.addEventListener('click', () => {
                if (input.closest('.address').classList.contains('is-revealed')) setVisible(false);
                else selectLink();
            });
            input.addEventListener('click', () => input.select());
            input.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    setVisible(false);
                    reveal.focus();
                }
            });
        }

        function reset() {
            button.classList.remove('is-copied');
            label.textContent = original;
        }
        button.hidden = false;
        button.addEventListener('click', async () => {
            clearTimeout(resetTimer);
            reset();
            const value = input ? input.value : window.location.href;
            let copied = false;
            try {
                if (window.isSecureContext && navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(value);
                    copied = true;
                }
            } catch (_) { /* Clipboard permission may be denied even on HTTPS. */ }
            if (!copied && input) {
                const wasVisible = input.closest('.address').classList.contains('is-revealed');
                selectLink();
                try { copied = document.execCommand('copy'); } catch (_) {}
                if (copied) {
                    setVisible(wasVisible);
                    button.focus();
                } else {
                    selectLink();
                }
            }
            if (copied) {
                button.classList.add('is-copied');
                label.textContent = '已复制';
                resetTimer = setTimeout(reset, 1800);
                notify(input ? '订阅链接已复制' : '本页地址已复制');
            } else {
                notify(input ? '请长按或按 Ctrl/Cmd + C 复制已选中的链接。' : '请从浏览器菜单选择「复制链接」或「在浏览器中打开」。');
            }
        });
    }

    function initQr() {
        const dialog = byId('qr-dialog');
        if (!dialog) return;
        const figure = document.querySelector('.qr-code');
        if (typeof dialog.showModal !== 'function') {
            figure.classList.add('inline');
            return;
        }
        const button = byId('show-qr');
        dialog.append(figure);
        button.hidden = false;
        button.addEventListener('click', () => dialog.showModal());
        byId('close-qr').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => button.focus());
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
        });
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
            const matches = buttons.filter(button => button.hasAttribute('href') && packages[button.dataset.client]
                && installed.has(packages[button.dataset.client]));
            if (!whale && !matches.length) return;
            if (download) download.hidden = true;
            for (const button of matches) button.dataset.installed = 'true';
            byId('client-list').prepend(...matches);
            byId('import-hint').textContent = whale
                ? '已检测到 Whale Network，请打开应用登录，节点会自动同步。'
                : '已安装的客户端排在前面，点击即可请求导入。';
        } catch (_) { /* Keep manual choices when associations are unavailable. */ }
    }

    function initClients(controls) {
        const platform = detectPlatform();
        const names = { android: 'Android', ios: 'iOS / iPadOS', windows: 'Windows', macos: 'macOS', linux: 'Linux' };
        const device = byId('device-label');
        const all = byId('all-clients');
        const buttons = Array.from(controls.querySelectorAll('[data-client]'));
        function filter(showAll) {
            for (const button of buttons) {
                button.hidden = !showAll && !button.dataset.platforms.split(' ').includes(platform);
            }
            device.setAttribute('aria-pressed', String(!showAll));
            all.setAttribute('aria-pressed', String(showAll));
            byId('client-list').dataset.count = String(buttons.filter(button => !button.hidden).length);
            controls.querySelector('.platforms').dataset.selected = showAll ? 'all' : 'device';
        }
        if (names[platform]) {
            device.textContent = names[platform];
            controls.querySelector('.platforms').hidden = false;
            device.addEventListener('click', () => filter(false));
            all.addEventListener('click', () => filter(true));
            filter(false);
        }
        for (const button of buttons) {
            button.addEventListener('click', () => {
                notify(button.dataset.unavailable || '正在请求打开 ' + button.dataset.label + '，未打开可复制链接手动导入。');
            });
        }
        if (platform === 'android') detectAndroidClients(controls, buttons);
    }

    // Set the theme and mask before the parser reaches any subscription credentials.
    applyAppearance();
    root.classList.add('js');
    document.addEventListener('DOMContentLoaded', () => {
        initHeader();
        initCopy();
        initQr();
        const controls = byId('import-controls');
        if (controls) initClients(controls);
    }, { once: true });
})();
