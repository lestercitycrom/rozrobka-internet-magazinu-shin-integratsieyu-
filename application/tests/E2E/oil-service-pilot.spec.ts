import { expect, test } from '@playwright/test';
import { expectNoGlobalOverflow } from './helpers';

test('oil photos alternate and answers open on hover or via the keyboard', async ({ page, isMobile }, testInfo) => {
    test.skip(isMobile);

    await page.goto('/oljeskift-tromso');
    const pairs = page.locator('[data-oil-pair]');
    const first = pairs.first();
    const second = pairs.nth(1);
    const answer = first.locator('.et-oil-pair__answer');
    const photo = first.locator('img');
    const summary = first.locator('summary');
    const left = (locator: ReturnType<typeof page.locator>) => locator.evaluate((element) => element.getBoundingClientRect().left);

    await expect(answer).toBeHidden();
    expect(await left(photo)).toBeGreaterThan(await left(summary));
    expect(await left(second.locator('img'))).toBeLessThan(await left(second.locator('summary')));
    await photo.hover();
    await expect(answer).toBeVisible();
    await expect(photo).toHaveCSS('filter', 'brightness(0.76)');
    if (process.env.PLAYWRIGHT_CAPTURE_OIL === '1') {
        await page.screenshot({ path: testInfo.outputPath('oil-desktop-questions.png') });
    }
    await page.mouse.move(0, 0);
    await expect(answer).toBeHidden();

    await summary.focus();
    await page.keyboard.press('Enter');
    await expect(answer).toBeVisible();
    await page.keyboard.press('Space');
    await expect(answer).toBeHidden();
    await expect(page.getByTestId('service-final-request')).toHaveAttribute('href', /\/tjenester\/oljeskift\/foresporsel$/);
    await expectNoGlobalOverflow(page);
    if (process.env.PLAYWRIGHT_CAPTURE_OIL === '1') {
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.getByTestId('page-hero').scrollIntoViewIfNeeded();
        await page.screenshot({ path: testInfo.outputPath('oil-desktop-hero.png') });
    }
});

test('phone shows question and photo in sequence and tapping opens the answer before the photo', async ({ page, isMobile }, testInfo) => {
    test.skip(!isMobile);

    for (const width of [390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/oljeskift-tromso');
        const pairs = page.locator('[data-oil-pair]');
        const first = pairs.first();
        const second = pairs.nth(1);
        const firstQuestion = first.locator('summary');
        const firstAnswer = first.locator('.et-oil-pair__answer');
        const top = (locator: ReturnType<typeof page.locator>) => locator.evaluate((element) => element.getBoundingClientRect().top);

        await expect(firstAnswer).toBeHidden();
        expect(await top(firstQuestion)).toBeLessThan(await top(first.locator('img')));
        expect(await top(first.locator('img'))).toBeLessThan(await top(second.locator('summary')));
        expect(await top(second.locator('summary'))).toBeLessThan(await top(second.locator('img')));
        await firstQuestion.tap();
        await expect(firstAnswer).toBeVisible();
        expect(await top(firstAnswer)).toBeLessThan(await top(first.locator('img')));
        if (process.env.PLAYWRIGHT_CAPTURE_OIL === '1') {
            await page.screenshot({ path: testInfo.outputPath(`oil-mobile-${width}-open.png`) });
        }
        await firstQuestion.tap();
        await expect(firstAnswer).toBeHidden();
        await expectNoGlobalOverflow(page);
    }
});
