import { test as base, expect, type Page } from '@playwright/test';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { once } from 'node:events';

type Product = { sku: string; id: number; title: string };
type Audit = { url: string; password: string; products: Product[]; run: string; created: number };

// Bulk publication covers *all* eligible drafts. Never point this fixture at the project's
// usual webServer or data: other browser projects may be shopping there at the same time.
const test = base.extend<{}, { audit: Audit }>({
    audit: [async ({}, use) => {
        const dir = mkdtempSync(path.join(tmpdir(), 'admin-catalog-'));
        const database = path.join(dir, 'audit.sqlite');
        for (const part of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs']) {
            mkdirSync(path.join(dir, 'storage', part), { recursive: true });
        }
        writeFileSync(database, '', { flag: 'wx' });
        const php = process.env.PLAYWRIGHT_PHP_BINARY ?? 'php';
        const password = randomBytes(18).toString('hex');
        const env = { ...process.env, APP_ENV: 'testing', APP_DEBUG: 'false', APP_CONFIG_CACHE: path.join(dir, 'uncached.php'),
            APP_KEY: 'base64:' + randomBytes(32).toString('base64'), DB_CONNECTION: 'sqlite', DB_DATABASE: database,
            DB_URL: '', LARAVEL_STORAGE_PATH: path.join(dir, 'storage'), MAIL_MAILER: 'array', CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync', SESSION_DRIVER: 'file',
            SESSION_COOKIE: 'catalog_audit_' + randomBytes(6).toString('hex'), E2E_CATALOG_PASSWORD: password,
            NDI_INQUIRY_ENABLED: 'false', NDI_ORDER_ENABLED: 'false', NDI_MEDIA_SYNC_ENABLED: 'false',
            NDI_SANDBOX_INQUIRY_ENABLED: 'false', NDI_SANDBOX_ORDER_ENABLED: 'false', NDI_FULFILMENT_READ_ENABLED: 'false',
            OUTBOX_NOTION_ENABLED: 'false', OUTBOX_TELEGRAM_ENABLED: 'false', PAYMENTS_ENABLED: 'false' };
        try {
            const rows = JSON.parse(execFileSync(php, ['tests/E2E/prepare-admin-catalog.php'], { env, encoding: 'utf8' }));
            const server = spawn(php, ['-S', '127.0.0.1:0', '-t', 'public', 'tests/E2E/server.php'], { env, windowsHide: true });
            const closed = once(server, 'exit');
            try {
                const url = await new Promise<string>((resolve, reject) => {
                    const timeout = setTimeout(() => reject(new Error('Isolated catalog server failed to start')), 15_000);
                    server.once('error', error => { clearTimeout(timeout); reject(error); });
                    server.once('exit', () => { clearTimeout(timeout); reject(new Error('Catalog server exited')); });
                    server.stderr.on('data', data => {
                        const url = String(data).match(/http:\/\/127\.0\.0\.1:\d+/)?.[0];
                        if (url) { clearTimeout(timeout); resolve(url); }
                    });
                });
                await use({ ...rows, url, password });
            } finally {
                server.kill();
                await closed;
            }
        } finally {
            rmSync(dir, { recursive: true, force: true });
        }
    }, { scope: 'worker', timeout: 90_000 }],
});

async function owner(page: Page, audit: Audit) {
    await page.context().route('**/*', route => new URL(route.request().url()).origin === audit.url ? route.continue() : route.abort());
    await page.goto(audit.url + '/admin/login');
    await page.locator('[name=email]').fill('catalog-owner@example.test');
    await page.locator('[name=password]').fill(audit.password);
    await page.locator('form button[type=submit]').click();
    await expect(page).toHaveURL(audit.url + '/admin');
}

async function publication(page: Page, audit: Audit, product: Product, state: 'published' | 'draft') {
    await page.goto(audit.url + '/admin/catalog?q=' + encodeURIComponent(product.title));
    await page.getByRole('link', { name: product.title, exact: true }).click();
    const form = page.locator('form[action$="/publication"]');
    await form.locator('select').selectOption(state);
    await form.getByRole('button').click();
    await page.reload();
    await expect(form.locator('select')).toHaveValue(state);
}

