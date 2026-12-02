// Service worker, partie « données hors connexion » (public/sw-data.js) : node --test, sans navigateur.
// Le script est exécuté dans un contexte isolé avec un faux Cache Storage et un faux réseau.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { mock, test } from 'node:test';
import { setImmediate } from 'node:timers';
import vm from 'node:vm';
import { FakeCacheStorage } from './support/fake-caches.mjs';

const ORIGIN = 'http://localhost';
const SOURCE = readFileSync(new URL('../../public/sw-data.js', import.meta.url), 'utf8');
const ALICE = '0190a1b2-0000-7000-8000-00000000000a';
const BOB = '0190a1b2-0000-7000-8000-00000000000b';
const PRECACHE = 'workbox-precache-v2-http://localhost/';

function load({ network } = {}) {
    const listeners = {};
    const caches = new FakeCacheStorage();
    const scope = {
        location: { origin: ORIGIN },
        caches,
        fetch: (request) => network(request),
        addEventListener: (type, listener) => {
            listeners[type] = listener;
        },
    };
    vm.runInNewContext(SOURCE, {
        self: scope,
        Response,
        Request,
        Headers,
        URL,
        // Appelés au moment de l'exécution : node:test peut simuler l'horloge.
        setTimeout: (...args) => setTimeout(...args),
        clearTimeout: (...args) => clearTimeout(...args),
    });

    return { scope, caches, listeners, api: scope.__pdOffline };
}

/** Requête telle que le service worker la voit (le mode « navigate » ne se construit pas avec new Request). */
function req(path, { method = 'GET', mode = 'cors', headers = {} } = {}) {
    return { url: new URL(path, ORIGIN).href, method, mode, headers: new Headers(headers) };
}
const nav = (path) => req(path, { mode: 'navigate' });
const xhr = (path, headers = {}) => req(path, { headers: { 'X-Inertia': 'true', 'X-Requested-With': 'XMLHttpRequest', ...headers } });

function page(component, url, props = {}) {
    return { component, url, version: 'v1', props: { flash: { success: 'Mouvement enregistré.' }, ...props } };
}

