import { expect, test, type Locator, type Page } from '@playwright/test';
import { mkdir, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expectNoGlobalOverflow } from './helpers';

const directoryGroups = {
    wheels: ['mobilt-dekkskift', 'dekkverksted', 'dekkhotell', 'dekk-felg-og-hjulpakker', 'omlegging-balansering', 'dekkreparasjon', 'tpms-sensor'],
    other: ['oljeskift', 'bilbatteri', 'bildiagnose', 'utelasing-bil', 'lyspaerer-viskerblad'],
};

const captureEvidence = process.env.PLAYWRIGHT_CAPTURE_ISSUE_31 === '1';
const evidenceRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../evidence/issue-31');

test('SEO heroes keep the split desktop photo and blend the mobile image into the dark panel', async ({ page, isMobile }) => {
    await page.setViewportSize(isMobile ? { width: 390, height: 844 } : { width: 1440, height: 900 });
    const heights: number[] = [];
    const spacing: number[][] = [];
    for (const path of ['/dekkhotell-tromso', '/dekkskift-tromso']) {
        await page.goto(path);
        await settle(page);
        const hero = page.locator('.et-service-hero');
        const measurements = await hero.evaluate(el => {
            const copy = el.querySelector<HTMLElement>('.et-service-hero__content')!;
            const media = el.querySelector<HTMLElement>('.et-service-hero__media')!;
            const image = media.querySelector<HTMLImageElement>(':scope > img')!;
            const children = Array.from(copy.children, node => node.getBoundingClientRect());
            return {
                height: el.getBoundingClientRect().height,
                mediaTop: media.getBoundingClientRect().top,
                copyTop: copy.getBoundingClientRect().top,
                gaps: children.slice(1).map((child, i) => Math.round(child.top - children[i].bottom)),
                mask: getComputedStyle(media, '::after').content,
                filter: getComputedStyle(image).filter,
                imageFitsFrame: image.clientHeight >= media.clientHeight && image.clientWidth === media.clientWidth,
                blend: getComputedStyle(media).maskImage,
                background: getComputedStyle(el).backgroundColor,
                decoded: image.naturalWidth > 0,
            };
        });
        expect(measurements.decoded && measurements.imageFitsFrame).toBe(true);
        expect(measurements.mask).toBe('none');
        expect(measurements.filter).toBe('none');
        expect(measurements.background).toBe('rgb(24, 24, 24)');
        if (isMobile) expect(measurements.blend).toContain('linear-gradient');
        else expect(measurements.blend).toBe('none');
        expect(measurements.gaps.every(gap => gap >= (isMobile ? 7 : 8) && gap <= 24)).toBe(true);
        heights.push(measurements.height);
        spacing.push(measurements.gaps);
        if (isMobile) expect(measurements.mediaTop).toBeLessThan(measurements.copyTop);
        await expectNoGlobalOverflow(page);
    }
    expect(spacing[0]).toEqual(spacing[1]);
    if (!isMobile) expect(Math.abs(heights[0] - heights[1])).toBeLessThan(60);
});

test('editorial cards and FAQ use service-specific content in both languages', async ({ page, isMobile }) => {
    test.setTimeout(150000);
    await page.setViewportSize({width: isMobile ? 320 : 1440, height: 860});
    await page.emulateMedia({ reducedMotion: 'reduce' });
    for (const prefix of ['', '/ru']) {
        for (const path of ['dekkhotell', 'dekkskift', 'dekkskift-tesla-elbil', 'omlegging-balansering-dekk', 'dekkreparasjon', 'tpms-sensor', 'bilbatteri', 'bildiagnose', 'bytte-lyspaerer-viskerblad']) {
            await page.goto(prefix + '/' + path + '-tromso');
            await page.evaluate(() => document.fonts.ready);
            const cards = page.getByTestId('seo-service-details').locator('[data-oil-pair]');
            await expect(cards.first()).toBeVisible();
            await expect(page.locator('.et-seo-hero > .et-service-hero__media > img')).toBeVisible();
            await expect(page.locator('.et-seo-hero h1')).toHaveCSS('color', 'rgb(255, 255, 255)');
            await expect(page.locator('#service-final-action-title')).toBeVisible();
            await expect(cards.locator('img[src*="customer-oil-change"]')).toHaveCount(0);
            const first = cards.locator('.et-oil-pair__preview').first();
            if (await first.count()) {
                if (!isMobile) await first.locator('h3').focus();
                await expect(first.locator('.et-oil-pair__answer')).toHaveCSS('opacity', '1');
            }
            const faq = cards.locator('details').first();
            if (!prefix) await expect(faq).toHaveCount(1);
            if (await faq.count()) {
                await faq.locator('summary').focus();
                await page.keyboard.press('Enter');
                await expect(faq.locator('.et-oil-pair__answer')).toBeVisible();
            }
            await expectNoGlobalOverflow(page);
        }
    }
});

