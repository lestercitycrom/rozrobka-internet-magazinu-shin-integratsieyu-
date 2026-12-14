import { expect, test } from '@playwright/test';
import { expectNoGlobalOverflow } from './helpers';

function contrast(first: string, second: string) {
    const rgb = (color: string) => color.match(/[\d.]+/g)!.map(Number);
    const backdrop = rgb(second).slice(0, 3);
    const [r, g, b, alpha = 1] = rgb(first);
    const ink = [r, g, b].map((channel, i) => channel * alpha + backdrop[i] * (1 - alpha));
    const luminance = (color: number[]) => {
        const channels = color.map((component) => {
            const value = component / 255;
            return value <= .04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4;
        });
        return .2126 * channels[0] + .7152 * channels[1] + .0722 * channels[2];
    };
    const levels = [luminance(ink), luminance(backdrop)].sort((a, b) => b - a);
    return (levels[0] + .05) / (levels[1] + .05);
}

for (const locale of ['nb', 'ru']) {
    const prefix = locale === 'ru' ? '/ru' : '';

    test(`the direct oil booking fragment clears the sticky header (${locale})`, async ({ page, isMobile }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        const path = `${prefix}/oljeskift-tromso#service-request-final`;
        for (const width of isMobile ? [320, 390] : [1440]) {
            await page.setViewportSize({ width, height: 844 });
            if (page.url().endsWith(path)) await page.reload();
            else await page.goto(path);
            await page.evaluate(() => document.fonts.ready.then(() => undefined));
            const section = page.locator('#service-request-final');
            await expect.poll(() => section.evaluate(el => Math.round(
                el.getBoundingClientRect().top - document.querySelector('[data-site-header]')!.getBoundingClientRect().bottom
            ))).toBeGreaterThanOrEqual(8);
            await expect(section.getByRole('heading')).toBeInViewport({ ratio: 1 });
        }
    });

    test(`service directory breadcrumbs have readable contrast (${locale})`, async ({ page }) => {
        await page.goto(`${prefix}/tjenester`);
        const crumbs = page.locator('[data-directory] .et-breadcrumbs');
        await expect(crumbs).toBeVisible();
        const background = await page.locator('body').evaluate(el => getComputedStyle(el).backgroundColor);
        for (const part of [crumbs, crumbs.getByRole('link')]) {
            const foreground = await part.evaluate(el => getComputedStyle(el).color);
            expect(contrast(foreground, background)).toBeGreaterThanOrEqual(4.5);
        }
    });

    test(`oil blends the mobile hero, keeps the desktop split and four rounded cards (${locale})`, async ({ page, isMobile }) => {
        await page.setViewportSize(isMobile ? { width: 320, height: 844 } : { width: 1440, height: 900 });
        await page.goto(`${prefix}/oljeskift-tromso`);

        const hero = page.locator('.et-oil-hero');
        const surface = 'rgb(24, 24, 24)';
        const media = hero.locator('.et-service-hero__media');
        const photo = media.locator('img');
        await expect(hero).toHaveCSS('background-color', surface);
        await expect(hero.locator('h1')).toHaveCSS('color', 'rgb(255, 255, 255)');
        await expect(photo).toHaveCSS('filter', 'none');
        await expect(photo).toHaveCSS('opacity', '1');
        await expect.poll(() => photo.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);
        expect(await media.evaluate(el => getComputedStyle(el, '::after').content)).toBe('none');
        const copy = (await hero.locator('.et-service-hero__content').boundingBox())!;
        const image = (await media.boundingBox())!;
        if (isMobile) {
            const heading = (await hero.locator('h1').boundingBox())!;
            expect(image.height / image.width).toBeCloseTo(.68, 2);
            expect(image.y + image.height - copy.y).toBeGreaterThan(24);
            expect(image.y + image.height).toBeLessThan(heading.y);
            await expect(media).toHaveCSS('mask-image', /linear-gradient/);
        } else {
            expect(copy.x + copy.width).toBeLessThanOrEqual(image.x + 1);
            await expect(media).toHaveCSS('mask-image', 'none');
        }

        for (const text of await hero.locator('.et-eyebrow, .et-lead, .et-breadcrumbs a, .et-btn').all()) {
            const { color, background } = await text.evaluate(el => {
                const style = getComputedStyle(el);
                return { color: style.color, background: style.backgroundColor };
            });
            expect(contrast(color, background === 'rgba(0, 0, 0, 0)' ? surface : background)).toBeGreaterThanOrEqual(4.5);
        }

        const pairs = page.locator('[data-oil-pair]');
        await expect(pairs).toHaveCount(4);
        for (const pair of await pairs.all()) {
            await expect(pair).toHaveCSS('background-color', surface);
            const cardRadius = Number.parseFloat(await pair.evaluate(el => getComputedStyle(el).borderTopLeftRadius));
            const photoRadius = Number.parseFloat(await pair.locator('.et-oil-pair__photo').evaluate(el => getComputedStyle(el).borderTopLeftRadius));
            expect(cardRadius).toBeGreaterThan(photoRadius);
            expect(photoRadius).toBeGreaterThan(2);
            for (const text of await pair.locator('h3, summary, .et-oil-pair__answer :is(p, li, strong)').all()) {
                await expect(text).toHaveCSS('color', 'rgb(255, 255, 255)');
            }
            for (const accent of await pair.locator('.et-oil-pair__chevron, .et-oil-pair__answer a').all()) {
                const color = await accent.evaluate(el => getComputedStyle(el).color);
                expect(contrast(color, surface)).toBeGreaterThanOrEqual(4.5);
            }
        }

        await page.keyboard.press('Tab');
        for (const control of [page.getByTestId('service-hero-request'), page.getByTestId('service-hero-call'), pairs.locator('summary').first()]) {
            await control.focus();
            await expect(control).toHaveCSS('outline-style', 'solid');
            const style = await control.evaluate(el => {
                const { outlineColor, outlineWidth } = getComputedStyle(el);
                return { outlineColor, outlineWidth };
            });
            expect(Number.parseFloat(style.outlineWidth)).toBeGreaterThanOrEqual(2);
            expect(contrast(style.outlineColor, surface)).toBeGreaterThanOrEqual(3);
        }
        await expectNoGlobalOverflow(page);
    });
}

