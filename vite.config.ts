import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';

// The pages are built into dist/, which the package ships: a server that runs the panel needs no Node.
// Paths are relative, so the panel works under any route prefix (served by AssetsController at …/_assets/).
export default defineConfig({
    base: './',
    plugins: [react(), tailwindcss()],
    resolve: {
        alias: {
            '@': resolve(import.meta.dirname, 'resources/js'),
        },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        manifest: true,
        sourcemap: false,
        chunkSizeWarningLimit: 1200,
        rollupOptions: {
            input: 'resources/js/app.tsx',
        },
    },
});