test('service hash links clear both sticky bars, and short generic summaries lead directly to booking', async ({ page, isMobile }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.setViewportSize(isMobile ? { width: 320, height: 844 } : { width: 1440, height: 900 });
    const path = '/tpms-sensor-tromso';
    const checkLanding = async () => {
        await expect(page.locator('#service-final-action-title')).toBeInViewport();
        await expect.poll(() => page.locator('#service-request-final').evaluate(el =>
            Math.round(el.getBoundingClientRect().top - document.querySelector('.et-service-anchor')!.getBoundingClientRect().bottom)
        )).toBeGreaterThanOrEqual(8);
    };
    await page.goto(path + '#service-request-final');
    await settle(page);
    await checkLanding();
    await page.goto(path);
    await page.locator('.et-service-anchor a[href="#service-request-final"]').click();
    await checkLanding();
    await page.goto('/tjenester/bobil-og-varebil');
    const gaps = await page.evaluate(() => {
        const box = (s: string) => document.querySelector(s)!.getBoundingClientRect();
        return [
            box('.et-service-detail__intro .et-h2').top - box('.et-service-anchor').bottom,
            box('#service-request-final').top - box('.et-service-detail__copy').bottom,
        ];
    });
    expect(gaps.every(gap => gap > 0 && gap <= 45)).toBe(true);
    if (isMobile) {
        await page.goto('/ru/bytte-lyspaerer-viskerblad-tromso');
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expectNoGlobalOverflow(page);
    }
});

async function settle(page: Page): Promise<void> {
    await page.waitForLoadState('domcontentloaded');
    await page.evaluate(() => document.fonts.ready);
}

test('late layout changes repair an obscured service fragment without reversing manual scrolling', async ({page}) => {
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.setViewportSize({width:1440,height:700});
    await page.goto('/tpms-sensor-tromso#service-request-final');
    await settle(page);
    await page.locator('#service-request-final').evaluate(el => el.scrollIntoView({block:'start',behavior:'instant'}));
    await expect.poll(() => page.locator('.et-service-anchor').evaluate(el => el.getBoundingClientRect().top)).toBeLessThan(130);
    const gap = () => page.locator('#service-request-final').evaluate(e =>
        e.getBoundingClientRect().top - document.querySelector('.et-service-anchor')!.getBoundingClientRect().bottom);
    await page.evaluate(() => {
        const nav = document.querySelector('.et-service-anchor')!, block = document.querySelector('#service-request-final')!;
        window.scrollBy({top:block.getBoundingClientRect().top-nav.getBoundingClientRect().bottom+24,behavior:'instant'});
        window.dispatchEvent(new Event('pageshow'));
    });
    await expect.poll(gap).toBeGreaterThanOrEqual(8);
    await expect.poll(gap).toBeLessThanOrEqual(24);
    await page.evaluate(() => {
        window.dispatchEvent(new WheelEvent('wheel'));
        window.scrollBy({top:45,behavior:'instant'});
        window.dispatchEvent(new Event('pageshow'));
    });
    await page.evaluate(() => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r))));
    expect(await gap()).toBeLessThan(0);
});

async function capture(page: Page, file: string): Promise<void> {
    if (!captureEvidence) return;
    await mkdir(evidenceRoot, { recursive: true });
    await page.screenshot({ path: path.join(evidenceRoot, file), type: 'jpeg', quality: 84, fullPage: true });
}

