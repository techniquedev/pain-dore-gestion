import { useSyncExternalStore } from 'react';

/**
 * État réel de la connexion : navigator.onLine, confirmé par un appel léger à /up (route de santé
 * de Laravel, jamais mise en cache) toutes les 30 s, au retour du réseau et au retour sur l'onglet.
 */

const PING_URL = '/up';
const PING_EVERY_MS = 30_000;
const PING_TIMEOUT_MS = 5_000;

let online = typeof navigator === 'undefined' ? true : navigator.onLine;
let started = false;
const listeners = new Set<() => void>();

function set(value: boolean) {
    if (value === online) return;
    online = value;
    listeners.forEach((listener) => listener());
}

async function ping(): Promise<boolean> {
    if (!navigator.onLine) return false;
    const controller = new AbortController();
    const timer = window.setTimeout(() => controller.abort(), PING_TIMEOUT_MS);
    try {
        const response = await fetch(PING_URL, { method: 'HEAD', cache: 'no-store', credentials: 'same-origin', signal: controller.signal });

        return response.ok;
    } catch {
        return false;
    } finally {
        window.clearTimeout(timer);
    }
}

/** Vérifie la connexion tout de suite et met l'état à jour. */
export async function checkNow(): Promise<boolean> {
    const value = await ping();
    set(value);

    return value;
}

function start() {
    if (started || typeof window === 'undefined') return;
    started = true;
    window.addEventListener('offline', () => set(false));
    window.addEventListener('online', () => void checkNow());
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') void checkNow();
    });
    window.setInterval(() => {
        if (document.visibilityState === 'visible') void checkNow();
    }, PING_EVERY_MS);
    void checkNow();
}

function subscribe(listener: () => void) {
    start();
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

/** true si l'application joint le serveur. */
export function useOnline(): boolean {
    return useSyncExternalStore(
        subscribe,
        () => online,
        () => true,
    );
}

/** Abonnement hors React (déconnexion laissée en attente hors connexion). */
export function onOnlineChange(listener: (value: boolean) => void): () => void {
    return subscribe(() => listener(online));
}
