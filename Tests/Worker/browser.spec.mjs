import { test, expect } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { createServer } from 'node:http';
import { fileURLToPath } from 'node:url';
import { html, script, nextScript } from './assets.mjs';

const offlineFile = 'laravelwebapp-offline.html';
const heads = new Map();
let origin;
let state;

const server = createServer((req, res) => {
    const { pathname } = new URL(req.url, origin);
    const mount = ['/alpha/', '/beta/'].find(prefix => pathname.startsWith(prefix)) ?? '/';
    const relative = pathname.slice(mount.length);
    const updated = state.update && mount === '/alpha/';
    const send = (status, type, body) => {
        res.writeHead(status, { 'Content-Type': type, 'Cache-Control': 'no-store' });
        res.end(body);
    };

    state.requests.push({ path: pathname, cookie: req.headers.cookie });
    if (relative === 'serviceworker.js' || relative === 'other.js') {
        return send(200, 'text/javascript', updated ? nextScript : script);
    }
    if (relative === offlineFile) {
        if (state.missing) return send(404, 'text/html', 'Missing');
        if (state.privatePage) return send(200, 'text/html', html + '<p>Sample Private</p>');
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'public, max-age=0' });
        return res.end(updated ? html.replaceAll("You're offline", 'New offline notice') : html);
    }
    if (relative === 'observer') return send(200, 'text/html', '<title>Observer</title>');
    if (relative === 'manifest.json') return send(200, 'application/json', '{}');
    if (relative === 'lost' || relative === 'api/lost') return req.socket.destroy();
    if (relative === 'api/data') return send(200, 'application/json', '{"ok":true}');
    if (relative === '404' || relative === '500') return send(Number(relative), 'text/plain', 'HTTP ' + relative);
    if (relative !== '' && relative !== 'nested/start') return send(404, 'text/plain', 'Unavailable');

    const user = req.headers.cookie?.includes('user=two') ? 'Sample Two' : 'Sample One';
    send(200, 'text/html', '<!doctype html>' + heads.get(mount) + '<body><main>' + user + '</main></body>');
});

test.beforeAll(async ({ browser }) => {
    console.log('Chromium ' + browser.version());
    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });
    origin = 'http://127.0.0.1:' + server.address().port;
    for (const mount of ['/', '/alpha/', '/beta/']) {
        const path = mount === '/alpha/' ? mount + 'nested/start' : mount;
        const fixture = fileURLToPath(new URL('./render.php', import.meta.url));
        const head = execFileSync('php', [fixture, origin, mount, path], { encoding: 'utf8' });
        expect(head).toContain('navigator.serviceWorker.register(');
        heads.set(mount, head);
    }
});

test.afterAll(async () => {
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
});

test.beforeEach(() => {
    state = { requests: [], missing: false, privatePage: false, update: false };
});

async function controlled(page, mount) {
    const path = mount === '/alpha/' ? mount + 'nested/start' : mount;
    await page.goto(origin + path);
    await page.waitForFunction(async () => (await navigator.serviceWorker.ready).active?.state === 'activated');
    const registration = await page.evaluate(async () => {
        const ready = await navigator.serviceWorker.ready;
        return [ready.scope, ready.active.scriptURL, ready.active.state];
    });
    expect(registration).toEqual([origin + mount, origin + mount + 'serviceworker.js', 'activated']);
    // La primera página no se reclama. Una navegación posterior debe quedar controlada.
    expect(await page.evaluate(() => navigator.serviceWorker.controller)).toBeNull();
    await page.reload();
    expect(await page.evaluate(() => navigator.serviceWorker.controller?.scriptURL))
        .toBe(origin + mount + 'serviceworker.js');
}

async function keys(page) {
    return page.evaluate(() => caches.keys());
}

test('raíz, control efectivo, HTTP de error y aviso sin recursos de la aplicación', async ({ page, context }) => {
    await controlled(page, '/');
    for (const status of [404, 500]) {
        const response = await page.goto(origin + '/' + status);
        expect(response.status()).toBe(status);
        expect(await response.text()).toBe('HTTP ' + status);
    }
    expect(state.requests.some(item => item.path === '/offline' || item.path === '/css/app.css' ||
        item.path === '/js/app.js' || item.path.includes('splash-'))).toBe(false);
    await context.setOffline(true);
    const response = await page.goto(origin + '/unavailable');
    expect(response.fromServiceWorker()).toBe(true);
    expect(await response.text()).toBe(html);
    await expect(page.getByRole('heading')).toHaveText("You're offline");
});

test('dos ámbitos, sesiones sintéticas y cachés independientes', async ({ page, context }) => {
    await context.addCookies([{ url: origin, name: 'user', value: 'one' }]);
    await controlled(page, '/alpha/');
    await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', origin + '/alpha/manifest.json');
    await expect(page.locator('link[rel="icon"]')).toHaveAttribute('href', '/alpha/images/icons/icon-512x512.png');
    await expect(page.locator('link[rel="apple-touch-startup-image"]')).toHaveCount(11);
    await expect(page.locator('main')).toHaveText('Sample One');
    await context.addCookies([{ url: origin, name: 'user', value: 'two' }]);
    await page.goto(origin + '/alpha/');
    await expect(page.locator('main')).toHaveText('Sample Two');

    const second = await context.newPage();
    await controlled(second, '/beta/');
    const preloads = state.requests.filter(item => item.path.endsWith(offlineFile));
    expect(preloads).toHaveLength(2);
    expect(preloads.every(item => !item.cookie)).toBe(true);
    const storage = await page.evaluate(async () => {
        const result = [];
        for (const name of await caches.keys()) {
            const cache = await caches.open(name);
            for (const request of await cache.keys()) {
                result.push([name, request.url, await (await cache.match(request)).text()]);
            }
        }
        return result;
    });
    expect(storage).toHaveLength(2);
    expect(storage[0][0]).not.toBe(storage[1][0]);
    expect(storage.map(entry => entry[1]).sort()).toEqual(
        ['/alpha/', '/beta/'].map(mount => origin + mount + offlineFile)
    );
    for (const [, , body] of storage) expect(body).toBe(html);
    expect(await page.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length)).toBe(2);
    await context.setOffline(true);
    for (const [tab, mount] of [[page, '/alpha/'], [second, '/beta/']]) {
        const response = await tab.goto(origin + mount + 'unavailable');
        expect(response.fromServiceWorker()).toBe(true);
        expect(await response.text()).toBe(html);
    }
});