test('Russian mobile hero text stays inside the visible column even when the hero clips overflow', async ({ page, isMobile }) => {
    test.skip(!isMobile);
    for (const url of ['/ru', '/ru/oljeskift-tromso']) {
        await page.goto(url);
        await page.evaluate(() => document.fonts.ready.then(() => undefined));
        for (const width of [320, 390]) {
            await page.setViewportSize({ width, height: 800 });
            const fits = await page.locator('h1').evaluate(title => {
                const bounds = title.parentElement!.getBoundingClientRect();
                const range = document.createRange();
                range.selectNodeContents(title);
                const lines = Array.from(range.getClientRects()).filter(rect => rect.width > 0);
                return lines.length > 0 && lines.every(line => line.width > 40 &&
                    line.left >= Math.max(bounds.left, 0) - 1 && line.right <= Math.min(bounds.right, innerWidth) + 1);
            });
            expect(fits, url + ' at ' + width).toBe(true);
        }
    }
});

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

test('oil descriptions preview without moving cards; only individual FAQs toggle by keyboard or click', async ({ page, isMobile }, testInfo) => {
    test.skip(isMobile);

    await page.goto('/oljeskift-tromso');
    const pairs = page.locator('[data-oil-pair]');
    const first = pairs.first();
    const second = pairs.nth(1);
    const photo = first.locator('img');
    const left = (locator: ReturnType<typeof page.locator>) => locator.evaluate((element) => element.getBoundingClientRect().left);

    const previews = pairs.filter({ has: page.locator('.et-oil-pair__preview') });
    await expect(previews).toHaveCount(3);
    for (const preview of await previews.all()) {
        const description = preview.locator('.et-oil-pair__answer');
        await page.mouse.move(2, 2);
        await expect(description).toHaveCSS('opacity', '0');
        const before = await preview.boundingBox();
        await preview.locator('img').hover();
        await expect(description).toHaveCSS('opacity', '1');
        expect((await preview.boundingBox())!.height).toBe(before!.height);
        await page.mouse.move(2, 2);
        await expect(description).toHaveCSS('opacity', '0');
        await preview.getByRole('heading').focus();
        await expect(description).toHaveCSS('opacity', '1');
        await preview.getByRole('heading').blur();
        await expect(description).toHaveCSS('opacity', '0');
    }
    expect(await left(photo)).toBeGreaterThan(await left(first.getByRole('heading')));
    expect(await left(second.locator('img'))).toBeLessThan(await left(second.getByRole('heading')));
    await photo.hover();
    await expect(first.locator('.et-oil-pair__answer')).toHaveCSS('opacity', '1');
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
        for (const description of await pairs.locator('.et-oil-pair__preview > .et-oil-pair__answer').all()) {
            await expect(description).toHaveCSS('opacity', '1');
        }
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
