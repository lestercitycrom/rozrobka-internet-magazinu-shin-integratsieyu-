import { expect, test, type Locator, type Page } from '@playwright/test';
import { loginAdmin, loginOperations } from './helpers';

test.beforeEach(({ baseURL }) => {
    if (!baseURL || !['127.0.0.1', 'localhost', '[::1]'].includes(new URL(baseURL).hostname)) {
        throw new Error('These editable admin workflows require the isolated loopback E2E server.');
    }
});

async function loginEditor(page: Page) {
    await page.goto('/admin/login');
    await page.locator('[name="email"]').fill(process.env.E2E_EDITOR_EMAIL ?? 'e2e-editor@example.test');
    await page.locator('[name="password"]').fill(process.env.E2E_EDITOR_PASSWORD ?? 'e2e-editor-password');
    await page.locator('form button[type="submit"]').click();
    await expect(page).toHaveURL(/\/admin\/?$/);
}

async function fill(form: Locator, fields: Record<string, string>) {
    for (const [name, value] of Object.entries(fields)) await form.locator(`[name="${name}"]`).fill(value);
}

async function save(form: Locator) {
    await form.locator('button[type="submit"], button:not([type])').click();
}

// A fresh GET of the edit URL, never just the response to the form's POST.
async function reopen(page: Page) {
    await expect(page).toHaveURL(/\/edit$/);
    const url = page.url();
    expect((await page.goto(url))?.status()).toBe(200);
    return url;
}

async function removeCreatedRecord(page: Page, editUrl: string, indexPath: string) {
    page.once('dialog', dialog => dialog.accept());
    await save(page.locator('main form').filter({ has: page.locator('[name="_method"][value="DELETE"]') }));
    await expect(page).toHaveURL(url => url.pathname === indexPath);
    expect((await page.request.get(editUrl)).status()).toBe(404);
}

for (const role of ['editor', 'operations'] as const) {
    test(`${role} can reach its workspace but cannot read or write the other workspaces`, async ({ page }) => {
        await (role === 'editor' ? loginEditor : loginOperations)(page);
        const allowed = role === 'editor' ? '/admin/homepage-reviews' : '/admin/clients';
        const restricted = role === 'editor' ? '/admin/clients' : '/admin/homepage-reviews';
        await expect(page.locator(`nav a[href$="${allowed}"]`)).toBeVisible();
        await expect(page.locator(`nav a[href$="${restricted}"]`)).toHaveCount(0);
        expect((await page.goto(allowed))?.status()).toBe(200);
        const token = await page.locator('input[name="_token"]').first().inputValue();
        for (const path of [restricted, '/admin/orders', '/admin/health', '/admin/storefront-settings']) {
            expect((await page.request.get(path)).status(), path).toBe(403);
        }
        for (const path of [restricted, '/admin/pricing-rules', '/admin/booking-calendar/blackouts']) {
            expect((await page.request.post(path, { form: { _token: token }, maxRedirects: 0 })).status(), path).toBe(403);
        }
    });
}

for (const kind of ['reviews', 'promotions', 'business-partners'] as const) {
    test(`editor creates, reopens, edits and deletes homepage ${kind}`, async ({ page }) => {
        await loginEditor(page);
        const path = '/admin/homepage-' + kind;
        await page.goto(path);
        await page.locator(`main a[href$="${path}/create"]`).click();
        const key = { reviews: 'source_label_nb', promotions: 'title_nb', 'business-partners': 'name' }[kind];
        const marker = 'E2E editorial ' + Date.now();
        const form = page.locator('main form').first();
        if (kind === 'promotions') await fill(form, { title_ru: 'Тестовая акция' });
        if (kind === 'reviews') await fill(form, { quote_nb: 'En prøveomtale', quote_ru: 'Тестовый отзыв' });
        await fill(form, { [key]: marker, sort_order: '1' });
        await save(form);
        const url = await reopen(page);
        await expect(form.locator(`[name="${key}"]`)).toHaveValue(marker);
        await fill(form, { [key]: marker + ' revised' });
        await save(form);
        await reopen(page);
        await expect(form.locator(`[name="${key}"]`)).toHaveValue(marker + ' revised');
        await expect(form.locator('[name="sort_order"]')).toHaveValue('1');
        await removeCreatedRecord(page, url, path);
    });
}

