'use strict';

const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');
const sharp = require('sharp');
const jsQR = require('jsqr');

async function checkDeviceImports(browser, base) {
    const subscription = '/s/demo-token?token=abc%2Bdef&types=vless%2Ctrojan&filter=%E9%A6%99%E6%B8%AF%20HK';
    const devices = [
        { name: 'Android', platform: 'android', clients: ['flclash', 'sing-box', 'hiddify', 'v2rayng'], screenshot: 'android',
          userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36', navigatorPlatform: 'Linux armv8l', userAgentDataPlatform: 'Android', maxTouchPoints: 5 },
        { name: 'iPhone', platform: 'ios', clients: ['sing-box', 'surge', 'hiddify', 'stash', 'quantumult-x'], screenshot: 'ios',
          userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', navigatorPlatform: 'iPhone', maxTouchPoints: 5 },
        { name: 'iPad desktop mode', platform: 'ios', clients: ['sing-box', 'surge', 'hiddify', 'stash', 'quantumult-x'],
          userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15', navigatorPlatform: 'MacIntel', maxTouchPoints: 5 },
        { name: 'Windows', platform: 'windows', clients: ['clash-party', 'hiddify'], screenshot: 'windows',
          userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36', navigatorPlatform: 'Win32', userAgentDataPlatform: 'Windows', maxTouchPoints: 0 },
        { name: 'macOS', platform: 'macos', clients: ['clash-verge', 'surge', 'hiddify', 'stash'],
          userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15', navigatorPlatform: 'MacIntel', userAgentDataPlatform: 'macOS', maxTouchPoints: 0 },
        { name: 'Linux', platform: 'linux', clients: ['clash-verge', 'hiddify'],
          userAgent: 'Mozilla/5.0 (X11; Linux x86_64) Chrome/130.0.0.0', navigatorPlatform: 'Linux x86_64', userAgentDataPlatform: 'Linux', maxTouchPoints: 0 },
        { name: 'Unknown', platform: 'unknown', clients: ['flclash', 'sing-box', 'clash-party', 'clash-verge', 'surge', 'hiddify', 'v2rayng', 'stash', 'quantumult-x'],
          userAgent: 'ExampleBrowser/1.0', navigatorPlatform: 'Unknown', maxTouchPoints: 0 },
    ];
    for (const device of devices) {
        const context = await browser.newContext({ userAgent: device.userAgent, viewport: { width: device.platform === 'windows' ? 1280 : 390, height: 980 }, colorScheme: 'light', deviceScaleFactor: device.platform === 'windows' ? 1 : 2 });
        try {
            await context.addInitScript(({ navigatorPlatform, userAgentDataPlatform, maxTouchPoints }) => {
                Object.defineProperty(navigator, 'platform', { configurable: true, value: navigatorPlatform });
                Object.defineProperty(navigator, 'maxTouchPoints', { configurable: true, value: maxTouchPoints });
                Object.defineProperty(navigator, 'userAgentData', { configurable: true, value: userAgentDataPlatform ? { platform: userAgentDataPlatform } : undefined });
                document.addEventListener('click', event => { if (event.target.closest?.('[data-client]')) event.preventDefault(); }, true);
            }, device);
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            await page.goto(base + subscription, { waitUntil: 'networkidle' });
            assert.equal(page.url(), base + subscription, 'Client apps only open after a click');
            assert.equal(await page.locator('.whale-download:visible').count(), device.platform === 'android' ? 1 : 0);
            if (device.platform === 'android') {
                const link = page.locator('.whale-download');
                assert.equal(await link.getAttribute('href'), 'https://app.shenzhenluluuniversity.tech/#platforms');
                assert.match(await link.getAttribute('rel'), /noreferrer/);
                assert.equal(await link.getAttribute('download'), null);
                assert.ok(await link.evaluate(el => el.getBoundingClientRect().bottom <= document.querySelector('.client-buttons').getBoundingClientRect().top));
            } else {
                assert.equal(await page.locator('.whale-download, link[rel=manifest]').count(), 0);
            }
            assert.equal(await page.locator('select').count(), 0, 'Client imports never require a dropdown');
            const visibleClients = () => page.locator('[data-client]:visible').evaluateAll(buttons => buttons.map(button => button.dataset.client));
            assert.deepEqual(await visibleClients(), device.clients, device.name + ' displays compatible app buttons');
            if (device.platform === 'unknown') {
                assert.equal(await page.locator('.platforms').isVisible(), false);
            } else {
                const deviceButton = page.locator('#device-label');
                const allButton = page.locator('#all-clients');
                const deviceLabel = await deviceButton.textContent();
                assert.equal(await deviceButton.getAttribute('aria-pressed'), 'true');
                await allButton.click();
                assert.equal(await allButton.getAttribute('aria-pressed'), 'true');
                assert.equal(await deviceButton.textContent(), deviceLabel);
                assert.equal((await visibleClients()).length, 9);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                await deviceButton.click();
                assert.deepEqual(await visibleClients(), device.clients);
                assert.equal(page.url(), base + subscription);
            }
            assert.equal(await page.locator('[data-client]:visible img.client-icon').evaluateAll(images => images.every(image => image.complete && image.naturalWidth > 0)), true, device.name + ' image icons load from embedded assets');
            for (const mask of await page.locator('[data-client]:visible svg.client-icon-mask').all()) {
                const pixels = await sharp(await mask.screenshot({ animations: 'disabled' })).stats();
                assert.ok(pixels.channels.slice(0, 3).some(channel => channel.max - channel.min > 20), device.name + ' transparent icon mask actually paints a visible glyph');
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            for (const client of device.clients) {
                const button = page.locator(`[data-client="${client}"]`);
                if (client === 'hiddify' && base.startsWith('http:')) {
                    assert.equal(await button.getAttribute('href'), null, 'Hiddify never gets an unsupported HTTP subscription');
                    await button.click({ force: true });
                    assert.ok((await page.getByRole('status').textContent()).includes('HTTPS'));
                    continue;
                }
                const native = new URL(await button.getAttribute('href'));
                assert.equal(native.protocol, (client === 'clash-party' ? 'mihomo' : client) + ':');
                let source;
                if (client === 'quantumult-x') source = JSON.parse(native.searchParams.get('remote-resource')).server_remote[0];
                else if (client === 'hiddify') source = native.pathname.slice(1) + native.search;
                else if (client === 'v2rayng') source = decodeURIComponent(native.searchParams.get('url'));
                else source = native.searchParams.get('url');
                const url = new URL(source);
                const flags = { flclash: 'meta', 'clash-party': 'meta', 'clash-verge': 'meta', 'sing-box': 'sing-box', surge: 'surge', stash: 'stash', 'quantumult-x': 'quantumult-x', hiddify: 'sing-box', v2rayng: null };
                assert.equal(url.origin, base);
                assert.equal(url.searchParams.get('token'), 'abc+def');
                assert.equal(url.searchParams.get('filter'), '香港 HK');
                assert.equal(url.searchParams.get('types'), 'vless,trojan');
                assert.equal(url.searchParams.get('raw'), '1');
                assert.equal(url.searchParams.get('flag'), flags[client]);
                await button.click();
                assert.ok((await page.getByRole('status').textContent()).includes('正在请求打开'));
                assert.equal(page.url(), base + subscription);
            }
            if (device.screenshot) {
                await page.goto(base + '/s/demo-token?preview_https=1', { waitUntil: 'networkidle' });
                assert.deepEqual(await page.locator('.type-tag').allTextContents(), ['VLESS', 'Trojan', 'Hysteria 2']);
                await page.screenshot({ path: path.join(__dirname, `output/${device.screenshot}.png`), fullPage: true, animations: 'disabled' });
                await page.locator('#import-controls').screenshot({ path: path.join(__dirname, `output/${device.screenshot}-icons.png`), animations: 'disabled' });
                const lightPartyIcon = device.platform === 'windows' ? await page.locator('[data-client="clash-party"] img').evaluate(image => image.currentSrc) : null;
                await page.emulateMedia({ colorScheme: 'dark' });
                await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
                await page.screenshot({ path: path.join(__dirname, `output/${device.screenshot}-dark.png`), fullPage: true, animations: 'disabled' });
                await page.locator('#import-controls').screenshot({ path: path.join(__dirname, `output/${device.screenshot}-icons-dark.png`), animations: 'disabled' });
                if (lightPartyIcon) assert.notEqual(await page.locator('[data-client="clash-party"] img').evaluate(image => image.currentSrc), lightPartyIcon, 'Clash Party switches to its official dark-theme artwork');
            }
            if (device.platform === 'android') {
                const manifest = await context.request.get(base + '/subscription-page/clients.webmanifest');
                assert.match(manifest.headers()['content-type'], /manifest\+json/);
                assert.equal((await manifest.json()).start_url, '/');
                await page.addInitScript(() => {
                    Object.defineProperty(navigator, 'getInstalledRelatedApps', { value: async () => {
                        if (location.hash === '#denied') throw new Error('Denied');
                        return location.hash === '#empty' ? [] : [{ platform: 'play', id: location.hash.slice(1) }];
                    }});
                });
                for (const id of ['com.v2ray.ang', 'com.follow.clash.dev', 'denied', 'empty', 'unrelated']) {
                    await page.goto(base + '/s/demo-token?preview_https=1#' + id);
                    await page.reload();
                    assert.equal(await page.locator('.whale-download').isVisible(), !id.startsWith('com.'));
                    if (id === 'com.v2ray.ang') {
                        assert.equal(await page.locator('[data-client]:visible').first().getAttribute('data-client'), 'v2rayng');
                        assert.equal(await page.locator('[data-installed]').count(), 1);
                    }
                    if (id === 'com.follow.clash.dev') assert.match(await page.locator('#import-hint').textContent(), /自动同步/);
                    assert.equal(await page.locator('[data-client]:visible').count(), 4);
                }
            }
            assert.deepEqual(errors, []);
        } finally { await context.close(); }
    }
}
(async () => {
    const browser = await chromium.launch({
        headless: true,
        ...(process.env.BROWSER_CHANNEL ? { channel: process.env.BROWSER_CHANNEL } : {}),
    });
    try {
        const base = process.env.PREVIEW_URL || 'http://127.0.0.1:8787';
        const context = await browser.newContext({ viewport: { width: 1440, height: 1100 } });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
        const externalRequests = [];
        page.on('request', request => {
            const url = request.url();
            if (!url.startsWith(base) && !url.startsWith('data:')) externalRequests.push(url);
        });
        await page.goto(base + '/s/demo-token', { waitUntil: 'networkidle' });
        await page.getByRole('heading', { name: '我的订阅' }).waitFor();
        const address = page.locator('#subscription-url');
        const eye = page.locator('#reveal-link');
        const qrButton = page.locator('#show-qr');
        assert.equal(await page.locator('.qr-code img').isVisible(), false);
        assert.equal(await address.isVisible(), false);
        assert.equal(await page.locator('.masked-url').textContent(), base + '/••••••••••••');
        assert.equal(await page.locator('.brand-logo').evaluate(image => image.complete && image.naturalWidth > 0), true);
        assert.deepEqual(externalRequests, []);
        assert.equal(await page.getByRole('meter').getAttribute('aria-valuenow'), '22.7');
        assert.equal(await page.locator('.gauge .value').getAttribute('stroke-dashoffset'), '77.3');
        const layout = await page.evaluate(() => {
            const card = document.querySelector('.subscription-card');
            const plan = document.querySelector('.plan').getBoundingClientRect();
            const details = document.querySelector('.details').getBoundingClientRect();
            return {
                background: getComputedStyle(document.body).backgroundColor,
                card: getComputedStyle(card).backgroundColor,
                sideBySide: plan.right <= details.left,
                stacked: card.getBoundingClientRect().bottom < document.querySelector('.subscription-link').getBoundingClientRect().top,
            };
        });
        assert.equal(layout.background, 'rgb(249, 249, 247)', 'CDS light canvas');
        assert.equal(layout.card, 'rgb(255, 255, 255)', 'CDS light panel');
        assert.ok(layout.sideBySide && layout.stacked, 'Desktop usage and details share a row above the address');
        await eye.click();
        assert.equal(await address.isVisible(), true);
        assert.equal(await page.locator('.masked-url').isVisible(), false);
        assert.equal(await address.evaluate(el => el.selectionEnd - el.selectionStart), (await address.inputValue()).length);
        await page.keyboard.press('Escape');
        assert.equal(await address.isVisible(), false);
        assert.equal(await eye.evaluate(el => el === document.activeElement), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

        // A configured image that cannot be decoded must leave a clean text brand.
        await page.locator('.brand-logo').evaluate(image => { image.src = 'data:image/png;base64,bm90LWltYWdl'; });
        await page.locator('.brand-logo').waitFor({ state: 'hidden' });
        assert.ok((await page.locator('.brand').textContent()).includes('NEXUS'));
        await page.reload({ waitUntil: 'networkidle' });

        {
            const url = await address.inputValue();
            await qrButton.click();
            const image = page.getByRole('dialog', { name: '订阅二维码' }).locator('.qr-code img');
            await image.waitFor({ state: 'visible' });
            const dataUri = await image.getAttribute('src');
            const svg = Buffer.from(dataUri.split(',')[1], 'base64');
            const { data, info } = await sharp(svg, { density: 192 }).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
            const decoded = jsQR(new Uint8ClampedArray(data), info.width, info.height);
            assert.ok(decoded, 'QR must be readable');
            assert.equal(decoded.data, url, 'QR must match link exactly');
            assert.equal(new URL(url).searchParams.get('raw'), '1');
            assert.equal(new URL(url).searchParams.has('flag'), false);
            await page.screenshot({ path: path.join(__dirname, 'output/qr-dialog.png'), animations: 'disabled' });
            await page.keyboard.press('Escape');
            await image.waitFor({ state: 'hidden' });
            assert.ok(await qrButton.evaluate(el => el === document.activeElement));
            await qrButton.click();
            await page.locator('#close-qr').click();
            assert.equal(await image.isVisible(), false);
            await qrButton.click();
            await page.mouse.click(10, 10);
            await image.waitFor({ state: 'hidden' });
        }
        const horizontal = await browser.newPage({ viewport: { width: 640, height: 200 } });
        await horizontal.goto(base + '/s/demo-token');
        await horizontal.locator('#show-qr').click();
        const landscapeQr = horizontal.locator('.qr-code img');
        const rect = await landscapeQr.boundingBox();
        assert.ok(rect.height >= 140 && rect.y >= 0 && rect.y + rect.height <= 200, 'Entire QR fits in a short horizontal viewport');
        const raster = await sharp(await landscapeQr.screenshot({ animations: 'disabled' })).ensureAlpha().raw().toBuffer({ resolveWithObject: true });
        assert.equal(jsQR(new Uint8ClampedArray(raster.data), raster.info.width, raster.info.height)?.data, await horizontal.locator('#subscription-url').inputValue());
        await horizontal.close();

        // Test clipboard success independently of OS clipboard access.
        await page.evaluate(() => {
            Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: async text => { window.__copied = text; } } });
        });
        await page.locator('[data-copy].primary-button').click();
        await page.getByRole('status').filter({ hasText: '订阅链接已复制' }).waitFor();
        assert.equal(await page.locator('.check-icon path').evaluate(el => getComputedStyle(el).animationName), 'check-draw');
        assert.equal(await page.locator('[data-copy]').evaluate(el => getComputedStyle(el, '::after').animationTimingFunction), 'linear');
        assert.equal(await page.evaluate(() => window.__copied), await page.locator('#subscription-url').inputValue());

        // Clipboard denied: selection fallback copies the subscription link.
        await page.evaluate(() => {
            navigator.clipboard.writeText = async () => { throw new Error('Denied'); };
            document.execCommand = command => { window.__fallbackCopy = command; return true; };
        });
        await page.locator('[data-copy].primary-button').click();
        assert.equal(await page.evaluate(() => window.__fallbackCopy), 'copy');
        assert.equal(await address.isVisible(), false, 'Successful fallback restores the mask');

        // Complete clipboard failure leaves selectable text and accurate instructions.
        await page.evaluate(() => { document.execCommand = () => false; });
        await page.locator('[data-copy].primary-button').click();
        await page.getByRole('status').filter({ hasText: 'Ctrl/Cmd' }).waitFor();
        assert.equal(await page.evaluate(() => document.activeElement.selectionEnd - document.activeElement.selectionStart), (await page.locator('#subscription-url').inputValue()).length);

        assert.equal(await address.isVisible(), true, 'Failed copy leaves the full URL visible');
        await eye.click();
        await page.goto(base + '/s/demo-token?preview_https=1');
        await page.screenshot({ path: path.join(__dirname, 'output/desktop.png'), fullPage: true, animations: 'disabled' });
        for (const width of [390, 320, 700, 701, 768]) {
            await page.setViewportSize({ width, height: 900 });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'No horizontal overflow at ' + width);
            if (width <= 700) assert.ok(await page.evaluate(() => document.querySelector('.plan').getBoundingClientRect().bottom < document.querySelector('.details').getBoundingClientRect().top));
            if (width === 390) await page.screenshot({ path: path.join(__dirname, 'output/mobile.png'), fullPage: true, animations: 'disabled' });
        }
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
        assert.equal(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(11, 11, 11)');
        await page.screenshot({ path: path.join(__dirname, 'output/dark.png'), fullPage: true, animations: 'disabled' });
        await page.emulateMedia({ colorScheme: 'light' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'light');
        assert.equal(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(249, 249, 247)', 'System light mode updates without reloading');
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'dark');
        assert.equal(await page.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(11, 11, 11)', 'A subsequent system theme change updates the same document');
        await page.emulateMedia({ colorScheme: 'light' });
        await page.waitForFunction(() => document.documentElement.dataset.theme === 'light');
        for (const nodes of ['missing', 'empty']) {
            await page.goto(base + '/s/demo-token?nodes=' + nodes);
            assert.equal(await page.locator('.node-types').count(), 0, 'Unavailable or empty node metadata hides the whole section');
            assert.equal(await page.getByRole('heading', { name: '我的订阅' }).isVisible(), true);
        }
        for (const [state, label] of Object.entries({ expired: '订阅已到期', exhausted: '流量已用尽', suspended: '账户已停用', inactive: '暂无订阅', lifetime: '长期有效' })) {
            await page.goto(base + '/s/demo-token?state=' + state);
            assert.ok((await page.textContent('body')).includes(label));
        }
        const raw = await context.request.get(base + '/s/demo-token?raw=1', { headers: { Accept: 'text/html' } });
        assert.equal(await raw.text(), 'DEMO_ORIGINAL_SUBSCRIPTION\n');
        const wildcard = await context.request.get(base + '/s/demo-token', { headers: { Accept: '*/*' } });
        assert.equal(await wildcard.text(), 'DEMO_ORIGINAL_SUBSCRIPTION\n');
        assert.deepEqual(errors, [], 'No JavaScript or CSP errors');

        const noJs = await browser.newContext({ javaScriptEnabled: false });
        const fallback = await noJs.newPage();
        await fallback.goto(base + '/s/demo-token');
        assert.ok((await fallback.locator('noscript').textContent()).includes('选中'));
        assert.ok(await fallback.locator('#subscription-url').inputValue());
        assert.equal(await fallback.locator('[data-client][href]').count() >= 7, true, 'Native links also work without JavaScript');
        assert.equal(await fallback.locator('.qr-code img').isVisible(), true, 'No-JS view still offers a QR code');
        assert.ok(await fallback.locator('#subscription-url').isVisible());
        assert.equal(await fallback.locator('.masked-url').isVisible(), false);
        await noJs.close();
        const noDialog = await browser.newPage();
        await noDialog.addInitScript(() => { HTMLDialogElement.prototype.showModal = undefined; });
        await noDialog.goto(base + '/s/demo-token');
        assert.equal(await noDialog.locator('.qr-code img').isVisible(), true);
        assert.equal(await noDialog.locator('#show-qr').isVisible(), false);
        await noDialog.close();
        await page.goto(base + '/s/demo-token?nodes=snell');
        assert.ok((await page.locator('.type-tag').allTextContents()).includes('Snell'));
        const animated = ['.flight-path', '.flight-sweep', '.flight-plane', '.status-dot', '.gauge .value', '.subscription-card', '.client-button'];
        const animationNames = () => page.evaluate(selectors => selectors.map(selector => getComputedStyle(document.querySelector(selector)).animationName), animated);
        assert.deepEqual(await animationNames(), ['flight-trail', 'flight-sweep', 'flight-plane-float', 'status-breathe', 'gauge-draw', 'message-fade-up', 'message-fade-up']);
        for (const selector of ['.flight-path', '.flight-sweep', '.gauge .value']) {
            assert.equal(await page.locator(selector).evaluate(el => getComputedStyle(el).animationTimingFunction), 'linear');
        }
        const motion = () => page.locator('.appearance').evaluate(el => getComputedStyle(el, '::before').transitionDuration);
        assert.notEqual(await motion(), '0s');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        assert.equal(await motion(), '0s');
        assert.deepEqual(await animationNames(), animated.map(() => 'none'));
        assert.equal(await page.locator('.gauge .value').evaluate(el => parseFloat(getComputedStyle(el).strokeDashoffset)), 77.3);
        assert.equal(await page.locator('.subscription-card').evaluate(el => getComputedStyle(el).opacity), '1');
        await page.locator('[data-mode=dark]').click();
        await page.reload();
        assert.equal(await page.locator('html').getAttribute('data-theme'), 'dark');
        assert.equal(await page.locator('[data-mode=dark]').getAttribute('aria-pressed'), 'true');
        await page.locator('[data-mode=system]').click();
        assert.equal(await page.locator('html').getAttribute('data-theme'), 'light');
        const restricted = await browser.newPage({ userAgent: 'Mozilla/5.0 (Linux; Android 14) MicroMessenger/8.0 MQQBrowser/6.2', viewport: { width: 320, height: 690 } });
        restricted.on('pageerror', error => errors.push(error.message));
        await restricted.goto(base + '/s/demo-token?filter=demo');
        assert.match(await restricted.locator('.restricted').textContent(), /微信/);
        assert.equal(await restricted.locator('#subscription-url,.qr-code,[data-client],.whale-download').count(), 0);
        await restricted.evaluate(() => Object.defineProperty(navigator, 'clipboard', { value: { writeText: async v => { window.copied = v; } } }));
        await restricted.screenshot({ path: path.join(__dirname, 'output/wechat.png'), fullPage: true, animations: 'disabled' });
        await restricted.locator('[data-copy]').click();
        assert.equal(await restricted.evaluate(() => window.copied), restricted.url());
        assert.ok(await restricted.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await restricted.close();
        assert.deepEqual(errors, []);
        await checkDeviceImports(browser, base);
        console.log('Browser checks passed: link masking, copy fallbacks, QR decoding and dialog controls, device/all switching (Android/iPhone/iPad/Windows/macOS/Linux/unknown), app detection, native imports, restricted browsers, Snell, theme and logo, reduced motion, 5 responsive widths, 5 alternate account states, raw bypass, no-JS and no-dialog fallback, no CSP errors.');
        await context.close();
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