async function captureViewport(page: Page, file: string): Promise<void> {
    if (!captureEvidence) return;
    await mkdir(evidenceRoot, { recursive: true });
    await page.screenshot({ path: path.join(evidenceRoot, file), type: 'jpeg', quality: 84 });
}

async function tabTo(page: Page, target: Locator, maximum = 80): Promise<number> {
    await expect(target).toBeVisible();

    for (let index = 1; index <= maximum; index += 1) {
        await page.keyboard.press('Tab');
        if (await target.evaluate((element) => element === document.activeElement)) return index;
    }

    throw new Error(`Target was not reached by Tab traversal: ${await target.evaluate((element) => element.outerHTML)}`);
}

async function focusPresentation(target: Locator): Promise<{
    outlineWidth: string;
    outlineStyle: string;
    outlineColor: string;
    outlineOffset: string;
    boxShadow: string;
}> {
    return target.evaluate((element) => {
        const style = getComputedStyle(element);

        return {
            outlineWidth: style.outlineWidth,
            outlineStyle: style.outlineStyle,
            outlineColor: style.outlineColor,
            outlineOffset: style.outlineOffset,
            boxShadow: style.boxShadow,
        };
    });
}

function hasVisibleOutline(state: Awaited<ReturnType<typeof focusPresentation>>): boolean {
    return state.outlineStyle !== 'none' && Number.parseFloat(state.outlineWidth) > 0;
}

function hasVisibleShadow(state: Awaited<ReturnType<typeof focusPresentation>>): boolean {
    return state.boxShadow !== 'none';
}

async function documentBox(target: Locator): Promise<{ x: number; y: number; width: number; height: number }> {
    return target.evaluate((element) => {
        const rect = element.getBoundingClientRect();

        return {
            x: rect.x + scrollX,
            y: rect.y + scrollY,
            width: rect.width,
            height: rect.height,
        };
    });
}

