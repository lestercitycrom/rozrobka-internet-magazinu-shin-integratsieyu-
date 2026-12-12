import { randomUUID } from 'node:crypto';
import { expect, test, type Locator, type Page } from '@playwright/test';

test.beforeEach(async ({ baseURL, page }) => {
    if (!baseURL || !['localhost', '127.0.0.1', '[::1]'].includes(new URL(baseURL).hostname)) {
        throw new Error('Publication checks require the isolated loopback E2E server.');
    }
    await page.goto('/admin/login');
    await page.locator('[name="email"]').fill(process.env.E2E_EDITOR_EMAIL ?? 'e2e-editor@example.test');
    await page.locator('[name="password"]').fill(process.env.E2E_EDITOR_PASSWORD ?? 'e2e-editor-password');
    await page.locator('form button[type="submit"]').click();
    await expect(page).toHaveURL(/\/admin\/?$/);
});

const editForm = (page: Page) => page.locator('main form').filter({ has: page.locator('[name="publication_status"]') });
const field = (form: Locator, name: string) => form.locator(`[name="${name}"]`);

async function saveAndReopen(page: Page) {
    await editForm(page).getByRole('button').click();
    await expect(page).toHaveURL(/\/edit$/);
    await expect(page.getByRole('alert')).toHaveCount(0);
    expect((await page.reload())?.status()).toBe(200);
}

test('editor publishes, updates and hides a service for anonymous visitors in both languages', async ({ page, browser, baseURL }) => {
    const slug = 'e2e-editor-' + randomUUID();
    const visitor = await browser.newPage({ baseURL });
    await page.goto('/admin/services/create');
    const form = editForm(page);
    await field(form, 'slug').fill(slug);
    await field(form, 'title_nb').fill('E2E testtjeneste');
    await field(form, 'title_ru').fill('Тестовая услуга E2E');
    await field(form, 'body_nb').fill('Publisering fra redaktøren.');
    await field(form, 'body_ru').fill('Публикация от редактора.');
    await field(form, 'publication_status').selectOption('draft');
    await saveAndReopen(page);
    const editUrl = page.url();
    try {
        await expect(field(form, 'slug')).toHaveValue(slug);
        expect((await visitor.goto('/tjenester/' + slug))?.status()).toBe(404);
        await field(form, 'publication_status').selectOption('published');
        await saveAndReopen(page);
        await expect(field(form, 'publication_status')).toHaveValue('published');
        for (const [prefix, title, body] of [
            ['', 'E2E testtjeneste', 'Publisering fra redaktøren.'],
            ['/ru', 'Тестовая услуга E2E', 'Публикация от редактора.'],
        ]) {
            expect((await visitor.goto(prefix + '/tjenester/' + slug))?.status()).toBe(200);
            await expect(visitor.getByRole('heading', { level: 1 })).toHaveText(title);
            await expect(visitor.locator('main')).toContainText(body);
        }
        await field(form, 'title_ru').fill('Обновлённая услуга E2E');
        await saveAndReopen(page);
        await expect(field(form, 'title_ru')).toHaveValue('Обновлённая услуга E2E');
        await visitor.reload();
        await expect(visitor.getByRole('heading', { level: 1 })).toHaveText('Обновлённая услуга E2E');
    } finally {
        // Services intentionally have no delete action. Leave only a hidden synthetic record.
        await page.goto(editUrl);
        await field(form, 'publication_status').selectOption('hidden');
        await saveAndReopen(page);
        await expect(field(form, 'publication_status')).toHaveValue('hidden');
        for (const prefix of ['', '/ru']) expect((await visitor.goto(prefix + '/tjenester/' + slug))?.status()).toBe(404);
        await visitor.close();
    }
});

