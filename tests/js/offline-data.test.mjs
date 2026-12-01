// Purge des données hors connexion à la déconnexion / au changement d'utilisateur (US-01 crit. 3, ENF-05).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { INERTIA_PREFIX, META_CACHE, PAGES_PREFIX, purgeOfflineData, purgeOtherUsers, withTimeout } from '../../resources/js/pwa/offline-data.ts';
import { FakeCacheStorage } from './support/fake-caches.mjs';

const PRECACHE = 'workbox-precache-v2-http://localhost/';

async function device() {
    const caches = new FakeCacheStorage();
    for (const name of [PRECACHE, 'pd-pages-alice', 'pd-inertia-alice', 'pd-pages-bob', 'pd-inertia-bob', META_CACHE]) {
        await (await caches.open(name)).put(`http://localhost/${name}`, new Response('x'));
    }

    return caches;
}

test('purgeOfflineData vide toutes les données de l’application, garde le shell précaché et prévient le service worker', async () => {
    const caches = await device();
    const messages = [];
    const removed = await purgeOfflineData(caches, { postMessage: (m) => messages.push(m) });

    assert.deepEqual(await caches.keys(), [PRECACHE]);
    assert.equal(removed.length, 5);
    assert.deepEqual(messages, [{ type: 'pd:logout' }]);
});

test('purgeOfflineData sans Cache Storage (navigateur ancien, HTTP) ne bloque pas la déconnexion', async () => {
    assert.deepEqual(await purgeOfflineData(undefined, null), []);
});

test('purgeOtherUsers ne garde que les caches de l’utilisateur connecté', async () => {
    const caches = await device();
    await purgeOtherUsers(caches, 'alice');

    assert.deepEqual((await caches.keys()).sort(), [PRECACHE, 'pd-inertia-alice', 'pd-pages-alice', META_CACHE].sort());
});

test('withTimeout rend la main même si la purge ne répond pas', async () => {
    const result = await withTimeout(new Promise(() => {}), 20, 'trop long');
    assert.equal(result, 'trop long');
    assert.equal(await withTimeout(Promise.reject(new Error('x')), 20, 'repli'), 'repli');
});

test('les noms de caches de la page et du service worker sont les mêmes', () => {
    const scope = { location: { origin: 'http://localhost' }, addEventListener() {} };
    vm.runInNewContext(readFileSync(new URL('../../public/sw-data.js', import.meta.url), 'utf8'), { self: scope, URL, Response, Headers });
    const { constants } = scope.__pdOffline;

    assert.equal(constants.PAGES_PREFIX, PAGES_PREFIX);
    assert.equal(constants.INERTIA_PREFIX, INERTIA_PREFIX);
    assert.equal(constants.META_CACHE, META_CACHE);
    assert.equal(constants.NETWORK_TIMEOUT_MS, 3000);
    assert.equal(constants.MAX_AGE_MS, 24 * 60 * 60 * 1000);
});
