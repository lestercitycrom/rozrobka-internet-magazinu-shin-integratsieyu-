import { expect, test, type Locator, type Page } from '@playwright/test';
import { addCatalogProduct, loginAdmin } from './helpers';

test.describe.configure({ timeout: 90_000 });

test.beforeEach(async ({ context, baseURL, page }) => {
    const origin = new URL(baseURL ?? '').origin;
    if (!['localhost', '127.0.0.1', '[::1]'].includes(new URL(origin).hostname)) {
        throw new Error('Service settings mutations require the disposable loopback E2E fixture.');
    }
    // Checking a social href does not require contacting the social network.
    await context.route(/^https?:\/\//, route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    await loginAdmin(page);
});

const field = (page: Page, name: string) => page.locator('main form').locator('[name="' + name + '"]').filter({ visible: true });
const adminControl = (page: Page, name: string) => page.locator('main form').locator('[name="' + name + '"]:not([type="hidden"])');

async function reveal(control: Locator) {
    if (!await control.isVisible()) await control.locator('xpath=ancestor::details[1]/summary').click();
}

async function save(page: Page) {
    const form = page.locator('main form').filter({ has: page.locator('input[name="_method"][value="PUT"]') });
    await form.locator('button[type="submit"]').click();
    await expect(page.locator('main [role="status"]').first()).toBeVisible();
    await expect(page.locator('main [role="alert"]')).toHaveCount(0);
}

// Read original controls, save through the UI, leave, then use a fresh GET of
// the edit URL. Restore through the same form so other E2E projects keep their baseline.
async function withChange(page: Page, updates: Record<string, string | boolean>, check: () => Promise<void>) {
    const edit = page.url();
    const originals: Record<string, string | boolean> = {};
    async function set(name: string, value: string | boolean) {
        const control = adminControl(page, name);
        await reveal(control);
        if (typeof value === 'boolean') await control.setChecked(value);
        else if (await control.evaluate(el => el.tagName === 'SELECT')) await control.selectOption(value);
        else await control.fill(value);
    }
    for (const [name, value] of Object.entries(updates)) {
        const control = adminControl(page, name);
        originals[name] = typeof value === 'boolean' ? await control.isChecked() : await control.inputValue();
        await set(name, value);
    }
    try {
        await save(page);
        await page.goto('/admin');
        await page.goto(edit);
        for (const [name, value] of Object.entries(updates)) {
            const control = adminControl(page, name);
            if (typeof value === 'boolean') await expect(control).toBeChecked({ checked: value });
            else await expect(control).toHaveValue(value);
        }
        await check();
    } finally {
        await page.goto(edit);
        for (const [name, value] of Object.entries(originals)) await set(name, value);
        await save(page);
    }
}

test('EasyBPS package amount, pickup and bilingual copy persist into the live booking preview', async ({ page }) => {
    await page.goto('/admin/easybps');
    const intro = { nb: 'Kontrollert tekst for bilpleie.', ru: 'Проверенный текст для ухода за автомобилем.' };
    await withChange(page, {
        'prices[basic][car]': '2345', 'pickup[basic]': true, 'nb[intro]': intro.nb, 'ru[intro]': intro.ru,
    }, async () => {
        for (const lang of ['nb', 'ru'] as const) {
            await page.goto((lang === 'ru' ? '/ru' : '') + '/easybps?book=interior');
            await expect(page.locator('main')).toContainText(intro[lang]);
            const dialog = page.getByRole('dialog');
            await dialog.locator('[name="package"]').selectOption('basic');
            await expect(dialog.locator('[data-base]')).toHaveText(/2\s?345/);
            await expect(dialog.locator('[data-pickup]')).toBeVisible();
        }
    });
});

test('oil form editor persists workshop-only fulfilment and a required bilingual booking question', async ({ page }) => {
    await page.goto('/admin/services');
    await page.locator('tr').filter({ hasText: 'Oljeskift' }).getByRole('link').click();
    await page.locator('main a[href*="/admin/other-forms/"]').click();
    const question = { nb: 'Har bilen en testmerknad?', ru: 'Есть ли проверочное примечание?' };
    await withChange(page, { place: 'workshop', 'questions[0][nb]': question.nb, 'questions[0][ru]': question.ru }, async () => {
        for (const lang of ['nb', 'ru'] as const) {
            await page.goto((lang === 'ru' ? '/ru' : '') + '/tjenester/oljeskift/foresporsel');
            await expect(page.getByLabel(question[lang])).toHaveAttribute('required', '');
            await expect(field(page, 'fulfilment')).toHaveValue('workshop');
            await expect(field(page, 'fulfilment').locator('option')).toHaveCount(1);
            await expect(page.locator('main [name="address"]')).toHaveCount(0);
        }
    });
});

test('wheel labour settings save localized descriptions and constrain only the selected variant’s diameters', async ({ page }) => {
    const edit = '/admin/public-service-prices/wheel-labour-settings';
    await page.goto(edit);
    const size = page.locator('[name="settings[mounting_balancing][diameters][]"][value="21"]');
    const original = await size.isChecked();
    // This repeated checkbox name uses the value as part of its identity.
    await size.uncheck();
    try {
        await save(page);
        await page.goto(edit);
        await expect(size).not.toBeChecked();
        const descriptions = { nb: 'Test av omlegging på verksted.', ru: 'Проверка монтажа в мастерской.' };
        await withChange(page, {
            'settings[mounting_balancing][nb][description]': descriptions.nb,
            'settings[mounting_balancing][ru][description]': descriptions.ru,
        }, async () => {
            for (const lang of ['nb', 'ru'] as const) {
                const route = (lang === 'ru' ? '/ru' : '') + '/tjenester/omlegging-balansering/foresporsel?variant=';
                await page.goto(route + 'mounting_balancing');
                await expect(page.locator('[data-wheel-description]')).toHaveText(descriptions[lang]);
                await expect(page.locator('#wheel-diameter option[value="21"]')).toHaveCount(0);
                await expect(page.locator('#wheel-diameter option[value="20"]')).toHaveCount(1);
                await page.goto(route + 'balancing_only');
                await expect(page.locator('#wheel-diameter option[value="21"]')).toHaveCount(1);
            }
        });
    } finally {
        await page.goto(edit);
        await size.setChecked(original);
        await save(page);
    }
});

test('a saved cart add-on shows its bilingual name and exact amount in a populated buyer cart', async ({ page }) => {
    await page.goto('/admin/service-addons');
    await page.locator('[data-service-code="mounting"]').getByRole('link').click();
    const edit = page.url();
    const names = { nb: 'Testmontering', ru: 'Проверочный монтаж' };
    await withChange(page, { title_nb: names.nb, title_ru: names.ru, price_nok: '67.25', is_active: true, billing_mode: 'per_order' }, async () => {
        await addCatalogProduct(page, '/dekk?width=205&aspect=55', '000205550016');
        for (const lang of ['nb', 'ru'] as const) {
            await page.goto((lang === 'ru' ? '/ru' : '') + '/handlekurv');
            const addon = page.locator('[data-testid="service-addon"][data-service-code="mounting"]');
            await expect(addon).toContainText(names[lang]);
            await expect(addon.locator('.et-cart-addon-price')).toContainText(/67[,.]25/);
        }
        await page.goto(edit);
        const enabled = adminControl(page, 'is_active');
        const amount = adminControl(page, 'price_nok');
        await enabled.uncheck();
        await amount.fill('67.257');
        await page.locator('main form button[type="submit"]').click();
        await expect(page.locator('main [role="alert"]')).toBeVisible();
        await expect(enabled).not.toBeChecked();
        await expect(amount).toHaveValue('67.257');
        await amount.fill('67.29');
        await save(page);
        await page.goto(edit);
        await expect(enabled).not.toBeChecked();
        await expect(amount).toHaveValue('67.29');
        await page.goto('/handlekurv');
        await expect(page.locator('[data-testid="service-addon"][data-service-code="mounting"]')).toHaveCount(0);
    });
});

test('a saved social URL becomes a localized homepage link and a cleared URL becomes a non-link', async ({ page }) => {
    const edit = '/admin/storefront-settings';
    await page.goto(edit);
    const social = 'https://www.snapchat.com/add/e2e-service-preview';
    await withChange(page, { snapchat_url: social }, async () => {
        for (const path of ['/', '/ru']) {
            await page.goto(path);
            const link = page.getByTestId('homepage-social-links').getByRole('link', { name: 'Snapchat' });
            await expect(link).toHaveAttribute('href', social);
            await expect(link).toHaveAttribute('rel', /noopener/);
        }
        await page.goto(edit);
        await withChange(page, { snapchat_url: '' }, async () => {
            await page.goto('/');
            const socials = page.getByTestId('homepage-social-links');
            await expect(socials.getByRole('link', { name: 'Snapchat' })).toHaveCount(0);
            await expect(socials.getByTestId('social-link-pending').filter({ hasText: 'Snapchat' })).toBeVisible();
        });
    });
});
