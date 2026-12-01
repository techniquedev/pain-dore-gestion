import '../css/app.css';
// Capture « beforeinstallprompt » dès le chargement, avant le rendu.
import './pwa/install';

import { PwaUpdatePrompt } from '@/components/app/pwa-update-prompt';
import { TooltipProvider } from '@/components/ui/tooltip';
import { completePendingLogout } from '@/pwa/session';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';

declare global {
    const route: typeof routeFn;
}

const appName = 'Le Pain Doré';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        // Une déconnexion demandée hors connexion se termine ici, avant d'afficher quoi que ce soit.
        void completePendingLogout().then((leaving) => {
            if (leaving) return;

            createRoot(el).render(
                <TooltipProvider delayDuration={200}>
                    <App {...props} />
                    <PwaUpdatePrompt />
                </TooltipProvider>,
            );
        });
    },
    progress: {
        color: '#F28A2E',
    },
});
