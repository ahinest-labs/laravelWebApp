'use strict';

// Incrementar al modificar el aviso público o la política de almacenamiento.
const CACHE_VERSION = 1;
const scope = new URL(self.registration.scope);
const cachePrefix = 'ahinest:laravelwebapp:offline:' + encodeURIComponent(scope.href) + ':v';
const cacheName = cachePrefix + CACHE_VERSION;
const offlineUrl = new URL('laravelwebapp-offline.html', scope).href;

async function precacheOfflinePage() {
    try {
        const response = await fetch(offlineUrl, {
            mode: 'same-origin',
            credentials: 'omit',
            redirect: 'error',
            cache: 'no-store',
            referrerPolicy: 'no-referrer',
        });
        const headers = response.headers;
        const type = headers.get('Content-Type') || '';
        const policy = headers.get('Cache-Control') || '';
        const vary = headers.get('Vary') || '';

        if (response.status !== 200 || response.redirected || response.url !== offlineUrl ||
            !/^text\/html(?:\s*;|$)/i.test(type) || /\b(private|no-store|no-cache)\b/i.test(policy) ||
            headers.has('WWW-Authenticate') || headers.has('Set-Cookie') ||
            (vary && !/^accept-encoding$/i.test(vary.trim()))) {
            return;
        }

        // Evita guardar una página dinámica de sustitución si falta el archivo estático.
        const html = await response.clone().text();
        if (!html.includes('<meta name="laravelwebapp-offline" content="public">')) {
            return;
        }

        const cache = await caches.open(cacheName);
        await cache.put(offlineUrl, response);
    } catch {
        // La instalación puede continuar con el aviso integrado.
    }
}

async function removePreviousVersions() {
    try {
        const names = await caches.keys();
        for (const name of names) {
            if (!name.startsWith(cachePrefix)) {
                continue;
            }
            const version = name.slice(cachePrefix.length);
            if (/^[1-9]\d*$/.test(version) && Number(version) < CACHE_VERSION) {
                await caches.delete(name);
            }
        }
    } catch {
        // Un fallo de almacenamiento no debe impedir la activación.
    }
}

async function offlinePage() {
    try {
        const cache = await caches.open(cacheName);
        const page = await cache.match(offlineUrl);
        if (page) {
            return page;
        }
    } catch {
        // Cache Storage puede no estar disponible en el navegador.
    }

    return new Response('<!doctype html><html lang="en"><title>Offline</title><h1>You are offline</h1><p>Reconnect and try again.</p></html>', {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
    });
}

self.addEventListener('install', event => event.waitUntil(precacheOfflinePage()));
self.addEventListener('activate', event => event.waitUntil(removePreviousVersions()));

self.addEventListener('fetch', event => {
    const { request } = event;
    if (request.method !== 'GET' || request.mode !== 'navigate' || request.destination !== 'document' ||
        request.headers.has('Authorization')) {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== scope.origin || !url.pathname.startsWith(scope.pathname)) {
        return;
    }

    // Los formularios GET usan la consulta. «api» es una exclusión explícita relativa al ámbito.
    const path = url.pathname.slice(scope.pathname.length);
    if (url.href.includes('?') || /^api(?:\/|$)/i.test(path)) {
        return;
    }

    event.respondWith(fetch(request).catch(error => {
        // Una navegación cancelada no indica que se haya perdido la conexión.
        if (request.signal.aborted || error.name !== 'TypeError') {
            throw error;
        }
        return offlinePage();
    }));
});
