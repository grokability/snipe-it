import { defineConfig } from 'vite';
import { fileURLToPath } from 'node:url';
import laravel from 'laravel-vite-plugin';
import legacyAssets from './resources/assets/vite-legacy-assets.mjs';

export default defineConfig({
    plugins: [
        legacyAssets(),
        laravel({
            input: [
                'resources/assets/css/all.css',
                'resources/assets/css/bootstrap-table.css',
                'resources/assets/css/signature-pad.css',
                'resources/assets/js/app.js',
                'resources/assets/js/snipeit-calendar.js',
            ],
            refresh: ['resources/views/**'],
            hotFile: process.env.VITE_HOT_FILE || 'public/hot',
        }),
    ],
    server: {
        // Keep the advertised dev-server URL on IPv4 loopback across Node/browser defaults.
        host: '127.0.0.1',
    },
    resolve: {
        dedupe: ['jquery', 'moment'],
        alias: [{
            // The datepicker requires Moment's CommonJS function, not an ESM
            // namespace. Keep the locales previously included by webpack.
            find: /^moment$/,
            replacement: fileURLToPath(new URL('./node_modules/moment/min/moment-with-locales.js', import.meta.url)),
        }],
    },
    build: {
        sourcemap: true,
        watch: process.env.VITE_USE_POLLING === '1' ? { watcher: { usePolling: true } } : null,
    },
});
