const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');
const { createHash } = require('node:crypto');

const projectRoot = path.resolve(__dirname, '../..');
const loader = fs.readFileSync(path.join(projectRoot, 'resources/views/partials/deferred-scripts.blade.php'), 'utf8')
    .replace(/\{\{--[\s\S]*?--\}\}/g, '')
    .replaceAll('{{ csrf_token() }}', 'test-nonce');
const jquery = fs.readFileSync(require.resolve('jquery'), 'utf8');
async function insertLoader(page) {
    await page.evaluate(source => {
        const script = document.createElement('script');
        script.nonce = 'test-nonce';
        script.textContent = source;
        document.body.append(script);
    }, loader.match(/<script[^>]*>([\s\S]*)<\/script>/)[1]);
}

async function openPage(t, body, assets = {}, { late = false } = {}) {
    const browser = await chromium.launch({ headless: true });
    t.after(() => browser.close());
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('https://scripts.test/**', async route => {
        const url = new URL(route.request().url());
        if (url.pathname === '/') {
            await route.fulfill({
                contentType: 'text/html',
                headers: { 'Content-Security-Policy': `script-src 'nonce-test-nonce' 'strict-dynamic' 'unsafe-hashes' 'sha256-${createHash("sha256").update("pageHandler()").digest("base64")}'; object-src 'none'` },
                body: `<!doctype html><html><head><script nonce="test-nonce" src="/jquery.js"></script>
                    <script nonce="test-nonce" type="module" src="/app.js"></script></head><body>
                    <template id="deferred-page-scripts">${body}</template>${late ? '' : loader}</body></html>`,
            });
            return;
        }
        if (url.pathname === '/favicon.ico') {
            await route.fulfill({ status: 204, body: '' });
            return;
        }
        if (url.pathname === '/missing.js') {
            await route.fulfill({ status: 404, body: '' });
            return;
        }
        const asset = assets[url.pathname];
        // Delay responses to expose ordering bugs without fixed test sleeps.
        if (asset && asset.beforeResponse) {
            await asset.beforeResponse(page);
        }
        const source = url.pathname === '/jquery.js' ? jquery
            : url.pathname === '/app.js' ? 'window.appReady = true;'
                : asset && asset.source;
        assert.ok(source, `Unexpected request: ${url.pathname}`);
        await route.fulfill({ contentType: 'text/javascript', body: source });
    });
    await page.goto('https://scripts.test/');
    if (late) {
        await insertLoader(page);
    }
    return { page, errors };
}

test('waits for modules, restores markup, preserves globals and runs late jQuery callbacks once', async t => {
    const { page, errors } = await openPage(t, `
        <div id="modal"><button id="button" onclick="pageHandler()">Click</button></div>
        <script nonce="test-nonce">
            if (!window.appReady || !document.getElementById('modal')) throw new Error('Not ready');
            var pageValue = 41;
            function pageHandler() { window.clicked = pageValue + 1; }
            $(function () { window.readyRuns = (window.readyRuns || 0) + 1; });
            window.scriptNonce = document.currentScript.nonce;
        </script>`);
    await page.waitForFunction(() => window.readyRuns === 1);
    await page.locator('#button').click();
    assert.deepEqual(await page.evaluate(() => [window.clicked, window.pageValue, window.scriptNonce]), [42, 41, 'test-nonce']);
    assert.equal(await page.locator('#deferred-page-scripts').count(), 0);
    assert.deepEqual(errors, []);
});

test('waits for external scripts in source order and continues after a failed download', async t => {
    const { page, errors } = await openPage(t, `
        <script nonce="test-nonce">window.order = ['inline'];</script>
        <script nonce="test-nonce" src="/first.js" data-example="preserved"></script>
        <script nonce="test-nonce" src="/second.js"></script>
        <script nonce="test-nonce" src="/missing.js"></script>
        <script nonce="test-nonce">window.order.push('finished');</script>`, {
        '/first.js': {
            beforeResponse: page => page.waitForFunction(() => window.order && window.order[0] === 'inline'),
            source: `window.order.push(document.currentScript.dataset.example); window.vendorReady = true;`,
        },
        '/second.js': {
            source: `if (!window.vendorReady) throw new Error('Wrong order'); window.order.push('second');`,
        },
    });
    await page.waitForFunction(() => window.order && window.order.includes('finished'));
    assert.deepEqual(await page.evaluate(() => window.order), ['inline', 'preserved', 'second', 'finished']);
    assert.deepEqual(errors, []);
});

test('preserves data scripts and nested templates without executing their contents', async t => {
    const { page, errors } = await openPage(t, `
        <script type="application/json" id="config">{"enabled":true}</script>
        <script type="text/template" id="html-template"><strong>Example</strong></script>
        <template id="nested"><script>throw new Error('Nested template executed');</script></template>
        <script nonce="test-nonce">window.configValue = JSON.parse(document.getElementById('config').textContent);</script>`);
    await page.waitForFunction(() => window.configValue);
    assert.deepEqual(await page.evaluate(() => window.configValue), { enabled: true });
    assert.equal(await page.locator('#html-template').textContent(), '<strong>Example</strong>');
    assert.equal(await page.evaluate(() => document.getElementById('nested').content.querySelectorAll('script').length), 1);
    assert.deepEqual(errors, []);
});

test('activates inline modules without stalling later scripts and skips nomodule scripts', async t => {
    const { page, errors } = await openPage(t, `
        <script nonce="test-nonce" type="module">window.inlineModuleReady = true;</script>
        <script nonce="test-nonce" nomodule src="/should-not-load.js"></script>
        <script nonce="test-nonce">window.finished = true;</script>`);
    await page.waitForFunction(() => window.finished && window.inlineModuleReady);
    assert.deepEqual(errors, []);
});

test('can activate after DOMContentLoaded and cannot replay a consumed template', async t => {
    const { page, errors } = await openPage(t, `
        <script nonce="test-nonce">window.runs = (window.runs || 0) + 1;</script>`, {}, { late: true });
    await page.waitForFunction(() => window.runs === 1);
    await insertLoader(page);
    assert.equal(await page.evaluate(() => window.runs), 1);
    assert.deepEqual(errors, []);
});
