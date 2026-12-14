import { expect, test, type Locator } from '@playwright/test';
import { expectNoGlobalOverflow, pickOpenDay } from './helpers';

const geometry = (control: Locator) => control.evaluate(el => {
    const s = getComputedStyle(el);
    return {
        height: s.height, radius: s.borderRadius, font: s.fontSize, leading: s.lineHeight,
        padding: [s.paddingTop, s.paddingRight, s.paddingBottom, s.paddingLeft],
        appearance: s.appearance, chevron: s.backgroundImage !== 'none',
    };
});

const bookingSlugs = [
    'mobilt-dekkskift', 'dekkhotell', 'tesla-og-elbil', 'dekkverksted',
    'dekk-felg-og-hjulpakker', 'tpms-sensor', 'bobil-og-varebil',
    'dekkreparasjon', 'omlegging-balansering',
    'oljeskift', 'utelasing-bil', 'lyspaerer-viskerblad', 'bilbatteri', 'bildiagnose',
];

async function expectDateFits(date: Locator): Promise<void> {
    await expect(date).toBeVisible();
    await expect(date).toHaveCSS('min-inline-size', '0px');
    await expect(date).toHaveCSS('box-sizing', 'border-box');
    const edges = await date.evaluate(el => {
        const rect = el.getBoundingClientRect();
        const field = el.parentElement!;
        const bounds = field.getBoundingClientRect();
        return { excess: Math.max(bounds.left - rect.left, rect.right - bounds.right), viewportExcess: rect.right - document.documentElement.clientWidth };
    });
    expect(edges.excess).toBeLessThanOrEqual(1);
    expect(edges.viewportExcess).toBeLessThanOrEqual(1);
}

