import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
            ],
            refresh: true,
        }),
    ],
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },

      build: {
        outDir: 'public/build',
        emptyOutDir: true,
    },

    server: {
        host: '0.0.0.0',
        port: 5173,
        cors: true,

        hmr: {
            host: 'https://animehell.onrender.com',
            // host: 'http://127.0.0.1',
        },
    },



});
