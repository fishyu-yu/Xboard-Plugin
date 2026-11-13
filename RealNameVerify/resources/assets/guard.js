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
    const allowDashboard = script.dataset.allowDashboard === '1';
    const statusUrl = apiBase.replace(/\/$/, '') + '/status';
    const logoutUrl = (() => {
        try {
            const target = new URL('/#/login', location.origin);
            target.searchParams.set('logout', 'true');
            return target.href;
        } catch (_) { return '/?logout=true#/login'; }
    })();
    const root = document.documentElement;
    let currentToken = null;
    let verifiedToken = null;
    let checkedAt = 0;
    let generation = 0;
    let pending = null;
    let stopped = false;
    let timer = null;
    let block = null;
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
            revealTheme();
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
    function wantsDashboard() { return allowDashboard && isDashboardRoute(); }
    function hideTheme() { root.classList.add('realname-checking'); }
    function revealTheme() {
        root.classList.remove('realname-checking');
        if (block) { block.remove(); block = null; }
    }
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
        clearNotice();
        removeMenu();
        try { auth.clear(clearKeys); } catch (_) { /* The theme logout query still clears its own keys. */ }
        revealTheme();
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
        if (state === 'pending') return { title: '实名认证进行中', text: '请在 Didit 完成证件和人脸验证，完成后返回用户中心刷新状态。认证通过前，仪表盘数据保持隐藏。' };
        if (state === 'review') return { title: '实名认证审核中', text: 'Didit 正在审核本次认证。审核通过前，仪表盘数据保持隐藏。' };
        if (state === 'declined') return { title: '本次实名认证未通过', text: '你可以重新申请认证。重新认证通过前，仪表盘数据保持隐藏。' };
        if (state === 'expired' || state === 'abandoned') return { title: '实名认证需要重新开始', text: '本次认证已结束或过期。重新认证通过前，仪表盘数据保持隐藏。' };
        if (state === 'error') return { title: '暂时无法确认实名认证状态', text: '认证服务暂时不可用。你可以进入认证页面重试，或退出登录。' };
        return { title: '完成实名认证后继续使用', text: '当前账户尚未完成实名认证，仪表盘数据已隐藏。完成证件与人脸核验后即可查看订阅与账户信息。' };
    }
    function showNotice(kind, data) {
        whenBody(() => {
            if (stopped || isLogoutRequest()) return;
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
    function showFailure() {
        whenBody(() => {
            if (stopped || !currentToken || isLogoutRequest()) return;
            if (isOAuthCallback()) { revealTheme(); return; }
            hideTheme();
            if (block) return;
            block = document.createElement('section');
            block.className = 'realname-guard-message';
            block.setAttribute('role', 'alert');
            const title = document.createElement('h1');
            title.textContent = '暂时无法读取账户状态';
            const text = document.createElement('p');
            text.textContent = '无法读取当前账户状态。你可以稍后重试，或退出登录后切换账户。';
            const link = document.createElement('a');
            link.href = verifyUrl; link.textContent = '进入认证页面';
            const exit = document.createElement('a');
            exit.href = logoutUrl; exit.textContent = '退出登录';
            block.append(title, text, link, exit);
            document.body.append(block);
        });
    }
    function rewriteDashboardErrors() {
        if (stopped || !kycResponseObserved || !wantsDashboard() || !tokenNow()) return;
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
    function goToVerify() {
        if (isLogoutRequest() || isOAuthCallback()) { revealTheme(); return; }
        if (wantsDashboard()) { revealTheme(); showNotice('required', lastStatus); return; }
        hideTheme();
        window.location.replace(verifyUrl);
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
    function handleKycResponse(response, credential, url, priorErrors) {
        if ((response.status !== 423 && response.status !== 200) || !credential || credential !== tokenNow() || isOAuthCallback() || isLogoutRequest()) return;
        response.clone().json().then(payload => {
            if (credential !== tokenNow() || isOAuthCallback() || isLogoutRequest()) return;
            if (!isKycPayload(payload)) { resetKycObservation(); return; }
            // The minimal identity bootstrap is how the dashboard knows who is logged in; it is
            // not evidence that a later generic dashboard data error was caused by KYC. Off the
            // dashboard it still proves the account must be redirected (default-theme login).
            if (isIdentityBootstrap(url)) {
                if (wantsDashboard()) { revealTheme(); showNotice('required', lastStatus); }
                else goToVerify();
                return;
            }
            markKyc(priorErrors);
            if (wantsDashboard()) { revealTheme(); showNotice('required', lastStatus); }
            else goToVerify();
        }).catch(() => {});
    }
    async function check(force = false) {
        if (stopped) return;
        if (handleLogoutRequest()) return;
        const token = observeToken();
        if (!token) { revealTheme(); clearNotice(); setMenuStatus(null); return; }
        if (!force && token === verifiedToken && Date.now() - checkedAt < 15000) { revealTheme(); return; }
        if (isOAuthCallback()) { revealTheme(); return; }
        // A recurring local status read must not blank a dashboard already showing a soft notice.
        if (!(wantsDashboard() && notice)) hideTheme();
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
                if (isOAuthCallback()) { revealTheme(); return; }
                if (response.status === 404) { stopped = true; revealTheme(); clearNotice(); removeMenu(); return; }
                if (response.status === 401 || response.status === 403) {
                    // Authentication failure belongs to the theme; never clear someone else's login.
                    revealTheme(); setMenuStatus({ verified: false, state: 'unknown' }); return;
                }
                if (!response.ok) {
                    setMenuStatus({ verified: false, state: 'unknown' });
                    if (wantsDashboard()) {
                        revealTheme();
                        if (!notice || notice.dataset.kind !== 'required') showNotice('unknown');
                    } else showFailure();
                    return;
                }
                const payload = await response.json();
                if (snapshot !== generation || tokenNow() !== token) return;
                if (handleLogoutRequest()) return;
                const data = payload && payload.data;
                if (!data || typeof data.verified !== 'boolean' || typeof data.required !== 'boolean') {
                    setMenuStatus({ verified: false, state: 'unknown' });
                    if (wantsDashboard()) {
                        revealTheme();
                        if (!notice || notice.dataset.kind !== 'required') showNotice('unknown');
                    } else showFailure();
                    return;
                }
                if (data.verified || data.required === false) {
                    verifiedToken = token; checkedAt = Date.now();
                    setMenuStatus(data.verified ? { verified: true, state: 'verified' } : null);
                    clearKycState();
                    revealTheme();
                } else if (wantsDashboard()) {
                    lastStatus = data;
                    setMenuStatus({ verified: false, state: data.state || 'unverified' });
                    revealTheme();
                    showNotice('required', data);
                } else {
                    setMenuStatus({ verified: false, state: data.state || 'unverified' });
                    goToVerify();
                }
            } catch (_) {
                if (snapshot === generation && tokenNow() === token) {
                    setMenuStatus({ verified: false, state: 'unknown' });
                    if (wantsDashboard()) {
                        revealTheme();
                        if (!notice || notice.dataset.kind !== 'required') showNotice('unknown');
                    } else showFailure();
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
                    if (![200, 423].includes(this.status) || credential !== tokenNow() || isOAuthCallback() || isLogoutRequest()) {
                        if (![200, 423].includes(this.status) && credential === tokenNow()) resetKycObservation();
                        return;
                    }
                    try {
                        const data = this.responseType === 'json' ? this.response : JSON.parse(this.responseText);
                        if (!isKycPayload(data)) { resetKycObservation(); return; }
                        if (isIdentityBootstrap(this.__realnameUrl)) {
                            if (wantsDashboard()) { revealTheme(); showNotice('required', lastStatus); }
                            else goToVerify();
                            return;
                        }
                        markKyc(priorErrors);
                        if (wantsDashboard()) { revealTheme(); showNotice('required', lastStatus); }
                        else goToVerify();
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

    if (tokenNow() && !isOAuthCallback() && !isLogoutRequest()) hideTheme();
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
    else {
        handleLogoutRequest();
        revealTheme();
    }
    startMenuObserver();
}(window, document));
