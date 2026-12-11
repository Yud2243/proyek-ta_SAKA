import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/dashboard-photos.jsx',
                'resources/js/content-photos.jsx',
            ],
            refresh: true,
        }),
    ],
});
