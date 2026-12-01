// Cache Storage en mémoire, assez fidèle pour tester public/sw-data.js et la purge côté page.
// Les réponses sont stockées en octets et recréées à chaque lecture (comme le vrai Cache API).

async function freeze(response) {
    return {
        body: new Uint8Array(await response.arrayBuffer()),
        status: response.status,
        statusText: response.statusText,
        headers: [...response.headers.entries()],
    };
}

function thaw(stored) {
    return new Response(stored.body.slice(), { status: stored.status, statusText: stored.statusText, headers: stored.headers });
}

function urlOf(request) {
    return typeof request === 'string' ? request : request.url;
}

class FakeCache {
    constructor() {
        this.entries = new Map();
    }

    async put(request, response) {
        this.entries.set(urlOf(request), await freeze(response));
    }

    async match(request, options = {}) {
        const wanted = new URL(urlOf(request), 'http://localhost');
        for (const [key, stored] of this.entries) {
            const url = new URL(key, 'http://localhost');
            const same = options.ignoreSearch ? url.origin + url.pathname === wanted.origin + wanted.pathname : url.href === wanted.href;
            if (same) return thaw(stored);
        }

        return undefined;
    }

    async delete(request) {
        return this.entries.delete(urlOf(request));
    }

    async keys() {
        return [...this.entries.keys()].map((url) => new Request(url));
    }
}

export class FakeCacheStorage {
    constructor() {
        this.caches = new Map();
    }

    async open(name) {
        if (!this.caches.has(name)) this.caches.set(name, new FakeCache());

        return this.caches.get(name);
    }

    async has(name) {
        return this.caches.has(name);
    }

    async delete(name) {
        return this.caches.delete(name);
    }

    async keys() {
        return [...this.caches.keys()];
    }

    async match(request, options = {}) {
        const names = options.cacheName ? [options.cacheName] : [...this.caches.keys()];
        for (const name of names) {
            const cache = this.caches.get(name);
            const found = cache && (await cache.match(request, options));
            if (found) return found;
        }

        return undefined;
    }
}
