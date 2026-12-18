'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
module.exports = async function browserDiagnostics(browser, base) {
    let count = 0;
    const check = (actual, expected, message) => { assert.equal(actual, expected, message); count++; };
    const context = await browser.newContext({ viewport: { width: 1280, height: 1050 }, colorScheme: 'light' });
    try {
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let creates = 0;
        page.on('request', request => { if (request.url().endsWith('/session') && request.method() === 'POST') creates++; });
        await page.goto(base + '/demo/login?state=create-auth-error');
        await page.getByRole('heading', { name: '完成实名认证，继续使用', exact: true }).waitFor();
        await page.locator('#verification-consent').check();
        const failedCreate = page.waitForResponse(response => response.url().endsWith('/session'));
        await page.locator('#primary-action').click();
        const response = await failedCreate;
        const json = await response.json();
        await page.getByRole('heading', { name: '暂时无法新建认证会话', exact: true }).waitFor();
        check(response.status(), 503, 'upstream API key failure is not a panel authentication 401');
        check(json.diagnostics.provider_http_status, 401, 'HTTP401 is preserved in error metadata');
        check(json.code, 'REALNAME_PROVIDER_AUTH_FAILED', 'API authentication has its own diagnosis');
        check((await page.locator('#notice-message').textContent()).includes('HTTP 401'), true, 'screenshot-readable message identifies the provider status');
        check((await page.locator('#diagnostic-info').textContent()).includes('新建认证会话'), true, 'visible diagnosis identifies create operation');
        check((await page.locator('#diagnostic-info').textContent()).includes('REALNAME_PROVIDER_AUTH_FAILED'), true, 'visible diagnosis includes stable error code');
        check((await page.locator('#diagnostic-info').textContent()).includes('插件 v' + require('../../RealNameVerify/config.json').version), true, 'visible diagnosis identifies the installed plugin version');
        check((await page.textContent('body')).includes('DO_NOT_LEAK'), false, 'provider body is not exposed to user');
        check(await page.evaluate(() => localStorage.getItem('auth_data')), 'Bearer realname-preview-panel-token', 'provider401 does not log out the panel account');
        check(creates, 1, 'failed creation is not automatically retried');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-diagnostics-auth.png'), fullPage: true });
        await page.locator('#primary-action').click();
        await page.getByRole('heading', { name: '完成实名认证，继续使用', exact: true }).waitFor();
        check(creates, 1, 'error-screen retry reads local status instead of rebilling');
        check(await page.locator('#diagnostic-info').isVisible(), false, 'successful local read clears stale error diagnostics');

        await page.goto(base + '/demo/login?state=create-tls-error');
        await page.locator('#verification-consent').check();
        await page.locator('#primary-action').click();
        await page.getByRole('heading', { name: '暂时无法新建认证会话', exact: true }).waitFor();
        check((await page.locator('#diagnostic-info').textContent()).includes('REALNAME_PROVIDER_TLS_FAILED'), true, 'TLS failure is not labelled an HTTP error');
        check((await page.locator('#diagnostic-info').textContent()).includes('cURL 60'), true, 'safe TLS errno is visible');
        check((await page.locator('#notice-message').textContent()).includes('勿关闭证书校验'), true, 'TLS advice never weakens certificate verification');
        await page.setViewportSize({ width: 320, height: 900 });
        await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'long diagnostics wrap on 320px dark layout');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-diagnostics-tls-mobile.png'), fullPage: true });
        await page.setViewportSize({ width: 1280, height: 1050 });
        await page.emulateMedia({ colorScheme: 'light', reducedMotion: 'no-preference' });

        await page.goto(base + '/demo/login?state=refresh-forbidden-error');
        await page.getByRole('heading', { name: '认证尚未完成', exact: true }).waitFor();
        await page.locator('#refresh-action').click();
        await page.getByRole('heading', { name: '暂时无法刷新认证结果', exact: true }).waitFor();
        check((await page.locator('#diagnostic-info').textContent()).includes('Didit HTTP 403'), true, 'refresh permission failure preserves upstream403');
        check((await page.locator('#diagnostic-info').textContent()).includes('刷新认证结果'), true, 'refresh has its own stage label');
        check(await page.evaluate(() => localStorage.getItem('auth_data')), 'Bearer realname-preview-panel-token', 'upstream403 never clears account login');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-diagnostics-refresh.png'), fullPage: true });
        check(errors.length, 0, 'real fixture diagnostic flows have no script errors');
    } finally { await context.close(); }

    // Backend local-storage failures must remain a different UI operation from remote create/refresh.
    const local = await browser.newContext();
    try {
        await local.addInitScript(() => localStorage.setItem('auth_data', 'Bearer local-error-fixture'));
        await local.route('**/api/v1/real-name-verify/status', route => route.fulfill({ status: 503, json: {
            code: 'REALNAME_STORAGE_UNAVAILABLE', message: '认证状态暂时不可用，请稍后重试。', plugin_version: '1.0.2',
        } }));
        const page = await local.newPage();
        await page.goto(base + '/real-name-verify');
        await page.getByRole('heading', { name: '暂时无法读取认证状态', exact: true }).waitFor();
        check((await page.locator('#diagnostic-info').textContent()).includes('REALNAME_STORAGE_UNAVAILABLE'), true, 'local read failure remains a local state error');
        check((await page.locator('#diagnostic-info').textContent()).includes('Didit HTTP'), false, 'local failure does not invent an upstream status');
    } finally { await local.close(); }

    const injected = await browser.newContext();
    try {
        await injected.addInitScript(() => localStorage.setItem('auth_data', 'Bearer metadata-error-fixture'));
        let operation = 'constructor';
        await injected.route('**/api/v1/real-name-verify/status', route => route.fulfill({ status: 503, json: {
            code: 'REALNAME_TEST', message: '<img src=x onerror=alert(1)>', plugin_version: '1.0.2',
            diagnostics: { operation, category: '<script>attack()</script>', provider_http_status: '401<secret>', curl_errno: 9999,
                api_key: 'DO_NOT_LEAK', url: 'https://private.example/private-session', body: { secret: 'DO_NOT_LEAK' } },
        } }));
        const page = await injected.newPage();
        await page.goto(base + '/real-name-verify');
        await page.getByRole('heading', { name: '暂时无法读取认证状态', exact: true }).waitFor();
        const diagnosis = await page.locator('#diagnostic-info').textContent();
        check(diagnosis.includes('DO_NOT_LEAK') || diagnosis.includes('private.example') || diagnosis.includes('constructor'), false, 'UI ignores unknown metadata and prototype operation names');
        check(diagnosis.includes('Didit HTTP') || diagnosis.includes('cURL'), false, 'UI requires typed known status and errno');
        check(await page.locator('#notice img').count(), 0, 'diagnostic messages are text, not executable HTML');
        operation = { toString: null, valueOf: null };
        const nextError = page.waitForResponse(response => response.url().endsWith('/status'));
        await page.locator('#primary-action').click();
        await nextError;
        await page.locator('#verification-card[aria-busy="false"]').waitFor();
        check((await page.locator('#diagnostic-info').textContent()).includes('REALNAME_TEST'), true, 'object-shaped operation metadata is ignored without coercion or hiding the error code');
    } finally { await injected.close(); }
    return count;
};