for (const prefix of ['', '/ru']) {
    const language = prefix ? 'RU' : 'NB';
    test(`${language} equivalent booking controls share geometry, accessible states and responsive spacing`, async ({ page }) => {
        await page.goto(`${prefix}/tjenester/omlegging-balansering/foresporsel`);
        const standard = await geometry(page.locator('#wheel-diameter'));
        expect(standard.appearance).toBe('none');
        expect(standard.chevron).toBe(true);
        expect(parseFloat(standard.height)).toBeGreaterThanOrEqual(44);
        expect(parseFloat(standard.height)).toBeLessThanOrEqual(46);

        await page.goto(`${prefix}/tjenester/bilbatteri/foresporsel`);
        const other = page.locator('[name="detail"]');
        await expect(other).toHaveAccessibleName(/\S/);
        expect(await geometry(other)).toEqual(standard);

        await page.goto(`${prefix}/easybps?book=polishing`);
        const dialog = page.getByRole('dialog');
        const service = dialog.locator('select[name="service"]');
        await expect(dialog).toBeVisible();
        await expect(service).toHaveValue('polishing');
        await expect(service).toHaveAccessibleName(prefix ? 'Услуга' : 'Tjeneste');
        expect(await geometry(service)).toEqual(standard);
        await page.keyboard.press('Tab');
        await service.focus();
        await expect(service).toBeFocused();
        expect(await service.evaluate(el => getComputedStyle(el).outlineStyle)).not.toBe('none');
        await dialog.locator('[name="package"]').selectOption('one');
        const checked = dialog.locator('[name="coating"][value="wax"]');
        await checked.check();
        await expect(checked).toBeChecked();
        const chosenBg = await checked.locator('..').evaluate(el => getComputedStyle(el).backgroundColor);
        expect(chosenBg).not.toBe(await dialog.locator('[name="coating"][value=""]').locator('..').evaluate(el => getComputedStyle(el).backgroundColor));
        const name = dialog.locator('[name="name"]');
        await expect(name).toHaveAccessibleName(prefix ? 'Имя' : 'Navn');
        expect(await name.evaluate((el: HTMLInputElement) => el.validity.valueMissing)).toBe(true);
        await expect(name.locator('..').locator('.et-label')).toHaveCSS('font-size', '17px');
        await expectDateFits(dialog.locator('.et-date-choice'));
        await expect(dialog.locator('.et-form-grid').last()).toHaveCSS('row-gap', '24px');
        await expect(dialog.locator('[type="submit"]')).toBeEnabled();

        await service.selectOption('repair');
        await expect(dialog.locator('[name="category"]')).toBeDisabled();
        await dialog.locator('[name="package"]').selectOption('dent');
        await expect(dialog.locator('[name="photos[]"]')).toBeVisible();
        await expect(checked).toBeDisabled();
        expect(await dialog.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
        await expectNoGlobalOverflow(page);

        // Fulfil this request in the browser; never submit customer data or depend on server validation fixtures.
        await page.route('**/*', route => {
            const request = route.request();
            if (request.method() === 'GET') return route.continue();
            if (request.method() === 'POST' && new URL(request.url()).pathname === `${prefix}/easybps`) {
                return route.fulfill({ status: 422, json: { errors: { phone: ['Synthetic validation message'] } } });
            }
            return route.abort();
        });
        await name.fill('Test');
        const phone = dialog.locator('[name="phone"]');
        await phone.fill('12345678');
        await dialog.locator('[name="registration"]').fill('TEST123');
        const date = dialog.locator('[name="date"]');
        await expect(date).toHaveValue(await pickOpenDay(page));
        const address = dialog.locator('[name="address"]');
        if (await address.isEnabled()) await address.fill('Test');
        await dialog.locator('[name="consent"]').check();
        await dialog.getByRole('button', { name: prefix ? 'Отправить заявку' : 'Send forespørsel' }).click();
        await expect(dialog.getByRole('alert')).toHaveText('Synthetic validation message');
        await expect(dialog.getByRole('alert')).toBeFocused();
        await expect(phone).toHaveAttribute('aria-invalid', 'true');
        await expect(phone).toHaveAccessibleDescription('Synthetic validation message');
        await phone.fill('87654321');
        await expect(phone).not.toHaveAttribute('aria-invalid', 'true');
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
    });

    test(`${language} public service bookings use readable labels and compact, contained fields`, async ({ page }) => {
        test.setTimeout(60_000);
        const scope = '.et-booking-flow, .et-generic-request, .et-other, [data-wheel-booking]';
        for (const slug of bookingSlugs) {
            await test.step(slug, async () => {
                await page.goto(`${prefix}/tjenester/${slug}/foresporsel`);
                const form = page.locator(scope);
                await expect(form).toBeVisible();
                const sizes = await form.evaluate(el => {
                    const style = (node: Element) => getComputedStyle(node);
                    const all = (selector: string) => [...el.querySelectorAll(selector)];
                    return {
                        labelFonts: all('.et-label, .et-check, .et-other-check').map(label => parseFloat(style(label).fontSize)),
                        controlFonts: all('.et-select, .et-input:not([type="hidden"]), .et-textarea').map(control => parseFloat(style(control).fontSize)),
                        selectMinimums: all('.et-select').map(select => parseFloat(style(select).minBlockSize)),
                    };
                });
                expect(sizes.labelFonts.length).toBeGreaterThan(0);
                expect(sizes.controlFonts.length).toBeGreaterThan(0);
                expect(sizes.selectMinimums.length).toBeGreaterThan(0);
                expect(Math.min(...sizes.labelFonts)).toBeGreaterThanOrEqual(16);
                expect(Math.min(...sizes.controlFonts)).toBeGreaterThanOrEqual(16);
                expect(Math.min(...sizes.selectMinimums)).toBeGreaterThanOrEqual(44);
                expect(Math.max(...sizes.selectMinimums)).toBeLessThanOrEqual(46);
                await expect(form.locator('.et-date-choice')).toHaveCount(1);
                for (const date of await form.locator('.et-date-choice:visible').all()) {
                    await expectDateFits(date);
                }
                await expectNoGlobalOverflow(page);
            });
        }
    });

    test(`${language} price cards align headings, actions and season note inside responsive columns`, async ({ page }) => {
        await page.goto(`${prefix}/priser`);
        const mobile = page.locator('#price-category-mobile'), hotel = page.locator('#price-category-hotel');
        await expect(mobile.getByRole('heading', { level: 3 })).toBeVisible();
        await expect(hotel.getByRole('heading', { level: 4 })).toHaveCount(2);
        await expect(hotel.locator('.et-storage-note')).toBeVisible();
        const metrics = await page.evaluate(() => {
            const rect = (el: Element) => el.getBoundingClientRect();
            const edge = (sel: string) => rect(document.querySelector(sel)!);
            const gapToText = (parent: Element, node: Element) => {
                const range = document.createRange(); range.selectNodeContents(node);
                return range.getBoundingClientRect().left - rect(parent).left;
            };
            const group = document.querySelector('#price-category-mobile')!, hotel = document.querySelector('#price-category-hotel')!;
            const footer = group.querySelector('footer')!, note = hotel.querySelector('.et-storage-note')!;
            const a = edge('#price-category-mobile'), b = edge('#price-category-workshop');
            const sections = [...hotel.querySelectorAll('.et-storage-rates > div')];
            return {
                insets: [gapToText(group, group.querySelector('h3')!), gapToText(footer, footer.querySelector('.et-action-link__label')!),
                    ...sections.map(section => gapToText(section, section.querySelector('h4')!)), gapToText(hotel, note)],
                footerGap: rect(group).bottom - rect(footer.querySelector('a')!).bottom,
                notePadding: parseFloat(getComputedStyle(note).paddingBottom),
                sideBySide: Math.abs(a.top - b.top) < 1 && a.right < b.left,
                hotelSideBySide: Math.abs(rect(sections[0]).top - rect(sections[1]).top) < 1,
                tableOverflow: [...document.querySelectorAll('.et-rate-table')].map(el => el.scrollWidth - el.clientWidth),
            };
        });
        for (const inset of metrics.insets) expect(inset).toBeGreaterThanOrEqual(15);
        expect(Math.max(...metrics.insets) - Math.min(...metrics.insets)).toBeLessThanOrEqual(2);
        expect(metrics.footerGap).toBeGreaterThanOrEqual(8);
        expect(metrics.notePadding).toBeGreaterThanOrEqual(16);
        expect(metrics.sideBySide).toBe((page.viewportSize()?.width ?? 0) > 800);
        expect(metrics.hotelSideBySide).toBe(metrics.sideBySide);
        expect(Math.max(...metrics.tableOverflow)).toBeLessThanOrEqual(1);
        await expectNoGlobalOverflow(page);
    });
}
