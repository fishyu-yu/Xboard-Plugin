(function () {
    'use strict';

    // Callback parameters are never evidence of approval, and are not forwarded to Didit.
    try {
        window.history.replaceState(window.history.state, '', window.location.origin + window.location.pathname);
    } catch (_) {
        // A restrictive browser may deny history access; API state remains the only truth.
    }

    const byId = function (id) { return document.getElementById(id); };
    const ui = {
        card: byId('verification-card'),
        guide: document.querySelector('.verification-guide'),
        pageTitle: byId('page-title'),
        steps: byId('guide-steps'),
        primaryIcon: byId('primary-icon'),
        badge: byId('state-badge'),
        successIcon: byId('success-icon'),
        heading: byId('state-heading'),
        description: byId('state-description'),
        serviceMessage: byId('service-message'),
        notice: byId('notice'),
        noticeMessage: byId('notice-message'),
        diagnostic: byId('diagnostic-info'),
        preparation: byId('preparation'),
        attempts: byId('attempt-details'),
        attemptsRemaining: byId('attempts-remaining'),
        retryRow: byId('retry-row'),
        retryTime: byId('retry-time'),
        availability: byId('availability-note'),
        consentBlock: byId('consent-block'),
        consent: byId('verification-consent'),
        primary: byId('primary-action'),
        primaryLabel: byId('primary-label'),
        refresh: byId('refresh-action'),
        login: byId('login-action'),
        switchAccount: byId('switch-account'),
        switchAccountLabel: byId('switch-account-label'),
        footerLogout: byId('footer-logout'),
        privacy: byId('privacy-link'),
        live: byId('live-status')
    };
    const states = new Set(['unverified', 'pending', 'review', 'approved', 'declined', 'abandoned', 'expired', 'error']);
    const newSessionStates = new Set(['unverified', 'declined', 'abandoned', 'expired', 'error']);
    const pollInterval = 10000;
    // Leave time for the server's bounded 15-second provider call to return its diagnosis.
    const requestTimeout = 25000;
    let config = null;
    let authToken = '';
    let current = null;
    let retryAt = null;
    let screen = 'loading';
    let authExpired = false;
    let busy = '';
    let primaryAction = '';
    let noticeMessage = '';
    let diagnosticMessage = '';
    let failedAction = '';
    let pollTimer = null;
    let activeController = null;
    let requestSequence = 0;
    let leaving = false;
    let disposed = false;

    class RequestError extends Error {
        constructor(kind, message, diagnostic = '') {
            super(message);
            this.name = 'RequestError';
            this.kind = kind;
            this.diagnostic = diagnostic;
        }
    }

    function setText(element, text) {
        if (element.textContent !== text) element.textContent = text;
    }

    const auth = window.RealNameVerifyAuth;

    // Keep URL objects for path handling, but delegate all trust decisions to the shared adapter.
    function sameOriginUrl(value) {
        const safe = auth.sameOriginUrl(value);
        return safe ? new URL(safe) : null;
    }

    function diditUrl(value) {
        const safe = auth.safeDiditUrl(value);
        return safe ? new URL(safe) : null;
    }

    function privacyUrl(value) {
        if (typeof value !== 'string' || value.length > 4096) return null;
        try {
            const url = new URL(value);
            return url.protocol === 'https:' && !url.username && !url.password ? url : null;
        } catch (_) {
            return null;
        }
    }

    function readConfig() {
        let boot;
        try {
            boot = JSON.parse(byId('realname-boot').textContent);
        } catch (_) {
            throw new RequestError('configuration', '认证页配置无法读取，请联系本站管理员。');
        }
        if (!boot || typeof boot !== 'object' || Array.isArray(boot) || !auth ||
            !['readToken', 'sameOriginUrl', 'safeDiditUrl', 'clear'].every(function (name) { return typeof auth[name] === 'function'; })) {
            throw new RequestError('configuration', '认证页配置无法读取，请联系本站管理员。');
        }
        const api = sameOriginUrl(boot.apiBase);
        const panel = sameOriginUrl(boot.panelUrl);
        const login = sameOriginUrl(boot.loginUrl);
        if (!api || api.search || api.hash || !panel || !login) {
            throw new RequestError('configuration', '认证页地址配置不正确，请联系本站管理员。');
        }
        return {
            apiBase: api.origin + api.pathname.replace(/\/+$/, ''),
            panelUrl: panel.href,
            loginUrl: login.href,
            privacyUrl: privacyUrl(boot.privacyUrl),
            tokenKeys: Array.isArray(boot.tokenKeys) ? boot.tokenKeys : ['auth_data', 'VUE_NAIVE_ACCESS_TOKEN', 'cookie_auth_data'],
            clearKeys: Array.isArray(boot.clearKeys) ? boot.clearKeys : [],
            readAuthCookie: boot.readAuthCookie === true,
            readWindowAuth: boot.readWindowAuth === true
        };
    }

    function readToken() {
        return auth.readToken(config.tokenKeys, {
            readAuthCookie: config.readAuthCookie,
            readWindowAuth: config.readWindowAuth
        }) || '';
    }

    // The theme clears all of its own keys when this query reaches the login route.
    function logoutTarget() {
        const target = new URL(config.loginUrl);
        target.searchParams.set('logout', 'true');
        return target.href;
    }

    function exitToLogin() {
        if (disposed || leaving || busy || !config) return;
        stopPolling();
        requestSequence += 1;
        busy = 'logout';
        render();
        try { auth.clear(config.clearKeys); } catch (_) { /* The theme logout query remains the fallback. */ }
        authToken = '';
        current = null;
        retryAt = null;
        screen = 'login';
        authExpired = false;
        noticeMessage = '';
        diagnosticMessage = '';
        failedAction = '';
        ui.consent.checked = false;
        busy = '';
        leaveFor(logoutTarget(), false);
    }

    function safeMessage(value, fallback) {
        if (typeof value !== 'string') return fallback;
        const message = value.replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/g, '').trim();
        if (!message || message.length > 300 || (authToken && message.includes(authToken))) return fallback;
        return message;
    }

    function diagnosticText(payload) {
        if (!payload || typeof payload.code !== 'string' || !/^REALNAME_[A-Z0-9_]{1,72}$/.test(payload.code)) return '';
        const detail = payload.diagnostics;
        if (!detail || typeof detail !== 'object' || Array.isArray(detail)) return payload.code;
        const operations = { create_session: '新建认证会话', retrieve_decision: '刷新认证结果', encrypt_session: '本地加密保存' };
        const parts = [];
        if (typeof payload.plugin_version === 'string' && /^\d+\.\d+\.\d+$/.test(payload.plugin_version)) parts.push('插件 v' + payload.plugin_version);
        if (typeof detail.operation === 'string' && Object.prototype.hasOwnProperty.call(operations, detail.operation)) parts.push(operations[detail.operation]);
        parts.push(payload.code);
        if (Number.isInteger(detail.provider_http_status) && detail.provider_http_status >= 100 && detail.provider_http_status <= 599) parts.push('Didit HTTP ' + detail.provider_http_status);
        if (Number.isInteger(detail.curl_errno) && [5, 6, 7, 28, 35, 51, 52, 55, 56, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91].includes(detail.curl_errno)) parts.push('cURL ' + detail.curl_errno);
        if (detail.api_version === 'v3') parts.push('API v3');
        return parts.join('；');
    }

    function normalizeData(data) {
        if (!data || typeof data !== 'object' || Array.isArray(data) ||
            typeof data.required !== 'boolean' || typeof data.verified !== 'boolean' || !states.has(data.state) ||
            typeof data.can_start !== 'boolean' || typeof data.can_resume !== 'boolean' ||
            !Number.isSafeInteger(data.attempts_remaining) || data.attempts_remaining < 0 ||
            (data.retry_after !== null && (!Number.isSafeInteger(data.retry_after) || data.retry_after < 0)) ||
            (data.verification_url !== null && typeof data.verification_url !== 'string') ||
            (data.state === 'approved' && data.required && !data.verified)) {
            throw new RequestError('response', '本站返回的认证状态不完整，请重新读取。');
        }
        return {
            required: data.required,
            verified: data.verified,
            state: data.state,
            can_start: data.can_start,
            can_resume: data.can_resume,
            verification_url: data.verification_url,
            attempts_remaining: data.attempts_remaining,
            retry_after: data.retry_after,
            message: safeMessage(data.message, '')
        };
    }

    async function requestJSON(address, method, body, token) {
        // The shared adapter checks every credential-bearing destination before fetch.
        const url = sameOriginUrl(address);
        if (!url) throw new RequestError('configuration', '请求地址未通过安全检查，请联系本站管理员。');
        if (!token) throw new RequestError('auth', '请先登录，再读取认证状态。');
        const controller = new AbortController();
        activeController = controller;
        let timedOut = false;
        const timeout = window.setTimeout(function () {
            timedOut = true;
            controller.abort();
        }, requestTimeout);
        try {
            const headers = { Accept: 'application/json', Authorization: token };
            if (body !== undefined) headers['Content-Type'] = 'application/json';
            const response = await window.fetch(url.href, {
                method: method,
                headers: headers,
                body: body === undefined ? undefined : JSON.stringify(body),
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                referrerPolicy: 'no-referrer',
                signal: controller.signal
            });
            let payload = null;
            try {
                payload = await response.json();
            } catch (error) {
                if (controller.signal.aborted) throw error;
                // Handle non-JSON errors by HTTP status instead of exposing response bodies.
            }
            if (!response.ok) {
                const code = payload && typeof payload.code === 'string' ? payload.code : '';
                if (response.status === 404 && code === 'REALNAME_DISABLED') {
                    throw new RequestError('disabled', safeMessage(payload.message, '实名认证功能当前未启用，可以返回用户中心。'));
                }
                const needsLogin = response.status === 401 || (response.status === 403 && code !== 'REALNAME_REQUIRED') || code === 'AUTH_REQUIRED';
                const fallback = needsLogin ? '登录状态已失效，请重新登录后继续。' : '暂时无法完成请求，请稍后重试。';
                throw new RequestError(needsLogin ? 'auth' : 'http', safeMessage(payload && payload.message, fallback), diagnosticText(payload));
            }
            return normalizeData(payload && payload.data);
        } catch (error) {
            if (error instanceof RequestError) throw error;
            if (controller.signal.aborted) {
                throw new RequestError(timedOut ? 'timeout' : 'cancelled', timedOut ? '请求超时，请检查网络后重试。' : '请求已停止。');
            }
            throw new RequestError('network', '网络连接失败，请检查网络后重试。');
        } finally {
            window.clearTimeout(timeout);
            if (activeController === controller) activeController = null;
        }
    }

    function statusView() {
        if (current.verified) return { badge: '已完成', title: '实名认证已完成', description: '当前账户已通过实名认证，可以前往用户中心继续使用。', success: true };
        if (!current.required) return { badge: '无需认证', title: '当前账户无需认证', description: '你可以直接前往用户中心使用账户服务。' };
        const copy = {
            unverified: { badge: '待认证', title: '完成实名认证，继续使用', description: '认证通过后，即可购买套餐和使用订阅。' },
            pending: { badge: '进行中', title: '认证尚未完成', description: '请继续在 Didit 完成证件与人脸验证。完成后返回此页刷新状态。' },
            review: { badge: '审核中', title: '认证正在审核', description: 'Didit 正在审核本次认证。你可以稍后刷新状态，确认审核结果。' },
            declined: { badge: '未通过', title: '本次认证未通过', description: '请确认使用本人有效证件，并按 Didit 的拍摄要求操作。若仍有申请次数，可以重新申请。' },
            abandoned: { badge: '已结束', title: '本次认证已结束', description: '上次认证未完成。若仍有申请次数，可以重新开始。' },
            expired: { badge: '已过期', title: '本次认证已过期', description: '上次认证会话已过期。若仍有申请次数，可以重新开始。' },
            error: { badge: '暂不可用', title: '认证暂时不可用', description: '本次认证遇到问题。可以刷新状态，或在允许时重新申请。' }
        };
        return copy[current.state];
    }

    function view() {
        if (screen === 'loading') return { badge: '读取中', title: '正在读取认证状态', description: '正在连接本站，确认当前账户的认证要求。' };
        if (screen === 'login') return {
            badge: '需登录',
            title: authExpired ? '请重新登录' : '登录后查看认证状态',
            description: authExpired ? '当前登录状态已失效。重新登录后，再回来继续实名认证。' : '在 App 内请返回认证页继续。使用网页版时，请先登录。'
        };
        if (screen === 'error') {
            if (failedAction === 'session') return { badge: '暂不可用', title: '暂时无法新建认证会话', description: '本次创建流程未完成，请根据下方原因排查。重试读取状态不会再次创建会话。' };
            if (failedAction === 'refresh') return { badge: '暂不可用', title: '暂时无法刷新认证结果', description: '未能确认最新认证结果。可以先重试读取本站状态，再根据下方原因处理。' };
            return { badge: '暂不可用', title: '暂时无法读取认证状态', description: '请重试读取状态，或返回登录检查当前账户。' };
        }
        if (screen === 'disabled') return { badge: '未启用', title: '当前无需进行实名认证', description: '实名认证功能当前未启用，请返回用户中心继续使用。' };
        return statusView();
    }

    function isWaiting() {
        return retryAt !== null && Date.now() / 1000 < retryAt;
    }

    function retryText() {
        const date = new Date(retryAt * 1000);
        if (Number.isNaN(date.getTime())) return '请刷新状态确认';
        const localTime = date.toLocaleString('zh-CN', {
            year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
        });
        const seconds = Math.max(0, Math.ceil(retryAt - Date.now() / 1000));
        if (seconds === 0) return localTime + '（已到重试时间，请刷新）';
        let wait;
        if (seconds < 60) wait = seconds + ' 秒';
        else if (seconds < 3600) wait = Math.ceil(seconds / 60) + ' 分钟';
        else if (seconds < 86400) wait = Math.ceil(seconds / 3600) + ' 小时';
        else wait = Math.ceil(seconds / 86400) + ' 天';
        return localTime + '（还需约 ' + wait + '）';
    }

    function canOfferNewSession() {
        return screen === 'status' && current.required && !current.verified && newSessionStates.has(current.state) &&
            !current.can_resume && current.can_start && current.attempts_remaining > 0 &&
            (current.verification_url === null || Boolean(diditUrl(current.verification_url)));
    }

    function render() {
        const model = view();
        const hasStatus = screen === 'status';
        const restricted = hasStatus && current.required && !current.verified;
        const offerNew = canOfferNewSession();
        const resumeUrl = restricted && current.can_resume ? diditUrl(current.verification_url) : null;
        let label = '';
        primaryAction = '';
        if (screen === 'loading') {
            label = '正在读取状态…';
        } else if (screen === 'login') {
            primaryAction = 'login';
            label = '前往登录';
        } else if (screen === 'error') {
            primaryAction = 'retry';
            label = '重试读取状态';
        } else if (screen === 'disabled' || !restricted) {
            primaryAction = 'panel';
            label = '前往用户中心';
        } else if (current.state === 'review') {
            primaryAction = 'refresh';
            label = '刷新认证状态';
        } else if (resumeUrl) {
            primaryAction = 'resume';
            label = '继续认证';
        } else if (offerNew) {
            primaryAction = 'start';
            label = current.state === 'unverified' ? '前往 Didit 认证' : '重新申请认证';
        } else {
            primaryAction = 'refresh';
            label = '刷新认证状态';
        }

        // The native app opens this same public URL for instructions without sharing panel credentials.
        const reading = screen === 'login' && !authExpired;
        if (reading && ui.card.previousElementSibling !== ui.guide) ui.card.before(ui.guide);
        if (!reading && ui.card.nextElementSibling !== ui.guide) ui.card.after(ui.guide);
        setText(ui.pageTitle, reading ? '认证说明' : '实名认证');
        ui.steps.hidden = screen === 'disabled' || (hasStatus && !restricted);
        ui.privacy.target = reading ? '_self' : '_blank';
        const icon = primaryAction === 'refresh' || primaryAction === 'retry' ? 'refresh'
            : primaryAction === 'start' || primaryAction === 'resume' ? 'link' : 'arrow';
        ui.primaryIcon.setAttribute('href', '#icon-' + icon);
        setText(ui.badge, model.badge);
        ui.badge.classList.toggle('is-success', Boolean(model.success));
        ui.successIcon.toggleAttribute('hidden', !model.success);
        setText(ui.heading, model.title);
        setText(ui.description, model.description);
        const message = hasStatus ? current.message : '';
        setText(ui.serviceMessage, message);
        ui.serviceMessage.hidden = !message || message === model.description || (hasStatus && current.state === 'unverified');
        ui.description.hidden = !ui.serviceMessage.hidden;

        let notice = noticeMessage;
        if (hasStatus && current.verification_url !== null && !diditUrl(current.verification_url)) {
            notice = '认证链接未通过安全检查，已阻止跳转。请刷新认证状态后重试。';
        } else if (restricted && current.can_resume && !resumeUrl) {
            notice = '暂时没有可用的认证链接，请刷新认证状态后重试。';
        }
        setText(ui.noticeMessage, notice);
        setText(ui.diagnostic, diagnosticMessage);
        ui.diagnostic.hidden = !diagnosticMessage;
        ui.notice.hidden = !notice && !diagnosticMessage;
        ui.preparation.hidden = !offerNew;
        ui.attempts.hidden = !restricted;
        if (restricted) {
            setText(ui.attemptsRemaining, String(current.attempts_remaining));
            ui.retryRow.hidden = retryAt === null;
            if (retryAt !== null) setText(ui.retryTime, retryText());
        }
        let availability = '';
        if (restricted && newSessionStates.has(current.state) && !current.can_resume) {
            if (current.attempts_remaining === 0) availability = '当前可用申请次数已用完，暂时无法重新申请。';
            else if (isWaiting()) availability = '请在重试时间后刷新状态，再确认是否可以申请。';
            else if (!current.can_start) availability = '当前暂时无法创建新的认证会话，请刷新状态后再试。';
        }
        setText(ui.availability, availability);
        ui.availability.hidden = !availability;
        ui.consentBlock.hidden = !offerNew;
        ui.consent.disabled = Boolean(busy) || !offerNew || isWaiting();

        if (busy === 'session') label = '正在创建认证会话…';
        else if (busy === 'navigating') label = '正在前往…';
        else if (busy === 'refresh' && primaryAction === 'refresh') label = '正在刷新状态…';
        else if (busy === 'load' && primaryAction === 'retry') label = '正在读取状态…';
        setText(ui.primaryLabel, label);
        ui.primary.disabled = !primaryAction || Boolean(busy) || (primaryAction === 'start' && (!ui.consent.checked || isWaiting())) ||
            ((primaryAction === 'login' || primaryAction === 'panel') && !config);
        ui.primary.setAttribute('aria-busy', String(busy === 'session' || busy === 'navigating' || (busy === 'load' && primaryAction === 'retry') || (busy === 'refresh' && primaryAction === 'refresh')));
        ui.refresh.hidden = !hasStatus || primaryAction === 'refresh';
        ui.refresh.disabled = Boolean(busy);
        ui.refresh.setAttribute('aria-busy', String(busy === 'refresh'));
        setText(ui.refresh, busy === 'refresh' ? '正在刷新状态…' : '刷新认证状态');
        ui.login.hidden = screen !== 'error' || !config;
        ui.login.disabled = Boolean(busy);
        ui.switchAccount.hidden = !config;
        ui.switchAccount.disabled = Boolean(busy);
        setText(ui.switchAccountLabel, busy === 'logout' ? '正在退出…' : '退出登录');
        ui.footerLogout.hidden = !config;
        ui.footerLogout.disabled = Boolean(busy);
        setText(ui.footerLogout, busy === 'logout' ? '正在退出…' : '退出登录');
        ui.card.dataset.state = hasStatus ? (current.verified ? 'approved' : current.required ? current.state : 'exempt') : screen;
        ui.card.setAttribute('aria-busy', String(Boolean(busy) || screen === 'loading'));
    }

    function announce(message) {
        setText(ui.live, message);
    }

    function stopPolling() {
        if (pollTimer !== null) window.clearTimeout(pollTimer);
        pollTimer = null;
    }

    function schedulePolling() {
        stopPolling();
        if (disposed || leaving || busy || document.hidden || !authToken || screen !== 'status') return;
        // Poll only the local, read-only endpoint. Didit refresh is always a user action.
        pollTimer = window.setTimeout(function () { runRequest('poll'); }, pollInterval);
    }

    function applyData(data, kind) {
        if (!current || current.state !== data.state || current.required !== data.required || current.verified !== data.verified || kind === 'session') {
            ui.consent.checked = false;
        }
        current = data;
        retryAt = data.retry_after !== null && data.retry_after > 0 ? data.retry_after : null;
        screen = 'status';
        authExpired = false;
        noticeMessage = '';
        diagnosticMessage = '';
        failedAction = '';
    }

    function leaveFor(address, provider) {
        const url = provider ? diditUrl(address) : sameOriginUrl(address);
        if (!url) {
            noticeMessage = provider ? '认证链接未通过安全检查，已阻止跳转。请刷新认证状态后重试。' : '页面地址未通过安全检查，请联系本站管理员。';
            render();
            return;
        }
        leaving = true;
        busy = 'navigating';
        stopPolling();
        render();
        try {
            window.location.assign(url.href);
        } catch (_) {
            leaving = false;
            busy = '';
            screen = 'error';
            noticeMessage = '无法打开目标页面，请重试读取状态。';
            render();
        }
    }

    function synchronizeIdentity(token = readToken()) {
        if (token === authToken) return false;
        stopPolling();
        requestSequence += 1;
        if (activeController) activeController.abort();
        activeController = null;
        authToken = token;
        busy = '';
        current = null;
        retryAt = null;
        authExpired = false;
        noticeMessage = '';
        diagnosticMessage = '';
        failedAction = '';
        ui.consent.checked = false;
        screen = token ? 'loading' : 'login';
        render();
        announce(view().title);
        return true;
    }

    function reloadChangedIdentity() {
        if (!config || disposed || leaving || !synchronizeIdentity()) return false;
        if (authToken) runRequest('load');
        return true;
    }

    function requestIsCurrent(sequence, token) {
        if (sequence !== requestSequence || disposed || leaving) return false;
        // Same-tab writes do not fire storage events. Re-read before accepting success OR error.
        const latestToken = readToken();
        if (latestToken !== token) {
            synchronizeIdentity(latestToken);
            if (authToken) runRequest('load');
            return false;
        }
        return token === authToken;
    }

    async function runRequest(kind) {
        if (disposed || leaving) return;
        if (!config) { initialize(); return; }
        // Check identity before the busy guard so a changed account can cancel an old request.
        if (synchronizeIdentity()) kind = 'load';
        if (busy) return;
        if (!authToken) {
            screen = 'login';
            authExpired = false;
            noticeMessage = '';
            current = null;
            render();
            announce(view().title);
            return;
        }
        if (kind === 'session' && (!canOfferNewSession() || !ui.consent.checked || isWaiting())) return;
        stopPolling();
        const sequence = ++requestSequence;
        const token = authToken;
        const previousState = current ? [current.required, current.verified, current.state].join(':') : '';
        busy = kind;
        noticeMessage = '';
        diagnosticMessage = '';
        failedAction = '';
        render();
        try {
            const path = kind === 'session' ? '/session' : kind === 'refresh' ? '/refresh' : '/status';
            const method = kind === 'session' || kind === 'refresh' ? 'POST' : 'GET';
            const body = kind === 'session' ? { consent: true } : kind === 'refresh' ? {} : undefined;
            const data = await requestJSON(config.apiBase + path, method, body, token);
            if (!requestIsCurrent(sequence, token)) return;
            applyData(data, kind);
            render();
            if (kind !== 'poll' || previousState !== [data.required, data.verified, data.state].join(':')) announce(view().title);
            if (kind === 'session' && data.required && !data.verified) {
                if (diditUrl(data.verification_url)) {
                    // Only the explicit consent-backed session action may navigate on its response.
                    leaveFor(data.verification_url, true);
                } else {
                    // Do not offer another creation before a fresh local read confirms the session.
                    screen = 'error';
                    failedAction = 'session';
                    noticeMessage = data.verification_url ? '认证链接未通过安全检查，已阻止跳转。请重新读取认证状态后重试。' : '认证会话已创建，但暂时没有可用链接。请重新读取认证状态后继续，不要重复创建。';
                }
            }
        } catch (error) {
            if (!requestIsCurrent(sequence, token) || (error instanceof RequestError && error.kind === 'cancelled')) return;
            authExpired = error instanceof RequestError && error.kind === 'auth';
            const disabled = error instanceof RequestError && error.kind === 'disabled';
            screen = disabled ? 'disabled' : authExpired ? 'login' : 'error';
            current = null;
            retryAt = null;
            noticeMessage = error instanceof RequestError ? error.message : '暂时无法完成请求，请重试读取状态。';
            diagnosticMessage = error instanceof RequestError ? error.diagnostic : '';
            failedAction = kind === 'session' || kind === 'refresh' ? kind : 'load';
            ui.consent.checked = false;
            // After any creation failure, the error screen retries GET, never another POST.
            announce(view().title);
        } finally {
            if (sequence === requestSequence && !disposed && !leaving) {
                busy = '';
                render();
                schedulePolling();
            }
        }
    }

    function switchAccount() {
        exitToLogin();
    }

    function initialize() {
        noticeMessage = '';
        diagnosticMessage = '';
        failedAction = '';
        screen = 'loading';
        authExpired = false;
        try {
            config = readConfig();
            authToken = readToken();
            if (config.privacyUrl) {
                ui.privacy.href = config.privacyUrl.href;
                ui.privacy.hidden = false;
            } else {
                ui.privacy.removeAttribute('href');
                ui.privacy.hidden = true;
            }
            if (!authToken) {
                screen = 'login';
                render();
                announce(view().title);
                return;
            }
            render();
            runRequest('load');
        } catch (error) {
            config = null;
            screen = 'error';
            noticeMessage = error instanceof RequestError ? error.message : '认证页暂时不可用，请联系本站管理员。';
            render();
        }
    }

    const navigation = byId('portal-navigation');
    document.addEventListener('pointerdown', function (event) {
        if (!navigation.contains(event.target)) navigation.open = false;
    });
    navigation.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && navigation.open) {
            navigation.open = false;
            navigation.querySelector('summary').focus();
        }
    });
    navigation.addEventListener('click', function (event) {
        if (event.target.closest('a')) navigation.open = false;
    });

    ui.consent.addEventListener('change', render);
    ui.primary.addEventListener('click', function () {
        if (leaving || disposed || reloadChangedIdentity() || busy) return;
        if (primaryAction === 'start') runRequest('session');
        else if (primaryAction === 'resume') leaveFor(current.verification_url, true);
        else if (primaryAction === 'refresh') runRequest('refresh');
        else if (primaryAction === 'retry') config ? runRequest('load') : initialize();
        else if (primaryAction === 'panel') leaveFor(config.panelUrl, false);
        else if (primaryAction === 'login') leaveFor(config.loginUrl, false);
    });
    ui.refresh.addEventListener('click', function () { runRequest('refresh'); });
    ui.login.addEventListener('click', function () {
        if (!disposed && !leaving && !reloadChangedIdentity() && !busy && config) exitToLogin();
    });
    ui.switchAccount.addEventListener('click', switchAccount);
    ui.footerLogout.addEventListener('click', function () {
        if (!disposed && !leaving && !busy && config) exitToLogin();
    });
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            stopPolling();
            if (busy === 'poll' && activeController) activeController.abort();
        } else if (!reloadChangedIdentity()) {
            schedulePolling();
        }
    });
    window.addEventListener('storage', function (event) {
        if (!config || disposed || leaving || (event.key !== null && !config.tokenKeys.includes(event.key))) return;
        reloadChangedIdentity();
    });
    window.addEventListener('pagehide', function () {
        disposed = true;
        requestSequence += 1;
        stopPolling();
        if (activeController) activeController.abort();
    });
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) return;
        disposed = false;
        leaving = false;
        busy = '';
        runRequest('load');
    });

    initialize();
}());