test('editor assigns an image to About, updates its localized alt, unpublishes and restores the page', async ({ page, browser, baseURL }) => {
    test.setTimeout(90_000);
    const visitor = await browser.newPage({ baseURL });
    await visitor.goto('/om-oss');
    const title = (await visitor.getByRole('heading', { level: 1 }).innerText()).trim();
    await page.goto('/admin/content-pages');
    await page.getByRole('row').filter({ has: page.getByRole('cell', { name: title, exact: true }) }).getByRole('link').click();
    const editUrl = page.url(), form = editForm(page);
    await expect(field(form, 'slug')).toHaveValue('om-oss');
    const originalImage = await field(form, 'about_story_media_asset_id').inputValue();
    const originalTitle = await field(form, 'title_nb').inputValue();
    const originalStatus = await field(form, 'publication_status').inputValue();
    const marker = randomUUID();
    const filename = 'editor-' + marker + '.png';
    const nbAlt = 'Syntetisk bilde ' + marker, ruAlt = 'Тестовое изображение ' + marker;
    // Generate a tiny, decodable PNG locally; no third-party URLs or real uploaded photos.
    const png = await page.evaluate(() => {
        const canvas = document.createElement('canvas'); canvas.width = canvas.height = 4;
        const ctx = canvas.getContext('2d')!; ctx.fillStyle = '#28516a'; ctx.fillRect(0, 0, 4, 4);
        return canvas.toDataURL('image/png').split(',')[1];
    });
    await page.goto('/admin/media');
    const upload = page.locator('main form[enctype="multipart/form-data"]');
    await field(upload, 'image').setInputFiles({ name: filename, mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
    await field(upload, 'alt_nb').fill(nbAlt);
    await field(upload, 'alt_ru').fill(ruAlt);
    await upload.locator('button[type="submit"]').click();
    const firstImage = page.getByAltText(nbAlt, { exact: true });
    await expect(firstImage).toBeVisible();
    const assetTestId = (await firstImage.locator('xpath=ancestor::article').getAttribute('data-testid'))!;
    const id = assetTestId.replace('media-asset-', ''), asset = page.getByTestId(assetTestId);
    try {
        await page.goto(editUrl);
        await field(form, 'about_story_media_asset_id').selectOption(id);
        await field(form, 'title_nb').fill('E2E om oss');
        await field(form, 'publication_status').selectOption('published');
        await saveAndReopen(page);
        await expect(field(form, 'about_story_media_asset_id')).toHaveValue(id);

        const publicPhoto = visitor.getByTestId('about-story-image');
        for (const [prefix, alt] of [['', nbAlt], ['/ru', ruAlt]]) {
            expect((await visitor.goto(prefix + '/om-oss'))?.status()).toBe(200);
            if (!prefix) await expect(visitor.getByRole('heading', { level: 1 })).toHaveText('E2E om oss');
            await publicPhoto.scrollIntoViewIfNeeded();
            await expect(publicPhoto).toHaveAccessibleName(alt);
            await expect.poll(() => publicPhoto.evaluate((el: HTMLImageElement) => el.naturalWidth)).toBe(4);
        }
        await page.goto('/admin/media');
        await expect(asset.locator('[data-testid^="media-delete-"]')).toHaveCount(0);
        const meta = asset.locator('form').filter({ has: page.locator('[name="alt_ru"]') });
        await field(meta, 'alt_ru').fill(ruAlt + ' v2');
        await meta.getByRole('button').click();
        await page.reload();
        await expect(field(meta, 'alt_ru')).toHaveValue(ruAlt + ' v2');
        await visitor.reload();
        await expect(publicPhoto).toHaveAccessibleName(ruAlt + ' v2');

        await page.goto(editUrl);
        // Unlike a service, a content page is unpublished by returning it to draft.
        await field(form, 'publication_status').selectOption('draft');
        await saveAndReopen(page);
        await expect(field(form, 'publication_status')).toHaveValue('draft');
        for (const prefix of ['', '/ru']) expect((await visitor.goto(prefix + '/om-oss'))?.status()).toBe(404);
    } finally {
        await page.goto(editUrl);
        await field(form, 'about_story_media_asset_id').selectOption(originalImage);
        await field(form, 'title_nb').fill(originalTitle);
        await field(form, 'publication_status').selectOption(originalStatus);
        await saveAndReopen(page);
        await expect(field(form, 'about_story_media_asset_id')).toHaveValue(originalImage);
        await page.goto('/admin/media');
        page.once('dialog', dialog => dialog.accept());
        await asset.locator('[data-testid^="media-delete-"]').click();
        await expect(asset).toHaveCount(0);
        await visitor.goto('/om-oss');
        await expect(visitor.getByRole('heading', { level: 1 })).toHaveText(originalTitle);
        await visitor.close();
    }
});
