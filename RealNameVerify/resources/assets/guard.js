/* Page guidance only. The server middleware and order hook enforce access independently. */
(function (window, document) {
    'use strict';
    const script = document.currentScript;
    const auth = window.RealNameVerifyAuth;
    if (!script || !auth || window.__realNameGuardLoaded) return;
    window.__realNameGuardLoaded = true;
    const apiBase = auth.sameOriginUrl(script.dataset.apiBase || '/api/v1/real-name-verify');
    const verifyUrl = auth.sameOriginUrl(script.dataset.verifyUrl || '/real-name-verify');
    if (!apiBase || !verifyUrl || location.pathname !== '/' || new URL(verifyUrl).pathname === location.pathname) return;
    let keys;
    try { keys = JSON.parse(script.dataset.tokenKeys || '["auth_data"]'); } catch (_) { keys = ['auth_data']; }
    const options = { readAuthCookie: script.dataset.readCookie === '1', readWindowAuth: script.dataset.readWindow === '1' };
    const statusUrl = apiBase.replace(/\/$/, '') + '/status';
    const root = document.documentElement;
    let currentToken = null;
    let verifiedToken = null;
    let checkedAt = 0;
    let generation = 0;
    let pending = null;
    let stopped = false;
    let timer = null;
    let block = null;
    const originalFetch = typeof window.fetch === 'function' ? window.fetch.bind(window) : null;
    if (!originalFetch) return;

    function hideTheme() { root.classList.add('realname-checking'); }
    function revealTheme() {
        root.classList.remove('realname-checking');
        if (block) { block.remove(); block = null; }
    }
    function goToVerify() {
        if (isOAuthCallback()) { revealTheme(); return; }
        hideTheme();
        window.location.replace(verifyUrl);
    }
    function isOAuthCallback() {
        // Let the existing OAuth callback consume its one-time credential first. Login/register
        // pages with an acquired panel token MUST be checked even before a router commits a hash.
        const path = location.hash.slice(1).split('?')[0].replace(/\/+$/, '').toLowerCase();
        return /^(\/verify|\/oauth(?:\/.*)?)$/.test(path)
            || new URLSearchParams(location.search).has('verify');
    }
    function showFailure() {
        if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', showFailure, { once: true }); return; }
        if (stopped || !currentToken) return;
        if (isOAuthCallback()) { revealTheme(); return; }
        hideTheme();
        if (block) return;
        block = document.createElement('section');
        block.className = 'realname-guard-message';
        block.setAttribute('role', 'alert');
        const title = document.createElement('h1');
        title.textContent = '需要确认实名认证状态';
        const text = document.createElement('p');
        text.textContent = '暂时无法确认认证状态。你可以进入认证页面重试，或返回登录页面切换账户。';
        const link = document.createElement('a');
        link.href = verifyUrl; link.textContent = '进入认证页面';
        const login = document.createElement('a');
        login.href = '/#/login'; login.textContent = '返回登录页面';
        block.append(title, text, link, login);
        document.body.append(block);
    }
    function tokenNow() { return auth.readToken(keys, options); }
    function observeToken() {
        const token = tokenNow();
        if (token !== currentToken) {
            currentToken = token; verifiedToken = null; checkedAt = 0; generation++;
            pending = null;
        }
        return token;
    }
    async function check(force = false) {
        if (stopped) return;
        const token = observeToken();
        if (!token) { revealTheme(); return; }
        if (!force && token === verifiedToken && Date.now() - checkedAt < 15000) { revealTheme(); return; }
        if (isOAuthCallback()) { revealTheme(); return; }
        hideTheme();
        if (pending) return pending;
        const snapshot = generation;
        pending = (async () => {
            const controller = new AbortController();
            const timeout = window.setTimeout(() => controller.abort(), 8000);
            try {
                const response = await originalFetch(statusUrl, {
                    method: 'GET', headers: { Accept: 'application/json', Authorization: token },
                    credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
                });
                if (snapshot !== generation || tokenNow() !== token) return;
                if (isOAuthCallback()) { revealTheme(); return; }
                if (response.status === 404) { stopped = true; revealTheme(); return; }
                if (response.status === 401 || response.status === 403) {
                    // Authentication failure belongs to the theme; never clear someone else's login.
                    revealTheme(); return;
                }
                if (!response.ok) { showFailure(); return; }
                const payload = await response.json();
                if (snapshot !== generation || tokenNow() !== token) return;
                const data = payload && payload.data;
                if (!data || typeof data.verified !== 'boolean' || typeof data.required !== 'boolean') { showFailure(); return; }
                if (data.verified || data.required === false) {
                    verifiedToken = token; checkedAt = Date.now(); revealTheme();
                } else goToVerify();
            } catch (_) {
                if (snapshot === generation && tokenNow() === token) showFailure();
            } finally {
                window.clearTimeout(timeout);
                if (snapshot === generation) pending = null;
            }
        })();
        return pending;
    }

    function isUserApi(url) {
        try {
            const parsed = new URL(url, location.origin);
            return parsed.origin === location.origin && /^\/api\/v[0-9]+\/user(?:\/|$)/.test(parsed.pathname);
        } catch (_) { return false; }
    }
    function responseIndicatesKyc(response, credential) {
        if ((response.status !== 423 && response.status !== 200) || !credential || credential !== tokenNow() || isOAuthCallback()) return;
        response.clone().json().then(payload => {
            if (credential === tokenNow() && !isOAuthCallback()
                && payload && (payload.code === 'REALNAME_REQUIRED' || payload.data?.real_name_required === true)) goToVerify();
        }).catch(() => {});
    }
    // Both supported themes use Axios/XHR. Observe only our own KYC response code.
    const xhr = window.XMLHttpRequest && window.XMLHttpRequest.prototype;
    if (xhr) {
        const open = xhr.open;
        const send = xhr.send;
        const setHeader = xhr.setRequestHeader;
        xhr.open = function (method, url) {
            this.__realnameUserRequest = isUserApi(url);
            this.__realnameAuthorization = null;
            return open.apply(this, arguments);
        };
        xhr.setRequestHeader = function (name, value) {
            if (String(name).toLowerCase() === 'authorization') this.__realnameAuthorization = String(value);
            return setHeader.apply(this, arguments);
        };
        xhr.send = function () {
            const credential = this.__realnameAuthorization;
            if (this.__realnameUserRequest && credential) {
                this.addEventListener('load', function () {
                    if (![200, 423].includes(this.status) || credential !== tokenNow() || isOAuthCallback()) return;
                    try {
                        const data = this.responseType === 'json' ? this.response : JSON.parse(this.responseText);
                        if (data && (data.code === 'REALNAME_REQUIRED' || data.data?.real_name_required === true)) goToVerify();
                    } catch (_) {}
                }, { once: true });
            }
            return send.apply(this, arguments);
        };
    }
    window.fetch = function (input, init) {
        const target = typeof input === 'string' || input instanceof URL ? String(input) : input && input.url;
        let credential = null;
        try { credential = new Headers(init?.headers || input?.headers).get('Authorization'); } catch (_) {}
        return originalFetch(input, init).then(response => {
            if (isUserApi(target)) responseIndicatesKyc(response, credential);
            return response;
        });
    };

    if (tokenNow() && !isOAuthCallback()) hideTheme();
    window.addEventListener('hashchange', () => check());
    window.addEventListener('storage', event => { if (!event.key || keys.includes(event.key) || event.key === 'token') check(true); });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { if (timer) window.clearInterval(timer); timer = null; }
        else { check(true); startTimer(); }
    });
    function startTimer() {
        if (timer || document.hidden) return;
        // Same-tab login has no storage event; this detects the new credential without logging it.
        timer = window.setInterval(() => check(), 1500);
    }
    check(true);
    startTimer();
}(window, document));
