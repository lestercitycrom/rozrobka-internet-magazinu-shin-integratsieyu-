import { expect, test } from '@playwright/test';
import path from 'node:path';
import { ensureAdminLocale, expectNoGlobalOverflow, loginOperations, pickOpenDay } from './helpers';

function surface(projectName: string): 'DESKTOP' | 'MOBILE-390' | 'MOBILE-320' {
    if (projectName.includes('320')) return 'MOBILE-320';
    if (projectName.includes('390')) return 'MOBILE-390';
    return 'DESKTOP';
}

test('operations completes the real Russian intake public follow-up and safe historical edit', async ({ page }, testInfo) => {
    test.setTimeout(90_000);

    const currentSurface = surface(testInfo.project.name);
    const suffix = currentSurface.toLowerCase();
    const manualName = `E2E RU intake ${suffix}`;
    const publicName = `E2E public no email ${suffix}`;

    await loginOperations(page);
    await ensureAdminLocale(page, 'nb');
    await page.goto('/admin/service-requests/create');
    await expect(page.getByRole('heading', { name: 'Ny forespørsel' })).toBeVisible();
    await ensureAdminLocale(page, 'ru');
    await page.goto('/admin/service-requests/create');

    await expect(page.getByRole('heading', { name: 'Новая заявка' })).toBeVisible();
    await page.locator('[name="service_slug"]').selectOption('bilbatteri');
    await page.locator('[name="fulfilment"]').selectOption('mobile');
    await page.locator('[name="address"]').fill('E2E Vanvegen 1');
    await expect(page.locator('[name="assigned_van"]')).toBeVisible();
    await page.locator('[name="assigned_van"]').selectOption('van_1');
    await page.locator('[name="booking_mode"]').selectOption('manual');
    await page.locator('[name="preferred_date"]').fill(new Date(Date.now() + 3 * 86_400_000).toISOString().slice(0, 10));
    await page.locator('[name="preferred_window"]').fill('После 14:00');
    await page.locator('[name="registration_number"]:enabled').fill('EV12345');
    await page.locator('[name="name"]').fill(manualName);
    await page.locator('[name="phone"]').fill('12345678');
    await page.locator('[name="email"]').fill('');
    await page.locator('[name="note"]').fill('Аккумулятор разряжается за ночь.');
    await page.getByTestId('request-save').click();

    await expect(page.getByTestId('request-form-errors')).toBeVisible();
    await expect(page.locator('[name="name"]')).toHaveValue(manualName);
    await expect(page.locator('[name="registration_number"]:enabled')).toHaveValue('EV12345');
    await expect(page.locator('[name="note"]')).toHaveValue('Аккумулятор разряжается за ночь.');
    await expect(page.locator('[name="service_slug"]')).toHaveValue('bilbatteri');

    await page.locator('[name="phone"]').fill('98 76 54 32');
    await page.getByTestId('request-save').click();
    await expect(page).toHaveURL(/\/admin\/service-requests\/\d+$/);
    const manualReference = (await page.getByRole('heading').filter({ hasText: /^SR-/ }).textContent())?.trim();
    expect(manualReference).toMatch(/^SR-/);
    await expect(page.getByText('Внесено сотрудником')).toBeVisible();
    await expect(page.locator('dd').getByText('Выездная машина 1', { exact: true })).toBeVisible();
    await expect(page.getByText('Не подтверждено', { exact: true }).first()).toBeVisible();

    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill('98 76 54 32');
    await page.getByRole('button', { name: 'Показать' }).click();
    let visibleResults = page.locator('article:visible, table:visible');
    await expect(visibleResults.getByText(manualName).first()).toBeVisible();
    await visibleResults.getByRole('link', { name: manualReference! }).first().click();
    await page.getByTestId('request-edit').click();
    await page.locator('[name="status"]').selectOption('contacted');
    await page.locator('[name="admin_note"]').fill('Клиенту перезвонили.');
    await page.getByTestId('request-save').click();
    await expect(page.locator('[data-request-drawer] .et-admin-status').getByText('Связались', { exact: true })).toBeVisible();
    await expect(page.locator('[data-request-drawer] [name="admin_note"]')).toHaveValue('Клиенту перезвонили.');

    await page.goto('/ru/tjenester/oljeskift/foresporsel');
    const oilForm = page.locator('[data-other-form]');
    await oilForm.locator('[name="fulfilment"]').selectOption('workshop');
    await oilForm.locator('[data-oil-make]').selectOption('manual');
    await oilForm.locator('[name="registration_number"]').fill('QA12345');
    await expect(oilForm.locator('[name="preferred_date"]')).toHaveValue(await pickOpenDay(page));
    await oilForm.locator('[name="name"]').fill(publicName);
    await oilForm.locator('[name="phone"]').fill('91234567');
    await oilForm.locator('input[name="consent"]').check();
    await oilForm.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/ru\/foresporsel\/SR-[^/]+\/takk$/);

    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(publicName);
    await page.getByRole('button', { name: 'Показать' }).click();
    visibleResults = page.locator('article:visible, table:visible');
    await expect(visibleResults.getByText(publicName).first()).toBeVisible();

    const historicalReference = `SR-E2E-HIST-${currentSurface}`;
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(historicalReference);
    await page.getByRole('button', { name: 'Показать' }).click();
    visibleResults = page.locator('article:visible, table:visible');
    await visibleResults.getByRole('link', { name: historicalReference }).first().click();
    await page.getByTestId('request-edit').click();

    await expect(page.locator('[name="preferred_date"]')).toHaveValue(/\d{4}-\d{2}-\d{2}/);
    await expect(page.locator('[name="vehicles[0][tire_size]"]:enabled')).toHaveValue('255/45 R19');
    await expect(page.locator('[name="vehicles[1][tire_size]"]:enabled')).toHaveValue('235/55 R18');
    await expect(page.locator('[name="vehicles[0][registration_number]"]:enabled')).toHaveJSProperty('required', false);
    await page.locator('[name="name"]').fill(`E2E Historical updated ${suffix}`);
    await page.locator('[name="admin_note"]').fill('Only contact follow-up changed.');
    await page.getByTestId('request-save').click();

    await expect(page.locator('[data-request-drawer]').getByText(`E2E Historical updated ${suffix}`)).toBeVisible();
    await expect(page.locator('main')).toContainText('255/45 R19');
    await expect(page.locator('main')).toContainText('235/55 R18');
    await expect(page.getByText(/2 300 NOK/)).toBeVisible();
    await expectNoGlobalOverflow(page);

    const exactReference = `SR-E2E-EXACT-${currentSurface}`;
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(exactReference);
    await page.getByRole('button', { name: 'Показать' }).click();
    visibleResults = page.locator('article:visible, table:visible');
    await visibleResults.getByRole('link', { name: exactReference }).first().click();
    await page.getByTestId('request-edit').click();

    await expect(page.locator('[name="service_slug"]')).toBeDisabled();
    await expect(page.locator('select[name="vehicles[0][storage_plan]"]')).toBeDisabled();
    const bookedStorageNumber = page.getByTestId('booked-storage-number-0');
    await expect(bookedStorageNumber).toBeVisible();
    await expect(bookedStorageNumber).toBeEnabled();
    await bookedStorageNumber.fill('00042-A');
    await page.getByTestId('request-save').click();

    await expect(page.locator('main')).toContainText('00042-A');
    await page.getByTestId('request-edit').click();
    await expect(page.getByTestId('booked-storage-number-0')).toHaveValue('00042-A');
    await expectNoGlobalOverflow(page);
});

