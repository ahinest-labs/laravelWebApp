import { defineConfig } from '@playwright/test';

export default defineConfig({
    testMatch: 'browser.spec.mjs',
    workers: 1,
    fullyParallel: false,
    retries: 0,
    timeout: 60000,
    expect: { timeout: 10000 },
    outputDir: '../../.cache/playwright/results',
    reporter: [['list'], ['junit', { outputFile: '../../.cache/playwright/phase4-browser.xml' }]],
    use: { browserName: 'chromium', headless: true, serviceWorkers: 'allow' },
});
