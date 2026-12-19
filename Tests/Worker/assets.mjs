import { readFileSync } from 'node:fs';

const assets = new URL('../../assets/js/', import.meta.url);
export const script = readFileSync(new URL('serviceworker.js', assets), 'utf8');
export const html = readFileSync(new URL('laravelwebapp-offline.html', assets), 'utf8');

// Para la actualización solo cambia la versión del mismo archivo distribuido.
export const nextScript = script.replace(/const CACHE_VERSION = (\d+);/, (_, version) =>
    'const CACHE_VERSION = ' + (Number(version) + 1) + ';'
);
if (nextScript === script) {
    throw new Error('No se encontró la versión de la caché.');
}