test('owner keeps the validity window and precision when editing an inactive pricing rule', async ({ page }) => {
    await loginAdmin(page);
    await page.goto('/admin/pricing-rules/create');
    const form = page.locator('main form');
    const name = 'E2E dated rule ' + Date.now();
    await fill(form, { name, source_price_list_code: 'E2E-QA', currency: 'NOK', markup_percent: '12,34',
        fixed_markup_nok: '5,50', rounding_nok: '1', priority: '1234', starts_at: '2037-01-12', ends_at: '2037-02-15' });
    await form.locator('[name="is_active"]').uncheck();
    await save(form);
    await reopen(page);
    await expect(form.locator('[name="starts_at"]')).toHaveValue('2037-01-12');
    await expect(form.locator('[name="ends_at"]')).toHaveValue('2037-02-15');
    await expect(form.locator('[name="markup_percent"]')).toHaveValue('12.34');
    await fill(form, { name: name + ' revised' });
    await save(form);
    await reopen(page);
    await expect(form.locator('[name="name"]')).toHaveValue(name + ' revised');
    await expect(form.locator('[name="starts_at"]')).toHaveValue('2037-01-12');
    await expect(form.locator('[name="ends_at"]')).toHaveValue('2037-02-15');
    await expect(form.locator('[name="is_active"]')).not.toBeChecked();
});

test('owner validates, creates, edits and deletes a booking blackout without changing local time', async ({ page }) => {
    await loginAdmin(page);
    const path = '/admin/booking-calendar';
    await page.goto(path + '/blackouts/create');
    const form = page.getByTestId('booking-blackout-form');
    await fill(form, { starts_at: '2038-06-07T08:15', ends_at: '2038-06-07T07:15', reason: 'E2E blackout' });
    await form.locator('[name="location"]').selectOption('mobile');
    await form.locator('[name="is_active"]').uncheck();
    await save(form);
    await expect(form.locator('[name="ends_at"]')).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('[name="is_active"]')).not.toBeChecked();
    await fill(form, { ends_at: '2038-06-07T09:45' });
    await save(form);
    const url = await reopen(page);
    await expect(form.locator('[name="starts_at"]')).toHaveValue('2038-06-07T08:15');
    await expect(form.locator('[name="is_active"]')).not.toBeChecked();
    await fill(form, { reason: 'E2E blackout revised' });
    await form.locator('[name="is_active"]').check();
    await save(form);
    await reopen(page);
    await expect(form.locator('[name="is_active"]')).toBeChecked();
    await expect(form.locator('[name="reason"]')).toHaveValue('E2E blackout revised');
    await expect(form.locator('[name="location"]')).toHaveValue('mobile');
    await removeCreatedRecord(page, url, path);
});

test('owner creates, edits and deletes a public service price with exact bilingual values', async ({ page }) => {
    await loginAdmin(page);
    const path = '/admin/public-service-prices';
    await page.goto(path + '/create');
    const form = page.locator('main form').first();
    const code = 'e2e-public-' + Date.now();
    await fill(form, { code, category_code: 'e2e', category_title_nb: 'Prøve', category_title_ru: 'Тест',
        title_nb: 'Prøvepris', title_ru: 'Тестовая цена', price_nok: '42,05', sort_order: '0' });
    await save(form);
    const url = await reopen(page);
    await expect(form.locator('[name="price_nok"]')).toHaveValue('42.05');
    await fill(form, { price_nok: '40.99' });
    await form.locator('[name="is_active"]').uncheck();
    await save(form);
    await reopen(page);
    await expect(form.locator('[name="price_nok"]')).toHaveValue('40.99');
    await expect(form.locator('[name="title_ru"]')).toHaveValue('Тестовая цена');
    await expect(form.locator('[name="is_active"]')).not.toBeChecked();
    await removeCreatedRecord(page, url, path);
});

test('owner keeps an inactive weekly interval inactive through validation, edit and deletion', async ({ page }) => {
    await loginAdmin(page);
    const path = '/admin/booking-calendar';
    await page.goto(path + '/intervals/create');
    const form = page.locator('main form').first();
    await form.locator('[name="weekday"]').selectOption('6');
    await form.locator('[name="location"]').selectOption('workshop');
    await fill(form, { start_time: '06:00', end_time: '06:15', slot_minutes: '30', capacity: '4' });
    await form.locator('[name="is_active"]').uncheck();
    await save(form);
    await expect(page).toHaveURL(/\/intervals\/create$/);
    await expect(form.locator('[name="slot_minutes"]')).toHaveAttribute('aria-invalid', 'true');
    await expect(form.locator('[name="is_active"]')).not.toBeChecked();
    await fill(form, { end_time: '07:00' });
    await save(form);
    const url = await reopen(page);
    await expect(form.locator('[name="capacity"]')).toHaveValue('4');
    await fill(form, { capacity: '3' });
    await save(form);
    await reopen(page);
    await expect(form.locator('[name="capacity"]')).toHaveValue('3');
    await expect(form.locator('[name="is_active"]')).not.toBeChecked();
    await removeCreatedRecord(page, url, path);
});