function escapeAttribute(value) {
    return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function htmlResponse(p, { user = ALICE, status = 200 } = {}) {
    const headers = { 'Content-Type': 'text/html; charset=UTF-8', Vary: 'X-Inertia' };
    if (user) headers['X-PD-User'] = user;
    const body = `<!DOCTYPE html><html lang="fr"><head><script type="module" src="/build/assets/app-1.js"></script></head><body><div id="app" data-page="${escapeAttribute(JSON.stringify(p))}"></div></body></html>`;

    return new Response(body, { status, headers });
}

function inertiaResponse(p, { user = ALICE, status = 200 } = {}) {
    const headers = { 'Content-Type': 'application/json', 'X-Inertia': 'true', Vary: 'X-Inertia' };
    if (user) headers['X-PD-User'] = user;

    return new Response(JSON.stringify(p), { status, headers });
}

const offline = () => Promise.reject(new TypeError('Failed to fetch'));

/** Déclenche l'événement fetch et attend la réponse puis tous les waitUntil (même tardifs). */
async function dispatch(worker, request) {
    const pending = [];
    let responded;
    worker.listeners.fetch({
        request,
        respondWith: (promise) => {
            responded = promise;
        },
        waitUntil: (promise) => pending.push(promise),
    });
    if (responded === undefined) return undefined;
    const response = await responded;
    for (let done = 0; done < pending.length; done = pending.length) await Promise.all(pending);

    return response;
}

function decodePage(html) {
    const match = html.match(/data-page="([^"]*)"/);

    return JSON.parse(match[1].replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&'));
}

test('ne prend en charge que les GET de navigation et Inertia du même site, hors fichiers statiques', () => {
    const { api } = load();
    assert.equal(api.claims(nav('/dashboard')), true);
    assert.equal(api.claims(xhr('/stocks')), true);
    assert.equal(api.claims(req('/stocks/movements', { method: 'POST', headers: { 'X-Inertia': 'true' } })), false);
    assert.equal(api.claims(req('/admin/products/1', { method: 'PUT', headers: { 'X-Inertia': 'true' } })), false);
    assert.equal(api.claims(req('/up')), false);
    assert.equal(api.claims(nav('/build/assets/app-1.js')), false);
    assert.equal(api.claims(nav('/offline.html')), false);
    assert.equal(api.claims(nav('/manifest.webmanifest')), false);
    assert.equal(api.claims(nav('https://example.com/dashboard')), false);
    assert.equal(api.claims(req('/stocks')), false, 'un fetch ordinaire (sans X-Inertia) passe au réseau');
});

test('en ligne : la page vue est rangée dans les caches de son utilisateur, sans le message flash', async () => {
    const worker = load({ network: async () => htmlResponse(page('stocks/index', '/stocks', { stock: 27 })) });
    const response = await dispatch(worker, nav('/stocks'));
    assert.equal(response.status, 200);

    const names = await worker.caches.keys();
    assert.deepEqual(names.sort(), ['pd-inertia-' + ALICE, 'pd-meta', 'pd-pages-' + ALICE].sort());
    const stored = await worker.caches.match(`${ORIGIN}/stocks`, { cacheName: 'pd-inertia-' + ALICE });
    const json = await stored.json();
    assert.equal(json.props.stock, 27);
    assert.equal(json.props.flash.success, null);
    assert.equal(await worker.api.currentUser(), ALICE);
});

test('hors connexion : navigation servie depuis le cache, avec la date des données', async () => {
    let up = true;
    const worker = load({
        network: (request) => {
            if (!up) return offline();

            return request.headers.has('X-Inertia')
                ? Promise.resolve(inertiaResponse(page('stocks/movements', '/stocks/movements', { total: 5 })))
                : Promise.resolve(htmlResponse(page('home', '/dashboard', { hello: 'Bonjour' })));
        },
    });
    await dispatch(worker, nav('/dashboard'));
    await dispatch(worker, xhr('/stocks/movements'));
    up = false;

    // Page vue en HTML complet
    const home = await dispatch(worker, nav('/dashboard'));
    assert.equal(home.status, 200);
    const homePage = decodePage(await home.text());
    assert.equal(homePage.component, 'home');
    assert.equal(homePage.props.hello, 'Bonjour');
    assert.match(homePage.props.offline_cached_at, /^\d{4}-\d{2}-\d{2}T/);

    // Page vue seulement par Inertia : HTML reconstruit à partir du dernier shell
    const movements = await dispatch(worker, nav('/stocks/movements'));
    const html = await movements.text();
    assert.match(html, /\/build\/assets\/app-1\.js/);
    assert.equal(decodePage(html).component, 'stocks/movements');

    // Visite Inertia hors connexion
    const json = await dispatch(worker, xhr('/dashboard'));
    assert.equal(json.headers.get('X-Inertia'), 'true');
    const body = await json.json();
    assert.equal(body.component, 'home');
    assert.ok(body.props.offline_cached_at);
});

test('hors connexion : une page jamais vue affiche /offline.html, une visite Inertia y est redirigée', async () => {
    const worker = load({ network: offline });
    const precache = await worker.caches.open(PRECACHE);
    await precache.put(`${ORIGIN}/offline.html?__WB_REVISION__=abc`, new Response('<h1>Page non disponible hors connexion</h1>', { headers: { 'Content-Type': 'text/html' } }));

    const response = await dispatch(worker, nav('/admin/users'));
    assert.match(await response.text(), /Page non disponible hors connexion/);

    const inertia = await dispatch(worker, xhr('/admin/users?page=2'));
    assert.equal(inertia.status, 409);
    assert.equal(inertia.headers.get('X-Inertia-Location'), '/offline.html?from=%2Fadmin%2Fusers%3Fpage%3D2');
});

test('jamais de cache : connexion, réponses 401/403/419/500, rechargements partiels', async () => {
    let next;
    const worker = load({ network: async () => next() });

    for (const status of [401, 403, 419, 500]) {
        next = () => inertiaResponse(page('error', '/stocks'), { status });
        await dispatch(worker, xhr('/stocks'));
    }
    next = () => inertiaResponse(page('stocks/movements', '/stocks/movements'));
    await dispatch(worker, xhr('/stocks/movements', { 'X-Inertia-Partial-Data': 'history', 'X-Inertia-Partial-Component': 'stocks/movements' }));
    next = () => htmlResponse(page('auth/confirm-password', '/confirm-password'));
    await dispatch(worker, nav('/confirm-password'));

    const stored = await worker.caches.match(`${ORIGIN}/stocks`, { cacheName: 'pd-inertia-' + ALICE });
    assert.equal(stored, undefined);
    assert.equal(await worker.caches.match(`${ORIGIN}/stocks/movements`, { cacheName: 'pd-inertia-' + ALICE }), undefined);
    assert.equal(await worker.caches.match(`${ORIGIN}/confirm-password`, { cacheName: 'pd-inertia-' + ALICE }), undefined);
});

test('la page de connexion (réponse sans utilisateur) vide toutes les données, pas le précache', async () => {
    let next = () => htmlResponse(page('home', '/dashboard'));
    const worker = load({ network: async () => next() });
    await (await worker.caches.open(PRECACHE)).put(`${ORIGIN}/offline.html`, new Response('hors ligne'));
    await dispatch(worker, nav('/dashboard'));
    assert.ok((await worker.caches.keys()).includes('pd-inertia-' + ALICE));

    next = () => htmlResponse(page('auth/login', '/login'), { user: null });
    await dispatch(worker, nav('/login'));
    assert.deepEqual(await worker.caches.keys(), [PRECACHE]);
    assert.equal(await worker.api.currentUser(), null);
});

test('un autre utilisateur : les caches du précédent sont supprimés et jamais servis', async () => {
    let user = ALICE;
    let up = true;
    const worker = load({
        network: async (request) => {
            if (!up) throw new TypeError('Failed to fetch');
            const path = new URL(request.url).pathname;

            return htmlResponse(page('page', path, { owner: user }), { user });
        },
    });
    await dispatch(worker, nav('/admin/users'));
    user = BOB;
    await dispatch(worker, nav('/dashboard'));

    const names = await worker.caches.keys();
    assert.ok(!names.some((name) => name.endsWith(ALICE)), `caches restants : ${names.join(', ')}`);
    assert.ok(names.includes('pd-inertia-' + BOB));

    up = false;
    const response = await dispatch(worker, nav('/admin/users'));
    assert.doesNotMatch(await response.text(), new RegExp(ALICE));
});

test('message « pd:logout » : purge des données, le précache du shell reste', async () => {
    const worker = load({ network: async () => htmlResponse(page('home', '/dashboard')) });
    await (await worker.caches.open(PRECACHE)).put(`${ORIGIN}/build/assets/app-1.js`, new Response('js'));
    await dispatch(worker, nav('/dashboard'));

    const pending = [];
    worker.listeners.message({ data: { type: 'pd:logout' }, ports: [], waitUntil: (p) => pending.push(p) });
    await Promise.all(pending);
    assert.deepEqual(await worker.caches.keys(), [PRECACHE]);
});

test('les données de plus de 24 h ne sont plus servies', async () => {
    const worker = load({ network: offline });
    const { MAX_AGE_MS } = worker.api.constants;
    await worker.api.setCurrentUser(ALICE);
    const old = Date.now() - MAX_AGE_MS - 60_000;
    const cache = await worker.caches.open('pd-inertia-' + ALICE);
    await cache.put(`${ORIGIN}/stocks`, new Response(JSON.stringify(page('stocks/index', '/stocks')), { headers: { 'X-PD-Cached-At': String(old) } }));

    const response = await dispatch(worker, xhr('/stocks'));
    assert.equal(response.status, 409);
    assert.equal(await cache.match(`${ORIGIN}/stocks`), undefined, 'entrée périmée supprimée');
});

test('réseau lent : au-delà de 3 s, le cache est servi', async (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    let slow = false;
    const worker = load({
        network: () => (slow ? new Promise(() => {}) : Promise.resolve(inertiaResponse(page('stocks/index', '/stocks', { n: 1 })))),
    });
    await dispatch(worker, xhr('/stocks'));
    slow = true;

    const pending = [];
    let responded;
    worker.listeners.fetch({ request: xhr('/stocks'), respondWith: (p) => (responded = p), waitUntil: (p) => pending.push(p) });
    await new Promise((resolve) => setImmediate(resolve));
    t.mock.timers.tick(worker.api.constants.NETWORK_TIMEOUT_MS);
    const response = await responded;
    const body = await response.json();
    assert.equal(body.props.n, 1);
    assert.ok(body.props.offline_cached_at);
    mock.timers.reset();
});

test('activation d’une nouvelle version : le shell HTML (anciens fichiers JS) est oublié', async () => {
    const worker = load({ network: async () => htmlResponse(page('home', '/dashboard')) });
    await dispatch(worker, nav('/dashboard'));
    const pending = [];
    worker.listeners.activate({ waitUntil: (p) => pending.push(p) });
    await Promise.all(pending);
    const names = await worker.caches.keys();
    assert.ok(!names.includes('pd-pages-' + ALICE));
    assert.ok(names.includes('pd-inertia-' + ALICE));
});

test('extractPage / injectPage : aller-retour fidèle, y compris guillemets et chevrons', () => {
    const { api } = load();
    const original = page('x', '/x?a=1&b=2', { text: `l'œuf "frais" <b>` });
    const html = htmlResponse(original);

    return html.text().then((text) => {
        const extracted = api.extractPage(text);
        // Objets créés dans le contexte du service worker : on compare leur contenu.
        assert.deepEqual(JSON.parse(JSON.stringify(extracted)), original);
        const reinjected = api.injectPage(text, { ...original, props: { text: 'autre' } });
        assert.equal(api.extractPage(reinjected).props.text, 'autre');
    });
});
