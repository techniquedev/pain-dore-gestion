/*
 * Le Pain Doré : consultation hors connexion, en LECTURE SEULE.
 *
 * Ce script est importé (importScripts) par le service worker que Workbox génère (vite-plugin-pwa,
 * stratégie generateSW). Workbox précache le shell (JS, CSS, polices, icônes, /offline.html) ;
 * ce script gère les pages de l'application :
 *
 * - requêtes GET de navigation et réponses Inertia (en-tête X-Inertia) : réseau d'abord, avec un
 *   délai de 3 s (ENF-03, connexion 3G), puis repli sur la dernière version mise en cache ;
 * - jamais de cache pour les écritures (POST, PUT, PATCH, DELETE ne passent pas par ici), pour les
 *   pages de connexion et de mot de passe, pour les réponses autres que 200 (401, 403, 419, erreurs)
 *   ni pour les réponses sans utilisateur connecté ;
 * - caches nommés par utilisateur (« pd-pages-<id> », « pd-inertia-<id> ») : l'en-tête X-PD-User,
 *   ajouté par le serveur à chaque réponse authentifiée, désigne l'utilisateur ; quand il change,
 *   les caches de l'utilisateur précédent sont supprimés ; une page « invité » (connexion) les
 *   supprime tous (US-01 crit. 3, ENF-05) ;
 * - durée de vie : 24 h au plus ;
 * - une page jamais vue hors connexion affiche /offline.html.
 *
 * Écrit à la main (pas avec les stratégies Workbox) parce que generateSW ne permet pas de choisir
 * le nom du cache au moment de la requête. Testé par tests/js/sw-data.test.mjs.
 */
