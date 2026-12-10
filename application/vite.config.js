import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    // Keep compiled CSS assets on the same origin. An environment-specific
    // ASSET_URL must not bake a developer or preview host into font URLs.
    base: '/build/',
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/storefront-classic.css', 'resources/js/app.js', 'resources/js/easybps.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
