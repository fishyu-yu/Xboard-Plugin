/* Shared authentication adapter for Xboard's default Vue theme and Whale-Network. */
(function (window) {
    'use strict';
    if (window.RealNameVerifyAuth) return;
    const own = (object, key) => Object.prototype.hasOwnProperty.call(object, key);

    function tokenText(value) {
        if (typeof value !== 'string') return null;
        const text = value.trim();
        if (!text || text.length > 8192 || /^(null|undefined|false)$/i.test(text) || /[\x00-\x1f\x7f]/.test(text)) return null;
        return /^(?:Bearer )?[A-Za-z0-9._~+\/|=-]{8,8000}$/i.test(text) ? text : null;
    }

    function tokenFromValue(value, depth = 0) {
        if (depth > 3 || value == null) return null;
        if (typeof value === 'string') {
            const trimmed = value.trim();
            if (trimmed.startsWith('{') || trimmed.startsWith('"') || trimmed.startsWith('[')) {
                try { return tokenFromValue(JSON.parse(trimmed), depth + 1); } catch (_) { return null; }
            }
            return tokenText(trimmed);
        }
        if (typeof value !== 'object' || Array.isArray(value)) return null;
        if (own(value, 'expire')) {
            // VUE_NAIVE_ACCESS_TOKEN.expire is an ABSOLUTE Unix-millisecond time.
            const expiry = Number(value.expire);
            if (!Number.isFinite(expiry) || expiry < 0 || (expiry > 0 && expiry <= Date.now())) return null;
        }
        if (own(value, 'auth_data')) return tokenFromValue(value.auth_data, depth + 1);
        if (own(value, 'value')) return tokenFromValue(value.value, depth + 1);
        return null;
    }

    function storage(kind) {
        try { return window[kind]; } catch (_) { return null; }
    }

    function fromStorage(key) {
        for (const kind of ['localStorage', 'sessionStorage']) {
            try {
                const token = tokenFromValue(storage(kind)?.getItem(key));
                if (token) return token;
            } catch (_) { /* Restricted storage is not a reason to trust a guessed identity. */ }
        }
        return null;
    }

    function cookieToken() {
        try {
            const item = window.document.cookie.split(';').find(part => part.trim().startsWith('auth_data='));
            if (!item) return null;
            return tokenFromValue(decodeURIComponent(item.trim().slice('auth_data='.length)));
        } catch (_) { return null; }
    }

    function readToken(keys, options = {}) {
        const allowed = Array.isArray(keys) ? keys.filter(key => typeof key === 'string' && key !== 'token' && /^[A-Za-z0-9_.:-]{1,80}$/.test(key)) : [];
        // Never use Xboard's localStorage.token: it is a subscription credential, not API auth.
        for (const key of allowed) {
            if (key === 'cookie_auth_data' && (options.readAuthCookie || options.readWindowAuth)) continue;
            const token = fromStorage(key);
            if (token) return token;
        }
        if (options.readAuthCookie) {
            const token = cookieToken();
            if (token) return token;
        }
        if (options.readWindowAuth) {
            const token = tokenFromValue(window.authDataInStorage);
            if (token) return token;
        }
        if (allowed.includes('cookie_auth_data')) return fromStorage('cookie_auth_data');
        return null;
    }

    function sameOriginUrl(value) {
        try {
            if (typeof value !== 'string' || /[\x00-\x20\x7f\\]/.test(value)) return null;
            const url = new URL(value, window.location.origin);
            const localPreview = url.protocol === 'http:' && ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname);
            return (url.protocol === 'https:' || localPreview) && url.origin === window.location.origin && !url.username && !url.password ? url.href : null;
        } catch (_) { return null; }
    }

    function safeDiditUrl(value) {
        try {
            if (typeof value !== 'string' || /[\x00-\x20\x7f\\]/.test(value)) return null;
            const url = new URL(value);
            const host = url.hostname.toLowerCase();
            return url.protocol === 'https:' && !url.username && !url.password && (!url.port || url.port === '443')
                && (host === 'didit.me' || host.endsWith('.didit.me')) ? url.href : null;
        } catch (_) { return null; }
    }

    function clear(keys) {
        for (const key of Array.isArray(keys) ? keys : []) {
            if (typeof key !== 'string' || !/^[A-Za-z0-9_.:-]{1,80}$/.test(key)) continue;
            for (const kind of ['localStorage', 'sessionStorage']) {
                try { storage(kind)?.removeItem(key); } catch (_) { /* Keep other preferences intact. */ }
            }
        }
        for (const name of ['auth_data', 'token']) {
            const expired = name + '=; Max-Age=0; Path=/; SameSite=Lax';
            try { window.document.cookie = expired; } catch (_) {}
            // Whale writes Domain=location.hostname, which is a different cookie from host-only.
            const host = window.location.hostname;
            if (typeof host === 'string' && /^[A-Za-z0-9.-]+$/.test(host)) {
                try { window.document.cookie = expired + '; Domain=' + host; } catch (_) {}
                try { window.document.cookie = expired + '; Domain=.' + host; } catch (_) {}
            }
        }
        window.authDataInStorage = null;
        window.isUserLoggedIn = undefined;
    }

    window.RealNameVerifyAuth = Object.freeze({ readToken, tokenFromValue, sameOriginUrl, safeDiditUrl, clear });
}(window));
