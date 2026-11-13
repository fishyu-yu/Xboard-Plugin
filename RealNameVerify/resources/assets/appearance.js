/* Compatible with Whale-Theme's public appearance preference, independent of its Vue runtime. */
(function (window, document) {
    'use strict';
    const root = document.documentElement;
    const modes = ['system', 'light', 'dark'];
    const labels = { system: '跟随系统', light: '浅色', dark: '深色' };
    const key = 'whale-appearance';
    const configured = root.getAttribute('data-default-appearance');
    const fallback = modes.includes(configured) ? configured : 'system';
    const media = typeof window.matchMedia === 'function' ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    let preference = read();
    let trigger = null;
    let menu = null;
    let options = [];

    function read() {
        try {
            const saved = window.localStorage.getItem(key);
            if (modes.includes(saved)) return saved;
        } catch (_) { /* Appearance remains usable when storage is restricted. */ }
        return fallback;
    }
    function apply() {
        const theme = preference === 'system' ? (media && media.matches ? 'dark' : 'light') : preference;
        root.dataset.theme = theme;
        root.dataset.appearance = preference;
        root.style.colorScheme = theme;
        if (document.body) document.body.classList.toggle('dark-theme', theme === 'dark');
        // This legacy key is only a resolved cache, NEVER a source of the user's preference.
        try { window.localStorage.setItem('theme', theme); } catch (_) {}
        if (trigger) {
            trigger.setAttribute('aria-label', '外观：' + labels[preference]);
            trigger.title = '外观：' + labels[preference];
        }
        for (const option of options) option.setAttribute('aria-checked', String(option.dataset.appearance === preference));
    }
    function closeMenu(restoreFocus) {
        if (!menu || menu.hidden) return;
        menu.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        if (restoreFocus) trigger.focus();
    }
    function openMenu(index) {
        if (!menu) return;
        menu.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        const current = options.findIndex(option => option.dataset.appearance === preference);
        options[index == null ? Math.max(0, current) : index].focus();
    }
    function choose(value) {
        if (!modes.includes(value)) return;
        preference = value;
        try { window.localStorage.setItem(key, value); } catch (_) {}
        apply();
        closeMenu(true);
    }
    function ready() {
        trigger = document.getElementById('theme-toggle');
        menu = document.getElementById('appearance-menu');
        if (trigger && menu) {
            options = Array.from(menu.querySelectorAll('[data-appearance]'));
            trigger.hidden = false;
            trigger.addEventListener('click', () => menu.hidden ? openMenu() : closeMenu(false));
            trigger.addEventListener('keydown', event => {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    openMenu(event.key === 'ArrowDown' ? 0 : options.length - 1);
                }
            });
            for (const option of options) {
                option.tabIndex = -1;
                option.addEventListener('click', () => choose(option.dataset.appearance));
            }
            menu.addEventListener('keydown', event => {
                const index = options.indexOf(document.activeElement);
                let target = null;
                if (event.key === 'ArrowDown') target = (index + 1) % options.length;
                if (event.key === 'ArrowUp') target = (index + options.length - 1) % options.length;
                if (event.key === 'Home') target = 0;
                if (event.key === 'End') target = options.length - 1;
                if (target !== null) { event.preventDefault(); options[target].focus(); }
                if (event.key === 'Escape') { event.preventDefault(); closeMenu(true); }
                if (event.key === 'Tab') closeMenu(true);
            });
            document.addEventListener('click', event => {
                if (!menu.contains(event.target) && !trigger.contains(event.target)) closeMenu(false);
            });
        }
        const image = document.getElementById('brand-logo');
        if (image) {
            const updateLogo = () => image.parentElement.classList.toggle('has-custom-logo', image.complete && image.naturalWidth > 0);
            image.addEventListener('load', updateLogo);
            image.addEventListener('error', () => image.parentElement.classList.remove('has-custom-logo'));
            updateLogo();
        }
        apply();
    }
    apply(); // Runs in the head, before the first page paint.
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, { once: true });
    else ready();
    const systemChanged = () => { if (preference === 'system') apply(); };
    if (media && typeof media.addEventListener === 'function') media.addEventListener('change', systemChanged);
    else if (media && typeof media.addListener === 'function') media.addListener(systemChanged);
    window.addEventListener('storage', event => {
        if (event.key === key || event.key === null) { preference = read(); apply(); }
    });
}(window, document));
