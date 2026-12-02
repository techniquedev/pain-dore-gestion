import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { defineConfig } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';
import { manifest } from './resources/pwa/manifest.js';

/** Empreinte courte d'un fichier de public/ : change quand le fichier change (mise à jour du service worker). */
const revision = (file) => createHash('sha256').update(readFileSync(`public/${file}`)).digest('hex').slice(0, 16);

/**
 * vite-plugin-pwa émet le manifeste dans le dossier du bundle (public/build) : on l'écrit nous-mêmes à la
 * racine de public/, où le déclare resources/views/app.blade.php (portée « / »).
 */
const webManifest = {
    name: 'pain-dore-web-manifest',
    apply: 'build',
    writeBundle() {
        writeFileSync('public/manifest.webmanifest', `${JSON.stringify(manifest, null, 2)}\n`);
    },
};

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            ssr: 'resources/js/ssr.jsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
        // PWA : le service worker et le manifeste sont écrits à la racine de public/ (portée « / »),
        // alors que Vite écrit le reste dans public/build. Voir ARCHITECTURE.md, section « PWA mobile ».
        VitePWA({
            strategies: 'generateSW',
            registerType: 'prompt',
            injectRegister: false,
            outDir: 'public',
            base: '/',
            buildBase: '/',
            scope: '/',
            manifest: false,
            includeManifestIcons: false,
            workbox: {
                globDirectory: 'public',
                // Le shell : JS, CSS, polices (latin seulement : l'interface est en français), icônes, page hors ligne.
                globPatterns: [
                    'build/assets/**/*.{js,css,woff2}',
                    'pwa-*.png',
                    'maskable-icon-512x512.png',
                    'apple-touch-icon-180x180.png',
                    'favicon.svg',
                    'favicon.ico',
                    'offline.html',
                ],
                globIgnores: ['build/assets/**/*-{cyrillic,cyrillic-ext,greek,greek-ext,vietnamese}-*.woff2'],
                // Les fichiers de build/assets portent déjà leur empreinte dans leur nom.
                dontCacheBustURLsMatching: /^build\/assets\//,
                // /offline.html?from=/stocks doit trouver la page précachée.
                ignoreURLParametersMatching: [/^utm_/, /^fbclid$/, /^from$/],
                maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
                // Pas de repli de navigation Workbox : les pages et réponses Inertia sont gérées par
                // public/sw-data.js (caches par utilisateur, lecture seule, 24 h au plus).
                navigateFallback: null,
                importScripts: [`/sw-data.js?v=${revision('sw-data.js')}`],
                cleanupOutdatedCaches: true,
                clientsClaim: false,
                skipWaiting: false,
                runtimeCaching: [],
            },
            devOptions: { enabled: false },
        }),
        webManifest,
    ],
    esbuild: {
        jsx: 'automatic',
    },
});
