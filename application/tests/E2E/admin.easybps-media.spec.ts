import { expect, test, type Locator, type Page } from '@playwright/test';
import { randomBytes, randomUUID } from 'node:crypto';
import { readFile, readdir, unlink } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { crc32, deflateSync } from 'node:zlib';
import { loginAdmin, loginOperations, pickOpenDay } from './helpers';

test.describe.configure({ timeout: 90_000 });
test.beforeEach(async ({ baseURL, context }) => {
    const url = new URL(baseURL ?? '');
    if (!['localhost', '127.0.0.1', '[::1]'].includes(url.hostname)) throw new Error('Synthetic EasyBPS submissions require a disposable loopback fixture.');
    await context.route(/^https?:\/\//, route => new URL(route.request().url()).origin === url.origin ? route.continue() : route.abort());
});

// Four random RGB pixels: valid PNGs with unique contents, no personal images.
function png(): Buffer {
    const chunk = (type: string, data: Buffer) => {
        const body = Buffer.concat([Buffer.from(type), data]);
        const len = Buffer.alloc(4), crc = Buffer.alloc(4);
        len.writeUInt32BE(data.length);
        crc.writeUInt32BE(crc32(body));
        return Buffer.concat([len, body, crc]);
    };
    const header = Buffer.alloc(13);
    header.writeUInt32BE(4, 0); header.writeUInt32BE(1, 4); header[8] = 8; header[9] = 2;
    return Buffer.concat([Buffer.from('89504e470d0a1a0a', 'hex'), chunk('IHDR', header),
        chunk('IDAT', deflateSync(Buffer.concat([Buffer.from([0]), randomBytes(12)]))), chunk('IEND', Buffer.alloc(0))]);
}

async function cleanupPrivateImages(buffers: Buffer[]) {
    // Only clean an explicitly isolated fixture's sibling storage, never the app's normal disk.
    const db = process.env.E2E_DB_DATABASE, storage = process.env.LARAVEL_STORAGE_PATH;
    if (!db || !storage || resolve(storage) !== resolve(dirname(db), 'storage')) return;
    const dir = join(resolve(storage), 'app', 'private', 'easybps-damage');
    for (const entry of await readdir(dir, { withFileTypes: true }).catch((error: NodeJS.ErrnoException) => {
        if (error.code === 'ENOENT') return [];
        throw error;
    })) {
        if (!entry.isFile() || !/^[A-Za-z0-9]+\.png$/.test(entry.name)) continue;
        const path = join(dir, entry.name);
        const bytes = await readFile(path);
        if (buffers.some(fixture => fixture.equals(bytes))) await unlink(path);
    }
}

async function contact(form: Locator) {
    await form.locator('[name="name"]').fill('Synthetic EasyBPS ' + randomUUID());
    await form.locator('[name="phone"]').fill('+47 91234567');
    await form.locator('[name="registration"]').fill('QA12345');
    const date = form.locator('[name="date"]');
    await expect(date).toHaveValue(await pickOpenDay(form.page()));
    await form.locator('[name="consent"]').check();
}
async function submit(page: Page, form: Locator) {
    const response = page.waitForResponse(r => new URL(r.url()).pathname === '/easybps' && r.request().method() === 'POST');
    await form.locator('button[type="submit"]').click();
    return await response;
}
async function reference(page: Page, form: Locator) {
    const response = await submit(page, form);
    expect(response.status()).toBe(200);
    const ref: string = (await response.json()).reference;
    expect(ref).toMatch(/^BPS-[A-Z0-9]{12}$/);
    await expect(page.locator('[data-success]')).toContainText(ref);
    return ref;
}
async function openRequest(page: Page, ref: string) {
    await loginOperations(page);
    await page.goto('/admin/service-requests?service=easybps');
    await page.getByRole('link', { name: ref, exact: true }).first().click();
    await expect(page.locator('main')).toContainText(ref);
}
async function loginEditor(page: Page) {
    await page.goto('/admin/login');
    await page.locator('[name="email"]').fill(process.env.E2E_EDITOR_EMAIL ?? 'e2e-editor@example.test');
    await page.locator('[name="password"]').fill(process.env.E2E_EDITOR_PASSWORD ?? 'e2e-editor-password');
    await page.locator('form button[type="submit"]').click();
    await expect(page).toHaveURL(/\/admin\/?$/);
}

for (const count of [1, 4]) {
    test('repair accepts ' + count + ' private PNG(s) and permits only an authorized operator to download them', async ({ page }) => {
        const files = Array.from({ length: count }, (_, i) => ({ name: 'synthetic-' + i + '.png', mimeType: 'image/png', buffer: png() }));
        const form = page.locator('dialog form');
        try {
            await page.goto('/easybps?book=repair');
            await form.locator('[name="package"]').selectOption('scratch');
            await expect(form.locator('[name="address"]')).toBeDisabled();
            await contact(form);
            const input = form.locator('input[type="file"]');
            if (count === 4) {
                const posts: string[] = [];
                page.on('request', r => { if (r.method() === 'POST' && new URL(r.url()).pathname === '/easybps') posts.push(r.url()); });
                await input.setInputFiles([...files, { ...files[0], name: 'fifth.png' }]);
                await form.locator('button[type="submit"]').click();
                await expect(form.locator('[role="alert"]')).not.toBeEmpty();
                await expect(input).toHaveAttribute('aria-invalid', 'true');
                expect(posts).toHaveLength(0); // local limit, no upload was sent
                await input.setInputFiles({ name: 'not-an-image.txt', mimeType: 'text/plain', buffer: Buffer.from('Synthetic text fixture.') });
                const invalid = await submit(page, form);
                expect(invalid.status()).toBe(422);
                expect((await invalid.json()).errors).toHaveProperty(['photos.0']);
                await expect(input).toHaveAttribute('aria-invalid', 'true');
                await expect(page.locator('[data-success]')).toBeHidden();
            }
            await input.setInputFiles(files);
            await openRequest(page, await reference(page, form));
            const photos = page.locator('main a[href*="/photos/"]');
            await expect(photos).toHaveCount(count);
            for (const [i, file] of files.entries()) {
                const downloadEvent = page.waitForEvent('download');
                await photos.nth(i).click();
                const download = await downloadEvent;
                expect(download.suggestedFilename()).toBe('EasyBPS-' + (i + 1) + '.png');
                expect((await readFile((await download.path())!)).equals(file.buffer)).toBe(true);
                await download.delete();
            }
            const url = (await photos.first().getAttribute('href'))!;
            const protectedPhoto = await page.request.get(url);
            expect(protectedPhoto.headers()['cache-control']).toContain('no-store');
            expect(protectedPhoto.headers()['x-content-type-options']).toBe('nosniff');
            await page.context().clearCookies();
            await page.goto(url);
            await expect(page).toHaveURL(/\/admin\/login$/);
            await page.context().clearCookies(); // Independent editor login, not the guest's saved return URL.
            await loginEditor(page);
            expect((await page.goto(url))?.status()).toBe(403);
        } finally {
            await cleanupPrivateImages(files.map(file => file.buffer));
        }
    });
}

test('three-step XL stays on request in the booking and operator record, while Basic SUV does not collect an address', async ({ page }) => {
    await page.goto('/easybps?book=polishing');
    const form = page.locator('dialog form');
    await form.locator('[name="service"]').selectOption('interior');
    await form.locator('[name="category"]').selectOption('suv');
    await form.locator('[name="package"]').selectOption('basic');
    await expect(form.locator('[data-total]')).toHaveText(/^1\s390 kr$/);
    await expect(form.locator('[name="address"]')).toBeDisabled();
    expect(await form.evaluate(el => new FormData(el as HTMLFormElement).has('address'))).toBe(false);
    await form.locator('[name="service"]').selectOption('polishing');
    await form.locator('[name="category"]').selectOption('xl');
    await form.locator('[name="package"]').selectOption('three');
    await form.locator('[name="coating"][value="wax"]').check();
    await expect(form.locator('[data-total]')).toHaveText('Pris på forespørsel');
    await form.locator('[name="address"]').fill('Testveien 1');
    await contact(form);
    await openRequest(page, await reference(page, form));
    const details = page.locator('main section').filter({ has: page.getByRole('heading', { name: /EasyBPS.*XL/i }) });
    await expect(details.locator('strong')).toContainText('Pris på forespørsel');
    await expect(details.getByText('Pris på forespørsel', { exact: true })).toBeVisible();
});

test('an assigned EasyBPS editorial image survives reopening and both public pages serve the uploaded PNG', async ({ page }) => {
    await loginAdmin(page);
    await page.goto('/admin/media');
    const name = 'e2e-bps-' + randomUUID() + '.png', buffer = png();
    const upload = page.locator('form[enctype="multipart/form-data"]');
    await upload.locator('input[type="file"]').setInputFiles({ name, mimeType: 'image/png', buffer });
    await upload.locator('[name="alt_nb"]').fill(name);
    await upload.locator('[name="alt_ru"]').fill(name);
    await upload.locator('button[type="submit"]').click();
    const card = page.locator('article[data-testid^="media-asset-"]').filter({ has: page.getByAltText(name, { exact: true }) });
    await expect(card).toBeVisible();
    const src = (await card.locator('img').getAttribute('src'))!;
    const edit = '/admin/easybps', select = page.locator('[name="images[hero]"]');
    const open = async () => {
        await page.goto(edit);
        await select.locator('xpath=ancestor::details[1]/summary').click();
    };
    const save = async () => {
        await page.locator('form[action$="/admin/easybps"] button[type="submit"]').click();
        await expect(page.locator('main [role="status"]')).toBeVisible();
    };
    await open();
    const original = await select.inputValue();
    try {
        const id = (await select.locator('option').filter({ hasText: name }).getAttribute('value'))!;
        await select.selectOption(id);
        await save();
        await open();
        await expect(select).toHaveValue(id);
        for (const path of ['/easybps', '/ru/easybps']) {
            await page.goto(path);
            const hero = page.locator('.bp-car img');
            await expect(hero).toHaveAttribute('src', src);
            expect(await hero.evaluate(el => (el as HTMLImageElement).naturalWidth)).toBe(4);
            const response = await page.request.get(src);
            expect(response.ok()).toBe(true);
            expect((await response.body()).equals(buffer)).toBe(true);
        }
    } finally {
        await open();
        await select.selectOption(original);
        await save();
        await page.goto('/admin/media');
        page.once('dialog', dialog => dialog.accept());
        await card.locator('[data-testid^="media-delete-"]').click();
        await page.reload();
        await expect(card).toHaveCount(0);
    }
});
