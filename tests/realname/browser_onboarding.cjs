'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const authSource = fs.readFileSync(path.join(__dirname, '../../RealNameVerify/resources/assets/auth.js'), 'utf8');
const guardSource = fs.readFileSync(path.join(__dirname, '../../RealNameVerify/resources/assets/guard.js'), 'utf8');
const guardCss = fs.readFileSync(path.join(__dirname, '../../RealNameVerify/resources/assets/guard.css'), 'utf8');
const token = 'Bearer onboarding-fixture-token';
const genericError = '账户信息暂时无法加载，请检查网络后重试。';
const kycError = '未完成实名认证，账户数据已隐藏。完成认证后即可查看。';

function pageHtml() {
    const bindings = ` data-api-base="/api/v1/real-name-verify" data-verify-url="/real-name-verify"`
        + ` data-token-keys='["auth_data"]' data-read-cookie="0" data-read-window="0"`
        + ` data-clear-keys='["token","auth_data","cookie_auth_data","userInfo","is_admin","vuex","user","auth","VUE_NAIVE_ACCESS_TOKEN"]'`;
    return '<!doctype html><html><head><meta charset="utf-8">'
        + '<style>' + guardCss + '</style>'
        + '<script>' + authSource + '</script>'
        + '<script data-realname-guard' + bindings + '>' + guardSource + '</script>'
        + '</head><body><h1 id="dashboard-shell">Dashboard fixture</h1>'
        + '<header class="portal-header"><div class="portal-navigation"><nav class="portal-menu">'
        + '<span class="portal-menu-label">你的工作空间</span>'
        + '<div><a href="#/dashboard"><span>仪表盘</span></a>'
        + '<a href="#/profile" id="fixture-profile"><span>账户设置</span></a></div>'
        + '<div class="portal-menu-preferences"></div>'
        + '<button class="portal-logout">退出登录</button></nav></div></header>'
        + '<div class="whale-error" id="generic-error"><span>' + genericError + '</span></div>'
        + '<div class="whale-error" id="custom-error"><span>自定义错误，不要改写。</span></div>'
        + '</body></html>';
}

async function fixture(browser, origin, options = {}) {
    const context = await browser.newContext();
    const hits = { status: 0, subscribe: 0 };
    const status = options.status || { data: { required: true, verified: false, state: 'unverified' } };
    await context.route(origin + '/**', async route => {
        const target = new URL(route.request().url());
        if (target.pathname === '/api/v1/real-name-verify/status') {
            hits.status++;
            if (options.statusDelay) await new Promise(resolve => setTimeout(resolve, options.statusDelay));
            return route.fulfill({ status: options.statusHttp || 200, json: status });
        }
        if (target.pathname === '/api/v1/user/getSubscribe') {
            hits.subscribe++;
            if (target.searchParams.get('mode') === '500') return route.fulfill({ status: 500, json: { message: 'fixture error' } });
            if (target.searchParams.get('mode') === 'abort') return route.abort('failed');
            return options.subscribe ? options.subscribe(route) : route.fulfill({ status: 500, json: { message: 'fixture error' } });
        }
        if (target.pathname === '/real-name-verify') {
            return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><body><h1 id="verify-shell">KYC fixture</h1></body></html>' });
        }
        return route.fulfill({ contentType: 'text/html', body: pageHtml() });
    });
    return { context, hits };
}

async function seed(context, keepOnLogout = true) {
    await context.addInitScript(({ value, keep }) => {
        if (keep || new URLSearchParams(location.search).get('logout') !== 'true') localStorage.setItem('auth_data', value);
    }, { value: token, keep: keepOnLogout });
}

