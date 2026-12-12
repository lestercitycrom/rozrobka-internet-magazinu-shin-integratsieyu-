import { expect, test } from '@playwright/test';
import { expectNoGlobalOverflow, isRussianProject, localePrefix } from './helpers';

test('approved homepage structure, current prices and compact business contact render in both QA locales', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    const russian = isRussianProject(testInfo.project.name);

    await page.goto(prefix || '/');
    await expect(page.getByTestId('homepage-promotions')).toBeVisible();
    await expect(page.getByTestId('homepage-reviews')).toBeVisible();
    await expect(page.getByTestId('business-contact-card')).toBeVisible();
    await expect(page.getByTestId('home-dekkhotell')).toBeVisible();
    await expect(page.getByTestId('home-process')).toBeVisible();
    await expect(page.locator('.et-v3-hero__primary-action')).toHaveCount(1);
    await expect(page.locator('.et-v3-trust, .et-v3-story')).toHaveCount(0);

    const dekkhotellBox = await page.getByTestId('home-dekkhotell').boundingBox();
    const processBox = await page.getByTestId('home-process').boundingBox();
    const pricesBox = await page.getByTestId('home-prices').boundingBox();
    expect(dekkhotellBox?.y).toBeLessThan(pricesBox?.y ?? 0);
    expect(pricesBox?.y).toBeLessThan(processBox?.y ?? 0);
    await expectNoGlobalOverflow(page);

    await page.goto(`${prefix}/priser`);
    await expect(page.getByTestId('public-price-list')).toBeVisible();
    await expect(page.locator('#price-category-mobile').getByTestId('public-price-row')).toHaveCount(5);
    await expect(page.locator('#price-category-workshop').getByTestId('public-price-row')).toHaveCount(3);
    await expect(page.locator('#price-category-hotel').getByTestId('public-price-row')).toHaveCount(8);
    await expect(page.locator('#price-hotel-large-vehicle')).toContainText(/900 kr/);
    await expect(page.locator('#price-hotel-six-wheels')).toContainText(/1\s350 kr/);
    await expect(page.locator('#montering')).toBeVisible();
    await expect(page.getByTestId('public-price-list')).toContainText(russian ? 'Замена колёс в мастерской' : 'Dekkskift på verksted');
    await expectNoGlobalOverflow(page);
});

test('wheel service switching keeps applicable fields and never carries over an old price', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);

    await page.goto(`${prefix}/tjenester/omlegging-balansering/foresporsel`);
    const mounting = page.getByTestId('wheel-booking');
    await expect(mounting.locator('[name="service_variant"]')).toHaveValue('mounting_balancing');
    await expect(mounting.locator('[name="wheel_count"]')).toBeVisible();
    await mounting.locator('[name="diameter"]').selectOption('14');
    await mounting.locator('[name="wheel_count"]').selectOption('4');
    await expect(mounting.locator('[data-wheel-amount]')).toHaveText(/1\s565 kr/);
    await mounting.locator('[data-wheel-variant="balancing_only"]').click();
    await expect(mounting.locator('[name="service_variant"]')).toHaveValue('balancing_only');
    await expect(mounting.locator('[name="wheel_count"]')).toBeEnabled();
    await expect(mounting.locator('[name="diameter"]')).toHaveValue('14');
    await expect(mounting.locator('[data-wheel-balancing-fee]')).toBeVisible();
    await expect(mounting.locator('[data-wheel-amount]')).toHaveText('560 kr');
    await mounting.locator('[name="wheel_count"]').selectOption('1');
    await expect(mounting.locator('[data-wheel-amount]')).toHaveText('290 kr');
    await mounting.locator('[data-wheel-variant="puncture_repair"]').click();
    await expect(mounting.locator('[name="damage_photo"]')).toBeVisible();
    await expect(mounting.locator('[name="wheel_count"]')).toBeDisabled();
    await expect(mounting.locator('[data-wheel-total]')).toBeHidden();
    await expect(mounting.locator('[data-wheel-amount]')).not.toContainText(/\d/);
    await expectNoGlobalOverflow(page);
});

test('oil service exposes and retains the requested filters', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/oljeskift/foresporsel`);
    const oil = page.locator('[data-other-form]');
    const filters = oil.locator('[name="filters[]"]');
    const fulfilment = oil.locator('[name="fulfilment"]');
    const garage = oil.locator('[name="garage"]');
    await expect(filters).toHaveCount(3);
    await oil.locator('[name="filters[]"][value="air"]').check();
    await oil.locator('[name="filters[]"][value="fuel"]').check();
    await fulfilment.selectOption('mobile');
    await expect(garage).toBeVisible();
    await garage.selectOption('no');
    await expect(fulfilment).toHaveValue('workshop');
    await expect(oil.locator('[name="address"]')).toBeHidden();
    await expect(oil.locator('[name="filters[]"][value="air"]')).toBeChecked();
    await expect(oil.locator('[name="filters[]"][value="fuel"]')).toBeChecked();
    await expectNoGlobalOverflow(page);
});

test('legacy shop route resolves to the populated store landing in both QA locales', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/shop`);
    await expect(page).toHaveURL(new RegExp(`${prefix.replace('/', '\\/')}\\/dekk-og-felger$`));

    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.getByTestId('quick-finder')).toBeVisible();
    await expect(page.getByTestId('quick-finder').locator('input[name="registration"]')).toBeVisible();
    await expect(page.getByTestId('quick-finder').getByRole('tab')).toHaveCount(2);
    await expect(page.locator('a[href$="/dekk"]')).not.toHaveCount(0);
    await expect(page.locator('a[href$="/felger"]')).not.toHaveCount(0);
    await expectNoGlobalOverflow(page);
});

test('company, contact and legal pages are published and localized', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.route(/^https:\/\/www\.google\.com\/maps(?:\?|$)/, (route) => route.fulfill({
        contentType: 'text/html; charset=utf-8',
        body: '<!doctype html><html><body>Google Maps test fixture</body></html>',
    }));

    for (const slug of ['om-oss', 'kontakt', 'personvern', 'kjopsvilkar']) {
        const response = await page.goto(`${prefix}/${slug}`);
        expect(response?.status(), `${slug} must be covered by the real E2E seed`).toBe(200);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expectNoGlobalOverflow(page);
    }

    await page.goto(`${prefix}/kontakt`);
    await page.locator('[data-cookie-choice="allow"]').click();
    await expect(page.getByTestId('map-iframe')).toBeVisible();
    await expect(page.getByTestId('map-iframe')).not.toHaveAttribute('loading', 'lazy');
});
