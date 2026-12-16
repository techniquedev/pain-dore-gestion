import { router } from '@inertiajs/react';
import { purgeOfflineData, purgeOtherUsers, withTimeout } from './offline-data';
import { checkNow } from './online-status';

/**
 * Changer d'utilisateur / se déconnecter sur une tablette partagée (US-01 crit. 3, ENF-05) :
 * les données hors connexion sont supprimées AVANT de revenir à la connexion.
 */

const PENDING_LOGOUT_KEY = 'pd.pendingLogout';

export function clearOfflineSession(): Promise<string[]> {
    const cacheStorage = typeof caches === 'undefined' ? undefined : caches;
    const worker = 'serviceWorker' in navigator ? navigator.serviceWorker.controller : null;

    return withTimeout(purgeOfflineData(cacheStorage, worker), 2_000, []);
}

export async function switchUser(): Promise<void> {
    await clearOfflineSession();
    if (await checkNow()) {
        router.post(route('logout'));

        return;
    }
    // Hors connexion : les données de l'appareil sont effacées tout de suite ; la session du serveur
    // sera fermée au retour du réseau (completePendingLogout), avant tout affichage.
    window.localStorage.setItem(PENDING_LOGOUT_KEY, '1');
    window.location.assign('/offline.html');
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export function hasPendingLogout(): boolean {
    return window.localStorage.getItem(PENDING_LOGOUT_KEY) === '1';
}

/** Ferme sur le serveur une session quittée hors connexion. Renvoie true si on part vers la connexion. */
export async function completePendingLogout(): Promise<boolean> {
    if (!hasPendingLogout() || !navigator.onLine) return false;
    try {
        await clearOfflineSession();
        const response = await fetch('/logout', {
            method: 'POST',
            credentials: 'same-origin',
            redirect: 'manual',
            headers: { 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
        });
        // 302 (opaqueredirect) : déconnecté ; 419 : session déjà expirée.
        if (response.type !== 'opaqueredirect' && !response.ok && response.status !== 419) return false;
    } catch {
        return false;
    }
    window.localStorage.removeItem(PENDING_LOGOUT_KEY);
    window.location.replace('/login');

    return true;
}

/** À chaque page authentifiée : les caches d'un autre utilisateur n'ont rien à faire sur l'appareil. */
export function forgetOtherUsers(userId: string): void {
    if (typeof caches === 'undefined') return;
    void purgeOtherUsers(caches, userId).catch(() => undefined);
}
