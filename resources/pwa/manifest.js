// Manifeste de la PWA (lu par vite.config.js et par tests/js/pwa-manifest.test.mjs).
export const manifest = {
    id: '/',
    name: 'Le Pain Doré — Gestion',
    short_name: 'Pain Doré',
    description: 'Gestion de la boulangerie Le Pain Doré : stocks, production, ventes et pilotage.',
    lang: 'fr',
    dir: 'ltr',
    start_url: '/dashboard',
    scope: '/',
    display: 'standalone',
    orientation: 'any',
    theme_color: '#122238',
    background_color: '#FFFFFF',
    icons: [
        { src: '/pwa-192x192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
        { src: '/pwa-512x512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
        { src: '/maskable-icon-512x512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
    ],
    // Captures du tableau de bord directeur (données de démo) : fenêtre d'installation enrichie de Chrome.
    screenshots: [
        { src: '/screenshots/dashboard-wide.png', sizes: '1280x800', type: 'image/png', form_factor: 'wide', label: 'Tableau de bord du directeur' },
        {
            src: '/screenshots/dashboard-narrow.png',
            sizes: '750x1334',
            type: 'image/png',
            form_factor: 'narrow',
            label: 'Tableau de bord du directeur sur téléphone',
        },
    ],
};
