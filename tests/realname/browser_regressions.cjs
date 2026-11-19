'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const authSource = fs.readFileSync(path.join(__dirname, '../../RealNameVerify/resources/assets/auth.js'), 'utf8');
const guardSource = fs.readFileSync(path.join(__dirname, '../../RealNameVerify/resources/assets/guard.js'), 'utf8');
const origin = 'https://panel.example.test';
const accountA = 'Bearer account-a-fixture';
const accountB = 'Bearer account-b-fixture';

module.exports = async function regressions(browser) {
    let checks = 0;
    const cookieContext = await browser.newContext();
    try {
        await cookieContext.route(origin + '/**', route => route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Isolated cookie fixture</title><p>Local interception only</p>' }));
        const page = await cookieContext.newPage();
        await page.goto(origin + '/');
        await page.addScriptTag({ content: authSource });
        await cookieContext.addCookies([
            { name: 'auth_data', value: encodeURIComponent(JSON.stringify({ site: 'NEXUS', value: accountA })), domain: '.panel.example.test', path: '/', secure: true, sameSite: 'Lax' },
        ]);
        assert.equal(await page.evaluate(() => window.RealNameVerifyAuth.readToken(['auth_data', 'cookie_auth_data'], { readAuthCookie: true })), accountA);
        checks++;
        await page.evaluate(() => window.RealNameVerifyAuth.clear(['auth_data', 'cookie_auth_data']));
        assert.equal((await cookieContext.cookies()).filter(cookie => cookie.name === 'auth_data').length, 0, 'real Chromium domain-scoped Whale cookie is removed');
        checks++;
        assert.equal(await page.evaluate(() => window.RealNameVerifyAuth.readToken(['auth_data', 'cookie_auth_data'], { readAuthCookie: true })), null, 'cleared cookie cannot resurrect the previous identity');
        checks++;
    } finally { await cookieContext.close(); }

    for (const transport of ['fetch', 'xhr']) {
        for (const status of [200, 423]) {
            const context = await browser.newContext();
            try {
                await context.addInitScript(token => localStorage.setItem('auth_data', token), accountA);
                let release;
                let reached;
                const reachedPromise = new Promise(resolve => { reached = resolve; });
                const releasePromise = new Promise(resolve => { release = resolve; });
                await context.route(origin + '/**', async route => {
                    const target = new URL(route.request().url());
                    if (target.pathname.endsWith('/real-name-verify/status')) {
                        await route.fulfill({ json: { data: { required: true, verified: true } } });
                    } else if (target.pathname === '/api/v1/user/order/save') {
                        reached(); await releasePromise;
                        await route.fulfill({ status, json: status === 423 ? { code: 'REALNAME_REQUIRED' } : { data: { real_name_required: true } } });
                    } else if (target.pathname === '/real-name-verify') {
                        await route.fulfill({ contentType: 'text/html', body: '<!doctype html><h1>Unexpected stale navigation</h1>' });
                    } else {
                        await route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><script>' + authSource + '</script><script data-realname-guard>' + guardSource + '</script></head><body><h1>Guard race fixture</h1></body></html>' });
                    }
                });
                const page = await context.newPage();
                await page.goto(origin + '/#/dashboard');
                await page.waitForFunction(() => !document.documentElement.classList.contains('realname-checking'));
                const operation = page.evaluate(async ({ transport, accountA }) => {
                    if (transport === 'fetch') {
                        await fetch('/api/v1/user/order/save', { method: 'POST', headers: { Authorization: accountA } }).then(response => response.json());
                    } else {
                        await new Promise((resolve, reject) => {
                            const xhr = new XMLHttpRequest();
                            xhr.open('POST', '/api/v1/user/order/save');
                            xhr.setRequestHeader('Authorization', accountA);
                            xhr.onload = resolve; xhr.onerror = reject; xhr.send();
                        });
                    }
                }, { transport, accountA });
                await reachedPromise;
                await page.evaluate(token => localStorage.setItem('auth_data', token), accountB);
                release();
                await operation;
                // Flush response-clone JSON work and the following rendering task, not an arbitrary long wait.
                await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
                assert.equal(page.url(), origin + '/#/dashboard', `${transport} ${status} response from prior account cannot redirect the current account`);
                checks++;
                assert.equal(await page.evaluate(() => localStorage.getItem('auth_data')), accountB, 'late response does not clear or replace the current login');
                checks++;
            } finally { await context.close(); }
        }
    }

    // Immediate minimal-info handling is needed when the supported default router still waits for UUID.
    const info = await browser.newContext();
    try {
        await info.addInitScript(token => localStorage.setItem('auth_data', token), accountA);
        await info.route(origin + '/**', route => {
            const target = new URL(route.request().url());
            if (target.pathname.endsWith('/real-name-verify/status')) return route.fulfill({ json: { data: { required: true, verified: true } } });
            if (target.pathname === '/api/v1/user/info') return route.fulfill({ json: { data: { id: 1, email: 'fictional@example.test', real_name_required: true } } });
            if (target.pathname === '/real-name-verify') return route.fulfill({ contentType: 'text/html', body: '<!doctype html><h1>KYC fixture</h1>' });
            return route.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><script>' + authSource + '</script><script data-realname-guard>' + guardSource + '</script></head><body><h1>Router fixture</h1></body></html>' });
        });
        const page = await info.newPage();
        await Promise.all([
            page.waitForResponse(response => response.url().endsWith('/real-name-verify/status')),
            page.goto(origin + '/#/login'),
        ]);
        await page.evaluate(token => {
            const xhr = new XMLHttpRequest(); xhr.open('GET', '/api/v1/user/info');
            xhr.setRequestHeader('Authorization', token); xhr.send();
        }, accountA);
        await page.locator('.realname-dashboard-primary').waitFor();
        assert.equal(page.url(), origin + '/#/login', 'minimal info shows a path to KYC without redirecting the router');
        checks++;
    } finally { await info.close(); }
    return checks;
};
