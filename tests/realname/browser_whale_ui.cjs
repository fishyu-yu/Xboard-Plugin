'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');

module.exports = async function whaleUiChecks(browser, base) {
    let checks = 0;
    const check = (actual, expected, message) => { assert.equal(actual, expected, message); checks++; };
    const context = await browser.newContext({ viewport: { width: 1280, height: 1050 }, colorScheme: 'light' });
    try {
        // The legacy resolved cache must not pin a system-preference user to dark mode.
        await context.addInitScript(() => localStorage.setItem('theme', 'dark'));
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(base + '/demo/login?state=unverified');
        await page.locator('#verification-card[aria-busy="false"]').waitFor();
        const layout = await page.evaluate(() => {
            const header = document.querySelector('.portal-header-inner');
            const main = document.querySelector('.verification-page');
            const grid = document.querySelector('.verification-layout');
            const card = document.querySelector('.verification-card');
            return { headerHeight: header.getBoundingClientRect().height, maxWidth: getComputedStyle(main).maxWidth,
                width: main.getBoundingClientRect().width, padding: getComputedStyle(main).paddingLeft,
                columns: getComputedStyle(grid).gridTemplateColumns.split(' ').length,
                radius: getComputedStyle(card).borderRadius, border: getComputedStyle(card).borderTopColor,
                background: getComputedStyle(document.body).backgroundColor,
                primary: getComputedStyle(document.querySelector('#primary-action')).backgroundColor,
                heading: getComputedStyle(document.querySelector('h1')).fontSize };
        });
        check(await page.title(), 'Whale Network Inc. 实名认证', 'page title identifies the merchant');
        check(await page.locator('.brand').innerText(), 'Whale Network Inc.', 'header uses the full merchant name');
        check((await page.locator('.page-footer').innerText()).includes('Whale Network Inc.'), true, 'footer shows the same merchant');
        check(layout.headerHeight, 64, 'desktop dock follows Whale 2.4');
        check(layout.width, 880, 'portal content aligns with the 880px dock');
        check(layout.padding, '0px', 'cards align with the edge of the dock');
        check(layout.columns, 2, 'desktop uses state and guidance columns');
        check(layout.radius, '18px', 'portal cards use 18px rounding');
        check(layout.border, 'rgba(0, 0, 0, 0.12)', 'border token matches active Whale theme');
        check(layout.background, 'rgb(245, 245, 245)', 'light background matches current portal');
        check(await page.evaluate(() => localStorage.getItem('whale-appearance')), null, 'legacy dark cache is not mistaken for a saved dark preference');
        check(layout.primary, 'rgb(23, 23, 23)', 'primary action is ink, not a blue or warm-grey default');
        check(layout.heading, '42px', 'page title follows Whale type scale');
        const menu = page.locator('.portal-menu-button');
        await menu.focus();
        await page.keyboard.press('Enter');
        check(await page.getByRole('navigation', { name: '用户中心导航' }).getByRole('link').count(), 8, 'keyboard opens all eight Whale routes');
        await page.keyboard.press('Tab');
        await page.keyboard.press('Escape');
        check(await menu.evaluate(element => element === document.activeElement && !element.parentElement.open), true, 'Escape closes navigation and restores focus');
        check(await page.locator('.verification-steps li').count(), 3, 'guide contains a real three-step process, not fabricated progress');
        check(await page.locator('.brand-mark > svg').evaluate(element => getComputedStyle(element).visibility), 'visible', 'bundled original Whale mark paints without a network image');
        check(await page.locator('#service-message').isVisible(), false, 'unverified state avoids duplicate boilerplate');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-whale-desktop.png'), fullPage: true });

        const toggle = page.locator('#theme-toggle');
        await toggle.click();
        check(await page.locator('#appearance-menu').isVisible(), true, 'appearance menu opens');
        check(await page.getByRole('menuitemradio').count(), 3, 'appearance menu offers system, light and dark');
        await page.getByRole('menuitemradio', { name: '深色', exact: true }).click();
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
        check(await page.evaluate(() => localStorage.getItem('whale-appearance')), 'dark', 'selected preference uses Whale actual storage key');
        check(await page.evaluate(() => document.body.classList.contains('dark-theme')), true, 'Whale dark body marker stays compatible');
        check(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(10, 10, 10)', 'manual dark palette is exact');
        check(await page.locator('.verification-card').evaluate(element => getComputedStyle(element).backgroundColor), 'rgb(23, 23, 23)', 'dark surface matches Whale');
        check(await toggle.getAttribute('aria-expanded'), 'false', 'selection closes the menu');
        check(await toggle.evaluate(element => element === document.activeElement), true, 'selection restores trigger focus');
        await page.emulateMedia({ colorScheme: 'light' });
        await page.reload();
        await page.locator('#verification-card[aria-busy="false"]').waitFor();
        check(await page.evaluate(() => document.documentElement.dataset.theme), 'dark', 'manual choice survives reload and system light');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-whale-dark.png'), fullPage: true });

        await toggle.click();
        await page.getByRole('menuitemradio', { name: '跟随系统', exact: true }).click();
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'light');
        check(await page.evaluate(() => localStorage.getItem('whale-appearance')), 'system', 'system is stored as a preference rather than a resolved color');
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
        check(await page.evaluate(() => localStorage.getItem('theme')), 'dark', 'legacy resolved cache follows system without taking over preference');
        await page.emulateMedia({ colorScheme: 'light' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'light');
        await page.evaluate(() => {
            localStorage.setItem('whale-appearance', 'dark');
            window.dispatchEvent(new StorageEvent('storage', { key: 'whale-appearance', newValue: 'dark' }));
        });
        check(await page.evaluate(() => document.documentElement.dataset.theme), 'dark', 'cross-tab preference changes are applied live');
        await toggle.focus();
        await page.keyboard.press('ArrowDown');
        check(await page.getByRole('menuitemradio', { name: '跟随系统', exact: true }).evaluate(element => element === document.activeElement), true, 'keyboard opens at the first appearance option');
        await page.keyboard.press('End');
        check(await page.getByRole('menuitemradio', { name: '深色', exact: true }).evaluate(element => element === document.activeElement), true, 'End moves to last option');
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowDown');
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'light');
        check(await page.evaluate(() => localStorage.getItem('whale-appearance')), 'light', 'keyboard selection persists the intended mode');
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        check(await page.evaluate(() => document.documentElement.dataset.theme), 'light', 'explicit light preference wins over a dark operating system');
        await toggle.click();
        await page.keyboard.press('Escape');
        check(await page.locator('#appearance-menu').isVisible(), false, 'Escape closes appearance menu');
        check(await toggle.evaluate(element => element === document.activeElement), true, 'Escape restores trigger focus');
        await toggle.click();
        await page.keyboard.press('Tab');
        check(await page.locator('#appearance-menu').isVisible(), false, 'Tab closes appearance choices');
        check(await page.locator('#switch-account').evaluate(element => element === document.activeElement), true, 'Tab advances from appearance trigger to next account control');
        await toggle.click();
        await page.locator('h1').click();
        check(await page.locator('#appearance-menu').isVisible(), false, 'clicking outside closes appearance menu');

        for (const width of [1280, 880, 851, 761, 760, 375, 320]) {
            await page.setViewportSize({ width, height: 900 });
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, width + 'px has no horizontal overflow');
            const brand = await page.locator('.brand').boundingBox();
            const trigger = await menu.boundingBox();
            check(brand.x + brand.width < trigger.x, true, width + 'px leaves space between the brand and navigation');
            check(await page.locator('.brand > span:last-child').evaluate(el => el.scrollWidth <= el.clientWidth && el.scrollHeight <= el.clientHeight), true, width + 'px keeps the full merchant name visible');
            check(await page.locator('.verification-layout').evaluate(element => getComputedStyle(element).gridTemplateColumns.split(' ').length), width <= 760 ? 1 : 2, width + 'px uses the expected column layout');
        }
        check(await page.locator('.portal-header-inner').evaluate(element => element.getBoundingClientRect().height), 56, 'mobile dock follows Whale 56px scale');
        await menu.click();
        check(await page.locator('.portal-menu').evaluate(element => {
            const bounds = element.getBoundingClientRect();
            return bounds.left >= 0 && bounds.right <= innerWidth;
        }), true, 'open navigation fits the 320px viewport');
        await page.locator('.portal-header').click({ position: { x: 10, y: 10 } });
        check(await page.locator('.portal-menu').isVisible(), false, 'outside click closes navigation');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-whale-mobile.png'), fullPage: true });
        await page.locator('#consent-privacy').click();
        check(await page.locator('#privacy').evaluate(el => document.activeElement === el), true, 'privacy shortcut takes keyboard focus to the disclosure');
        check(await page.locator('#verification-consent').isChecked(), false, 'reading a policy never implies consent');
        check(await page.locator('#privacy-link').getAttribute('target'), '_blank', 'signed-in browser keeps the verification tab open');
        await page.goto(base + '/demo/login?state=approved');
        await page.getByRole('heading', { name: '实名认证已完成', exact: true }).waitFor();
        await page.locator('#verification-card[aria-busy="false"]').waitFor();
        check(await page.locator('#success-icon').isVisible(), true, 'approved SVG icon has its hidden attribute actually removed');
        check(await page.locator('#success-icon').getAttribute('hidden'), null, 'SVG success state uses a reflected attribute, not an inert property');
        await page.goto(base + '/demo/login?state=pending');
        await page.getByRole('heading', { name: '认证尚未完成', exact: true }).waitFor();
        check(await page.locator('#success-icon').isVisible(), false, 'pending state never displays an approval check');
        check(await page.locator('#verification-card').getAttribute('data-state'), 'pending', 'semantic state drives only the appearance, not authorization');
        check(await page.locator('.clock-icon').isVisible(), true, 'pending has a waiting icon');
        for (const state of ['declined', 'expired', 'abandoned', 'limit', 'review', 'exempt']) {
            await page.goto(base + '/demo/login?state=' + state);
            await page.locator('#verification-card[aria-busy="false"]').waitFor();
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, state + ' fits at 320px');
            check(await page.locator('#success-icon').isVisible(), false, state + ' is not an approval');
            check(await page.locator('#guide-steps').isVisible(), state !== 'exempt', state + ' gets relevant instructions');
        }
        await page.setViewportSize({ width: 375, height: 812 });
        const apiCalls = [];
        page.on('request', request => { if (request.url().includes('/api/')) apiCalls.push(request); });
        await page.goto(base + '/demo/login?state=anonymous');
        await page.getByRole('heading', { name: '认证说明', exact: true }).waitFor();
        check(await page.locator('.verification-layout > :first-child').evaluate(el => el.matches('aside')), true, 'public instructions precede web login in a signed-out WebView');
        check(await page.locator('#privacy-link').getAttribute('target'), '_self', 'public policy works without popup support');
        check(await page.locator('#privacy-link').evaluate(el => el.getBoundingClientRect().bottom <= innerHeight), true, 'policy visible on first screen');
        check(await page.locator('#verification-consent').isVisible(), false, 'public instructions cannot create sessions');
        await page.screenshot({ path: path.join(__dirname, '../output/realname-webview.png'), fullPage: true });
        await page.route('https://example.test/privacy', route => route.fulfill({ contentType: 'text/plain', body: 'Privacy fixture' }));
        await page.locator('#privacy-link').click();
        await page.waitForURL('https://example.test/privacy');
        check(apiCalls.length, 0, 'no API calls required to read instructions and policy');
        check(errors.length, 0, 'theme controls and state transitions introduce no page exceptions');
    } finally { await context.close(); }

    const restricted = await browser.newContext({ colorScheme: 'dark' });
    try {
        await restricted.addInitScript(() => {
            Storage.prototype.getItem = function () { throw new Error('Storage disabled for test'); };
            Storage.prototype.setItem = function () { throw new Error('Storage disabled for test'); };
        });
        const page = await restricted.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(base + '/real-name-verify');
        await page.getByRole('heading', { name: '登录后查看认证状态', exact: true }).waitFor();
        check(await page.evaluate(() => document.documentElement.dataset.theme), 'dark', 'restricted storage still falls back to system preference');
        await page.locator('#theme-toggle').click();
        await page.getByRole('menuitemradio', { name: '浅色', exact: true }).click();
        check(await page.evaluate(() => document.documentElement.dataset.theme), 'light', 'manual appearance remains usable in memory without storage');
        check(errors.length, 0, 'denied storage does not break the public verification shell');
    } finally { await restricted.close(); }
    return checks;
};
