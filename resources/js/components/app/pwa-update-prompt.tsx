import { RefreshCw } from 'lucide-react';
import { useRegisterSW } from 'virtual:pwa-register/react';

const CHECK_EVERY_MS = 60 * 60 * 1000;

/**
 * Enregistre le service worker (mode « prompt ») et annonce une nouvelle version déployée :
 * le nouveau service worker attend que l'utilisateur clique sur « Mettre à jour ».
 */
export function PwaUpdatePrompt() {
    const {
        needRefresh: [needRefresh],
        updateServiceWorker,
    } = useRegisterSW({
        onRegisteredSW(_url, registration) {
            if (!registration) return;
            // Une tablette reste ouverte toute la journée : on vérifie les mises à jour chaque heure.
            window.setInterval(() => {
                if (navigator.onLine) void registration.update();
            }, CHECK_EVERY_MS);
        },
    });

    if (!needRefresh) return null;

    return (
        <div
            role="alert"
            data-test="pwa-update"
            className="border-pd-line text-pd-ink fixed inset-x-3 bottom-3 z-50 mx-auto flex max-w-md flex-wrap items-center gap-3 rounded-[14px] border bg-white p-4 shadow-lg"
        >
            <RefreshCw className="text-pd-accent size-5 shrink-0" aria-hidden />
            <p className="min-w-0 flex-1 text-sm font-semibold">Une nouvelle version est disponible</p>
            <button
                type="button"
                onClick={() => void updateServiceWorker(true)}
                className="bg-pd-accent focus-visible:ring-pd-accent min-h-11 rounded-[10px] px-3 text-sm font-semibold text-white focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                Mettre à jour
            </button>
        </div>
    );
}