async function visibleToBuyer(buyer: Page, audit: Audit, product: Product, visible: boolean) {
    const detail = await buyer.goto(audit.url + '/produkter/' + product.sku);
    expect(detail?.status(), product.sku).toBe(visible ? 200 : 404);
    if (visible) await expect(buyer.getByText(product.sku, { exact: true })).toBeVisible();
    const list = product.sku.includes('WHEEL') ? 'felger' : 'dekk';
    await buyer.goto(audit.url + '/' + list + '?q=' + encodeURIComponent(product.sku));
    await expect(buyer.locator(`[data-product-sku="${product.sku}"][data-testid="catalog-product"]`)).toHaveCount(visible ? 1 : 0);
}

test('single and snapshot bulk publication only expose eligible fixture SKUs and can be reversed', async ({ page, browser, audit }) => {
    test.setTimeout(90_000);
    await owner(page, audit);
    const guest = await browser.newContext();
    await guest.route('**/*', route => new URL(route.request().url()).origin === audit.url ? route.continue() : route.abort());
    const buyer = await guest.newPage();
    const [tire, wheel, zero] = audit.products;
    const preview = audit.url + '/admin/catalog/publication-preview';
    try {
        for (const product of audit.products) await visibleToBuyer(buyer, audit, product, false);
        await publication(page, audit, tire, 'published');
        await visibleToBuyer(buyer, audit, tire, true);
        await visibleToBuyer(buyer, audit, wheel, false);
        await publication(page, audit, tire, 'draft');
        await visibleToBuyer(buyer, audit, tire, false);

        await page.goto(audit.url + '/admin/catalog');
        await page.locator('main a[href$="/publication-preview"]').click();
        await expect(page).toHaveURL(preview);
        const candidates = page.locator('main tbody tr td:first-child');
        expect((await candidates.allTextContents()).map(t => t.trim()).sort()).toEqual([tire.title, wheel.title].sort());
        const otherTab = await page.context().newPage();
        await publication(otherTab, audit, tire, 'published');
        await page.locator('form[action$="/catalog/publication"] button').click();
        await expect(page).toHaveURL(preview);
        await expect(page.getByRole('alert')).toBeVisible();
        await visibleToBuyer(buyer, audit, wheel, false);
        await publication(otherTab, audit, tire, 'draft');
        await otherTab.close();
        await page.reload();
        expect((await candidates.allTextContents()).map(t => t.trim()).sort()).toEqual([tire.title, wheel.title].sort());
        await page.locator('form[action$="/catalog/publication"] button').click();
        await expect(page).toHaveURL(audit.url + '/admin/catalog');
        await visibleToBuyer(buyer, audit, tire, true);
        await visibleToBuyer(buyer, audit, wheel, true);
        await visibleToBuyer(buyer, audit, zero, false);
        await page.goto(audit.url + '/admin/catalog/' + zero.id);
        await expect(page.locator('select[name=publication_status]')).toHaveValue('draft');
        await page.goto(preview);
        await expect(page.locator('form[action$="/catalog/publication"]')).toHaveCount(0);
        for (const product of [tire, wheel]) {
            await publication(page, audit, product, 'draft');
            await visibleToBuyer(buyer, audit, product, false);
        }
    } finally { await guest.close(); }
});

test('owner filters and opens the actual three-workbook fixture import report', async ({ page, audit }) => {
    await owner(page, audit);
    await page.getByTestId('admin-nav-imports').click();
    const filter = page.locator('main form');
    await filter.locator('[name=q]').fill('NDI');
    await filter.locator('[name=status]').fill('succeeded');
    await filter.getByRole('button').click();
    const row = page.locator('main tbody tr').filter({ hasText: 'succeeded' });
    await expect(row).toHaveCount(1);
    await row.getByRole('link').click();
    await expect(page).toHaveURL(audit.url + '/admin/imports/' + audit.run);
    await page.reload();
    await expect(page.locator('main header')).toContainText('NDI · succeeded');
    await expect(page.locator('main section').first().locator('div').first()).toContainText(String(audit.created));
    expect(audit.created).toBeGreaterThan(0);
    const artifacts = page.locator('main table tbody tr');
    expect((await artifacts.locator('td:first-child').allTextContents()).sort()).toEqual(['stock', 'tires', 'wheels']);
    await expect(artifacts.filter({ hasText: 'e2e-admin-catalog' })).toHaveCount(3);
    await expect(page.locator('main')).not.toContainText('ndi/raw/');
});