test('oil estimate follows the public request into the admin drawer in both languages', async ({ page }, testInfo) => {
    const name = 'Oil estimate ' + surface(testInfo.project.name);
    await page.goto('/ru/tjenester/oljeskift/foresporsel');
    const form = page.locator('[data-other-form]');
    await form.locator('[name="fulfilment"]').selectOption('workshop');
    await form.locator('[data-oil-make]').selectOption('900001');
    await form.locator('[name=oil_model]').selectOption('900002');
    await form.locator('[name=oil_vehicle]').selectOption('qa-estimate');
    await expect(form.locator('[data-quote-total]:visible')).toContainText('Ориентировочно с НДС 3 630 kr');
    await form.locator('[name=registration_number]').fill('QA12345');
    await pickOpenDay(page);
    await form.locator('[name=name]').fill(name);
    await form.locator('[name=phone]').fill('91234567');
    await form.locator('[name=consent]').check();
    await form.locator('button[type=submit]').click();
    await expect(page).toHaveURL(/\/ru\/foresporsel\/SR-[^/]+\/takk$/);
    const reference = page.url().split('/').at(-2)!;
    await loginOperations(page);
    for (const lang of ['ru', 'nb'] as const) {
        await ensureAdminLocale(page, lang);
        await page.goto('/admin/service-requests?q=' + encodeURIComponent(reference));
        const rows = page.locator('article:visible, table:visible');
        await rows.getByRole('link', { name: reference }).first().click();
        const drawer = page.locator('[data-request-drawer]');
        await expect(drawer).toContainText(name);
        await expect(drawer).toContainText(lang === 'ru' ? 'Ориентировочно с НДС: 3 630 NOK' : 'Anslått pris inkl. mva.: 3 630 NOK');
        await expect(drawer).toContainText('5,4 l');
        await expectNoGlobalOverflow(page);
        await page.goto('/admin/service-requests');
    }
});