test('fallan POST, fetch, API directa y formulario sin sustituirlos por HTML offline', async ({ page, context }) => {
    await controlled(page, '/alpha/');
    expect(await page.evaluate(async () => (await fetch('/alpha/api/data')).json())).toEqual({ ok: true });
    await context.setOffline(true);
    for (const [path, method] of [['api/data', 'GET'], ['submit', 'POST'], ['nested/start', 'GET']]) {
        const failed = await page.evaluate(async ([url, method]) => {
            try {
                await fetch(url, { method });
                return false;
            } catch (error) {
                return error instanceof TypeError;
            }
        }, ['/alpha/' + path, method]);
        expect(failed).toBe(true);
    }

    const api = await context.newPage();
    await expect(api.goto(origin + '/alpha/api/lost')).rejects.toThrow(/net::ERR_/);
    const authorized = await context.newPage();
    await authorized.setExtraHTTPHeaders({ Authorization: 'Bearer sample' });
    await expect(authorized.goto(origin + '/alpha/lost')).rejects.toThrow(/net::ERR_/);
    for (const method of ['post', 'get']) {
        const tab = await context.newPage();
        await context.setOffline(false);
        await tab.goto(origin + '/alpha/');
        await context.setOffline(true);
        const failed = tab.waitForEvent('requestfailed', request => request.isNavigationRequest());
        await tab.evaluate(method => {
            document.body.innerHTML = '<form action="/alpha/submit"><input name="q" value="example"></form>';
            document.forms[0].method = method;
            document.forms[0].submit();
        }, method);
        expect((await failed).method()).toBe(method.toUpperCase());
        await tab.close();
    }
});

test('el aviso integrado sigue disponible si falta el HTML estático', async ({ page }) => {
    state.missing = true;
    await controlled(page, '/alpha/');
    const response = await page.goto(origin + '/alpha/lost');
    expect(response.status()).toBe(503);
    expect(response.fromServiceWorker()).toBe(true);
    await expect(page.getByRole('heading')).toHaveText('You are offline');
});

test('no persiste ni sirve una respuesta no-store incluso si contiene la marca pública', async ({ page }) => {
    state.privatePage = true;
    await controlled(page, '/alpha/');
    expect(await keys(page)).toEqual([]);
    const response = await page.goto(origin + '/alpha/lost');
    expect(response.status()).toBe(503);
    expect(await response.text()).not.toContain('Sample Private');
});

test('respeta un registro existente de otro script en el mismo ámbito', async ({ page }) => {
    await page.goto(origin + '/observer');
    await page.evaluate(async () => {
        await navigator.serviceWorker.register('/alpha/other.js', { scope: '/alpha/' });
    });
    await page.waitForFunction(async () => {
        const registration = await navigator.serviceWorker.getRegistration('/alpha/');
        return registration?.active?.state === 'activated';
    });
    await page.goto(origin + '/alpha/nested/start');
    await page.reload();
    expect(await page.evaluate(() => navigator.serviceWorker.controller?.scriptURL)).toBe(origin + '/alpha/other.js');
    expect(state.requests.some(item => item.path === '/alpha/serviceworker.js')).toBe(false);
});

test('la actualización espera al cierre del cliente y limpia solo la versión anterior', async ({ page, context }) => {
    const observer = await context.newPage();
    await observer.goto(origin + '/observer');
    await observer.evaluate(async file => {
        const legacy = await caches.open('webapp-v123');
        await legacy.put('/alpha/' + file, new Response('legacy'));
        await caches.open('another-app');
    }, offlineFile);
    const second = await context.newPage();
    await controlled(second, '/beta/');
    const retained = await keys(observer);
    expect(retained).toHaveLength(3);
    await controlled(page, '/alpha/');
    const old = (await keys(observer)).find(name => !retained.includes(name));
    expect(old).toBeTruthy();
    state.update = true;
    await page.evaluate(async () => (await navigator.serviceWorker.ready).update());
    await page.waitForFunction(async () => (await navigator.serviceWorker.ready).waiting?.state === 'installed');
    const waiting = await keys(observer);
    expect(waiting).toHaveLength(5);
    expect(waiting).toContain(old);
    const previous = await page.goto(origin + '/alpha/lost');
    expect(await previous.text()).toBe(html);
    await page.close();

    await expect.poll(() => keys(observer)).not.toContain(old);
    const active = await keys(observer);
    expect(active.sort()).toEqual(waiting.filter(name => name !== old).sort());
    for (const name of retained) expect(active).toContain(name);
    const next = await context.newPage();
    const response = await next.goto(origin + '/alpha/lost');
    expect(response.fromServiceWorker()).toBe(true);
    await expect(next.getByRole('heading')).toHaveText('New offline notice');
    expect(await next.evaluate(() => navigator.serviceWorker.controller.scriptURL))
        .toBe(origin + '/alpha/serviceworker.js');
});