test('both service groups keep ordered offers, approved media and full mobile card content', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'buyer-desktop');
    test.setTimeout(180_000);

    const viewports = [
        { width: 1440, height: 900 },
        { width: 1280, height: 800 },
        { width: 390, height: 844 },
        { width: 320, height: 800 },
    ];
    const records: Record<string, unknown>[] = [];

    const cases = viewports.flatMap(viewport => Object.entries(directoryGroups).map(([group, expectedServices]) => ({ viewport, group, expectedServices })));
    for (const { viewport, group, expectedServices } of cases) {
        await page.setViewportSize(viewport);
        await page.goto('/tjenester#group-' + group);
        await settle(page);

        const catalog = page.locator('#group-' + group);
        const cards = catalog.getByTestId('service-card');
        await expect(catalog).toBeVisible();
        await expect(cards).toHaveCount(expectedServices.length);
        await expect(page.locator('.et-directory-extra [data-service-slug]')).toHaveCount(2);
        for (const slug of ['tesla-og-elbil', 'bobil-og-varebil']) {
            await expect(page.locator('.et-directory-extra [data-service-slug="' + slug + '"]')).toHaveAttribute('href', /.+/);
        }
        await expectNoGlobalOverflow(page);

        const inventory = await cards.evaluateAll((elements) => elements.map((element) => {
            const link = element.querySelector<HTMLAnchorElement>('.et-service-card__content h3 > a');
            const rect = element.getBoundingClientRect();
            const media = element.querySelector<HTMLElement>('.et-service-card__media');
            const content = element.querySelector<HTMLElement>('.et-service-card__content');
            const description = content?.querySelector<HTMLElement>(':scope > p:not(.et-service-card__meta)');
            const mediaRect = media?.getBoundingClientRect();
            const contentRect = content?.getBoundingClientRect();

            return {
                slug: element.getAttribute('data-service-slug'),
                kind: element.getAttribute('data-media-kind'),
                source: element.getAttribute('data-media-source'),
                href: link?.getAttribute('href'),
                width: Math.round(rect.width),
                height: Math.round(rect.height),
                bottom: Math.round(rect.bottom),
                mediaHeight: Math.round(mediaRect?.height ?? 0),
                mediaBottom: Math.round(mediaRect?.bottom ?? 0),
                contentTop: Math.round(contentRect?.top ?? 0),
                contentBottom: Math.round(contentRect?.bottom ?? 0),
                contentClientHeight: content?.clientHeight ?? 0,
                contentScrollHeight: content?.scrollHeight ?? 0,
                descriptionClientHeight: description?.clientHeight ?? 0,
                descriptionScrollHeight: description?.scrollHeight ?? 0,
            };
        }));

        expect(inventory.map((item) => item.slug)).toEqual(expectedServices);
        expect(inventory.every((item) => Boolean(item.href))).toBe(true);
        expect(new Set(inventory.map((item) => item.href)).size).toBe(expectedServices.length);
        const fallbacks = group === 'wheels' ? ['dekk-felg-og-hjulpakker', 'tpms-sensor'] : ['utelasing-bil', 'lyspaerer-viskerblad'];
        expect(inventory.filter((item) => item.kind === 'repository')).toHaveLength(expectedServices.length - fallbacks.length);
        expect(inventory.filter((item) => item.kind === 'fallback').map(item => item.slug)).toEqual(fallbacks);
        await expect(catalog.locator('.et-directory-art svg')).toHaveCount(fallbacks.length);
        expect(inventory.every((item) => Boolean(item.source))).toBeTruthy();

        if (viewport.width <= 390) {
            expect(Math.min(...inventory.map((item) => item.width))).toBeGreaterThanOrEqual(viewport.width - 34);
            for (const item of inventory) {
                expect(item.mediaHeight, `${item.slug} media height`).toBeCloseTo(180, 0);
                expect(item.contentTop, `${item.slug} content must start below its media`).toBeGreaterThanOrEqual(item.mediaBottom - 1);
                expect(item.contentBottom, `${item.slug} content must remain inside its card`).toBeLessThanOrEqual(item.bottom + 1);
                expect(item.contentScrollHeight, `${item.slug} content must use its natural height`).toBeLessThanOrEqual(item.contentClientHeight + 1);
                expect(item.descriptionScrollHeight, `${item.slug} description must not be clipped`).toBeLessThanOrEqual(item.descriptionClientHeight + 1);
                expect(item.height, `${item.slug} card must include media and natural content`).toBeGreaterThan(item.mediaHeight);
            }
        }

        const firstCard = cards.first();
        const firstLink = firstCard.getByRole('heading', { level: 3 }).getByRole('link');
        const before = await firstCard.boundingBox();
        await firstLink.hover();
        const after = await firstCard.boundingBox();
        expect(after?.width).toBe(before?.width);
        expect(after?.height).toBe(before?.height);

        records.push({ viewport, group, inventory });
        await capture(page, `after-services-${group}-${viewport.width}x${viewport.height}.jpg`);
    }

    if (captureEvidence) {
        await writeFile(path.join(evidenceRoot, 'service-media-inventory.json'), JSON.stringify(records, null, 2));
    }
});

