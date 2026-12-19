import assert from 'node:assert/strict';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { html, script, nextScript } from './assets.mjs';

const base = 'https://webapp.test/store/';

function page(url, { body = html, status = 200, redirected = false, headers = {} } = {}) {
    const response = new Response(body, {
        status, headers: { 'Content-Type': 'text/html; charset=utf-8', ...headers },
    });
    Object.defineProperties(response, { url: { value: url }, redirected: { value: redirected } });
    return response;
}

// Solo se simulan los eventos y las interfaces externas del navegador.
function worker({ scope = base, source = script, entries = new Map(), failure, resource } = {}) {
    const listeners = {};
    const calls = { fetch: [], open: [], read: [], write: [], deleted: [], global: 0 };
    const fail = operation => {
        if (failure === operation) throw new Error(operation);
    };
    const caches = {
        async match() { calls.global++; },
        async keys() { fail('keys'); return [...entries.keys()]; },
        async delete(name) { fail('delete'); calls.deleted.push(name); return entries.delete(name); },
        async open(name) {
            fail('open');
            calls.open.push(name);
            if (!entries.has(name)) entries.set(name, new Map());
            return {
                async match(key) {
                    fail('match');
                    calls.read.push([name, key]);
                    return entries.get(name).get(key)?.clone();
                },
                async put(key, response) {
                    fail('put');
                    calls.write.push([name, key]);
                    entries.get(name).set(key, response);
                },
            };
        },
    };

    const network = { response: null };
    runInNewContext(source, {
        URL, Response, caches,
        self: {
            registration: { scope },
            addEventListener(name, handler) { listeners[name] = handler; },
        },
        async fetch(request, options) {
            calls.fetch.push([request, options]);
            if (typeof request === 'string') {
                fail('preload');
                return page(request, resource);
            }
            if (!network.response) throw new TypeError('offline');
            return network.response;
        },
    });

    function dispatch(name, request) {
        let result;
        const capture = promise => { result = promise; };
        listeners[name]({ request, respondWith: capture, waitUntil: capture });
        return result;
    }

    return {
        calls, network, entries,
        install: () => dispatch('install'),
        activate: () => dispatch('activate'),
        navigate: (overrides = {}) => dispatch('fetch', {
            url: scope + 'books', method: 'GET', mode: 'navigate',
            destination: 'document', headers: new Headers(), signal: new AbortController().signal, ...overrides,
        }),
    };
}

test('solo precarga el HTML público sin credenciales ni redirecciones', async () => {
    const sw = worker();
    await sw.install();
    assert.equal(sw.calls.fetch.length, 1);
    const [[url, options]] = sw.calls.fetch;
    assert.equal(url, base + 'laravelwebapp-offline.html');
    assert.equal(options.credentials, 'omit');
    assert.equal(options.redirect, 'error');
    assert.equal(options.cache, 'no-store');
    assert.equal(options.mode, 'same-origin');
    assert.equal(sw.calls.write.length, 1);
    assert.equal(await (await sw.navigate()).text(), html);
    assert.deepEqual(sw.calls.read, sw.calls.write);
    assert.equal(sw.calls.global, 0);
});

test('reinicios estables, ámbitos distintos y retirada exclusiva de versiones anteriores', async () => {
    const first = worker();
    await first.install();
    const { entries } = first;
    const [old] = entries.keys();
    const restart = worker({ entries });
    assert.equal(await (await restart.navigate()).text(), html);
    assert.deepEqual(restart.calls.open, [old]);
    const other = worker({ entries, scope: base + 'journal/' });
    await other.install();
    assert.equal(entries.size, 2);
    const foreign = ['webapp-v123', 'other', old + '-backup', old + '0', old + ':copy'];
    for (const name of foreign) entries.set(name, new Map());
    const update = worker({ entries, source: nextScript });
    await update.install();
    assert.ok(entries.has(old));
    assert.notEqual(update.calls.open[0], old);
    await update.activate();
    assert.deepEqual(update.calls.deleted, [old]);
    for (const name of [...foreign, other.calls.open[0], update.calls.open[0]]) assert.ok(entries.has(name));
    assert.equal(await (await other.navigate()).text(), html);
});

test('no interfiere con métodos, API, formularios, autorización, recursos ni otros ámbitos', () => {
    const sw = worker();
    for (const method of ['POST', 'PUT', 'PATCH', 'DELETE', 'HEAD']) {
        assert.equal(sw.navigate({ method }), undefined);
    }
    for (const override of [
        { mode: 'cors' }, { mode: 'same-origin' }, { destination: 'image' }, { destination: 'iframe' },
        { headers: new Headers({ Authorization: 'Bearer sample' }) },
        { url: base + 'api' }, { url: base + 'api/books' }, { url: base + 'search?q=sample' },
        { url: 'https://cdn.test/store/books' }, { url: 'https://webapp.test/storefront/' },
    ]) assert.equal(sw.navigate(override), undefined);
    assert.equal(sw.calls.fetch.length, 0);
    assert.equal(sw.calls.open.length, 0);
});

test('conserva las respuestas de red, incluidos 404 y 500, sin leer ni persistir páginas', async () => {
    const sw = worker();
    for (const status of [200, 404, 500]) {
        const response = new Response('private', { status });
        sw.network.response = response;
        assert.equal(await sw.navigate(), response);
    }
    assert.equal(sw.calls.fetch.length, 3);
    assert.equal(sw.calls.open.length, 0);
    assert.equal(sw.calls.write.length, 0);
    assert.equal(sw.calls.global, 0);
});

test('una navegación cancelada no lee la caché ni devuelve un aviso', async () => {
    const sw = worker();
    await assert.rejects(sw.navigate({ signal: AbortSignal.abort() }), TypeError);
    assert.equal(sw.calls.open.length, 0);
});

test('rechaza contenido erróneo, variable, redirigido o sin la marca pública', async () => {
    for (const resource of [
        { status: 404 }, { status: 500 }, { redirected: true }, { body: '<html>Login</html>' },
        { headers: { 'Content-Type': 'application/json' } },
        { headers: { 'Cache-Control': 'max-age=200, Private' } },
        { headers: { 'Cache-Control': 'no-store' } },
        { headers: { 'Vary': '*' } }, { headers: { 'Vary': 'Cookie' } },
        { headers: { 'Vary': 'Accept-Encoding, Authorization' } },
        { headers: { 'Set-Cookie': 'session=test' } }, { headers: { 'WWW-Authenticate': 'Basic' } },
    ]) {
        const sw = worker({ resource });
        await sw.install();
        assert.equal(sw.calls.write.length, 0, JSON.stringify(resource));
        assert.equal((await sw.navigate()).status, 503);
    }
});

test('ante fallos de red o almacenamiento, mantiene disponible el aviso integrado', async () => {
    for (const failure of ['preload', 'open', 'put', 'match']) {
        const sw = worker({ failure });
        await sw.install();
        const fallback = await sw.navigate();
        assert.equal(fallback.status, 503);
        assert.equal(fallback.headers.get('Cache-Control'), 'no-store');
        assert.match(await fallback.text(), /You are offline/);
    }
    for (const failure of ['keys', 'delete']) {
        const first = worker();
        await first.install();
        const update = worker({ entries: first.entries, source: nextScript, failure });
        await update.install();
        await update.activate();
        assert.equal(await (await update.navigate()).text(), html);
    }
});
