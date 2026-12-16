const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');
const http = require('node:http');
const os = require('node:os');
const { chromium } = require('playwright');

const projectRoot = path.resolve(__dirname, '../..');
const entries = {
    app: 'resources/assets/js/app.js',
    styles: 'resources/assets/css/all.css',
    tableStyles: 'resources/assets/css/bootstrap-table.css',
    table: 'resources/assets/js/bootstrap-table-legacy.js',
    locales: 'resources/assets/js/bootstrap-table-locales.js',
    english: 'resources/assets/js/bootstrap-table-en-US.js',
    chart: 'resources/assets/js/chart-legacy.js',
    calendar: 'resources/assets/js/snipeit-calendar.js',
};

async function fixture(asset, development) {
    const loader = (await fs.readFile(path.join(projectRoot, 'resources/views/partials/deferred-scripts.blade.php'), 'utf8'))
        .replace(/\{\{--[\s\S]*?--\}\}/g, '').replaceAll('{{ csrf_token() }}', 'test-nonce');
    return `<!doctype html><html><head>
        <meta name="baseUrl" content="/">
        <meta name="language" content="en-US">
        <meta name="language-direction" content="ltr">
        <meta name="csrf-token" content="test-nonce">
        <script>window.snipeit = { settings: { per_page: 20, first_day_of_week: 0 }, i18n: { processing: 'Processing' } };</script>
        ${development ? '<script type="module" src="/@vite/client"></script>' : ''}
        <link id="main-styles" rel="stylesheet" href="${asset(entries.styles)}">
        <link rel="stylesheet" href="${asset(entries.tableStyles)}">
        </head><body><main class="wrapper">
        <input id="legacy-date"><select id="legacy-select"><option value="1">Example</option></select>
        <div id="calendar"></div>
        <canvas id="signature-canvas" width="320" height="120" style="display:block"></canvas>
        <script type="module" src="${asset(entries.app)}"></script>
        <template id="deferred-page-scripts">
            <table id="legacy-table"><thead><tr><th data-field="id">ID</th></tr></thead></table>
            <script src="${asset(entries.table)}"></script>
            <script src="${asset(entries.locales)}"></script>
            <script src="${asset(entries.english)}"></script>
            <script src="${asset(entries.chart)}"></script>
            <script type="module" src="${asset(entries.calendar)}"></script>
            <script nonce="test-nonce">
                $(function () {
                    $('#legacy-select').select2();
                    $('#legacy-date').datetimepicker();
                    $('#legacy-table').bootstrapTable({ data: [{ id: 1 }] });
                    window.testCalendar = snipeitCalendar.init('calendar', { events: [], urlState: false });
                    window.testSignaturePad = new SignaturePad(document.getElementById('signature-canvas'));
                    window.legacyReady = true;
                });
            </script>
        </template>${loader}</main></body></html>`;
}

async function checkLegacyPage(t, url) {
    const browser = await chromium.launch({ headless: true });
    t.after(() => browser.close());
    const page = await browser.newPage({ ignoreHTTPSErrors: true });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    page.on('response', response => {
        if (response.status() >= 400) {
            errors.push(`${response.status()} ${response.url()}`);
        }
    });
    await page.goto(url);
    try {
        await page.waitForFunction(() => window.legacyReady || false, null, { timeout: 15000 });
    } catch (error) {
        assert.deepEqual(errors, [], errors.join('\n'));
        throw error;
    }
    assert.deepEqual(errors, [], errors.join('\n'));
    assert.equal(await page.locator('.select2-container').count(), 1);
    assert.deepEqual(await page.evaluate(() => $('#legacy-table').bootstrapTable('getData')), [{ id: 1 }]);
    assert.equal(await page.locator('#calendar .fc-view').count(), 1);
    assert.deepEqual(await page.evaluate(() => [
        window.$ === window.jQuery,
        typeof $.fn.uitooltip, typeof $.fn.tooltip, typeof $.fn.colorpicker, typeof $.fn.datetimepicker,
        typeof window.SignaturePad, typeof window.ClipboardJS, typeof window.List,
        typeof window.confetti, typeof window.Chart, typeof window.jspdf.jsPDF,
    ]), [true, ...Array(10).fill('function')]);
    assert.equal(await page.evaluate(() => moment.localeData('fr')._abbr), 'fr');
    assert.ok(await page.evaluate(() => !!$('#legacy-date').data('DateTimePicker')));
    assert.ok(await page.evaluate(() => document.styleSheets.length > 0));
    await checkSignatureCapture(page);
    return page;
}