test('operations stores and reopens five vehicles with an internal hotel number', async ({ page }, testInfo) => {
    const currentSurface = surface(testInfo.project.name);
    const suffix = currentSurface.toLowerCase();
    const storageNumber = `00042-${currentSurface}`;

    await loginOperations(page);
    await page.goto('/admin/service-requests/create');
    await page.locator('[name="service_slug"]').selectOption('mobilt-dekkskift');
    await page.locator('[name="fulfilment"]').selectOption('workshop');
    await page.locator('[name="booking_mode"]').selectOption('period');
    await page.locator('[name="preferred_date"]').fill(new Date(Date.now() + 4 * 86_400_000).toISOString().slice(0, 10));
    await page.locator('[name="preferred_time_start"]').fill('09:00');
    await page.locator('[name="preferred_time_end"]').fill('11:00');

    for (let index = 1; index < 5; index += 1) {
        await page.locator('[data-add-vehicle]').click();
    }
    await expect(page.locator('[data-admin-vehicles] [data-request-vehicle]:visible')).toHaveCount(5);

    for (let index = 0; index < 5; index += 1) {
        await page.locator(`[name="vehicles[${index}][vehicle]"]`).fill(`E2E vehicle ${index + 1} ${suffix}`);
        await page.locator(`[name="vehicles[${index}][vehicle_type]"]`).selectOption('passenger');
        await page.locator(`[name="vehicles[${index}][rim_band]"]`).selectOption('r16-r18');
        await page.locator(`[name="vehicles[${index}][storage_plan]"]`).selectOption(index === 4 ? 'last' : 'none');
    }
    await page.locator('[name="vehicles[4][registration_number]"]').fill(`LAST${currentSurface.replace('-', '')}`);
    await page.locator('[name="vehicles[4][storage_number]"]').fill(storageNumber);
    await page.locator('[name="name"]').fill(`E2E five cars ${suffix}`);
    await page.locator('[name="phone"]').fill('98 76 54 32');
    await page.getByTestId('request-save').click();

    await expect(page).toHaveURL(/\/admin\/service-requests\/\d+$/);
    await expect(page.locator('main')).toContainText(`E2E vehicle 5 ${suffix}`);
    await expect(page.locator('main')).toContainText(storageNumber);
    await page.getByTestId('request-edit').click();
    await expect(page.locator('[data-admin-vehicles] [data-request-vehicle]:visible')).toHaveCount(5);
    await expect(page.locator('[name="vehicles[4][storage_number]"]')).toHaveValue(storageNumber);
    await expectNoGlobalOverflow(page);
});

