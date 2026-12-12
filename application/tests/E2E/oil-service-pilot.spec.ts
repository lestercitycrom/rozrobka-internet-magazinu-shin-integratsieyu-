import { expect, test } from '@playwright/test';
import { expectNoGlobalOverflow } from './helpers';

test('oil page shares the home display type and keeps booking and telephone actions distinct', async ({page}) => {
    const type = (selector: string) => page.locator(selector).first().evaluate(el => {
        const s = getComputedStyle(el);
        return [s.fontFamily,s.fontSize,s.fontWeight,s.lineHeight,s.letterSpacing];
    });
    await page.goto('/');
    const title = await type('h1'), section = await type('.et-v3-logistics-card__content h3');
    await page.goto('/oljeskift-tromso');
    await expect.poll(() => type('h1')).toEqual(title);
    await expect.poll(() => type('.et-oil-details__title')).toEqual(section);
    for (const id of ['service-hero-request','service-final-request']) {
        await expect(page.getByTestId(id)).toHaveText('Bestill nå');
        await expect(page.getByTestId(id)).toHaveAttribute('href',/\/tjenester\/oljeskift\/foresporsel$/);
    }
    await expect(page.getByTestId('service-hero-call')).toHaveText('Ring oss');
    await expect(page.getByTestId('service-hero-call')).toHaveAttribute('href',/^tel:/);
});

test('oil descriptions stay visible beside alternating photos; individual FAQs toggle by keyboard or click, never hover', async ({ page, isMobile }, testInfo) => {
    test.skip(isMobile);

    await page.goto('/oljeskift-tromso');
    const pairs = page.locator('[data-oil-pair]');
    const first = pairs.first();
    const second = pairs.nth(1);
    const photo = first.locator('img');
    const left = (locator: ReturnType<typeof page.locator>) => locator.evaluate((element) => element.getBoundingClientRect().left);

    for (const answer of await pairs.locator('.et-oil-pair__copy > .et-oil-pair__answer').all()) {
        await expect(answer).toBeVisible();
    }
    expect(await left(photo)).toBeGreaterThan(await left(first.getByRole('heading')));
    expect(await left(second.locator('img'))).toBeLessThan(await left(second.getByRole('heading')));
    await photo.hover();
    await expect(first.locator('.et-oil-pair__answer')).toBeVisible();
    if (process.env.PLAYWRIGHT_CAPTURE_OIL === '1') {
        await page.screenshot({ path: testInfo.outputPath('oil-desktop-description.png') });
    }
    const faqs = page.locator('.et-oil-faq');
    const summary = faqs.first().locator('summary');
    const answer = faqs.first().locator('.et-oil-pair__answer');
    await summary.hover();
    await expect(answer).toBeHidden();
    await summary.focus();
    await page.keyboard.press('Enter');
    await expect(answer).toBeVisible();
    await page.keyboard.press('Space');
    await expect(answer).toBeHidden();
    await summary.click();
    await expect(faqs.first()).toHaveAttribute('open', '');
    await expect(faqs.nth(1)).not.toHaveAttribute('open', '');
    await expect(page.getByTestId('service-final-request')).toHaveAttribute('href', /\/tjenester\/oljeskift\/foresporsel$/);
    await expectNoGlobalOverflow(page);
    if (process.env.PLAYWRIGHT_CAPTURE_OIL === '1') {
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.getByTestId('page-hero').scrollIntoViewIfNeeded();
        await page.screenshot({ path: testInfo.outputPath('oil-desktop-hero.png') });
    }
});

test('phone shows each description before its photo and tapping opens only the chosen FAQ', async ({ page, isMobile }, testInfo) => {
    test.skip(!isMobile);

    for (const width of [390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/oljeskift-tromso');
        const pairs = page.locator('[data-oil-pair]');
        const first = pairs.first();
        const second = pairs.nth(1);
        const firstAnswer = first.locator('.et-oil-pair__answer');
        const top = (locator: ReturnType<typeof page.locator>) => locator.evaluate((element) => element.getBoundingClientRect().top);

        await expect(firstAnswer).toBeVisible();
        expect(await top(first.getByRole('heading'))).toBeLessThan(await top(firstAnswer));
        expect(await top(firstAnswer)).toBeLessThan(await top(first.locator('img')));
        expect(await top(first.locator('img'))).toBeLessThan(await top(second.getByRole('heading')));
        const faq = page.locator('.et-oil-faq').first();
        const answer = faq.locator('.et-oil-pair__answer');
        await expect(answer).toBeHidden();
        await faq.locator('summary').tap();
        await expect(answer).toBeVisible();
        await expect(page.locator('.et-oil-faq[open]')).toHaveCount(1);
        if (process.env.PLAYWRIGHT_CAPTURE_OIL === '1') {
            await page.screenshot({ path: testInfo.outputPath(`oil-mobile-${width}-open.png`) });
        }
        await faq.locator('summary').tap();
        await expect(answer).toBeHidden();
        await expectNoGlobalOverflow(page);
    }
});
