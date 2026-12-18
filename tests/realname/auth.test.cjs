'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../RealNameVerify/resources/assets/auth.js'), 'utf8');

function fixture() {
    const local = new Map();
    const session = new Map();
    const document = { cookie: '' };
    const adapter = map => ({ getItem: key => map.get(key) ?? null, removeItem: key => map.delete(key) });
    const window = { localStorage: adapter(local), sessionStorage: adapter(session), document,
        location: { origin: 'https://panel.example.test' } };
    vm.runInNewContext(source, { window, URL, Date, Object, Number, Array });
    return { window, local, session, document, auth: window.RealNameVerifyAuth };
}
const bearer = 'Bearer panel-credential-fixture';

test('Whale auth_data is sent verbatim, without adding a second Bearer', () => {
    const { local, auth } = fixture();
    local.set('auth_data', bearer);
    assert.equal(auth.readToken(['auth_data']), bearer);
});
test('subscription token is never used as a panel credential', () => {
    const { local, auth } = fixture();
    local.set('token', 'fictional-subscription-token');
    assert.equal(auth.readToken(['token']), null);
    assert.equal(auth.readToken(['auth_data']), null);
    assert.equal(auth.tokenFromValue({ token: bearer }), null);
});
test('default Vue wrapper uses absolute expiry, not time plus expiry', () => {
    const { local, auth } = fixture();
    local.set('VUE_NAIVE_ACCESS_TOKEN', JSON.stringify({ value: bearer, time: Date.now() - 100000, expire: Date.now() - 1 }));
    assert.equal(auth.readToken(['VUE_NAIVE_ACCESS_TOKEN']), null);
    local.set('VUE_NAIVE_ACCESS_TOKEN', JSON.stringify({ value: bearer, time: 1, expire: Date.now() + 60000 }));
    assert.equal(auth.readToken(['VUE_NAIVE_ACCESS_TOKEN']), bearer);
});
test('zero expiry permits a deliberately non-expiring wrapper', () => {
    const { auth } = fixture();
    assert.equal(auth.tokenFromValue({ value: bearer, expire: 0 }), bearer);
});
test('nonfinite, negative and malformed wrapper expiry cannot authenticate', () => {
    const { auth } = fixture();
    for (const expire of [-1, 'not-a-time', Infinity, NaN]) assert.equal(auth.tokenFromValue({ value: bearer, expire }), null);
});
test('cookie_auth_data supports object and raw-string forms', () => {
    const { local, auth } = fixture();
    local.set('cookie_auth_data', JSON.stringify({ site: 'NEXUS', value: bearer }));
    assert.equal(auth.readToken(['auth_data', 'cookie_auth_data']), bearer);
    local.set('cookie_auth_data', bearer);
    assert.equal(auth.readToken(['auth_data', 'cookie_auth_data']), bearer);
});
test('Whale credential ordering follows local auth, cookie, window, then backup', () => {
    const { local, document, window, auth } = fixture();
    const keys = ['auth_data', 'cookie_auth_data'];
    const opts = { readAuthCookie: true, readWindowAuth: true };
    local.set('cookie_auth_data', 'Bearer backup-credential');
    window.authDataInStorage = 'Bearer window-credential';
    document.cookie = 'other=setting; auth_data=' + encodeURIComponent(JSON.stringify({ site: 'NEXUS', value: 'Bearer cookie-credential' }));
    assert.equal(auth.readToken(keys, opts), 'Bearer cookie-credential');
    local.set('auth_data', bearer);
    assert.equal(auth.readToken(keys, opts), bearer);
    local.delete('auth_data'); document.cookie = '';
    assert.equal(auth.readToken(keys, opts), 'Bearer window-credential');
    window.authDataInStorage = null;
    assert.equal(auth.readToken(keys, opts), 'Bearer backup-credential');
});
test('other themes do not accidentally consume a leftover Whale cookie or global', () => {
    const { document, window, auth } = fixture();
    document.cookie = 'auth_data=' + encodeURIComponent(JSON.stringify({ value: bearer }));
    window.authDataInStorage = bearer;
    assert.equal(auth.readToken(['VUE_NAIVE_ACCESS_TOKEN']), null);
});
test('sessionStorage is supported only for explicitly permitted keys', () => {
    const { local, session, auth } = fixture();
    session.set('auth_data', bearer);
    local.set('unrelated-secret', 'Bearer unrelated-credential');
    assert.equal(auth.readToken(['auth_data']), bearer);
    assert.equal(auth.readToken(['missing']), null);
});
test('storage-denied browsers return no credential instead of throwing', () => {
    const { window, auth } = fixture();
    Object.defineProperty(window, 'localStorage', { get() { throw new Error('denied'); } });
    Object.defineProperty(window, 'sessionStorage', { get() { throw new Error('denied'); } });
    assert.equal(auth.readToken(['auth_data']), null);
});
test('malformed JSON, arrays, metadata and deep wrappers cannot become credentials', () => {
    const { auth } = fixture();
    for (const value of ['{broken', '["secret"]', 'null', 'undefined', '', { metadata: bearer }, [bearer], { value: { value: { value: { value: bearer } } } }]) {
        assert.equal(auth.tokenFromValue(value), null, String(value));
    }
});
test('header control characters are rejected', () => {
    const { auth } = fixture();
    for (const value of ['Bearer good\r\nX-Header: bad', 'Bearer token\u0000value', 'Bearer invalid space value']) assert.equal(auth.tokenFromValue(value), null);
});
test('same-origin endpoint checks reject protocol changes, credentials, and misleading hosts', () => {
    const { auth } = fixture();
    assert.equal(auth.sameOriginUrl('/api/v1/real-name-verify/status'), 'https://panel.example.test/api/v1/real-name-verify/status');
    assert.equal(auth.sameOriginUrl('/#/dashboard'), 'https://panel.example.test/#/dashboard');
    for (const url of ['https://evil.example/status', '//evil.example/status', 'http://panel.example.test/status', 'https://user:pass@panel.example.test/status', 'javascript:alert(1)', 'data:text/html,test', '/\\evil.example', '/bad\npath']) {
        assert.equal(auth.sameOriginUrl(url), null, url);
    }
});
test('an HTTP panel cannot receive credentials even at the same origin', () => {
    const { auth, window } = fixture();
    for (const host of ['panel.example.test', 'localhost.example.test', '192.168.0.10']) {
        window.location.origin = 'http://' + host;
        assert.equal(auth.sameOriginUrl('/api/v1/real-name-verify/status'), null);
    }
    for (const host of ['localhost', '127.0.0.1', '[::1]']) {
        window.location.origin = 'http://' + host + ':8790';
        assert.equal(auth.sameOriginUrl('/status'), window.location.origin + '/status');
    }
});
test('hosted Didit links require proper HTTPS Didit subdomains and standard port', () => {
    const { auth } = fixture();
    assert.equal(auth.safeDiditUrl('https://verify.didit.me/session/fictional'), 'https://verify.didit.me/session/fictional');
    assert.equal(auth.safeDiditUrl('https://didit.me:443/session/test'), 'https://didit.me/session/test');
    for (const url of ['http://verify.didit.me/session/test', 'https://verify.didit.me.evil.example/session/test', 'https://evildidit.me/session/test', 'https://evil.example@verify.didit.me/session/test', 'https://verify.didit.me:444/session/test', '//verify.didit.me/session/test', 'javascript:alert(1)', 'https://verify.didit.me\\@evil.example']) {
        assert.equal(auth.safeDiditUrl(url), null, url);
    }
});
test('switch-account also expires current-domain cookies used by Whale', () => {
    const { window, document, auth } = fixture();
    window.location.hostname = 'panel.example.test';
    const writes = [];
    Object.defineProperty(document, 'cookie', { get: () => '', set: value => writes.push(value) });
    auth.clear(['auth_data']);
    assert.equal(writes.length, 6);
    for (const name of ['auth_data', 'token']) {
        assert.ok(writes.some(value => value.startsWith(name + '=;') && !value.includes('Domain=')));
        assert.ok(writes.some(value => value.startsWith(name + '=;') && value.endsWith('Domain=panel.example.test')));
        assert.ok(writes.some(value => value.startsWith(name + '=;') && value.endsWith('Domain=.panel.example.test')));
    }
});

test('switch-account clears only specified authentication keys and explicit cookies', () => {
    const { local, session, window, document, auth } = fixture();
    local.set('auth_data', bearer); session.set('auth_data', bearer);
    local.set('theme-preference', 'dark'); local.set('token', 'subscription-fixture');
    window.authDataInStorage = bearer;
    const writes = [];
    Object.defineProperty(document, 'cookie', { get: () => '', set: value => writes.push(value) });
    auth.clear(['auth_data', 'token']);
    assert.equal(local.has('auth_data'), false); assert.equal(session.has('auth_data'), false);
    assert.equal(local.has('token'), false); assert.equal(local.get('theme-preference'), 'dark');
    assert.equal(window.authDataInStorage, null);
    assert.equal(writes.length, 2); assert.ok(writes.every(value => value.includes('Max-Age=0; Path=/;')));
});
