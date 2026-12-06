import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.js'], refresh: true }),
        vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }),
        tailwindcss(),
        VitePWA({
            registerType: 'autoUpdate',
            outDir: 'public',
            buildBase: '/build/',
            scope: '/',
            base: '/',
            injectRegister: null,
            manifest: {
                name: 'Gestion Peinture',
                short_name: 'Peinture',
                description: 'Gestion commerciale et traçabilité des lots',
                start_url: '/',
                scope: '/',
                display: 'standalone',
                background_color: '#ffffff',
                theme_color: '#1e3a8a',
                icons: [
                    { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png' },
                    { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' },
                    { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
                ],
            },
            strategies: 'injectManifest',
            srcDir: 'resources/js',
            filename: 'sw.js',
            injectManifest: {
                globDirectory: 'public',
                globPatterns: ['build/assets/*.{js,css,woff2}', 'icons/*.png'],
                maximumFileSizeToCacheInBytes: 4 * 1024 * 1024,
            },
        }),
    ],
    server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});
