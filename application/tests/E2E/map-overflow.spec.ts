import { expect, test } from '@playwright/test';
import { expectNoGlobalOverflow, localePrefix } from './helpers';

const exactMapUrl = 'https://maps.app.goo.gl/cWq1CsBFJXH9mykF8?g_st=ic';

test('cookie consent gates requests, persists across pages, and can be withdrawn', async ({ page, context }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    let embeddedMapRequests = 0;
    await context.route(/^https:\/\/www\.google\.com\/maps(?:[/?]|$)/, async (route) => {
        embeddedMapRequests += 1;
        await route.fulfill({
            contentType: 'text/html; charset=utf-8',
            body: '<!doctype html><html><body>Google Maps test fixture</body></html>',
        });
    });
    await page.goto(prefix || '/');

    const card = page.getByTestId('map-card');
    await expect(card).toBeVisible();
    const iframe = page.getByTestId('map-iframe');
    const banner = page.getByTestId('cookie-banner');
    const deny = banner.locator('[data-cookie-choice="deny"]');
    const allow = banner.locator('[data-cookie-choice="allow"]');
    const customize = banner.locator('[data-cookie-customize]');
    const mapChoice = banner.getByRole('checkbox');
    const saveChoice = banner.locator('button[form="cookie-preference-form"]');
    const footerSettings = page.getByTestId('cookie-footer-settings');
    const details = banner.getByRole('link');
    await expect(banner).toBeVisible();
    await expect(banner.getByRole('heading', { level: 2 })).toHaveText(prefix ? 'Мы уважаем вашу конфиденциальность' : 'Vi respekterer personvernet ditt');
    await expect(customize).toHaveText(prefix ? 'Настроить' : 'Tilpass');
    await expect(deny).toHaveText(prefix ? 'Отклонить' : 'Avvis');
    await expect(allow).toHaveText(prefix ? 'Принять все' : 'Aksepter alt');
    const choiceStyle = (button: Element) => {
        const style = getComputedStyle(button);
        return [style.backgroundColor, style.color, style.fontWeight];
    };
    expect(await deny.evaluate(choiceStyle)).toEqual(await allow.evaluate(choiceStyle));
    const rejectBox = await deny.boundingBox();
    const acceptBox = await allow.boundingBox();
    expect(rejectBox!.width).toBeCloseTo(acceptBox!.width, 0);
    expect(rejectBox!.height).toBe(acceptBox!.height);
    await expect(details).toHaveAttribute('href', new RegExp(`${prefix}/informasjonskapsler$`));
    await expect(iframe).toHaveCount(0);
    await expect(card.getByTestId('map-external-only')).toHaveAttribute('href', exactMapUrl);
    expect(embeddedMapRequests).toBe(0);
    await expectNoGlobalOverflow(page);

    if (process.env.CAPTURE_COOKIE_VISUALS === '1') {
        await page.screenshot({ path: testInfo.outputPath('cookie-banner.png'), animations: 'disabled' });
    }

    await customize.focus();
    await page.keyboard.press('Enter');
    await expect(banner.getByRole('heading', { level: 2 })).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(mapChoice).toBeFocused();
    await expect(mapChoice).not.toBeChecked();
    await page.keyboard.press('Space');
    await expect(mapChoice).toBeChecked();
    await expect(iframe).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(customize).toBeFocused();
    await expect(mapChoice).toBeHidden();

    await deny.click();
    await expect(banner).toBeHidden();
    await page.goto(`${prefix}/kontakt`);
    await expect(banner).toBeHidden();
    await expect(iframe).toHaveCount(0);
    expect(embeddedMapRequests).toBe(0);

    await footerSettings.click();
    await expect(footerSettings).toHaveAttribute('aria-expanded', 'true');
    await expect(banner.getByRole('heading', { level: 2 })).toBeFocused();
    await expect(banner.locator('[data-cookie-status="deny"]')).toBeVisible();
    await expect(mapChoice).not.toBeChecked();
    await mapChoice.check();
    await saveChoice.click();
    await expect(banner).toBeHidden();
    await expect(footerSettings).toBeFocused();
    await expect(iframe).toBeVisible();
    await expect(page.frameLocator('[data-testid="map-iframe"]').locator('body')).toContainText('Google Maps test fixture');

    await page.goto(prefix || '/');
    await expect(banner).toBeHidden();
    await expect(iframe).toBeVisible();
    await expect(iframe).not.toHaveAttribute('loading', 'lazy');
    await expect(iframe).toHaveAttribute('src', /google\.com\/maps\?.*output=embed/);
    await expect(page.frameLocator('[data-testid="map-iframe"]').locator('body')).toContainText('Google Maps test fixture');
    const secondTab = await context.newPage();
    await secondTab.goto(`${prefix}/kontakt`);
    await expect(secondTab.frameLocator('[data-testid="map-iframe"]').locator('body')).toContainText('Google Maps test fixture');
    const requestsBeforeWithdrawal = embeddedMapRequests;

    await footerSettings.click();
    await expect(banner.locator('[data-cookie-status="allow"]')).toBeVisible();
    await expect(mapChoice).toBeChecked();
    await mapChoice.uncheck();
    await banner.locator('[data-cookie-back]').click();
    await expect(banner).toBeHidden();
    await expect(footerSettings).toBeFocused();
    await expect(iframe).toBeVisible();

    await footerSettings.click();
    await expect(mapChoice).toBeChecked();
    await mapChoice.uncheck();
    await saveChoice.click();
    await expect(iframe).toHaveCount(0);
    await expect(secondTab.getByTestId('map-iframe')).toHaveCount(0);
    await secondTab.close();
    await expect(card.getByTestId('map-external-only')).toBeVisible();
    await page.goto(`${prefix}/informasjonskapsler`);
    await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();
    await expect(banner).toBeHidden();
    expect(embeddedMapRequests).toBe(requestsBeforeWithdrawal);
    await expectNoGlobalOverflow(page);
});

test('expired consent must be renewed and blocked storage does not load Google', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    let embeddedMapRequests = 0;
    await page.route(/^https:\/\/www\.google\.com\/maps(?:[/?]|$)/, async (route) => {
        embeddedMapRequests += 1;
        await route.abort();
    });
    await page.addInitScript(() => {
        localStorage.setItem('easytire-cookie-preferences-v1', JSON.stringify({ choice: 'allow', expiresAt: Date.now() - 1000 }));
        Storage.prototype.setItem = () => { throw new DOMException('Storage disabled', 'QuotaExceededError'); };
    });
    await page.goto(prefix || '/');
    const banner = page.getByTestId('cookie-banner');
    await expect(banner).toBeVisible();
    await banner.locator('[data-cookie-choice="allow"]').click();
    await expect(banner.getByRole('status')).not.toBeEmpty();
    await expect(page.getByTestId('map-iframe')).toHaveCount(0);
    expect(embeddedMapRequests).toBe(0);
});

for (const route of ['/', '/dekk-og-felger', '/dekk', '/felger', '/tjenester', '/dekkskift-tromso', '/priser', '/tjenester/mobilt-dekkskift/foresporsel', '/handlekurv']) {
    test(`storefront route ${route} has no global horizontal overflow`, async ({ page }, testInfo) => {
        const prefix = localePrefix(testInfo.project.name);
        await page.goto(`${prefix}${route === '/' ? '' : route}` || '/');
        await expectNoGlobalOverflow(page);
    });
}