module.exports = async function onboarding(browser, base) {
    const origin = new URL(base).origin;
    let checks = 0;
    const check = (actual, expected, message) => { assert.equal(actual, expected, message); checks++; };
    const settle = page => page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));

    // A verified account sees a non-blocking "已认证" badge in the same menu entry.
    const verifiedMenu = await fixture(browser, origin, { status: { data: { required: true, verified: true, state: 'approved' } } });
    try {
        await seed(verifiedMenu.context);
        const page = await verifiedMenu.context.newPage();
        await page.goto(origin + '/#/dashboard');
        await page.waitForFunction(() => document.querySelector('[data-realname-menu] .realname-menu-badge')?.textContent === '已认证');
        check(await page.locator('[data-realname-menu] .realname-menu-badge').textContent(), '已认证', 'verified account shows an approved menu badge');
        check(await page.locator('.realname-dashboard-notice').count(), 0, 'verified account receives no dashboard notice');
    } finally { await verifiedMenu.context.close(); }

    // Without a panel credential no menu entry is injected.
    const anonymousMenu = await fixture(browser, origin);
    try {
        const page = await anonymousMenu.context.newPage();
        await page.goto(origin + '/#/dashboard');
        await page.waitForTimeout(300);
        check(await anonymousMenu.hits.status, 0, 'anonymous menu fixture makes no status request');
        check(await page.locator('[data-realname-menu]').count(), 0, 'anonymous account receives no real-name menu entry');
    } finally { await anonymousMenu.context.close(); }

    // Soft mode: unverified accounts stay on the dashboard behind a notice, with no sensitive status fields in the copy.
    const soft = await fixture(browser, origin, {
        status: { data: { required: true, verified: false, state: 'pending', email: 'private@example.test', provider_status: 'provider-secret-ref', verification_url: 'https://verify.didit.me/secret-reference' } },
        subscribe: route => route.fulfill({ status: 423, json: { code: 'REALNAME_REQUIRED' } }),
        statusDelay: 300,
    });
    try {
        await seed(soft.context);
        const page = await soft.context.newPage();
        await page.goto(origin + '/#/dashboard');
        await page.locator('.realname-dashboard-notice').waitFor();
        check(page.url(), origin + '/#/dashboard', 'soft mode keeps an unverified account on the dashboard');
        check(await page.locator('#dashboard-shell').isVisible(), true, 'soft mode keeps dashboard content visible');
        check(await page.evaluate(() => document.documentElement.classList.contains('realname-checking')), false, 'soft mode reveals the theme after checking status');
        // Cross a full 5-second guard poll with the production stylesheet loaded: the dashboard
        // and its notice must stay visible instead of being blanked by the next status request.
        await page.waitForTimeout(5500);
        check(await page.evaluate(() => document.documentElement.classList.contains('realname-checking')), false, 'background status polling does not blank the dashboard');
        check(await page.locator('#dashboard-shell').isVisible(), true, 'dashboard remains visible across status polling');
        check(await page.locator('.realname-dashboard-notice').isVisible(), true, 'real-name notice remains visible across status polling');
        const notice = await page.locator('.realname-dashboard-notice').textContent();
        for (const secret of [token, 'private@example.test', 'provider-secret-ref', 'secret-reference']) {
            check(notice.includes(secret), false, `notice does not render ${JSON.stringify(secret)}`);
        }
        check(await page.evaluate(value => document.body.textContent.includes(value), token), false, 'privileged token never reaches rendered text');

        // The account menu gains a real-name entry with the live status; unverified accounts link to KYC.
        await page.waitForFunction(() => document.querySelector('[data-realname-menu] .realname-menu-badge')?.textContent === '认证中');
        check(await page.locator('#fixture-profile + [data-realname-menu]').count(), 1, 'real-name menu entry follows the account-settings link');
        check((await page.locator('[data-realname-menu]').getAttribute('href')).endsWith('/real-name-verify'), true, 'unverified menu entry links to the verification page');
        check(await page.locator('[data-realname-menu] .realname-menu-badge').textContent(), '认证中', 'pending status is shown in the menu badge');

        await page.setViewportSize({ width: 320, height: 640 });
        await page.evaluate(() => {
            document.body.classList.add('dark-theme');
            const tabs = document.createElement('nav');
            tabs.className = 'portal-tab-bar';
            tabs.style.cssText = 'position:fixed;bottom:10px;height:64px;width:100%;left:0';
            document.body.prepend(tabs);
        });
        const bounds = await page.locator('.realname-dashboard-notice').boundingBox();
        check(bounds.x >= 0 && bounds.x + bounds.width <= 320, true, 'narrow dashboard notice fits horizontally');
        check(bounds.y + bounds.height < (await page.locator('.portal-tab-bar').boundingBox()).y, true, 'notice clears Whale mobile tabs');
        check((await page.locator('.realname-dashboard-primary').boundingBox()).height >= 44, true, 'mobile action has a full touch target');
        check(await page.locator('.realname-dashboard-primary').evaluate(el => getComputedStyle(el).color !== getComputedStyle(el).backgroundColor), true, 'dark fallback keeps action label visible');

        // Only an actual REALNAME_REQUIRED response may correct a new dashboard error. The
        // error that existed before the KYC response must retain its original cause.
        check(await page.locator('#generic-error span').textContent(), genericError, 'pre-existing generic copy is untouched');
        const kycRequest = page.waitForResponse(response => response.url().endsWith('/api/v1/user/getSubscribe'));
        await page.evaluate(value => {
            const xhr = new XMLHttpRequest();
            xhr.open('GET', '/api/v1/user/getSubscribe');
            xhr.setRequestHeader('Authorization', value);
            xhr.onload = () => {
                const error = document.createElement('div');
                error.className = 'whale-error';
                error.id = 'kyc-error';
                const span = document.createElement('span');
                span.textContent = '账户信息暂时无法加载，请检查网络后重试。';
                error.append(span);
                document.body.append(error);
            };
            xhr.send();
        }, token);
        await kycRequest;
        await page.waitForFunction(() => document.querySelector('#kyc-error span')?.textContent === '未完成实名认证，账户数据已隐藏。完成认证后即可查看。');
        check(await page.locator('#kyc-error span').textContent(), kycError, '423 REALNAME_REQUIRED rewrites a new dashboard error');
        check(await page.locator('#generic-error span').textContent(), genericError, 'a prior unrelated error remains untouched');
        check(await page.locator('#custom-error span').textContent(), '自定义错误，不要改写。', 'only the exact generic error is rewritten');

        // A later non-KYC failure must clear the correlation and not rewrite its own error.
        await page.evaluate(value => fetch('/api/v1/user/getSubscribe?mode=500', { headers: { Authorization: value } }).then(r => r.status), token);
        await page.evaluate(() => {
            const error = document.createElement('div');
            error.className = 'whale-error';
            error.id = 'post-error';
            const span = document.createElement('span');
            span.textContent = '账户信息暂时无法加载，请检查网络后重试。';
            error.append(span);
            document.body.append(error);
        });
        await settle(page);
        check(await page.locator('#post-error span').textContent(), genericError, 'non-KYC failure after 423 keeps the ordinary error copy');
    } finally { await soft.context.close(); }

    // A 500 or a network failure without REALNAME_REQUIRED must keep the ordinary network copy.
    const failed = await fixture(browser, origin);
    try {
        await seed(failed.context);
        const page = await failed.context.newPage();
        await page.goto(origin + '/#/dashboard');
        await page.locator('.realname-dashboard-notice').waitFor();
        await page.evaluate(value => new Promise(resolve => {
            const xhr = new XMLHttpRequest();
            xhr.open('GET', '/api/v1/user/getSubscribe');
            xhr.setRequestHeader('Authorization', value);
            xhr.onload = resolve;
            xhr.onerror = resolve;
            xhr.send();
        }), token);
        await page.evaluate(value => fetch('/api/v1/user/getSubscribe?mode=abort', { headers: { Authorization: value } }).catch(() => {}), token);
        await page.evaluate(() => {
            const error = document.createElement('div');
            error.className = 'whale-error';
            const span = document.createElement('span');
            span.id = 'network-error';
            span.textContent = '账户信息暂时无法加载，请检查网络后重试。';
            error.append(span);
            document.body.append(error);
        });
        await settle(page);
        check(await page.locator('#network-error').textContent(), genericError, '500 or aborted dashboard errors are not labelled real-name failures');
        check(failed.hits.subscribe, 2, 'both failure transports reached the fixture without a KYC payload');
    } finally { await failed.context.close(); }

    // A status-service failure is not a REALNAME_REQUIRED result and must not be framed as KYC.
    const unavailable = await fixture(browser, origin, {
        statusHttp: 503,
        status: { message: 'fixture status outage' },
        subscribe: route => route.fulfill({ status: 500, json: { message: 'fixture data outage' } }),
    });
    try {
        await seed(unavailable.context);
        const page = await unavailable.context.newPage();
        await page.goto(origin + '/#/dashboard');
        await page.locator('.realname-dashboard-notice').waitFor();
        const unavailableCopy = await page.locator('.realname-dashboard-notice').textContent();
        check(unavailableCopy.includes('账户状态'), true, 'status-service failure uses neutral account-status copy');
        check(unavailableCopy.includes('实名认证'), false, 'status-service failure is not labelled real-name');
        check(unavailableCopy.includes('数据已隐藏'), false, 'status-service failure does not claim hidden KYC data');
        check(await page.locator('.realname-dashboard-exit').isVisible(), true, 'neutral status failure still offers exit');
    } finally { await unavailable.context.close(); }

    // Logging out from the soft notice clears auth and leaves through the theme's logout URL.
    const exit = await fixture(browser, origin);
    try {
        await seed(exit.context, false);
        const page = await exit.context.newPage();
        await page.goto(origin + '/#/dashboard');
        await page.locator('.realname-dashboard-notice').waitFor();
        await page.locator('.realname-dashboard-exit').click();
        await page.waitForURL(origin + '/#/login');
        check(new URL(page.url()).searchParams.get('logout'), null, 'logout query is consumed after one handling');
        check(page.url().includes('/real-name-verify'), false, 'notice logout does not force an unverified user into verification');
        check(await page.evaluate(() => localStorage.getItem('auth_data')), null, 'notice logout clears the stored credential');
    } finally { await exit.context.close(); }

    // Toggle a live account from exempt to required and back, including a restricted API response on a secondary page.
    const policy = { data: { required: false, verified: false, state: 'unverified' } };
    const dynamic = await fixture(browser, origin, {
        status: policy, subscribe: route => route.fulfill({ status: 423, json: { code: 'REALNAME_REQUIRED' } }),
    });
    try {
        await seed(dynamic.context);
        const page = await dynamic.context.newPage();
        await Promise.all([
            page.waitForResponse(response => response.url().endsWith('/real-name-verify/status')),
            page.goto(origin + '/#/profile'),
        ]);
        await settle(page);
        check(await page.locator('.realname-dashboard-notice').count(), 0, 'exempt account stays on any theme page without a notice');
        policy.data.required = true;
        await page.evaluate(value => fetch('/api/v1/user/getSubscribe', { headers: { Authorization: value } }), token);
        await page.locator('.realname-dashboard-primary').waitFor();
        check(page.url(), origin + '/#/profile', 'an explicit KYC denial offers authentication without redirecting the active page');
        policy.data.required = false;
        await page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'auth_data' })));
        await page.locator('.realname-dashboard-notice').waitFor({ state: 'detached' });
        await page.locator('[data-realname-menu]').waitFor({ state: 'detached' });
        check(await page.locator('[data-realname-menu]').count(), 0, 'exemption clears the active account notice and badge');
    } finally { await dynamic.context.close(); }

    // A logout URL is handled once; it is never redirected and cannot clear a later login.
    const logout = await fixture(browser, origin, { status: { data: { required: true, verified: true } } });
    try {
        await seed(logout.context);
        const page = await logout.context.newPage();
        await page.goto(origin + '/?logout=true#/login');
        await page.waitForFunction(() => location.search === '' && location.hash === '#/login');
        check(page.url(), origin + '/#/login', 'logout URL is consumed to the plain login hash');
        check(logout.hits.status, 0, 'logout URL does not run a status check that could redirect');
        check(await page.locator('.realname-dashboard-notice, .realname-guard-message').count(), 0, 'logout URL renders no notice or block');
        check(await page.evaluate(() => localStorage.getItem('auth_data')), null, 'logout URL clears the stored credential');
        // Re-login in the same SPA document must survive: a stale?logout=true must be gone.
        await page.evaluate(value => {
            localStorage.setItem('auth_data', value);
            window.dispatchEvent(new StorageEvent('storage', { key: 'auth_data' }));
        }, token);
        await page.locator('[data-realname-menu]').waitFor();
        check(await page.evaluate(() => localStorage.getItem('auth_data')), token, 'a later login is not cleared by the consumed logout URL');
        check(logout.hits.status > 0, true, 'later login receives a fresh status check');
        await page.goto(origin + '/?logout=true#/login?logout=true', { waitUntil: 'domcontentloaded' }).catch(() => {});
        await page.waitForTimeout(100);
        check((await page.evaluate(() => location.href)).includes('logout=true'), false, 'hash-form logout is also consumed');
    } finally { await logout.context.close(); }

    return checks;
};