test('cancelled closing confirmation keeps the full edit dirty until it is saved', async ({ page }, testInfo) => {
    const currentSurface = surface(testInfo.project.name);
    const reference = `SR-E2E-HIST-${currentSurface}`;
    const retainedNote = `Cancelled close retained ${currentSurface}`;

    await loginOperations(page);
    await ensureAdminLocale(page, 'nb');
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(reference);
    await page.getByRole('button', { name: 'Vis resultater' }).click();
    await page.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();
    await page.getByTestId('request-edit').click();

    const status = page.locator('[name="status"]');
    const initialStatus = await status.inputValue();
    await page.locator('[name="admin_note"]').fill(retainedNote);
    await status.selectOption('closed');
    page.once('dialog', async (dialog) => {
        expect(dialog.type()).toBe('confirm');
        await dialog.dismiss();
    });
    await page.getByTestId('request-save').click();

    await expect(page).toHaveURL(/\/admin\/service-requests\/\d+\/edit/);
    await expect(page.locator('[name="admin_note"]')).toHaveValue(retainedNote);

    let beforeUnloadSeen = false;
    page.once('dialog', async (dialog) => {
        beforeUnloadSeen = dialog.type() === 'beforeunload';
        await dialog.dismiss();
    });
    await page.getByTestId('request-back').click();
    expect(beforeUnloadSeen).toBe(true);
    await expect(page).toHaveURL(/\/admin\/service-requests\/\d+\/edit/);
    await expect(page.locator('[name="admin_note"]')).toHaveValue(retainedNote);

    await status.selectOption(initialStatus);
    await page.getByTestId('request-save').click();
    await expect(page).toHaveURL(/\/admin\/service-requests(?:\/\d+|\?)/);
    await expect(page.locator('main')).toContainText(retainedNote);
});

test('full edit conflict compares concurrent address and storage before an explicit retry', async ({ page, context }, testInfo) => {
    test.skip(surface(testInfo.project.name) !== 'DESKTOP', 'One real two-tab run covers the shared conflict implementation.');

    const reference = 'SR-E2E-HIST-DESKTOP';
    const baselineAddress = 'Baselinevegen 70, Tromsø';
    const baselineStorage = '00070-BASE';
    const concurrentAddress = 'Concurrentvegen 77, Tromsø';
    const concurrentStorage = '00077-A';
    const baselineRimBand = 'r16-r18';
    const concurrentRimBand = 'r19';

    await loginOperations(page);
    await ensureAdminLocale(page, 'nb');
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(reference);
    await page.getByRole('button', { name: 'Vis resultater' }).click();
    await page.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();
    await page.getByTestId('request-edit').click();
    await page.locator('[name="address"]').fill(baselineAddress);
    await page.locator('[name="vehicles[0][storage_number]"]').fill(baselineStorage);
    await page.locator('[name="vehicles[0][rim_band]"]').selectOption(baselineRimBand);
    await page.getByTestId('request-save').click();
    await page.getByTestId('request-edit').click();

    const editUrl = page.url();
    const staleTab = await context.newPage();
    await staleTab.goto(editUrl);
    await expect(staleTab.locator('[name="address"]')).toHaveValue(baselineAddress);
    await expect(staleTab.locator('[name="vehicles[0][storage_number]"]')).toHaveValue(baselineStorage);
    await expect(staleTab.locator('[name="vehicles[0][rim_band]"]')).toHaveValue(baselineRimBand);

    await page.locator('[name="address"]').fill(concurrentAddress);
    await page.locator('[name="vehicles[0][storage_number]"]').fill(concurrentStorage);
    await page.locator('[name="vehicles[0][rim_band]"]').selectOption(concurrentRimBand);
    await page.getByTestId('request-save').click();
    await expect(page.locator('main')).toContainText(concurrentAddress);
    await expect(page.locator('main')).toContainText(concurrentStorage);

    await staleTab.locator('[name="admin_note"]').fill('Draft note from stale tab B');
    await staleTab.getByTestId('request-save').click();
    const comparison = staleTab.getByTestId('request-form-version-conflict');
    await expect(comparison).toBeVisible();
    await expect(comparison).toContainText(concurrentAddress);
    await expect(comparison).toContainText(baselineAddress);
    await expect(comparison).toContainText(concurrentStorage);
    await expect(comparison).toContainText(baselineStorage);
    await expect(comparison).toContainText('R19 eller større');
    await expect(comparison).toContainText('R16–R18');
    await expect(staleTab.locator('[name="address"]')).toHaveValue(baselineAddress);
    await expect(staleTab.locator('[name="vehicles[0][storage_number]"]')).toHaveValue(baselineStorage);
    await expect(staleTab.locator('[name="vehicles[0][rim_band]"]')).toHaveValue(baselineRimBand);
    await expect(staleTab.locator('input[name="resolve_conflict"]')).not.toBeChecked();

    await staleTab.locator('input[name="resolve_conflict"]').check();
    await staleTab.getByTestId('request-save').click();
    await expect(staleTab).toHaveURL(/\/admin\/service-requests(?:\/\d+|\?)/);
    await expect(staleTab.locator('main')).toContainText(baselineAddress);
    await expect(staleTab.locator('main')).toContainText(baselineStorage);
    await staleTab.getByTestId('request-edit').click();
    await expect(staleTab.locator('[name="vehicles[0][rim_band]"]')).toHaveValue(baselineRimBand);
    await staleTab.close();
});

