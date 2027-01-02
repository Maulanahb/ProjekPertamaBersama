import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';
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
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            'ziggy-js': fileURLToPath(new URL('./vendor/tightenco/ziggy', import.meta.url)),
        },
    },
    build: {
        rolldownOptions: {
            output: {
                codeSplitting: {
                    groups: [
                        {
                            name: 'vendor-react',
                            priority: 20,
                            test: /node_modules[\\/](?:react|react-dom|scheduler)[\\/]/,
                        },
                        {
                            name: 'vendor-charts',
                            priority: 15,
                            test: /node_modules[\\/](?:chart\.js|@kurkle[\\/]color)/,
                        },
                        {
                            name: 'vendor-inertia',
                            priority: 10,
                            test: /node_modules[\\/]@inertiajs/,
                        },
                    ],
                },
            },
        },
    },
});
