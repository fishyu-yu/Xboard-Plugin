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
    let clearKeys;
    try { keys = JSON.parse(script.dataset.tokenKeys || '["auth_data"]'); } catch (_) { keys = ['auth_data']; }
    try {
        clearKeys = JSON.parse(script.dataset.clearKeys || '[]');
    } catch (_) {
        clearKeys = ['token', 'auth_data', 'cookie_auth_data', 'userInfo', 'is_admin', 'vuex', 'user', 'auth', 'VUE_NAIVE_ACCESS_TOKEN'];
    }
    const options = { readAuthCookie: script.dataset.readCookie === '1', readWindowAuth: script.dataset.readWindow === '1' };
    const statusUrl = apiBase.replace(/\/$/, '') + '/status';
    const logoutUrl = (() => {
        try {
            const target = new URL('/#/login', location.origin);
            target.searchParams.set('logout', 'true');
            return target.href;
        } catch (_) { return '/?logout=true#/login'; }
    })();
    let currentToken = null;
    let verifiedToken = null;
    let checkedAt = 0;
    let generation = 0;
    let pending = null;
    let stopped = false;
    let timer = null;
    let notice = null;
    let lastStatus = null;
    let kycResponseObserved = false;
    let preKycErrors = new WeakSet();
    let errorObserver = null;
    let logoutConsumed = false;
    let menuStatus = null;
    let menuObserver = null;
    let menuFrame = 0;
    // The guard's status reads are local-only. Do not hammer the 60/min endpoint from every tab.
    const pollInterval = 5000;
    const originalFetch = typeof window.fetch === 'function' ? window.fetch.bind(window) : null;
    if (!originalFetch) return;

    function hashPath() {
        const path = location.hash.slice(1).split('?')[0].replace(/\/+$/, '');
        return path || '/';
    }
    function hashSearch() {
        const hash = location.hash.slice(1);
        const index = hash.indexOf('?');
        return index < 0 ? '' : hash.slice(index + 1);
    }
    function isLogoutRequest() {
        try {
            return new URLSearchParams(location.search).get('logout') === 'true'
                || new URLSearchParams(hashSearch()).get('logout') === 'true';
        } catch (_) { return false; }
    }
    function consumeLogoutQuery() {
        try {
            const target = new URL(location.href);
            target.searchParams.delete('logout');
            let hash = target.hash;
            if (hash.includes('?')) {
                const [path, query] = hash.slice(1).split('?');
                const params = new URLSearchParams(query);
                params.delete('logout');
                hash = '#' + path + (params.toString() ? '?' + params.toString() : '');
            }
            history.replaceState(history.state, '', target.pathname + target.search + hash);
        } catch (_) { /* Navigation still works when history is restricted. */ }
    }
    function handleLogoutRequest() {
        if (!isLogoutRequest()) return false;
        if (!logoutConsumed) {
            logoutConsumed = true;
            try { auth.clear(clearKeys); } catch (_) {}
            clearKycState();
            setMenuStatus(null);
            // Let the theme's own logout handler read the query first, then remove it so a later
            // login in this same SPA cannot be cleared by a stale logout flag.
            window.setTimeout(consumeLogoutQuery, 0);
        }
        return true;
    }
    function isOAuthCallback() {
        const path = hashPath().toLowerCase();
        return /^(\/verify|\/oauth(?:\/.*)?)$/.test(path)
            || new URLSearchParams(location.search).has('verify')
            || new URLSearchParams(hashSearch()).has('verify');
    }
    function isDashboardRoute() { return ['/', '/dashboard'].includes(hashPath().toLowerCase()); }
    function whenBody(callback) {
        if (document.body) { callback(); return; }
        document.addEventListener('DOMContentLoaded', callback, { once: true });
    }
    function clearNotice() {
        if (notice) { notice.remove(); notice = null; }
    }
    function clearKycState() {
        kycResponseObserved = false;
        preKycErrors = new WeakSet();
        lastStatus = null;
        clearNotice();
    }
    function menuCopy(status) {
        if (!status) return null;
        if (status.verified) return { badge: '已认证', state: 'verified', aria: '实名认证，已认证' };
        const state = status.state || 'unverified';
        const labels = {
            pending: '认证中', review: '审核中', declined: '未通过',
            expired: '已过期', abandoned: '已过期', error: '状态异常', unknown: '状态未知',
        };
        const badge = labels[state] || '未认证';
        return { badge, state, aria: '实名认证，' + badge + '，前往认证' };
    }
    function menuIcon() {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('width', '18');
        svg.setAttribute('height', '18');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        const shield = document.createElementNS(ns, 'path');
        shield.setAttribute('d', 'M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6l7-3z');
        const check = document.createElementNS(ns, 'path');
        check.setAttribute('d', 'm9 12 2 2 4-4');
        svg.append(shield, check);
        return svg;
    }
    function removeMenu() {
        for (const item of document.querySelectorAll('[data-realname-menu]')) item.remove();
    }
    function renderMenu() {
        if (stopped || isLogoutRequest()) { removeMenu(); return; }
        const menu = document.querySelector('.portal-menu');
        if (!menu) return;
        const copy = menuCopy(menuStatus);
        const existing = menu.querySelector('[data-realname-menu]');
        if (!copy) { if (existing) existing.remove(); return; }
        const signature = copy.state + '|' + copy.badge;
        if (existing && existing.dataset.realnameSignature === signature) return;
        const item = existing || document.createElement('a');
        if (!existing) {
            item.dataset.realnameMenu = '1';
            item.className = 'realname-menu-item';
            const profile = menu.querySelector('a[href$="/profile"]');
            const preferences = menu.querySelector('.portal-menu-preferences');
            const logoutButton = menu.querySelector('.portal-logout');
            if (profile && profile.parentNode === menu) profile.insertAdjacentElement('afterend', item);
            else menu.insertBefore(item, preferences || logoutButton || null);
        }
        item.dataset.realnameSignature = signature;
        item.href = verifyUrl;
        item.setAttribute('aria-label', copy.aria);
        item.title = copy.aria;
        while (item.firstChild) item.removeChild(item.firstChild);
        const label = document.createElement('span');
        label.textContent = '实名认证';
        const badge = document.createElement('span');
        badge.className = 'realname-menu-badge';
        badge.dataset.state = copy.state;
        badge.textContent = copy.badge;
        item.append(menuIcon(), label, badge);
    }
    function scheduleMenu() {
        if (menuFrame || stopped) return;
        menuFrame = window.requestAnimationFrame(() => {
            menuFrame = 0;
            renderMenu();
        });
    }
    function setMenuStatus(status) {
        menuStatus = status && typeof status === 'object' ? status : null;
        scheduleMenu();
    }
    function startMenuObserver() {
        if (menuObserver) return;
        whenBody(() => {
            menuObserver = new MutationObserver(scheduleMenu);
            menuObserver.observe(document.body, { childList: true, subtree: true });
            scheduleMenu();
        });
    }
    function logout() {
        stopped = true;
        if (timer) { window.clearInterval(timer); timer = null; }
        clearKycState();
        setMenuStatus(null);
        try { auth.clear(clearKeys); } catch (_) { /* The theme logout query still clears its own keys. */ }
        try { window.location.assign(logoutUrl); } catch (_) { window.location.href = logoutUrl; }
    }
    function makeButton(label, className) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.textContent = label;
        return button;
    }
    function kycNoticeCopy(data) {
        const state = data && data.state;
        if (state === 'pending') return { title: '实名认证进行中', text: '请在 Didit 完成证件和人脸验证，然后刷新认证状态。' };
        if (state === 'review') return { title: '实名认证审核中', text: 'Didit 正在审核本次认证，请稍后查看结果。' };
        if (state === 'declined') return { title: '实名认证未通过', text: '请在认证页面查看下一步。' };
        if (state === 'expired' || state === 'abandoned') return { title: '实名认证需要重新开始', text: '本次认证已结束或过期，请前往认证页面。' };
        if (state === 'error') return { title: '暂时无法确认实名认证状态', text: '认证服务暂时不可用。你可以进入认证页面重试，或退出登录。' };
        return { title: '此账户需要实名认证', text: '完成认证后即可查看账户数据、购买和使用订阅。' };
    }
    function showNotice(kind, data) {
        whenBody(() => {
            if (stopped || !tokenNow() || isOAuthCallback() || isLogoutRequest()) return;
            const state = kind === 'unknown' ? 'unknown' : (data && data.state) || 'unverified';
            if (notice && notice.dataset.kind === kind && notice.dataset.state === state) return;
            clearNotice();
            const section = document.createElement('section');
            section.className = 'realname-dashboard-notice';
            section.dataset.kind = kind;
            section.dataset.state = state;
            section.setAttribute('role', kind === 'unknown' ? 'alert' : 'region');
            section.setAttribute('aria-label', kind === 'unknown' ? '账户状态提示' : '实名认证提示');
            const eyebrow = document.createElement('p');
            eyebrow.className = 'realname-dashboard-eyebrow';
            eyebrow.textContent = '实名认证';
            const title = document.createElement('h2');
            const text = document.createElement('p');
            text.className = 'realname-dashboard-copy';
            if (kind === 'unknown') {
                eyebrow.textContent = '账户状态';
                title.textContent = '暂时无法读取账户状态';
                text.textContent = '无法读取当前账户状态，请稍后重试或退出登录。';
            } else {
                const copy = kycNoticeCopy(data);
                title.textContent = copy.title;
                text.textContent = copy.text;
            }
            const actions = document.createElement('div');
            actions.className = 'realname-dashboard-actions';
            if (kind === 'unknown') {
                const retry = makeButton('重新检查', 'realname-dashboard-action realname-dashboard-retry');
                retry.addEventListener('click', () => { clearNotice(); check(true); });
                actions.append(retry);
            } else {
                const link = document.createElement('a');
                link.className = 'realname-dashboard-action realname-dashboard-primary';
                link.href = verifyUrl;
                link.textContent = '前往认证';
                actions.append(link);
            }
            const exit = makeButton('退出登录', 'realname-dashboard-action realname-dashboard-exit');
            exit.addEventListener('click', logout);
            actions.append(exit);
            section.append(eyebrow, title, text, actions);
            document.body.append(section);
            notice = section;
            startErrorObserver();
        });
    }
    function showStatusFailure() {
        setMenuStatus({ verified: false, state: 'unknown' });
        if (!notice || notice.dataset.kind !== 'required') showNotice('unknown');
    }
    function rewriteDashboardErrors() {
        if (stopped || !kycResponseObserved || !isDashboardRoute() || !tokenNow()) return;
        for (const error of document.querySelectorAll('.whale-error')) {
            const span = error.querySelector('span');
            if (!span || span.dataset.realnameCorrected === '1' || preKycErrors.has(error)) continue;
            if (span.textContent.trim() !== '账户信息暂时无法加载，请检查网络后重试。') continue;
            span.textContent = '未完成实名认证，账户数据已隐藏。完成认证后即可查看。';
            span.dataset.realnameCorrected = '1';
        }
    }
    function startErrorObserver() {
        if (errorObserver) return;
        whenBody(() => {
            errorObserver = new MutationObserver(rewriteDashboardErrors);
            errorObserver.observe(document.body, { childList: true, subtree: true, characterData: true });
            rewriteDashboardErrors();
        });
    }
    function tokenNow() { return auth.readToken(keys, options); }
    function observeToken() {
        const token = tokenNow();
        if (token !== currentToken) {
            currentToken = token; verifiedToken = null; checkedAt = 0; generation++;
            pending = null;
            clearKycState();
            setMenuStatus(null);
        }
        return token;
    }
    function markKyc(priorErrors) {
        kycResponseObserved = true;
        // Errors that existed before the actual KYC request must retain their own cause.
        preKycErrors = new WeakSet();
        for (const error of Array.isArray(priorErrors) ? priorErrors : document.querySelectorAll('.whale-error')) {
            preKycErrors.add(error);
        }
        rewriteDashboardErrors();
    }
    function resetKycObservation() {
        kycResponseObserved = false;
        preKycErrors = new WeakSet();
    }
    function isIdentityBootstrap(url) {
        try { return /\/api\/v[0-9]+\/user\/info\/?$/.test(new URL(url, location.origin).pathname); }
        catch (_) { return false; }
    }
    function isKycPayload(payload) {
        return !!payload && (payload.code === 'REALNAME_REQUIRED'
            || payload.data?.real_name_required === true || payload.real_name_required === true);
    }
    function observeRequiredResponse(url, priorErrors) {
        // An identity bootstrap confirms the requirement, but doesn't explain a dashboard data error.
        if (!isIdentityBootstrap(url)) markKyc(priorErrors);
        checkedAt = 0;
        setMenuStatus({ verified: false, state: lastStatus?.state || 'unverified' });
        showNotice('required', lastStatus);
    }
    function handleKycResponse(response, credential, url, priorErrors) {
        if (stopped || !credential || credential !== tokenNow() || isOAuthCallback() || isLogoutRequest()) return;
        response.clone().json().then(payload => {
            if (stopped || credential !== tokenNow() || isOAuthCallback() || isLogoutRequest()) return;
            if (!isKycPayload(payload)) { resetKycObservation(); return; }
            observeRequiredResponse(url, priorErrors);
        }).catch(() => {});
    }
    async function check(force = false) {
        if (stopped) return;
        if (handleLogoutRequest()) return;
        const token = observeToken();
        if (!token || isOAuthCallback()) { clearKycState(); setMenuStatus(null); return; }
        if (!force && token === verifiedToken && Date.now() - checkedAt < 15000) return;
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
                if (handleLogoutRequest()) return;
                if (isOAuthCallback()) return;
                if (response.status === 404) { stopped = true; clearNotice(); setMenuStatus(null); return; }
                if (response.status === 401 || response.status === 403) {
                    // Authentication failure belongs to the theme; never clear someone else's login.
                    clearKycState(); setMenuStatus(null); return;
                }
                if (!response.ok) {
                    showStatusFailure();
                    return;
                }
                const payload = await response.json();
                if (snapshot !== generation || tokenNow() !== token) return;
                if (handleLogoutRequest() || isOAuthCallback()) return;
                const data = payload && payload.data;
                if (!data || typeof data.verified !== 'boolean' || typeof data.required !== 'boolean') {
                    showStatusFailure();
                    return;
                }
                if (data.verified || data.required === false) {
                    verifiedToken = token; checkedAt = Date.now();
                    setMenuStatus(data.verified ? { verified: true, state: 'verified' } : null);
                    clearKycState();
                } else {
                    verifiedToken = null;
                    lastStatus = data;
                    setMenuStatus({ verified: false, state: data.state || 'unverified' });
                    showNotice('required', data);
                }
            } catch (_) {
                if (snapshot === generation && tokenNow() === token) {
                    showStatusFailure();
                }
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
    // Both supported themes use Axios/XHR. Observe only our own KYC response code.
    const xhr = window.XMLHttpRequest && window.XMLHttpRequest.prototype;
    if (xhr) {
        const open = xhr.open;
        const send = xhr.send;
        const setHeader = xhr.setRequestHeader;
        xhr.open = function (method, url) {
            this.__realnameUserRequest = isUserApi(url);
            this.__realnameUrl = typeof url === 'string' ? url : '';
            this.__realnameAuthorization = null;
            return open.apply(this, arguments);
        };
        xhr.setRequestHeader = function (name, value) {
            if (String(name).toLowerCase() === 'authorization') this.__realnameAuthorization = String(value);
            return setHeader.apply(this, arguments);
        };
        xhr.send = function () {
            const credential = this.__realnameAuthorization;
            const priorErrors = this.__realnameUserRequest ? Array.from(document.querySelectorAll('.whale-error')) : [];
            if (this.__realnameUserRequest && credential) {
                this.addEventListener('error', () => {
                    if (credential === tokenNow()) resetKycObservation();
                }, { once: true });
                this.addEventListener('load', function () {
                    if (stopped || ![200, 423].includes(this.status) || credential !== tokenNow() || isOAuthCallback() || isLogoutRequest()) {
                        if (![200, 423].includes(this.status) && credential === tokenNow()) resetKycObservation();
                        return;
                    }
                    try {
                        const data = this.responseType === 'json' ? this.response : JSON.parse(this.responseText);
                        if (!isKycPayload(data)) { resetKycObservation(); return; }
                        observeRequiredResponse(this.__realnameUrl, priorErrors);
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
        const priorErrors = isUserApi(target) ? Array.from(document.querySelectorAll('.whale-error')) : [];
        return originalFetch(input, init).then(response => {
            if (isUserApi(target)) {
                if (![200, 423].includes(response.status)) {
                    if (credential === tokenNow()) resetKycObservation();
                } else handleKycResponse(response, credential, target, priorErrors);
            }
            return response;
        }).catch(error => {
            if (isUserApi(target) && credential === tokenNow()) resetKycObservation();
            throw error;
        });
    };

    window.addEventListener('hashchange', () => check());
    window.addEventListener('storage', event => { if (!event.key || keys.includes(event.key) || event.key === 'token') check(true); });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) { if (timer) { window.clearInterval(timer); timer = null; } }
        else { check(true); startTimer(); }
    });
    function startTimer() {
        if (timer || document.hidden) return;
        // Same-tab login has no storage event; this detects the new credential without logging it.
        timer = window.setInterval(() => check(), pollInterval);
    }
    if (!isLogoutRequest()) { check(true); startTimer(); }
    else handleLogoutRequest();
    startMenuObserver();
}(window, document));
