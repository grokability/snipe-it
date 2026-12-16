import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                './resources/assets/js/snipeit-calendar.js',
            ],
            refresh: true,
        }),
    ],
});