test('service offers expose exactly one focus treatment through real keyboard traversal', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'buyer-desktop');
    test.setTimeout(120_000);

    const records: Record<string, unknown>[] = [];
    const cases = [{ width: 1440, height: 900 }, { width: 390, height: 844 }]
        .flatMap(viewport => Object.keys(directoryGroups).map(type => ({ viewport, type })));

    for (const focusCase of cases) {
        await page.setViewportSize(focusCase.viewport);
        await page.goto('/tjenester');
        await settle(page);

        const choice = page.locator('.et-directory-choice[aria-controls="group-' + focusCase.type + '"]');
        const keyboardTabs = await tabTo(page, choice);
        await page.keyboard.press('Enter');
        await expect(choice).toHaveAttribute('aria-expanded', 'true');
        const panel = page.locator('#group-' + focusCase.type);
        await expect(panel).toBeFocused();
        const card = panel.getByTestId('service-card').first();
        const link = card.getByRole('heading', { level: 3 }).getByRole('link');
        const before = await documentBox(card);
        await page.keyboard.press('Tab');
        await expect(link).toBeFocused();
        await expectNoGlobalOverflow(page);

        const after = await documentBox(card);
        const linkState = await focusPresentation(link);
        const cardState = await focusPresentation(card);
        const visibleTreatments = [
            hasVisibleOutline(linkState),
            hasVisibleShadow(linkState),
            hasVisibleOutline(cardState),
            hasVisibleShadow(cardState),
        ].filter(Boolean);

        expect(linkState.outlineWidth).toBe('3px');
        expect(linkState.outlineStyle).toBe('solid');
        expect(linkState.outlineColor).toBe('rgb(159, 0, 0)');
        expect(linkState.outlineOffset).toBe('3px');
        expect(linkState.boxShadow).toBe('none');
        expect(cardState.outlineStyle).toBe('none');
        expect(hasVisibleOutline(cardState)).toBe(false);
        expect(cardState.boxShadow).toBe('none');
        expect(visibleTreatments).toHaveLength(1);
        expect(after.x).toBeCloseTo(before.x, 2);
        expect(after.y).toBeCloseTo(before.y, 2);
        expect(after.width).toBeCloseTo(before.width, 2);
        expect(after.height).toBeCloseTo(before.height, 2);

        const evidenceName = `focus-service-${focusCase.type}-${focusCase.viewport.width}x${focusCase.viewport.height}.jpg`;
        await link.scrollIntoViewIfNeeded();
        await expect(link).toBeFocused();
        await captureViewport(page, evidenceName);
        records.push({ ...focusCase, keyboardTabs, linkState, cardState, before, after, evidenceName });
    }

    if (captureEvidence) {
        await writeFile(path.join(evidenceRoot, 'service-focus-contract.json'), JSON.stringify(records, null, 2));
    }
});