test('request workspace preserves context protects dirty input and works as a mobile full screen', async ({ page }, testInfo) => {
    const currentSurface = surface(testInfo.project.name);
    const reference = 'SR-E2E-LOOKUP-ISSUE66';

    await loginOperations(page);
    await ensureAdminLocale(page, 'nb');
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(reference);
    await page.getByRole('button', { name: 'Vis resultater' }).click();

    const requestLink = page.locator('[data-request-open]:visible').filter({ hasText: reference }).first();
    await requestLink.click();
    await expect(page).toHaveURL(new RegExp(`q=${reference}.*selected=\\d+`));
    const drawer = page.locator('[data-request-drawer]');
    const panel = drawer.locator('[data-request-drawer-panel]');
    await expect(drawer).toBeVisible();
    expect(await panel.evaluate((element) => element.contains(document.activeElement))).toBe(true);
    await expect(drawer).toContainText('Raske, sikre handlinger');
    await page.keyboard.press('Shift+Tab');
    expect(await panel.evaluate((element) => element.contains(document.activeElement))).toBe(true);
    await page.keyboard.press('Tab');
    expect(await panel.evaluate((element) => element.contains(document.activeElement))).toBe(true);

    if (currentSurface !== 'DESKTOP') {
        const bounds = await panel.boundingBox();
        expect(bounds).not.toBeNull();
        expect(bounds!.width).toBeGreaterThanOrEqual(page.viewportSize()!.width - 1);
    }

    const note = drawer.locator('textarea[name="admin_note"]');
    await note.fill(`Issue 81 workspace ${currentSurface}`);
    page.once('dialog', async (dialog) => dialog.dismiss());
    await page.keyboard.press('Escape');
    await expect(drawer).toBeVisible();

    const vanForm = drawer.locator('select[name="assigned_van"]').locator('xpath=ancestor::form');
    await vanForm.locator('select[name="assigned_van"]').selectOption('van_1');
    page.once('dialog', async (dialog) => dialog.dismiss());
    await vanForm.getByRole('button', { name: 'Lagre', exact: true }).click();
    await expect(drawer).toBeVisible();
    await expect(note).toHaveValue(`Issue 81 workspace ${currentSurface}`);

    page.once('dialog', async (dialog) => dialog.accept());
    await vanForm.getByRole('button', { name: 'Lagre', exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`q=${reference}.*selected=\\d+`));
    await expect(drawer.locator('select[name="assigned_van"]')).toHaveValue('van_1');
    await expect(note).not.toHaveValue(`Issue 81 workspace ${currentSurface}`);

    await note.fill(`Issue 81 workspace ${currentSurface}`);
    await drawer.getByRole('button', { name: 'Lagre intern merknad' }).click();
    await expect(page).toHaveURL(new RegExp(`q=${reference}.*selected=\\d+`));
    await expect(page.locator('[data-request-history]')).toContainText('Intern merknad endret');
    await expectNoGlobalOverflow(page);

    const noteForm = note.locator('xpath=ancestor::form');
    await note.fill(`Stale input retained ${currentSurface}`);
    await noteForm.locator('input[name="expected_version"]').evaluate((element: HTMLInputElement) => {
        element.value = '1';
    });
    await noteForm.getByRole('button', { name: 'Lagre intern merknad' }).click();
    await expect(page.getByTestId('request-version-conflict')).toBeVisible();
    await expect(page.locator('[data-request-drawer] textarea[name="admin_note"]')).toHaveValue(`Stale input retained ${currentSurface}`);
    await expect(noteForm.locator('input[name="expected_version"]')).toHaveValue('1');
    await expect(noteForm.locator('input[name="resolve_conflict"]')).not.toBeChecked();
    if (process.env.ISSUE81_CAPTURE_EVIDENCE === 'true') {
        const file = currentSurface === 'DESKTOP' ? 'desktop-1440.png' : `${currentSurface.toLowerCase()}.png`;
        await page.screenshot({
            path: path.resolve(process.cwd(), `../evidence/issue-81/${file}`),
            animations: 'disabled',
            fullPage: false,
        });
    }

    page.once('dialog', async (dialog) => dialog.dismiss());
    await page.keyboard.press('Escape');
    await expect(drawer).toBeVisible();
    await expect(note).toHaveValue(`Stale input retained ${currentSurface}`);

    await noteForm.getByRole('button', { name: 'Lagre intern merknad' }).click();
    await expect(page.getByTestId('request-version-conflict')).toBeVisible();
    await noteForm.locator('input[name="resolve_conflict"]').check();
    await noteForm.getByRole('button', { name: 'Lagre intern merknad' }).click();
    await expect(page.getByTestId('request-version-conflict')).toHaveCount(0);
    await expect(drawer.getByRole('link', { name: 'Lukk', exact: true }).last()).toBeFocused();
    await expect(note).toHaveValue(`Stale input retained ${currentSurface}`);

    await page.keyboard.press('Escape');
    await expect(page).toHaveURL(new RegExp(`/admin/service-requests\\?q=${reference}$`));
    await expect(page.locator('[data-request-open]:visible').filter({ hasText: reference }).first()).toBeFocused();

    if (currentSurface === 'DESKTOP') {
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();
        await expect(page.locator('[data-request-drawer]')).toBeVisible();
        await expectNoGlobalOverflow(page);
        if (process.env.ISSUE81_CAPTURE_EVIDENCE === 'true') {
            await page.screenshot({
                path: path.resolve(process.cwd(), '../evidence/issue-81/desktop-1280.png'),
                animations: 'disabled',
                fullPage: false,
            });
        }
    }
});

