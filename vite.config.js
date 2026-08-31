import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    resolve: {
        dedupe: ['react', 'react-dom'],
        // Matches jsconfig.json's `@/*` -> `resources/js/*` mapping (that
        // file only drives editor IntelliSense, not the actual build) —
        // made explicit here rather than left to depend on whatever
        // implicit resolution previously made `@/...` imports work, so
        // Vitest (which shares this config) resolves them the same way.
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    optimizeDeps: {
        include: ['react', 'react-dom'],
    },
    plugins: [
        laravel({
            input: ['resources/js/app.jsx', 'resources/css/app.css'],
            refresh: true,
        }),
        react(),
    ],
});