test('service detail and request transitions keep one CTA hierarchy, balanced reading widths and localized form behaviour', async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== 'buyer-desktop');
    test.setTimeout(240_000);

    const detailViewports = [
        { width: 1440, height: 900 },
        { width: 1366, height: 768 },
        { width: 1280, height: 800 },
        { width: 390, height: 844 },
        { width: 320, height: 800 },
    ];
    const geometry: Record<string, unknown>[] = [];

    for (const viewport of detailViewports) {
        await page.setViewportSize(viewport);
        await page.goto('/bilbatteri-tromso');
        await settle(page);
        await expectNoGlobalOverflow(page);

        const top = page.locator('.et-service-detail__top');
        const intro = page.locator('.et-service-detail__intro');
        const aside = page.locator('.et-service-conversion');
        const continuation = page.locator('.et-service-detail__continuation');
        const finalAction = page.locator('.et-service-final-action');
        await expect(top).toBeVisible();
        await expect(intro).toBeVisible();
        await expect(aside).toHaveCount(0);
        await expect(continuation).toBeVisible();
        await expect(finalAction).toBeVisible();
        await expect(page.locator('.et-service-anchor .et-btn')).toHaveCount(0);
        await expect(page.locator('main a.et-btn--primary[href$="/tjenester/bilbatteri/foresporsel"]')).toHaveCount(2);

        const boxes = await page.evaluate(() => {
            const box = (selector: string) => {
                const rect = document.querySelector<HTMLElement>(selector)?.getBoundingClientRect();
                return rect ? { x: rect.x, y: rect.y + scrollY, width: rect.width, height: rect.height } : null;
            };
            const primaryPositions = Array.from(document.querySelectorAll<HTMLElement>('main a.et-btn--primary[href$="/tjenester/bilbatteri/foresporsel"]'))
                .map((element) => element.getBoundingClientRect().y + scrollY);

            return {
                top: box('.et-service-detail__top'),
                intro: box('.et-service-detail__intro'),
                aside: box('.et-service-conversion'),
                continuation: box('.et-service-detail__continuation'),
                finalAction: box('.et-service-final-action'),
                primaryPositions,
            };
        });

        expect(boxes.top).not.toBeNull();
        expect(boxes.intro).not.toBeNull();
        expect(boxes.aside).toBeNull();
        expect(boxes.continuation).not.toBeNull();
        if (viewport.width >= 1280) {
            expect(boxes.intro?.width ?? 0).toBeLessThanOrEqual(920);
            expect((boxes.continuation?.width ?? 0) / (boxes.top?.width ?? 1)).toBeGreaterThan(.95);
            expect(boxes.primaryPositions.filter((y) => y < viewport.height)).toHaveLength(1);
        }
        expect(boxes.intro?.y ?? 0).toBeLessThan(boxes.continuation?.y ?? 0);

        geometry.push({ viewport, ...boxes });
        await capture(page, `after-service-detail-${viewport.width}x${viewport.height}.jpg`);
        await page.evaluate(() => scrollTo(0, 0));
        await captureViewport(page, `after-battery-first-fold-${viewport.width}x${viewport.height}.jpg`);
        await finalAction.scrollIntoViewIfNeeded();
        await captureViewport(page, `after-battery-final-action-${viewport.width}x${viewport.height}.jpg`);

        await page.goto('/tjenester/dekkverksted');
        await settle(page);
        await expect(page.locator('.et-service-detail__continuation')).toHaveCount(0);
        await expect(page.locator('.et-service-final-action')).toBeVisible();
        await expectNoGlobalOverflow(page);
    }

    const requestCases = [
        { path: '/tjenester/dekk-felg-og-hjulpakker/foresporsel', locale: 'nb', width: 1440, height: 900 },
        { path: '/ru/tjenester/dekk-felg-og-hjulpakker/foresporsel', locale: 'ru', width: 1440, height: 900 },
        { path: '/tjenester/dekk-felg-og-hjulpakker/foresporsel', locale: 'nb', width: 390, height: 844 },
        { path: '/ru/tjenester/dekk-felg-og-hjulpakker/foresporsel', locale: 'ru', width: 320, height: 800 },
    ];

    for (const requestCase of requestCases) {
        await page.setViewportSize({ width: requestCase.width, height: requestCase.height });
        await page.goto(requestCase.path);
        await settle(page);

        const context = page.getByTestId('request-service-context');
        const form = page.getByTestId('generic-service-request');
        const card = page.locator('.et-request-form-card');
        await expect(context).toBeVisible();
        await expect(context).toContainText(requestCase.locale === 'ru' ? /диск|шин|кол[её]с/i : /Dekk|felg|hjulpakker/i);
        await expect(context).toHaveAttribute('data-media-source', /.+/);
        await expect(form).toBeVisible();
        await expect(card).toBeVisible();
        await expectNoGlobalOverflow(page);

        const contextBox = await context.boundingBox();
        const cardBox = await card.boundingBox();
        if (requestCase.width >= 1200) {
            expect(contextBox?.x ?? 0).toBeGreaterThan((cardBox?.x ?? 0) + (cardBox?.width ?? 0));
            expect(Math.abs((contextBox?.y ?? 0) - (cardBox?.y ?? 0))).toBeLessThanOrEqual(2);
        } else {
            expect(contextBox?.y ?? 0).toBeGreaterThanOrEqual((cardBox?.y ?? 0) + (cardBox?.height ?? 0));
        }

        await capture(page, `after-request-${requestCase.locale}-${requestCase.width}x${requestCase.height}-default.jpg`);
        await form.locator('[name="vehicle"]').fill(requestCase.locale === 'ru' ? 'Тестовый автомобиль' : 'Testbil');
        await form.evaluate((element) => {
            const formElement = element as HTMLFormElement;
            formElement.noValidate = true;
            formElement.requestSubmit();
        });
        await expect(page.getByTestId('request-errors')).toBeVisible();
        await expect(form.locator('[name="vehicle"]')).toHaveValue(requestCase.locale === 'ru' ? 'Тестовый автомобиль' : 'Testbil');
        // Plate is optional on a generic wheels enquiry (but not the dedicated battery/oil forms).
        const invalid = form.locator('[aria-invalid="true"]').first();
        await expect(invalid).toHaveAttribute('name', 'name');
        await expect(invalid).toBeFocused();
        await expectNoGlobalOverflow(page);
        await capture(page, `after-request-${requestCase.locale}-${requestCase.width}x${requestCase.height}-error.jpg`);
    }

    if (captureEvidence) {
        await writeFile(path.join(evidenceRoot, 'service-detail-geometry.json'), JSON.stringify(geometry, null, 2));
    }
});
