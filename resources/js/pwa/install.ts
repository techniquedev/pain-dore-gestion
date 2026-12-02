import { useSyncExternalStore } from 'react';

/**
 * Installation de l'application. Chrome, Edge et Android émettent « beforeinstallprompt » :
 * l'événement est capturé dès le chargement du module (avant React) et rejoué au clic.
 * iPhone et iPad n'ont pas cet événement : on affiche l'aide « Partager › Sur l'écran d'accueil ».
 */

interface BeforeInstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

let deferred: BeforeInstallPromptEvent | null = null;
const listeners = new Set<() => void>();
const notify = () => listeners.forEach((listener) => listener());

if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred = event as BeforeInstallPromptEvent;
        notify();
    });
    window.addEventListener('appinstalled', () => {
        deferred = null;
        notify();
    });
}

export function isStandalone(): boolean {
    if (typeof window === 'undefined') return false;

    return window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true;
}

export function isIos(): boolean {
    if (typeof navigator === 'undefined') return false;

    // iPadOS se présente comme un Mac tactile.
    return /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

function subscribe(listener: () => void) {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

export function useInstallPrompt(): { canInstall: boolean; showIosHelp: boolean; install: () => Promise<void> } {
    const available = useSyncExternalStore(
        subscribe,
        () => deferred !== null,
        () => false,
    );

    return {
        canInstall: available,
        showIosHelp: !available && isIos() && !isStandalone(),
        install: async () => {
            const event = deferred;
            if (!event) return;
            deferred = null;
            notify();
            await event.prompt();
            await event.userChoice;
        },
    };
}
