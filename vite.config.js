import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/inertia.tsx',
            ],
            refresh: true,
        }),
        react(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            'ziggy-js': fileURLToPath(new URL('./vendor/tightenco/ziggy', import.meta.url)),
        },
    },
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) {
                        return undefined;
                    }
                    if (id.includes('chart.js') || id.includes('@kurkle/color')) {
                        return 'vendor-charts';
                    }
                    if (id.includes('@inertiajs')) {
                        return 'vendor-inertia';
                    }
                    if (
                        id.includes('/react/') ||
                        id.includes('\\react\\') ||
                        id.includes('/react-dom/') ||
                        id.includes('\\react-dom\\') ||
                        id.includes('/scheduler/') ||
                        id.includes('\\scheduler\\')
                    ) {
                        return 'vendor-react';
                    }
                    return undefined;
                },
            },
        },
    },
});