(function (scope) {
    'use strict';

    var PAGES_PREFIX = 'pd-pages-';
    var INERTIA_PREFIX = 'pd-inertia-';
    var META_CACHE = 'pd-meta';
    var NETWORK_TIMEOUT_MS = 3000;
    var MAX_AGE_MS = 24 * 60 * 60 * 1000;
    var USER_HEADER = 'X-PD-User';
    var CACHED_AT_HEADER = 'X-PD-Cached-At';
    var OFFLINE_URL = '/offline.html';
    var SHELL_KEY = '/__pd/shell';
    var CURRENT_USER_KEY = '/__pd/current-user';

    /** Fichiers statiques : laissés à Workbox (précache) ou au réseau. */
    var STATIC_PATHS = /^\/(build\/|sw\.js|sw-data\.js|workbox-|manifest\.webmanifest|offline\.html|favicon|pwa-|maskable-|apple-touch-|storage\/|up$)/;
    /** Pages servies par le réseau, jamais mises en cache (connexion, mots de passe). */
    var NEVER_CACHED_PATHS = /^\/(login|logout|register|forgot-password|reset-password|confirm-password|verify-email|email\/|two-factor|user\/)/;

    function absolute(path) {
        return new URL(path, scope.location.origin).href;
    }

    function keyOf(url) {
        var parsed = new URL(url, scope.location.origin);

        return absolute(parsed.pathname + parsed.search);
    }

    function isDataCache(name) {
        return name.indexOf(PAGES_PREFIX) === 0 || name.indexOf(INERTIA_PREFIX) === 0;
    }

    /** La requête relève-t-elle de ce script ? */
    function claims(request) {
        if (request.method !== 'GET') return false;
        var url = new URL(request.url);
        if (url.origin !== scope.location.origin) return false;
        if (STATIC_PATHS.test(url.pathname)) return false;

        return request.mode === 'navigate' || request.headers.has('X-Inertia');
    }

    function context(request) {
        var url = new URL(request.url);
        var headers = request.headers;
        var purpose = (headers.get('Purpose') || '') + ' ' + (headers.get('Sec-Purpose') || '');

        return {
            url: url,
            inertia: headers.has('X-Inertia'),
            prefetch: purpose.indexOf('prefetch') !== -1,
            partial: headers.has('X-Inertia-Partial-Data') || headers.has('X-Inertia-Partial-Except') || headers.has('X-Inertia-Partial-Component'),
            cacheable: !NEVER_CACHED_PATHS.test(url.pathname),
        };
    }

    // --- Utilisateur courant -------------------------------------------------------------------
    // Rien n'est gardé en mémoire : le service worker peut être arrêté à tout moment, et la page
    // peut vider les caches elle-même (déconnexion).

    async function currentUser() {
        var entry = await scope.caches.match(absolute(CURRENT_USER_KEY), { cacheName: META_CACHE });

        return entry ? (await entry.text()) || null : null;
    }

    /** Supprime toutes les données hors connexion (le précache du shell reste). */
    async function forgetEverything() {
        var names = await scope.caches.keys();
        await Promise.all(
            names
                .filter(function (name) {
                    return isDataCache(name) || name === META_CACHE;
                })
                .map(function (name) {
                    return scope.caches.delete(name);
                }),
        );
    }

    /** Désigne l'utilisateur courant ; les caches de tout autre utilisateur sont supprimés. */
    async function setCurrentUser(userId) {
        if ((await currentUser()) === userId) return;
        var names = await scope.caches.keys();
        await Promise.all(
            names
                .filter(function (name) {
                    return isDataCache(name) && name !== PAGES_PREFIX + userId && name !== INERTIA_PREFIX + userId;
                })
                .map(function (name) {
                    return scope.caches.delete(name);
                }),
        );
        var meta = await scope.caches.open(META_CACHE);
        await meta.put(absolute(CURRENT_USER_KEY), new Response(userId));
    }

    // --- Page Inertia dans le HTML -------------------------------------------------------------

    var ATTRIBUTE_FORM = /(<div id="app" data-page=")([^"]*)(")/;
    var SCRIPT_FORM = /(<script data-page="app" type="application\/json">)([\s\S]*?)(<\/script>)/;

    function decodeAttribute(value) {
        return value
            .replace(/&quot;/g, '"')
            .replace(/&#0?39;/g, "'")
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&amp;/g, '&');
    }

    function encodeAttribute(value) {
        return value.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function extractPage(html) {
        var match = html.match(ATTRIBUTE_FORM);
        if (match) return JSON.parse(decodeAttribute(match[2]));
        match = html.match(SCRIPT_FORM);
        if (match) return JSON.parse(match[2]);

        return null;
    }

    function injectPage(html, page) {
        var json = JSON.stringify(page);
        if (ATTRIBUTE_FORM.test(html)) {
            return html.replace(ATTRIBUTE_FORM, function (_all, start, _old, end) {
                return start + encodeAttribute(json) + end;
            });
        }

        return html.replace(SCRIPT_FORM, function (_all, start, _old, end) {
            return start + json.replace(/</g, '\\u003c') + end;
        });
    }

    /** Une page en cache ne doit pas rejouer un message flash (« Mouvement enregistré »). */
    function sanitize(page) {
        var props = Object.assign({}, page.props);
        delete props.offline_cached_at;
        if (props.flash && typeof props.flash === 'object') {
            props.flash = Object.keys(props.flash).reduce(function (acc, key) {
                acc[key] = null;

                return acc;
            }, {});
        }

        return Object.assign({}, page, { props: props });
    }

    function stamped(body, contentType, cachedAt) {
        var headers = { 'Content-Type': contentType };
        headers[CACHED_AT_HEADER] = String(cachedAt);

        return new Response(body, { status: 200, headers: headers });
    }

    function isFresh(response) {
        var cachedAt = Number(response.headers.get(CACHED_AT_HEADER));

        return cachedAt > 0 && Date.now() - cachedAt <= MAX_AGE_MS;
    }

    // --- Écriture du cache après une réponse du réseau ------------------------------------------

    async function remember(ctx, response) {
        // « opaqueredirect » (navigation redirigée vers la connexion), « opaque », erreurs : rien à garder.
        if (response.status !== 200 || (response.type !== 'basic' && response.type !== 'default')) return;
        var userId = response.headers.get(USER_HEADER);
        if (!userId) {
            // Page affichée à un invité (connexion…) : plus personne n'est connecté sur cet appareil.
            await forgetEverything();

            return;
        }
        await setCurrentUser(userId);
        if (!ctx.cacheable || ctx.partial) return;

        var type = response.headers.get('Content-Type') || '';
        var page = null;
        var html = null;
        if (response.headers.get('X-Inertia') === 'true' && type.indexOf('json') !== -1) {
            page = await response.json();
        } else if (type.indexOf('text/html') !== -1) {
            html = await response.text();
            page = extractPage(html);
        }
        if (!page || !page.component || typeof page.url !== 'string') return;

        var now = Date.now();
        var inertiaCache = await scope.caches.open(INERTIA_PREFIX + userId);
        await inertiaCache.put(keyOf(page.url), stamped(JSON.stringify(sanitize(page)), 'application/json', now));
        if (html !== null) {
            // Le « shell » : le dernier HTML complet, dans lequel on réinjecte une page Inertia hors connexion.
            var pagesCache = await scope.caches.open(PAGES_PREFIX + userId);
            await pagesCache.put(absolute(SHELL_KEY), stamped(html, 'text/html; charset=UTF-8', now));
        }
    }

    // --- Lecture du cache hors connexion --------------------------------------------------------

    async function fromCache(ctx) {
        var userId = await currentUser();
        if (!userId) return null;
        var entry = await scope.caches.match(keyOf(ctx.url.href), { cacheName: INERTIA_PREFIX + userId });
        if (!entry) return null;
        if (!isFresh(entry)) {
            await sweep();

            return null;
        }
        var cachedAt = Number(entry.headers.get(CACHED_AT_HEADER));
        var page = await entry.json();
        page.props = Object.assign({}, page.props, { offline_cached_at: new Date(cachedAt).toISOString() });

        if (ctx.inertia) {
            return new Response(JSON.stringify(page), {
                status: 200,
                headers: { 'Content-Type': 'application/json', 'X-Inertia': 'true', Vary: 'X-Inertia' },
            });
        }
        var shell = await scope.caches.match(absolute(SHELL_KEY), { cacheName: PAGES_PREFIX + userId });
        if (!shell || !isFresh(shell)) return null;

        return new Response(injectPage(await shell.text(), page), {
            status: 200,
            headers: { 'Content-Type': 'text/html; charset=UTF-8' },
        });
    }

    async function offlinePage() {
        var cached = await scope.caches.match(OFFLINE_URL, { ignoreSearch: true });

        return (
            cached ||
            new Response('<!doctype html><meta charset="utf-8"><title>Hors connexion</title><p>Hors connexion.</p>', {
                status: 503,
                headers: { 'Content-Type': 'text/html; charset=UTF-8' },
            })
        );
    }

    async function fallback(ctx) {
        if (ctx.inertia) {
            // Inertia recharge alors la page entière sur /offline.html (réponse « location » 409).
            if (ctx.prefetch) return Response.error();
            var target = OFFLINE_URL + '?from=' + encodeURIComponent(ctx.url.pathname + ctx.url.search);

            return new Response('', { status: 409, headers: { 'X-Inertia-Location': target } });
        }

        return offlinePage();
    }

    // --- Stratégie « réseau d'abord » ------------------------------------------------------------

    var TIMEOUT = {};

    async function handle(event) {
        var request = event.request;
        var ctx = context(request);
        var network = scope.fetch(request).then(function (response) {
            event.waitUntil(remember(ctx, response.clone()).catch(function () {}));

            return response;
        });
        var timer;
        var first;
        try {
            first = await Promise.race([
                network,
                new Promise(function (resolve) {
                    timer = setTimeout(function () {
                        resolve(TIMEOUT);
                    }, NETWORK_TIMEOUT_MS);
                }),
            ]);
        } catch (error) {
            first = null;
        }
        clearTimeout(timer);
        if (first && first !== TIMEOUT) return first;

        var cached = ctx.cacheable && !ctx.partial ? await fromCache(ctx) : null;
        if (cached) {
            // Réseau lent : on sert le cache tout de suite, la réponse du réseau le mettra à jour.
            event.waitUntil(network.catch(function () {}));

            return cached;
        }
        if (first === TIMEOUT) {
            try {
                return await network;
            } catch (error) {
                // réseau tombé après le délai
            }
        }

        return fallback(ctx);
    }

    /** Supprime les entrées de plus de 24 h. */
    async function sweep() {
        var names = (await scope.caches.keys()).filter(isDataCache);
        await Promise.all(
            names.map(async function (name) {
                var cache = await scope.caches.open(name);
                var requests = await cache.keys();
                await Promise.all(
                    requests.map(async function (request) {
                        var response = await cache.match(request);
                        if (!response || !isFresh(response)) await cache.delete(request);
                    }),
                );
            }),
        );
    }

    /** Nouvelle version : le shell en cache référence les anciens fichiers JS, on l'oublie. */
    async function dropShells() {
        var names = (await scope.caches.keys()).filter(function (name) {
            return name.indexOf(PAGES_PREFIX) === 0;
        });
        await Promise.all(
            names.map(function (name) {
                return scope.caches.delete(name);
            }),
        );
    }

    scope.addEventListener('fetch', function (event) {
        if (claims(event.request)) event.respondWith(handle(event));
    });

    scope.addEventListener('activate', function (event) {
        event.waitUntil(Promise.all([sweep(), dropShells()]));
    });

    scope.addEventListener('message', function (event) {
        var type = event.data && event.data.type;
        var done = type === 'pd:logout' ? forgetEverything() : type === 'pd:sweep' ? sweep() : null;
        if (!done) return;
        event.waitUntil(
            done.then(function () {
                if (event.ports && event.ports[0]) event.ports[0].postMessage({ type: type, done: true });
            }),
        );
    });

    // Pour les tests (tests/js/sw-data.test.mjs).
    scope.__pdOffline = {
        claims: claims,
        handle: handle,
        remember: remember,
        fromCache: fromCache,
        forgetEverything: forgetEverything,
        setCurrentUser: setCurrentUser,
        currentUser: currentUser,
        extractPage: extractPage,
        injectPage: injectPage,
        sweep: sweep,
        constants: {
            PAGES_PREFIX: PAGES_PREFIX,
            INERTIA_PREFIX: INERTIA_PREFIX,
            META_CACHE: META_CACHE,
            NETWORK_TIMEOUT_MS: NETWORK_TIMEOUT_MS,
            MAX_AGE_MS: MAX_AGE_MS,
            USER_HEADER: USER_HEADER,
            OFFLINE_URL: OFFLINE_URL,
        },
    };
})(self);
