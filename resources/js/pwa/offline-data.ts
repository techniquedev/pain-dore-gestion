/**
 * Données hors connexion côté page : purge des caches (déconnexion, changement d'utilisateur).
 * Les noms doivent rester alignés sur public/sw-data.js (vérifié par tests/js/offline-data.test.mjs).
 * Sans import : testé directement par node --test.
 */

export const PAGES_PREFIX = 'pd-pages-';
export const INERTIA_PREFIX = 'pd-inertia-';
export const META_CACHE = 'pd-meta';

interface CacheNames {
    keys(): Promise<string[]>;
    delete(name: string): Promise<boolean>;
}

interface Messenger {
    postMessage(message: unknown): void;
}

export function isOfflineDataCache(name: string): boolean {
    return name.startsWith(PAGES_PREFIX) || name.startsWith(INERTIA_PREFIX) || name === META_CACHE;
}

/**
 * Supprime toutes les données hors connexion de l'appareil (Cache Storage), sauf le shell
 * précaché par Workbox, et prévient le service worker. Renvoie les caches supprimés.
 */
export async function purgeOfflineData(cacheStorage: CacheNames | undefined, worker?: Messenger | null): Promise<string[]> {
    if (!cacheStorage) return [];
    const names = (await cacheStorage.keys()).filter(isOfflineDataCache);
    await Promise.all(names.map((name) => cacheStorage.delete(name)));
    worker?.postMessage({ type: 'pd:logout' });

    return names;
}

/** Supprime les caches de données d'un autre utilisateur que `userId`. */
export async function purgeOtherUsers(cacheStorage: CacheNames | undefined, userId: string): Promise<string[]> {
    if (!cacheStorage) return [];
    const mine = [PAGES_PREFIX + userId, INERTIA_PREFIX + userId];
    const names = (await cacheStorage.keys()).filter((name) => isOfflineDataCache(name) && name !== META_CACHE && !mine.includes(name));
    await Promise.all(names.map((name) => cacheStorage.delete(name)));

    return names;
}

/** Ne bloque jamais plus de `ms` : la déconnexion doit rester immédiate. */
export function withTimeout<T>(promise: Promise<T>, ms: number, fallback: T): Promise<T> {
    let timer: ReturnType<typeof setTimeout> | undefined;
    const late = new Promise<T>((resolve) => {
        timer = setTimeout(() => resolve(fallback), ms);
    });

    return Promise.race([promise.catch(() => fallback), late]).finally(() => clearTimeout(timer));
}
