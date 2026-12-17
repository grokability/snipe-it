import fs from 'node:fs/promises';
import path from 'node:path';
import { minify } from 'terser';

// Keep the table's UMD plugins as classic scripts. Loading them as modules
// changes their global detection and can initialize duplicate dependencies.
const tableSources = [
    "./resources/assets/js/dragtable.js",
    './node_modules/bootstrap-table/dist/bootstrap-table.js',
    './node_modules/bootstrap-table/dist/extensions/mobile/bootstrap-table-mobile.js',
    './node_modules/bootstrap-table/dist/extensions/export/bootstrap-table-export.js',
    './node_modules/bootstrap-table/dist/extensions/cookie/bootstrap-table-cookie.js',
    './node_modules/bootstrap-table/dist/extensions/sticky-header/bootstrap-table-sticky-header.js',
    './node_modules/bootstrap-table/dist/extensions/addrbar/bootstrap-table-addrbar.js',
    './node_modules/bootstrap-table/dist/extensions/print/bootstrap-table-print.min.js',
    './node_modules/bootstrap-table/dist/extensions/custom-view/bootstrap-table-custom-view.js',
    './node_modules/bootstrap-table/dist/extensions/reorder-columns/bootstrap-table-reorder-columns.js',
    './resources/assets/js/extensions/jquery.base64.js',
    './node_modules/tableexport.jquery.plugin/tableExport.min.js',
    './node_modules/tableexport.jquery.plugin/libs/jsPDF/jspdf.umd.min.js',
    // DejaVuSans (regular + bold) registered into jsPDF's VFS so PDF
    // exports render Cyrillic / Greek / Hebrew / Arabic / etc. Must be
    // included AFTER jspdf.umd.min.js — the loader reaches into
    // window.jspdf.jsPDF.API.events to hook the font registration.
    './resources/assets/js/jspdf-dejavu-fonts.js',
    './resources/assets/js/FileSaver.min.js',
    './node_modules/xlsx/dist/xlsx.core.min.js',
    './node_modules/bootstrap-table/dist/extensions/sticky-header/bootstrap-table-sticky-header.js',
    './node_modules/bootstrap-table/dist/extensions/toolbar/bootstrap-table-toolbar.js'
];

const assets = {
    'resources/assets/js/bootstrap-table-legacy.js': tableSources,
    'resources/assets/js/bootstrap-table-locales.js': ['node_modules/bootstrap-table/dist/bootstrap-table-locale-all.min.js'],
    'resources/assets/js/bootstrap-table-en-US.js': ['node_modules/bootstrap-table/dist/locale/bootstrap-table-en-US.min.js'],
    'resources/assets/js/chart-legacy.js': ['node_modules/chart.js/dist/Chart.min.js'],
};

export default function legacyAssets() {
    let config;

    async function readAsset(sources) {
        const contents = await Promise.all(sources.map(source => fs.readFile(path.resolve(config.root, source), 'utf8')));
        return contents.join('\n;\n');
    }

    return {
        name: 'snipeit-legacy-assets',
        configResolved(resolved) {
            config = resolved;
        },
        async buildStart() {
            if (config.command !== 'build') {
                return;
            }
            for (const [originalFileName, sources] of Object.entries(assets)) {
                for (const source of sources) {
                    this.addWatchFile(path.resolve(config.root, source));
                }
                let source = await readAsset(sources);
                if (config.build.minify !== false) {
                    const result = await minify(source, { format: { comments: /^!/ } });
                    source = result.code;
                }
                this.emitFile({ type: 'asset', name: path.basename(originalFileName), originalFileName, source });
            }
            // These URLs are selected at runtime by the user's locale.
            await fs.cp(path.resolve(config.root, 'node_modules/select2/dist/js/i18n'),
                path.resolve(config.root, 'public/js/select2/i18n'), { recursive: true });
        },
        configureServer(server) {
            server.watcher.add(Object.values(assets).flat().map(source => path.resolve(config.root, source)));
            server.middlewares.use(async (request, response, next) => {
                const pathname = new URL(request.url, 'http://localhost').pathname;
                const sources = assets[pathname.slice(1)];
                if (!sources) {
                    next();
                    return;
                }
                try {
                    response.setHeader('Content-Type', 'text/javascript');
                    response.setHeader('Cache-Control', 'no-cache');
                    response.end(await readAsset(sources));
                } catch (error) {
                    next(error);
                }
            });
        },
        handleHotUpdate(context) {
            const changed = Object.values(assets).flat().some(source => path.resolve(config.root, source) === context.file);
            if (changed) {
                context.server.ws.send({ type: 'full-reload' });
                return [];
            }
        },
    };
}