async function checkSignatureCapture(page) {
    assert.equal(await page.evaluate(() => window.testSignaturePad.isEmpty()), true);
    const canvas = page.locator('#signature-canvas');
    await canvas.scrollIntoViewIfNeeded();
    const bounds = await canvas.boundingBox();
    assert.ok(bounds);
    await page.mouse.move(bounds.x + 20, bounds.y + 40);
    await page.mouse.down();
    await page.mouse.move(bounds.x + 140, bounds.y + 70, { steps: 12 });
    await page.mouse.up();
    assert.equal(await page.evaluate(() => window.testSignaturePad.isEmpty()), false);
    const signature = await page.evaluate(() => window.testSignaturePad.toDataURL());
    assert.match(signature, /^data:image\/png;base64,/);
    const png = Buffer.from(signature.split(',')[1], 'base64');
    assert.equal(png.subarray(1, 4).toString(), 'PNG');
    assert.equal(await page.evaluate(() => {
        const canvas = document.getElementById('signature-canvas');
        const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
        return pixels.some((value, index) => index % 4 === 3 && value > 0);
    }), true);
    await page.evaluate(() => window.testSignaturePad.clear());
    assert.equal(await page.evaluate(() => window.testSignaturePad.isEmpty()), true);
    assert.equal(await page.evaluate(() => {
        const canvas = document.getElementById('signature-canvas');
        const pixels = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height).data;
        return pixels.some((value, index) => index % 4 === 3 && value > 0);
    }), false);
}

test('production Vite assets initialize legacy plugins, the calendar and signature capture', async t => {
    const manifest = JSON.parse(await fs.readFile(path.join(projectRoot, 'public/build/manifest.json'), 'utf8'));
    const html = await fixture(entry => `/build/${manifest[entry].file}`, false);
    const types = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.gif': 'image/gif', '.svg': 'image/svg+xml' };
    const server = http.createServer(async (request, response) => {
        const pathname = new URL(request.url, 'http://localhost').pathname;
        if (pathname === '/') {
            response.setHeader('Content-Type', 'text/html');
            response.end(html);
            return;
        }
        if (pathname === '/favicon.ico') {
            response.writeHead(204).end();
            return;
        }
        const file = path.resolve(projectRoot, 'public', '.' + pathname);
        if (!file.startsWith(path.join(projectRoot, 'public/build/'))) {
            response.writeHead(404).end();
            return;
        }
        try {
            const content = await fs.readFile(file);
            response.setHeader('Content-Type', types[path.extname(file)] || 'application/octet-stream');
            response.end(content);
        } catch {
            response.writeHead(404).end();
        }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    t.after(() => {
        server.closeAllConnections();
        return new Promise(resolve => server.close(resolve));
    });
    await checkLegacyPage(t, `http://127.0.0.1:${server.address().port}/`);
});

test('Vite development assets support legacy plugins, signature capture and CSS HMR', async t => {
    const html = await fixture(entry => `/${entry}`, true);
    const { server } = await startViteServer(t, [{
        name: 'snipeit-test-page',
        configureServer(vite) {
            vite.middlewares.use((request, response, next) => {
                if (request.url !== '/__vite_test') {
                    next();
                    return;
                }
                response.setHeader('Content-Type', 'text/html');
                response.end(html);
            });
        },
    }]);
    const page = await checkLegacyPage(t, `http://127.0.0.1:${server.httpServer.address().port}/__vite_test`);
    const timestamp = Date.now();
    server.ws.send({ type: 'update', updates: [{
        type: 'css-update', path: `/${entries.styles}`, acceptedPath: `/${entries.styles}`, timestamp,
    }] });
    await page.waitForFunction(value => document.getElementById('main-styles').href.includes(`t=${value}`), timestamp, { timeout: 5000 });
});


async function startViteServer(t, plugins = [], appOrigin) {
    const { createServer } = await import('vite');
    const directory = await fs.mkdtemp(path.join(os.tmpdir(), 'snipeit-vite-test-'));
    const previousHotFile = process.env.VITE_HOT_FILE;
    const previousAppUrl = process.env.APP_URL;
    const hotFile = path.join(directory, 'hot');
    process.env.VITE_HOT_FILE = hotFile;
    if (appOrigin) {
        process.env.APP_URL = appOrigin;
    }
    let server;
    t.after(async () => {
        if (server) {
            await server.close();
        }
        if (previousHotFile === undefined) {
            delete process.env.VITE_HOT_FILE;
        } else {
            process.env.VITE_HOT_FILE = previousHotFile;
        }
        if (previousAppUrl === undefined) {
            delete process.env.APP_URL;
        } else {
            process.env.APP_URL = previousAppUrl;
        }
        await fs.rm(directory, { recursive: true, force: true });
    });
    server = await createServer({
        root: projectRoot,
        configFile: path.join(projectRoot, 'vite.config.mjs'),
        server: { port: 0, https: false },
        plugins,
    });
    await server.listen();
    return { server, hotFile };
}

test('Vite advertises IPv4 loopback and allows the configured application origin', async t => {
    const appOrigin = 'https://snipeit-vite-test.example';
    const { server, hotFile } = await startViteServer(t, [], appOrigin);
    assert.equal(server.httpServer.address().address, '127.0.0.1');
    const url = new URL(await fs.readFile(hotFile, 'utf8'));
    assert.equal(url.hostname, '127.0.0.1');
    const response = await fetch(new URL('/resources/assets/js/app.js', url), { headers: { Origin: appOrigin } });
    assert.equal(response.status, 200);
    assert.equal(response.headers.get('Access-Control-Allow-Origin'), appOrigin);
    await response.text();
    const rejected = await fetch(new URL('/resources/assets/js/app.js', url), { headers: { Origin: 'https://unrelated.example' } });
    assert.equal(rejected.headers.get('Access-Control-Allow-Origin'), null);
    await rejected.text();
});
