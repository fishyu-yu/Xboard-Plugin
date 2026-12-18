'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

const base = process.env.REALNAME_PREVIEW_URL || 'http://localhost:8790';
const output = path.join(__dirname, '../output');
let checks = 0;
function equal(actual, expected, message) { assert.equal(actual, expected, message); checks++; }
function okay(value, message) { assert.ok(value, message); checks++; }
function state(overrides = {}) {
    return { required: true, verified: false, state: 'unverified', provider_status: null, can_start: true,
        can_resume: false, verification_url: null, attempts_remaining: 3, retry_after: null,
        message: '本地浏览器测试状态', ...overrides };
}
async function login(page, scenario, options = '') {
    await page.goto(base + '/demo/login?state=' + scenario + options);
    await page.waitForURL(base + '/real-name-verify');
    await page.locator('#verification-card[aria-busy="false"]').waitFor();
    await page.locator('#state-heading').waitFor();
}

(async () => {
    const browser = await chromium.launch({ headless: true, ...(process.env.BROWSER_CHANNEL ? { channel: process.env.BROWSER_CHANNEL } : { channel: 'msedge' }) });
    try {
        const context = await browser.newContext({ viewport: { width: 1280, height: 1050 }, colorScheme: 'light' });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const apiRequests = [];
        page.on('request', request => { if (request.url().includes('/api/v1/real-name-verify/')) apiRequests.push(request); });
        const hosted = [];
        await context.route('https://verify.didit.me/**', async route => {
            hosted.push(route.request());
            await route.fulfill({ status: 200, contentType: 'text/html', body: '<!doctype html><h1>Didit hosted flow — fully intercepted local test</h1>' });
        });

        await login(page, 'unverified');
        equal(await page.locator('#state-heading').textContent(), '完成实名认证，继续使用', 'unverified page explains mandatory verification');
        equal(await page.locator('#primary-action').isDisabled(), true, 'new session cannot start before consent');
        equal(await page.locator('#attempts-remaining').textContent(), '3', 'daily attempts are shown');
        equal(await page.locator('#privacy-link').getAttribute('rel'), 'noopener noreferrer', 'privacy link cannot access opener');
        equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'desktop does not overflow');
        const firstRead = apiRequests.find(request => request.url().endsWith('/status'));
        equal(firstRead.headers().authorization, 'Bearer realname-preview-panel-token', 'Whale Authorization is preserved exactly');
        okay(!firstRead.url().includes('panel-token'), 'credential never enters API URL');
        equal(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(245, 245, 245)', 'Whale portal light background');
        await page.screenshot({ path: path.join(output, 'realname-unverified-desktop.png'), fullPage: true });
        await page.locator('#verification-consent').check();
        equal(await page.locator('#primary-action').isEnabled(), true, 'explicit consent enables creation');
        await page.locator('#primary-action').click();
        await page.waitForURL('https://verify.didit.me/**');
        equal(apiRequests.filter(request => request.method() === 'POST' && request.url().endsWith('/session')).length, 1, 'creation makes exactly one POST');
        equal(JSON.parse(apiRequests.find(request => request.url().endsWith('/session')).postData()).consent, true, 'creation sends JSON boolean consent');
        equal(hosted.length, 1, 'Didit navigation is user-initiated');
        equal(hosted[0].headers().authorization, undefined, 'panel credential is not forwarded to Didit');
        okay(!hosted[0].url().includes('panel-token'), 'Didit URL does not contain panel token');

        await login(page, 'pending');
        equal(await page.locator('#primary-label').textContent(), '继续认证', 'pending session can resume without creating a second one');
        equal(await page.locator('#consent-block').isVisible(), false, 'continuing an existing session does not pretend to collect a new consent');
        await context.request.get(base + '/demo/state?state=approved');
        await page.locator('#refresh-action').click();
        await page.getByRole('heading', { name: '实名认证已完成', exact: true }).waitFor();
        equal(await page.locator('#state-badge').textContent(), '已完成', 'server-side refresh moves to confirmed approval');
        await page.waitForFunction(() => getComputedStyle(document.querySelector('#state-badge')).color === 'rgb(70, 114, 87)');
        equal(await page.locator('#state-badge').evaluate(element => getComputedStyle(element).color), 'rgb(70, 114, 87)', 'Whale success badge keeps its quiet accessible green');
        equal(await page.locator('#primary-label').textContent(), '前往用户中心', 'confirmed users can return to the panel');
        await page.screenshot({ path: path.join(output, 'realname-approved-desktop.png'), fullPage: true });

        await login(page, 'pending');
        await page.goto(base + '/real-name-verify?status=Approved&verificationSessionId=fake-session');
        await page.getByRole('heading', { name: '认证尚未完成', exact: true }).waitFor();
        equal(page.url(), base + '/real-name-verify', 'untrusted callback parameters are removed');
        equal(await page.locator('#state-badge').textContent(), '进行中', 'callback Approved cannot spoof server approval');
        await login(page, 'review');
        equal(await page.locator('#primary-label').textContent(), '刷新认证状态', 'reviewing sessions wait instead of creating new paid sessions');
        equal(await page.locator('#consent-block').isVisible(), false, 'review state cannot start another session');
        await login(page, 'stale');
        equal(await page.locator('#state-badge').textContent(), '暂不可用', 'stale approval is not displayed as approved');
        okay((await page.locator('#service-message').textContent()).includes('无需重新认证'), 'stale approval asks to refresh rather than repay for KYC');
        await page.locator('#primary-action').click();
        await page.getByRole('heading', { name: '实名认证已完成', exact: true }).waitFor();
        checks++;
        await login(page, 'limit');
        equal(await page.locator('#attempts-remaining').textContent(), '0', 'exhausted daily quota is clear');
        equal(await page.locator('#consent-block').isVisible(), false, 'daily quota cannot be bypassed with consent');
        okay((await page.locator('#retry-time').textContent()).includes('还需约'), 'absolute retry time is displayed as a sensible local time');
        okay(!(await page.locator('#retry-time').textContent()).includes('NaN'), 'retry time is not interpreted as an epoch-relative duration');

        await login(page, 'unverified');
        await page.setViewportSize({ width: 320, height: 900 });
        equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, '320px layout has no horizontal overflow');
        equal(await page.locator('#primary-action').evaluate(element => element.getBoundingClientRect().height >= 44), true, 'mobile action retains accessible target size');
        await page.screenshot({ path: path.join(output, 'realname-unverified-mobile.png'), fullPage: true });
        await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
        equal(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(10, 10, 10)', 'Whale dark palette follows system preference without reload');
        equal(await page.locator('#primary-action').evaluate(element => getComputedStyle(element).transitionDuration), '0s', 'reduced-motion disables transitions');
        await page.screenshot({ path: path.join(output, 'realname-unverified-dark.png'), fullPage: true });
        await page.emulateMedia({ colorScheme: 'light', reducedMotion: 'no-preference' });
        await page.setViewportSize({ width: 1280, height: 1050 });

        await login(page, 'unverified', '&theme=default');
        equal(await page.locator('#state-badge').textContent(), '待认证', 'default Xboard wrapped token is supported as well');
        await login(page, 'anonymous');
        equal(await page.locator('#primary-label').textContent(), '前往登录', 'public shell handles an unauthenticated navigation');
        await login(page, 'error');
        const postBefore = apiRequests.filter(request => request.method() === 'POST').length;
        await page.locator('#refresh-action').click();
        await page.getByRole('heading', { name: '暂时无法刷新认证结果', exact: true }).waitFor();
        okay((await page.locator('#notice-message').textContent()).includes('暂时不可用'), 'provider failures use safe actionable text');
        equal(apiRequests.filter(request => request.method() === 'POST').length, postBefore + 1, 'failed refresh is not automatically retried');

        await login(page, 'unverified');
        await page.evaluate(() => localStorage.setItem('appearance-preference', 'dark'));
        await page.locator('#switch-account').click();
        await page.waitForURL(base + '/#/login');
        equal(new URL(page.url()).searchParams.get('logout'), null, 'logout query is consumed after the theme receives it');
        equal(await page.evaluate(() => localStorage.getItem('auth_data')), null, 'explicit logout clears current authentication');
        equal(await page.evaluate(() => localStorage.getItem('appearance-preference')), 'dark', 'logout preserves unrelated preferences');

        await page.goto(base + '/demo/login?state=unverified&target=theme');
        await page.waitForURL(base + '/#/dashboard');
        await page.locator('.realname-dashboard-notice').waitFor();
        equal(await page.locator('.realname-dashboard-notice').isVisible(), true, 'unverified soft mode keeps dashboard visible with a real-name notice');
        await page.getByRole('link', { name: '前往认证', exact: true }).click();
        await page.waitForURL(base + '/real-name-verify');
        await page.getByRole('heading', { name: '完成实名认证，继续使用', exact: true }).waitFor();
        await page.getByText('菜单', { exact: true }).click();
        await page.getByRole('link', { name: '账户设置', exact: true }).click();
        await page.waitForURL(base + '/#/profile');
        await page.locator('.realname-dashboard-primary').waitFor();
        equal(page.url(), base + '/#/profile', 'selected user can follow the menu to another page and stay there');
        await login(page, 'exempt');
        await page.getByRole('heading', { name: '当前账户无需认证', exact: true }).waitFor();
        equal(await page.locator('#verification-consent').isVisible(), false, 'exempt account has no Didit form');
        await Promise.all([
            page.waitForURL(base + '/#/dashboard'),
            page.waitForResponse(response => response.url().endsWith('/real-name-verify/status')),
            page.locator('#primary-action').click(),
        ]);
        equal(await page.locator('.realname-dashboard-notice').count(), 0, 'exempt account sees no portal notice');
        await page.goto(base + '/demo/login?state=approved&target=theme');
        await page.waitForURL(base + '/#/dashboard');
        await page.getByRole('heading', { name: '用户中心演示', exact: true }).waitFor({ state: 'visible' });
        equal(await page.getByRole('heading', { name: '用户中心演示', exact: true }).isVisible(), true, 'verified theme bootstrap is revealed');
        equal(errors.length, 0, 'live fixture flow has no uncaught page errors');
        await context.close();

        // Malicious URL response is never followed, even on an explicit create action.
        const unsafe = await browser.newContext();
        await unsafe.addInitScript(() => localStorage.setItem('auth_data', 'Bearer unsafe-url-fixture'));
        await unsafe.route('**/api/v1/real-name-verify/status', route => route.fulfill({ json: { data: state() } }));
        await unsafe.route('**/api/v1/real-name-verify/session', route => route.fulfill({ json: { data: state({ state: 'pending', can_start: false, can_resume: true, verification_url: 'https://evil.example/steal' }) } }));
        const unsafePage = await unsafe.newPage();
        await unsafePage.goto(base + '/real-name-verify');
        await unsafePage.locator('#verification-consent').check();
        await unsafePage.locator('#primary-action').click();
        await unsafePage.getByRole('heading', { name: '暂时无法新建认证会话', exact: true }).waitFor();
        equal(unsafePage.url(), base + '/real-name-verify', 'untrusted provider URL is not navigated');
        okay((await unsafePage.locator('#notice-message').textContent()).includes('安全检查'), 'unsafe URL failure gives a recoverable state');
        await unsafe.close();

        // A late approved response for account A must never replace account B's unverified state.
        const switched = await browser.newContext();
        await switched.addInitScript(() => localStorage.setItem('auth_data', 'Bearer account-a-fixture'));
        let releaseA;
        let firstRequested;
        const requested = new Promise(resolve => { firstRequested = resolve; });
        const release = new Promise(resolve => { releaseA = resolve; });
        await switched.route('**/api/v1/real-name-verify/status', async route => {
            const credential = route.request().headers().authorization;
            if (credential === 'Bearer account-a-fixture') {
                firstRequested(); await release;
                try { await route.fulfill({ json: { data: state({ state: 'approved', verified: true, can_start: false }) } }); } catch (_) {}
            } else await route.fulfill({ json: { data: state() } });
        });
        const switchedPage = await switched.newPage();
        await switchedPage.goto(base + '/real-name-verify');
        await requested;
        await switchedPage.evaluate(() => {
            localStorage.setItem('auth_data', 'Bearer account-b-fixture');
            window.dispatchEvent(new StorageEvent('storage', { key: 'auth_data' }));
        });
        await switchedPage.getByRole('heading', { name: '完成实名认证，继续使用', exact: true }).waitFor();
        releaseA();
        await switchedPage.waitForFunction(() => document.querySelector('#state-badge').textContent === '待认证');
        equal(await switchedPage.locator('#state-badge').textContent(), '待认证', 'late prior-account approval cannot contaminate current identity');
        await switched.close();

        const disabled = await browser.newContext();
        await disabled.addInitScript(() => localStorage.setItem('auth_data', 'Bearer disabled-plugin-fixture'));
        await disabled.route('**/api/v1/real-name-verify/status', route => route.fulfill({ status: 404, json: { message: '实名认证插件未启用。', code: 'REALNAME_DISABLED' } }));
        const disabledPage = await disabled.newPage();
        await disabledPage.goto(base + '/real-name-verify');
        await disabledPage.getByRole('heading', { name: '当前无需进行实名认证', exact: true }).waitFor();
        equal(await disabledPage.locator('#primary-label').textContent(), '前往用户中心', 'disabled plugin does not trap a cached verification page');
        equal(await disabledPage.evaluate(() => localStorage.getItem('auth_data')), 'Bearer disabled-plugin-fixture', 'disabled state does not clear login');
        await disabled.close();

        const loginGuard = await browser.newContext();
        // Set a default-theme server fixture without executing the demo's auto-login script.
        await loginGuard.request.get(base + '/demo/login?state=unverified&theme=default');
        const loginPage = await loginGuard.newPage();
        await loginPage.goto(base + '/#/login');
        await loginPage.getByRole('heading', { name: '用户中心演示', exact: true }).waitFor();
        await loginPage.evaluate(() => localStorage.setItem('VUE_NAIVE_ACCESS_TOKEN', JSON.stringify({
            value: 'Bearer realname-preview-panel-token', time: Date.now(), expire: Date.now() + 3600000,
        })));
        // No hashchange/storage event: the real default router can still be waiting for info.uuid.
        await loginPage.getByRole('link', { name: '前往认证', exact: true }).click();
        await loginPage.waitForURL(base + '/real-name-verify');
        await loginPage.getByRole('heading', { name: '完成实名认证，继续使用', exact: true }).waitFor();
        checks++;
        equal(await loginPage.locator('#state-badge').textContent(), '待认证', 'same-tab login cannot deadlock before the router commits dashboard');
        await loginGuard.close();

        const polling = await browser.newContext();
        await polling.addInitScript(() => localStorage.setItem('auth_data', 'Bearer polling-fixture'));
        let localReads = 0;
        let refreshPosts = 0;
        await polling.route('**/api/v1/real-name-verify/status', route => {
            localReads++;
            return route.fulfill({ json: { data: state({ state: 'pending', can_start: false, can_resume: true, verification_url: 'https://verify.didit.me/session/polling-fixture' }) } });
        });
        await polling.route('**/api/v1/real-name-verify/refresh', route => { refreshPosts++; return route.fulfill({ json: { data: state() } }); });
        const pollingPage = await polling.newPage();
        await pollingPage.clock.install();
        await pollingPage.clock.pauseAt(new Date());
        await pollingPage.goto(base + '/real-name-verify');
        await pollingPage.getByRole('heading', { name: '认证尚未完成', exact: true }).waitFor();
        equal(localReads, 1, 'initial read contacts only the local status endpoint');
        await pollingPage.clock.fastForward(10001);
        await pollingPage.waitForFunction(() => document.querySelector('#verification-card').getAttribute('aria-busy') === 'false');
        equal(localReads, 2, 'ten-second timer reads local status once');
        await pollingPage.evaluate(() => {
            Object.defineProperty(document, 'hidden', { configurable: true, value: true });
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await pollingPage.clock.fastForward(60000);
        equal(localReads, 2, 'hidden page stops local polling');
        equal(refreshPosts, 0, 'automatic polling never spends third-party refresh calls');
        await polling.close();

        checks += await require('./browser_regressions.cjs')(browser);
        checks += await require('./browser_diagnostics.cjs')(browser, base);
        checks += await require('./browser_whale_ui.cjs')(browser, base);
        checks += await require('./browser_onboarding.cjs')(browser, base);
        console.log(`${checks} browser checks passed. Screenshots: tests/output/realname-*.png`);
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
