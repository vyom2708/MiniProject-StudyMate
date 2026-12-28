import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            // Downloaded at build time and served from /build (no third-party
            // requests at runtime). Exposed as --font-inter / --font-newsreader.
            fonts: [
                bunny('Inter', { weights: [400, 500, 600] }),
                bunny('Newsreader', { weights: [400, 500], preload: [{ weight: 500 }] }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