test('operations safely reschedules an exact booking in Norwegian and Russian', async ({ page }, testInfo) => {
    test.setTimeout(90_000);

    const currentSurface = surface(testInfo.project.name);
    const reference = `SR-E2E-EXACT-${currentSurface}`;

    await loginOperations(page);
    await ensureAdminLocale(page, 'nb');
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(reference);
    await page.getByRole('button', { name: 'Vis resultater' }).click();
    await page.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();

    await page.getByTestId('request-reschedule').click();
    await expect(page.getByTestId('request-reschedule-page')).toBeVisible();
    await expect(page.getByTestId('reschedule-current-slot')).toBeVisible();
    await page.getByTestId('reschedule-date-form').locator('[name="date"]').fill('2037-06-18');
    await page.getByTestId('reschedule-date-form').getByRole('button').click();
    const norwegianForm = page.getByTestId('reschedule-form');
    await norwegianForm.locator('[name="booking_slot_key"]').selectOption({ index: 1 });
    await norwegianForm.locator('[name="confirm_reschedule"]').check();
    await norwegianForm.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(new RegExp(`/admin/service-requests\\?q=${reference}.*selected=\\d+`));
    await expect(page.getByRole('status')).toContainText('Tidspunktet er oppdatert');
    await expect(page.locator('[data-request-drawer]')).toContainText('2037-06-18');

    await page.locator('[data-request-drawer]').getByRole('link', { name: 'Lukk', exact: true }).first().click();
    await ensureAdminLocale(page, 'ru');
    await page.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();
    await page.locator('[data-request-drawer]').getByTestId('request-reschedule').click();
    await expect(page.getByTestId('request-reschedule-page')).toBeVisible();
    await page.getByTestId('reschedule-date-form').locator('[name="date"]').fill('2037-06-19');
    await page.getByTestId('reschedule-date-form').getByRole('button').click();
    const russianForm = page.getByTestId('reschedule-form');
    await russianForm.locator('[name="booking_slot_key"]').selectOption({ index: 1 });
    await russianForm.locator('[name="confirm_reschedule"]').check();
    await russianForm.locator('button[type="submit"]').click();

    await expect(page).toHaveURL(new RegExp(`/admin/service-requests\\?q=${reference}.*selected=\\d+`));
    await expect(page.getByRole('status')).toContainText('Время обновлено');
    await expect(page.locator('[data-request-drawer]')).toContainText('2037-06-19');
    await expectNoGlobalOverflow(page);
    await page.screenshot({
        path: testInfo.outputPath(`rescheduled-${currentSurface.toLowerCase()}.png`),
        animations: 'disabled',
        fullPage: true,
    });
});

