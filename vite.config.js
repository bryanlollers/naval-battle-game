import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

const input = ['resources/js/app/main.tsx', 'resources/js/app/error.tsx', 'resources/js/features/combat/main.tsx'];

export default defineConfig({
    // Laravel has no index.html for Vite to crawl, so dependencies of lazy pages (PixiJS for the battle) were only found on
    // first visit, which re-optimized dependencies and broke that first dynamic import. Crawl the entry points up front.
    optimizeDeps: { entries: input },
    plugins: [
        laravel({ input, refresh: true }),
        react(),
        tailwindcss(),
    ],
});
