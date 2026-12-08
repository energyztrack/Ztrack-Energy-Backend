import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/portal.js'],
            refresh: true,
        }),
    ],
    esbuild: {
        drop: ['console', 'debugger'],
    },
    build: {
        sourcemap: false,
        minify: 'esbuild',
        cssMinify: true,
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules/alpinejs')) {
                        return 'vendor-alpine';
                    }
                },
            },
        },
    },
});