test('stale reschedule form reaches a safe request page after another operator cancels', async ({ page, context }, testInfo) => {
    test.skip(surface(testInfo.project.name) !== 'DESKTOP', 'One real two-tab browser run covers the shared response handling.');
    test.setTimeout(90_000);

    const reference = 'SR-E2E-STALE-RESCHEDULE-DESKTOP';
    await loginOperations(page);
    await ensureAdminLocale(page, 'nb');
    await page.goto('/admin/service-requests');
    await page.locator('[name="q"]').fill(reference);
    await page.getByRole('button', { name: 'Vis resultater' }).click();
    await page.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();
    await page.getByTestId('request-reschedule').click();
    await page.getByTestId('reschedule-date-form').locator('[name="date"]').fill('2037-06-20');
    await page.getByTestId('reschedule-date-form').getByRole('button').click();
    const staleForm = page.getByTestId('reschedule-form');
    await staleForm.locator('[name="booking_slot_key"]').selectOption({ index: 1 });
    await staleForm.locator('[name="confirm_reschedule"]').check();

    const cancellingTab = await context.newPage();
    await cancellingTab.goto('/admin/service-requests');
    await cancellingTab.locator('[name="q"]').fill(reference);
    await cancellingTab.getByRole('button', { name: 'Vis resultater' }).click();
    await cancellingTab.locator('[data-request-open]:visible').filter({ hasText: reference }).first().click();
    const statusForm = cancellingTab.locator('[data-request-drawer] [data-status-quick-form]');
    await statusForm.locator('[name="status"]').selectOption('cancelled');
    cancellingTab.once('dialog', async (dialog) => dialog.accept());
    await statusForm.getByRole('button', { name: 'Lagre', exact: true }).click();
    await expect(cancellingTab.locator('[data-request-drawer] .et-admin-status')).toContainText('Kansellert');

    await staleForm.locator('button[type="submit"]').click();
    await expect(page).toHaveURL(/\/admin\/service-requests\/\d+\?return_to=/);
    await expect(page.getByTestId('request-page-errors')).toContainText('Bare aktive nye eller kontaktede forespørsler');
    await expect(page.locator('main')).toContainText('Kansellert');
    await expect(page.getByTestId('request-reschedule')).toHaveCount(0);
    await expectNoGlobalOverflow(page);
    await cancellingTab.close();
});

test('operations calendar is responsive and does not expose owner controls', async ({ page }) => {
    await loginOperations(page);
    await ensureAdminLocale(page, 'ru');
    await page.goto('/admin/booking-calendar');

    await expect(page.getByTestId('booking-calendar-admin')).toBeVisible();
    await expect(page.getByTestId('booking-calendar-read-only')).toContainText('может только владелец');
    await expect(page.locator('a[href="/admin/booking-calendar/intervals/create"]')).toHaveCount(0);
    await expect(page.locator('a[href^="/admin/booking-calendar/intervals/"][href$="/edit"]')).toHaveCount(0);
    await expect(page.locator('a[href="/admin/booking-calendar/blackouts/create"]')).toHaveCount(0);
    await expectNoGlobalOverflow(page);
});
