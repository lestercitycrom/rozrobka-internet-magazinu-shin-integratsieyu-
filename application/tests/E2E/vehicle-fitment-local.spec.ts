import { test as base, expect, type Page } from '@playwright/test';
import { createServer } from 'node:http';
import { once } from 'node:events';
import { randomBytes } from 'node:crypto';
import { execFileSync, spawn } from 'node:child_process';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import type { AddressInfo } from 'node:net';

type Lab = { url: string; calls: Array<{ registration: string; status: number }> };
const test = base.extend<{}, { lab: Lab }>({
    lab: [async ({}, use) => {
        const directory = mkdtempSync(path.join(tmpdir(), 'vehicle-fitment-e2e-'));
        const database = path.join(directory, 'fitment.sqlite');
        writeFileSync(database, '', { flag: 'wx' });
        for (const sub of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
            mkdirSync(path.join(directory, 'storage', sub), { recursive: true });
        }
        const calls: Lab['calls'] = [];
        const key = randomBytes(18).toString('hex');
        const provider = createServer((req, res) => {
            const uri = new URL(req.url!, 'http://127.0.0.1');
            if (req.method !== 'GET' || uri.pathname !== '/synthetic-vehicle' || req.headers['svv-authorization'] !== 'Apikey ' + key) {
                res.writeHead(403).end(); return;
            }
            const registration = uri.searchParams.get('kjennemerke') ?? '';
            const status = registration === 'QA00003' ? 503 : 200;
            calls.push({ registration, status });
            const axes = ['225/45 R17', '205/55 R16'].map(dekkdimensjon => ({ dekkdimensjon }));
            res.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify({
                kjoretoydataListe: registration === 'QA00001' ? [{ godkjenning: { tekniskGodkjenning: { tekniskeData: {
                    generelt: { merke: [{ merke: 'QA Demo' }], handelsbetegnelse: ['Synthetic Model'] },
                    dekkOgFelg: { akselDekkOgFelgKombinasjon: [{ akselDekkOgFelg: axes }] },
                } } } }] : [],
            }));
        });
        try {
            provider.listen(0, '127.0.0.1');
            await once(provider, 'listening');
            const providerPort = (provider.address() as AddressInfo).port;
            const env = { ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
                APP_CONFIG_CACHE: path.join(directory, 'uncached.php'), LARAVEL_STORAGE_PATH: path.join(directory, 'storage'),
                DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '', CACHE_STORE: 'array', SESSION_DRIVER: 'file',
                MAIL_MAILER: 'array', QUEUE_CONNECTION: 'sync', VEHICLE_FITMENT_ENABLED: 'true', VEHICLE_FITMENT_API_KEY: key,
                VEHICLE_FITMENT_ENDPOINT: 'http://127.0.0.1:' + providerPort + '/synthetic-vehicle', VEHICLE_FITMENT_AUTH_HEADER: 'SVV-Authorization',
                NDI_INQUIRY_ENABLED: 'false', NDI_ORDER_ENABLED: 'false', NDI_C1_TEST_MODE: 'false', NDI_SANDBOX_CATALOG_ENABLED: 'false',
                NDI_SANDBOX_INQUIRY_ENABLED: 'false', NDI_SANDBOX_ORDER_ENABLED: 'false', NDI_MEDIA_SYNC_ENABLED: 'false',
                NDI_FULFILMENT_READ_ENABLED: 'false', PAYMENTS_ENABLED: 'false', OUTBOX_NOTION_ENABLED: 'false',
                OUTBOX_TELEGRAM_ENABLED: 'false', STOREFRONT_RU_PREVIEW_ENABLED: 'true' };
            const php = process.env.PLAYWRIGHT_PHP_BINARY ?? 'php';
            for (const args of [['migrate', '--force', '--quiet'], ['db:seed', '--class=CatalogDemoSeeder', '--quiet']]) {
                execFileSync(php, ['artisan', ...args], { env });
            }
            const router = path.resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
            const app = spawn(php, ['-S', '127.0.0.1:0', router], { cwd: path.resolve('public'), env, windowsHide: true });
            const stopped = once(app, 'exit');
            app.stdout.resume();
            try {
                const url = await new Promise<string>((resolve, reject) => {
                    const timer = setTimeout(() => reject(new Error('Local fitment app did not start')), 15_000);
                    app.once('error', error => { clearTimeout(timer); reject(error); });
                    app.once('exit', () => { clearTimeout(timer); reject(new Error('Local fitment app exited')); });
                    app.stderr.on('data', data => {
                        const origin = String(data).match(/http:\/\/127\.0\.0\.1:\d+/)?.[0];
                        if (origin) { clearTimeout(timer); resolve(origin); }
                    });
                });
                await use({ url, calls });
            } finally { app.kill(); await stopped; }
        } finally {
            if (provider.listening) await new Promise<void>(resolve => provider.close(() => resolve()));
            rmSync(directory, { recursive: true, force: true });
        }
    }, { scope: 'worker', timeout: 90_000 }],
});

test.beforeEach(async ({ page, lab }) => {
    // The browser sees only the application; only Laravel can call the provider.
    await page.context().route('**/*', route => new URL(route.request().url()).origin === lab.url ? route.continue() : route.abort());
});

async function lookup(page: Page, lab: Lab, prefix: string, registration: string) {
    await page.goto(lab.url + prefix + '/biloppslag');
    const form = page.locator('form').filter({ has: page.locator('[name=registration]') });
    await form.locator('[name=registration]').fill(registration);
    await form.getByRole('button').click();
}

test('buyer confirms the second returned dimension and reopens its filtered tire catalog', async ({ page, lab }) => {
    await lookup(page, lab, '', 'qa 00001');
    await expect(page.locator('main')).toContainText('QA Demo Synthetic Model');
    await expect(page.getByTestId('fitment-confirm-size')).toHaveCount(2);
    await page.locator('[name=intent][value=tires]').check();
    await page.getByTestId('fitment-confirm-size').filter({ hasText: '205/55 R16' }).click();
    await expect(page).toHaveURL(lab.url + '/dekk?width=205&aspect=55&rim=16');
    await page.reload();
    for (const [key, value] of Object.entries({ width: '205', aspect: '55', rim: '16' })) {
        await expect(page.getByTestId('catalog-filters').locator(`[name="${key}"]`)).toHaveValue(value);
    }
    await expect(page.locator('[data-testid="catalog-product"][data-product-sku="000205550016"]')).toBeVisible();
    expect(lab.calls.filter(call => call.registration === 'QA00001')).toEqual([{ registration: 'QA00001', status: 200 }]);
});

test('no match and provider outage both lead to manual selection without claiming a match', async ({ page, lab }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    for (const [registration, status] of [['QA00002', 200], ['QA00003', 503]] as const) {
        await lookup(page, lab, '/ru', registration);
        expect(lab.calls.filter(call => call.registration === registration)).toEqual([{ registration, status }]);
        await expect(page.getByTestId('fitment-confirm-size')).toHaveCount(0);
        await expect(page.locator('main [role=status]')).toContainText('Не удалось автоматически найти автомобиль');
        await page.getByRole('link', { name: 'Выбрать шины вручную', exact: true }).click();
        await expect(page).toHaveURL(lab.url + '/ru/dekk');
        await expect(page.locator('[data-testid="catalog-product"][data-product-sku="000205550016"]')).toBeVisible();
    }
});