test('editor uploads a local image, reopens localized alt text and removes the unassigned upload', async ({ page }) => {
    await loginEditor(page);
    await page.goto('/admin/media');
    const filename = 'operator-' + Date.now() + '.png';
    const upload = page.locator('form[enctype="multipart/form-data"]');
    await upload.locator('input[type=file]').setInputFiles({
        name: filename, mimeType: 'image/png',
        buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aE1kAAAAASUVORK5CYII=', 'base64'),
    });
    await fill(upload, { alt_nb: filename, alt_ru: 'Тестовое изображение' });
    await save(upload);
    const uploaded = page.locator('article[data-testid^="media-asset-"]').filter({ has: page.getByAltText(filename, { exact: true }) });
    await expect(uploaded).toBeVisible();
    const asset = page.getByTestId((await uploaded.getAttribute('data-testid'))!);
    await fill(asset, { alt_nb: 'Endret bilde' });
    await asset.locator('form').filter({ has: page.locator('[name="alt_nb"]') }).getByRole('button').click();
    await page.reload();
    await expect(asset.locator('[name="alt_nb"]')).toHaveValue('Endret bilde');
    await expect(asset.locator('[name="alt_ru"]')).toHaveValue('Тестовое изображение');
    page.once('dialog', dialog => dialog.accept());
    await asset.locator('[data-testid^="media-delete-"]').click();
    await page.reload();
    await expect(asset).toHaveCount(0);
});

test('editor edits and restores a seeded homepage rating summary through its full form', async ({ page }) => {
    await loginEditor(page);
    await page.goto('/admin/homepage-rating-summaries');
    await page.locator('main a[href$="/edit"]:visible').first().click();
    const control = page.locator('main [name="review_count"]');
    const form = control.locator('xpath=ancestor::form');
    const original = await control.inputValue();
    const change = String(Number(original) + 1);
    await control.fill(change);
    await save(form);
    await reopen(page);
    await expect(control).toHaveValue(change);
    await control.fill(original);
    await save(form);
    await reopen(page);
    await expect(control).toHaveValue(original);
});

test('owner can inspect operational health, catalog publication preview and imports', async ({ page }) => {
    await loginAdmin(page);
    for (const path of ['/admin/health', '/admin/catalog/publication-preview', '/admin/imports']) {
        expect((await page.goto(path))?.status(), path).toBe(200);
        await expect(page.locator('main h1')).toBeVisible();
    }
});

test('owner sees a blocked local payment-order change and can reopen an ordinary order history', async ({ page }) => {
    await loginAdmin(page);
    const transition = page.locator('main form[action$="/transition"]');
    await page.goto('/admin/orders');
    await page.getByText('ET-E2E-PAYMENT', { exact: true }).click();
    await transition.locator('[name="status"]').selectOption('cancelled');
    await fill(transition, { note: 'E2E blocked cancellation' });
    await save(transition);
    await expect(page.getByRole('alert')).toBeVisible();
    await expect(page.locator('a[href="#order-void"]')).toHaveCount(0); // NDI already accepted it.
    await expect(transition.locator('[name="note"]')).toHaveValue('E2E blocked cancellation');

    await page.goto('/admin/orders');
    await page.getByText('ET-E2E-ORDER', { exact: true }).click();
    const marker = 'E2E status history ' + Date.now();
    await transition.locator('[name="status"]').selectOption('failed');
    await fill(transition, { note: marker });
    await save(transition);
    await expect(page.locator('main p').filter({ hasText: marker })).toHaveCount(1);
    await page.reload();
    await expect(page.locator('main p').filter({ hasText: marker })).toHaveCount(1);
    await transition.locator('[name="status"]').selectOption('pending_review');
    await fill(transition, { note: 'E2E review reopened' });
    await save(transition);
    await expect(transition.locator('option[value="awaiting_payment"]')).toHaveCount(1);
});
