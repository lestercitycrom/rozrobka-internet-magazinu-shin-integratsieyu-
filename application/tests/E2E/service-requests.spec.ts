import { expect, test, type Locator, type Page } from '@playwright/test';
import { expectNoGlobalOverflow, localePrefix, pickOpenDay } from './helpers';

test.beforeEach(async ({ page }) => {
    await page.addLocatorHandler(page.getByTestId('cookie-banner'), async banner => {
        await banner.locator('[data-cookie-choice="deny"]').click();
    });
});

const field = (page: Page, name: string) => page.locator(`[name="${name}"]`);
const vehicleField = (page: Page, index: number, name: string) => field(page, `vehicles[${index}][${name}]`);
const knowsRim = (page: Page, index: number) => vehicleField(page, index, 'known').and(page.locator('[data-known]'));

async function seasonalFormValues(page: Page, name: string): Promise<FormDataEntryValue[]> {
    return page.getByTestId('seasonal-service-request').evaluate((element, key) =>
        new FormData(element as HTMLFormElement).getAll(key), name);
}

async function nextFrom(panel: Locator): Promise<void> {
    await panel.locator('[data-booking-next]').click();
}

async function chooseSeasonalDate(page: Page): Promise<string> {
    await page.locator('#seasonal-date-button').click();
    const calendar = page.locator('#seasonal-calendar');
    await expect(calendar).toBeVisible();
    // A full future month avoids today’s remaining-capacity edge cases.
    await calendar.locator('[data-month="1"]').click();
    const value = (await calendar.locator('[data-date]:enabled').evaluateAll(days => days.map(el => el.getAttribute('data-date')!)
        .find(iso => new Date(iso).getUTCDay() === 2)))!;
    await calendar.locator(`[data-date="${value}"]`).click();
    await expect(calendar).not.toBeVisible();
    return value;
}

async function openSeasonalVehicleStep(page: Page): Promise<Locator> {
    const form = page.getByTestId('seasonal-service-request');
    await expect(form).toBeVisible();
    await nextFrom(page.getByTestId('seasonal-step-location'));
    const vehicleStep = page.getByTestId('seasonal-step-vehicle-storage');
    await expect(vehicleStep).toBeVisible();

    return vehicleStep;
}

test('dekkhotell prices explain the combined booking before the customer follows the link', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/priser`);

    const hotel = page.locator('#price-category-hotel');
    const cta = prefix ? 'Заказать замену колёс с хранением' : 'Bestill dekkskift med dekkhotell';
    const links = hotel.getByRole('link', { name: cta });
    await expect(links).toHaveCount(2);
    const [mobile, workshop] = ['mobile', 'workshop'].map(place => links.and(hotel.locator(`a[href$="?fulfilment=${place}"]`)));
    const storageOnly = prefix ? /только за хранение.*стоимость замены колёс/ : /bare lagring.*prisen for dekkskift/;
    await expect(mobile).toHaveAccessibleDescription(storageOnly);
    await expect(workshop).toHaveAccessibleDescription(storageOnly);
    await workshop.click();

    await expect(page.getByRole('heading', { level: 1, name: prefix ? 'Замена и хранение колёс' : 'Dekkskift og dekkhotell' })).toBeVisible();
    await expect(page.locator('.et-request-intro .et-lead')).toContainText(prefix ? 'Хранение оформляется вместе с заменой колёс.' : 'Dekkhotell bestilles sammen med dekkskift.');
    await expect(page.locator('[name=fulfilment][value=workshop]')).toBeChecked();
    const price = page.locator('[data-seasonal-summary-price]');
    await expect(price).toContainText(/1\s*250\s*[–-]\s*1\s*550\s*kr/);
    await openSeasonalVehicleStep(page);
    const storage = vehicleField(page, 0, 'storage_plan');
    await expect(storage).toHaveValue('new');
    await storage.selectOption('none');
    await expect(price).toContainText(/550\s*[–-]\s*650\s*kr/);
    await expectNoGlobalOverflow(page);
});

test('seasonal quote updates to the exact public price for one car', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    const errors: string[] = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await page.locator('[name=fulfilment][value=workshop]').check();
    await expect(field(page, 'address')).toBeDisabled();
    await expect(field(page, 'district')).toHaveCount(0);
    expect(errors).toEqual([]);
    const vehicleStep = await openSeasonalVehicleStep(page);
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    const known = knowsRim(page, 0);
    const rim = vehicleField(page, 0, 'rim_band');
    const quote = page.locator('[data-seasonal-quote-text]');
    await expect(known).toHaveAccessibleName(prefix ? 'Я знаю диаметр колёс' : 'Jeg vet hjulstørrelsen');
    await expect(known).not.toBeChecked();
    await expect(rim).toBeHidden();
    await expect(rim).toBeDisabled();
    await expect(quote).toContainText(/550\s*[–-]\s*650\s*kr/);
    expect(await seasonalFormValues(page, 'vehicles[0][known]')).toEqual(['no']);
    expect(await seasonalFormValues(page, 'vehicles[0][rim_band]')).toEqual([]);
    expect(await seasonalFormValues(page, 'address')).toEqual([]);

    await known.check();
    await expect(rim).toBeVisible();
    await expect(rim).toHaveAttribute('required', '');
    await nextFrom(vehicleStep);
    await expect(vehicleStep).toBeVisible();
    await rim.selectOption('r16-r18');
    expect(await seasonalFormValues(page, 'vehicles[0][known]')).toEqual(['yes']);
    await expect(quote).toContainText(/600\s*kr/);
    await expect(page.locator('[data-seasonal-summary-price]')).toContainText(/600\s*kr/);

    await known.uncheck();
    await expect(rim).toHaveValue('');
    await expect(rim).toBeHidden();
    await expect(quote).toContainText(/550\s*[–-]\s*650\s*kr/);
    await known.check();
    await expect(rim).toHaveValue('');
    await expectNoGlobalOverflow(page);
});

test('seasonal quote includes both cars and a renewed six-month hotel period', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await page.getByTestId('seasonal-step-location').locator('input[name="fulfilment"][value="mobile"]').check();
    await field(page, 'address').fill('Stakkevollvegen 33, Tromsø');
    const vehicleStep = await openSeasonalVehicleStep(page);

    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await knowsRim(page, 0).check();
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await vehicleField(page, 0, 'rim_band').selectOption('r16-r18');
    await vehicleField(page, 0, 'storage_plan').selectOption('new');
    await vehicleField(page, 0, 'stored').check();
    await field(page,'car_count').selectOption('2');
    const secondVehicle = vehicleStep.locator('[data-seasonal-vehicle]').nth(1);
    await expect(secondVehicle).toBeVisible();
    await vehicleField(page, 1, 'registration_number').fill('EV12346');
    await knowsRim(page, 1).check();
    await vehicleField(page, 1, 'rim_band').selectOption('r19');
    await vehicleField(page, 1, 'storage_plan').selectOption('none');

    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/2\s*200\s*kr/);
    await expect(page.locator('[data-seasonal-summary-price]')).toContainText(/2\s*200\s*kr/);

    await knowsRim(page, 0).uncheck();
    await expect(knowsRim(page, 1)).toBeChecked();
    await expect(vehicleField(page, 1, 'rim_band')).toHaveValue('r19');
    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/[–-]/);
    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/kr/);
    await expectNoGlobalOverflow(page);
});

test('seasonal form handles five cars with only two hotel choices', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await field(page,'address').fill('Syntheticvegen 1');
    const vehicleStep = await openSeasonalVehicleStep(page);
    await field(page,'car_count').selectOption('5');

    await expect(vehicleStep.locator('[data-seasonal-vehicle]:visible')).toHaveCount(5);
    await expect(field(page, 'car_count')).toHaveValue('5');

    for (let index = 0; index < 5; index += 1) {
        await vehicleField(page,index,'registration_number').fill(`EV1234${index}`);
        await knowsRim(page, index).check();
        await vehicleField(page, index, 'rim_band').selectOption('r16-r18');
        const plan = vehicleField(page, index, 'storage_plan');
        expect(await plan.locator('option').evaluateAll(options => options.map(option => (option as HTMLOptionElement).value))).toEqual(['', 'new', 'none']);
        await plan.selectOption('none');
    }

    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/3\s*000\s*kr/);
    await expect(page.locator('[name$="[storage_number]"]')).toHaveCount(0);
    await expectNoGlobalOverflow(page);
});

test('seasonal large vehicles use four- or six-wheel rates and keep mixed groups manual', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);
    await field(page, 'address').fill('Syntheticvegen 1');
    const vehicleStep = await openSeasonalVehicleStep(page);
    const first = vehicleStep.locator('[data-seasonal-vehicle]').first();
    const large = first.locator('[data-large]');
    const wheels = first.locator('[data-wheels]');
    const firstRim = vehicleField(page, 0, 'rim_band');
    const quote = page.locator('[data-seasonal-quote-text]');
    expect(await first.locator('[data-large], [data-wheels], [data-plan]').evaluateAll(fields =>
        fields.map(node => [...node.attributes].find(attr => ['data-large', 'data-wheels', 'data-plan'].includes(attr.name))?.name)
    )).toEqual(['data-large', 'data-wheels', 'data-plan']);

    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await knowsRim(page, 0).check();
    await firstRim.selectOption('r19');
    await large.check();
    await expect(wheels).toBeVisible();
    await expect(wheels).toHaveAttribute('required', '');
    await expect(knowsRim(page, 0)).toBeHidden();
    await expect(firstRim).toBeDisabled();
    expect(await seasonalFormValues(page, 'vehicles[0][known]')).toEqual([]);
    expect(await seasonalFormValues(page, 'vehicles[0][rim_band]')).toEqual([]);
    await wheels.selectOption({ label: '4' });
    await expect(quote).toContainText(/900\s*kr/);
    await wheels.selectOption({ label: '6' });
    await expect(quote).toContainText(/1\s*200\s*kr/);
    expect(await seasonalFormValues(page, 'vehicles[0][vehicle_type]')).toEqual(['six_wheels']);

    await field(page, 'car_count').selectOption('2');
    await vehicleField(page, 1, 'registration_number').fill('EV12346');
    await vehicleField(page, 1, 'storage_plan').selectOption('none');
    await expect(knowsRim(page, 1)).toBeHidden();
    await expect(quote).toHaveText(prefix ? 'Уточним стоимость вручную.' : 'Vi avklarer prisen med deg.');
    expect(await seasonalFormValues(page, 'vehicles[1][known]')).toEqual([]);
    await large.uncheck();
    await expect(wheels).toBeDisabled();
    await expect(knowsRim(page, 0)).toBeChecked();
    await expect(firstRim).toHaveValue('r19');
    await expect(knowsRim(page, 1)).not.toBeChecked();
    expect(await seasonalFormValues(page, 'vehicles[1][known]')).toEqual(['no']);
    expect(await seasonalFormValues(page, 'vehicles[0][vehicle_type]')).toEqual(['passenger']);
    await field(page, 'car_count').selectOption('1');
    expect(await seasonalFormValues(page, 'vehicles[1][known]')).toEqual([]);
    await expectNoGlobalOverflow(page);
});

test('seasonal calendar prevents Sunday selection and works by keyboard without mobile overflow', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel?fulfilment=mobile`);
    await field(page, 'address').fill('Syntheticvegen 1');
    const cars = await openSeasonalVehicleStep(page);
    await vehicleField(page, 0, 'registration_number').fill('QA12345');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await nextFrom(cars);
    const trigger = page.locator('#seasonal-date-button');
    const cal = page.locator('#seasonal-calendar');
    const date = field(page, 'preferred_date');
    const time = field(page, 'seasonal_time');
    // Each field fills its own column. On desktop the two columns are side by side.
    for (const control of [trigger, time]) {
        const bounds = await control.evaluate(el => {
            const field = el.closest('.et-field')!.getBoundingClientRect();
            const box = el.getBoundingClientRect();
            return Math.max(Math.abs(field.left - box.left), Math.abs(field.right - box.right));
        });
        expect(bounds).toBeLessThanOrEqual(1);
    }
    await trigger.press('Enter');
    await expect(cal).toBeVisible();
    await expect(cal).toContainText(prefix ? 'Воскресенье' : 'Stengt på søndager');
    await expect(cal.locator('[data-month="-1"]')).toBeDisabled();
    await cal.locator('[data-month="1"]').click();
    const days = await cal.locator('[data-date]').evaluateAll(els => els.map(el => ({
        iso: el.getAttribute('data-date')!, disabled: (el as HTMLButtonElement).disabled,
    })));
    expect(days.length).toBeGreaterThanOrEqual(28);
    for (const d of days) expect(d.disabled).toBe(new Date(d.iso).getUTCDay() === 0);
    expect(await cal.evaluate(el => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
    const saturday = days.findIndex(d => new Date(d.iso).getUTCDay() === 6);
    await cal.locator('[data-date]').nth(saturday).focus();
    await page.keyboard.press('ArrowRight');
    await expect(cal.locator('[data-date]').nth(saturday + 2)).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(trigger).toBeFocused();
    await expect(date).toHaveValue(days[saturday + 2].iso);
    await time.selectOption({index: 1});
    const firstTime = await time.inputValue();
    await trigger.click();
    await page.keyboard.press('Escape');
    await expect(cal).toBeHidden();
    await expect(time).toHaveValue(firstTime);
    await chooseSeasonalDate(page);
    await expect(time).toHaveValue('');
    await expectNoGlobalOverflow(page);
});

test('seasonal flow retains its entered data when the buyer moves between panels', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await field(page,'address').fill('Syntheticvegen 1');
    const vehicleStep = await openSeasonalVehicleStep(page);
    await vehicleField(page,0,'registration_number').fill('EV12345');
    await knowsRim(page, 0).check();
    await vehicleField(page,0,'storage_plan').selectOption('none');
    await vehicleField(page,0,'rim_band').selectOption('r19');
    await nextFrom(vehicleStep);

    const time = page.getByTestId('seasonal-step-time');
    const selectedDate = await chooseSeasonalDate(page);
    const slotSelect = field(page, 'seasonal_time');
    await expect(slotSelect).toBeVisible();

    await slotSelect.selectOption({ index: 1 });
    const selectedSlot = await slotSelect.inputValue();
    await time.locator('[data-booking-back]').click();

    await expect(vehicleField(page, 0, 'registration_number')).toHaveValue('EV12345');
    await expect(vehicleField(page, 0, 'rim_band')).toHaveValue('r19');
    await nextFrom(vehicleStep);
    await expect(field(page, 'preferred_date')).toHaveValue(selectedDate);
    await expect(field(page, 'seasonal_time')).toHaveValue(selectedSlot);
    await expectNoGlobalOverflow(page);
});

test('seasonal buyer can request an unconfirmed period with dekkhotell and an unknown rim size', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    const location = page.getByTestId('seasonal-step-location');
    await location.locator('input[name="fulfilment"][value="mobile"]').check();
    await field(page, 'address').fill('Syntheticvegen 59, Tromsø');
    await expect(field(page, 'district')).toHaveCount(0);
    await nextFrom(location);

    const vehicle = page.getByTestId('seasonal-step-vehicle-storage');
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'storage_plan').selectOption('new');
    await vehicleField(page, 0, 'stored').check();
    await expect(vehicleField(page, 0, 'registration_number')).toHaveAttribute('required', '');
    await expect(knowsRim(page, 0)).not.toBeChecked();
    await nextFrom(vehicle);

    const time = page.getByTestId('seasonal-step-time');
    await chooseSeasonalDate(page);
    await field(page,'seasonal_time').selectOption({index:1});
    await nextFrom(time);

    const contact = page.getByTestId('seasonal-step-contact');
    await field(page, 'name').fill(`Synthetic period ${testInfo.project.name}`);
    await field(page, 'phone').fill('93958270');
    await nextFrom(contact);
    await field(page, 'consent').check();
    await page.getByTestId('seasonal-submit').click();

    await expect(page).toHaveURL(/\/foresporsel\/SR-[A-Z0-9]+\/takk$/);
    await expectNoGlobalOverflow(page);
});

test('seasonal server validation reopens the first panel and preserves the buyer input', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await page.getByTestId('seasonal-step-location').locator('input[name="fulfilment"][value="mobile"]').check();
    await field(page, 'address').fill('Stakkevollvegen 33, Tromsø');
    const vehicleStep = await openSeasonalVehicleStep(page);
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await knowsRim(page, 0).check();
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'rim_band').selectOption('r19');
    await nextFrom(vehicleStep);
    await chooseSeasonalDate(page);
    await field(page,'seasonal_time').selectOption({index:1});
    await nextFrom(page.getByTestId('seasonal-step-time'));

    const form = page.getByTestId('seasonal-service-request');
    await form.evaluate((element) => {
        const formElement = element as HTMLFormElement;
        formElement.noValidate = true;
        formElement.requestSubmit();
    });

    await expect(page.getByTestId('request-errors')).toBeVisible();
    await expect(page.getByTestId('seasonal-step-location')).toBeVisible();
    await expect(page.getByTestId('seasonal-step-vehicle-storage')).toBeHidden();
    await expect(field(page, 'address')).toHaveValue('Stakkevollvegen 33, Tromsø');
    await expect(vehicleField(page, 0, 'registration_number')).toHaveValue('EV12345');
    await nextFrom(page.getByTestId('seasonal-step-location'));
    await expect(knowsRim(page, 0)).toBeChecked();
    await expect(vehicleField(page, 0, 'rim_band')).toHaveValue('r19');
});

test('wheel labour requests use workshop date only and TPMS remains workshop-only', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);

    await page.goto(`${prefix}/tjenester/tpms-sensor/foresporsel`);
    const tpms = page.getByTestId('generic-service-request');
    const fulfilment = tpms.locator('select[name="fulfilment"]');
    await expect(fulfilment).toHaveValue('workshop');
    await expect(fulfilment.locator('option')).toHaveCount(1);
    await expect(fulfilment.locator('option[value="mobile"]')).toHaveCount(0);

    await page.goto(`${prefix}/tjenester/omlegging-balansering/foresporsel`);
    const mounting = page.getByTestId('wheel-booking');
    await expect(mounting.locator('[name="fulfilment"]')).toHaveCount(0);
    await expect(mounting.locator('[name="preferred_window"]')).toHaveCount(0);
    await expect(mounting.locator('[name="service_variant"]')).toHaveValue('mounting_balancing');
    await expect(mounting.locator('[name="wheel_count"]')).toHaveAttribute('required', '');
    await expect(mounting.locator('[name="diameter"]')).toHaveAttribute('required', '');
    await expect(mounting.locator('[name="preferred_date"]')).toHaveAttribute('required', '');
    await expect(mounting.locator('[name="registration_number"]')).toHaveAttribute('required', '');
    await expectNoGlobalOverflow(page);
});

test('confirmed wheel rates update for quantity and do not change with wheel position', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/omlegging-balansering/foresporsel`);
    const form = page.getByTestId('wheel-booking');
    const amount = form.locator('[data-wheel-amount]');
    const fee = form.locator('[data-wheel-balancing-fee]');
    const count = form.locator('[name=wheel_count]');
    const diameter = form.locator('[name=diameter]');

    await diameter.selectOption('21');
    await count.selectOption('1');
    await expect(amount).toHaveText('534 kr');
    await count.selectOption('4');
    await expect(amount).toHaveText(/2\s135 kr/);
    await expect(fee).toBeHidden();

    await form.locator('[data-wheel-variant=balancing_only]').click();
    await expect(fee).toBeVisible();
    await expect(count).toHaveAttribute('required', '');
    await diameter.selectOption('16');
    for (const position of ['loose', 'on_car']) {
        await form.locator(`[name=wheel_position][value=${position}]`).check();
        for (const [quantity, price] of ['310', '420', '530', '640'].entries()) {
            await count.selectOption(String(quantity + 1));
            await expect(amount).toHaveText(`${price} kr`);
        }
    }
    await diameter.selectOption('19');
    await count.selectOption('1');
    await expect(amount).toHaveText('347,50 kr');
    await expectNoGlobalOverflow(page);

    await form.locator('[data-wheel-variant=puncture_repair]').click();
    await expect(count).toBeDisabled();
    await expect(fee).toBeHidden();
    await expect(form.locator('[data-wheel-total]')).toBeHidden();

    await page.goto(`${prefix}/priser`);
    await expect(page.locator('#price-hotel-large-vehicle')).toContainText('900 kr');
    await expect(page.locator('#price-hotel-six-wheels')).toContainText('1 350 kr');
    await expect(page.locator('#montering')).toContainText('347,50 kr');
    await expectNoGlobalOverflow(page);
});

test('generic service request remains available outside the seasonal flow', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/dekk-felg-og-hjulpakker/foresporsel`);

    const form = page.getByTestId('generic-service-request');
    await expect(form).toBeVisible();
    await expect(page.getByTestId('seasonal-service-request')).toHaveCount(0);
    await form.locator('#booking-fulfilment').selectOption('mobile');
    await expect(form.locator('[name="address"]')).toBeVisible();
    await expect(form.locator('[name="address"]')).toHaveAttribute('required', '');
    await expect(form.locator('[name="additional_services[]"]')).toHaveCount(0);
    await expectNoGlobalOverflow(page);
});

test('generic request renders natural localized server errors with accessible focus', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    const russian = testInfo.project.name.includes('ru');
    await page.goto(`${prefix}/tjenester/dekk-felg-og-hjulpakker/foresporsel`);

    const form = page.getByTestId('generic-service-request');
    await expect(form).toBeVisible();
    await form.locator('[name="email"]').fill('invalid');
    await form.locator('[name="phone"]').fill('123');
    await form.evaluate((element) => {
        const formElement = element as HTMLFormElement;
        formElement.noValidate = true;
        formElement.requestSubmit();
    });

    await expect(page.getByTestId('request-errors')).toBeVisible();
    const name = field(page, 'name');
    const nameError = page.locator('#booking-name-error');
    await expect(nameError).toHaveText(russian ? 'Заполните поле «имя».' : 'Fyll ut navn.');
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await expect(name).toHaveAttribute('aria-describedby', /booking-name-error/);
    await expect(name).toBeFocused();

    const visibleErrors = (await form.locator('.et-form-error').allTextContents()).join(' ');
    expect(visibleErrors).not.toMatch(/\b(?:validation|[a-z][a-z0-9_]*)\.[a-z0-9_.]+\b/i);
    expect(visibleErrors).toContain(russian ? 'Укажите корректный адрес электронной почты.' : 'Oppgi en gyldig e-postadresse.');
    expect(visibleErrors).toContain(russian ? 'Необходимо согласиться на обработку персональных данных.' : 'Du må godta behandlingen av personopplysninger.');
    await expectNoGlobalOverflow(page);
    await form.screenshot({ path: testInfo.outputPath(`issue-28-service-validation-${testInfo.project.name}.png`) });
});

async function submitOther(page: Page) {
    const form = page.locator('[data-other-form]');
    await field(page,'registration_number').fill('QA12345');
    await expect(field(page,'preferred_date')).toHaveValue(await pickOpenDay(page));
    await field(page,'name').fill('Synthetic QA');
    await field(page,'phone').fill('90000000');
    await field(page,'consent').check();
    await expectNoGlobalOverflow(page);
    await form.locator('button[type=submit]').click();
    await expect(page).toHaveURL(/\/foresporsel\/SR-[A-Z0-9]+\/takk$/);
    await expect(page.locator('main')).toContainText(/SMS|СМС/i);
    await expectNoGlobalOverflow(page);
}

test('other service: oil switches to workshop without a garage and accepts an unknown volume', async ({page}, testInfo) => {
    await page.goto(`${localePrefix(testInfo.project.name)}/tjenester/oljeskift/foresporsel?fulfilment=mobile`);
    await expect(field(page,'garage')).toBeVisible();
    await expect(field(page,'address')).toHaveAttribute('required','');
    await expect(page.locator('[data-other-place=mobile]')).toContainText('500 kr');
    await expectNoGlobalOverflow(page);
    await field(page,'garage').selectOption('no');
    await expect(field(page,'fulfilment')).toHaveValue('workshop');
    await expect(field(page,'address')).toBeDisabled();
    await expect(field(page,'garage')).toBeHidden();
    await expect(page.locator('[data-other-place=mobile]')).toBeHidden();
    await expect(page.locator('[data-other-place=workshop]')).toContainText('450 kr');
    await page.locator('[name="filters[]"][value=air]').check();
    await page.locator('[data-oil-make]').selectOption('manual');
    await submitOther(page);
});

test('other service: oil selector prices the chosen variant and resets dependent estimates', async ({page}, testInfo) => {
    await page.goto(`${localePrefix(testInfo.project.name)}/tjenester/oljeskift/foresporsel`);
    const make = page.locator('[data-oil-make]');
    const model = field(page, 'oil_model');
    const variant = field(page, 'oil_vehicle');
    const work = page.locator('[data-other-place=workshop]');
    await field(page, 'fulfilment').selectOption('workshop');
    await make.selectOption('900001');
    await model.selectOption('900002');
    await expect(variant.locator('option[value=qa-fill]')).toContainText('QA-16');
    await expect(variant.locator('option[value=qa-unknown]')).toContainText('QA-20');
    await variant.selectOption('qa-fill');
    await expect(work).toContainText('4,255 l');
    await expectNoGlobalOverflow(page);
    await expect(work.locator('[data-quote-total]')).toHaveText(/3 114,75 kr/);
    await expect(work.locator('[data-oil-estimate-note]')).toBeHidden();
    await variant.selectOption('qa-estimate');
    await expect(work.locator('[data-quote-total]')).toHaveText(/(Anslått pris|Ориентировочно).*3 630 kr/);
    await expect(work.locator('[data-oil-estimate-note]')).toBeVisible();
    const priceEdges = await work.locator('b').evaluateAll(nodes => nodes.map(el => el.getBoundingClientRect().right));
    expect(Math.max(...priceEdges) - Math.min(...priceEdges)).toBeLessThan(1);
    await expect(page.locator('[data-oil-status]')).toHaveText(/(Anslått oljemengde|Ориентировочный объём масла): 5,4 l/);
    await expectNoGlobalOverflow(page);
    await field(page, 'fulfilment').selectOption('mobile');
    await expect(page.locator('[data-other-place=mobile] [data-quote-total]')).toHaveText(/4 130 kr/);
    await variant.selectOption('qa-fill');
    await expect(page.locator('[data-other-place=mobile] [data-oil-estimate-note]')).toBeHidden();
    await expect(page.locator('[data-other-place=mobile] [data-quote-total]')).toHaveText(/3 614,75 kr/);
    await variant.selectOption('qa-estimate');
    await variant.selectOption('qa-unknown');
    await expect(page.locator('[data-other-place=mobile] [data-oil-estimate-note]')).toBeHidden();
    await expect(page.locator('[data-other-place=mobile] [data-manual-total]')).toBeVisible();
    await expect(page.locator('[data-other-place=mobile] [data-quote-total]')).toBeHidden();
    await make.focus();
    await make.selectOption('manual');
    await expect(make).toBeFocused();
    await expectNoGlobalOverflow(page);
    if (page.viewportSize()!.width <= 320) {
        const text = make.locator('option:checked');
        await expect(make.locator('..').locator('span[aria-hidden=true]')).toHaveText(await text.innerText());
    }
    await expect(variant).toBeDisabled();
    await make.selectOption('900001');
    await expect(make).not.toHaveClass(/et-select--wrap/);
    await expect(model).toHaveValue('');
    await expect(variant).toHaveValue('');
    await model.selectOption('900002');
    await variant.selectOption('qa-fill');
    await field(page, 'fulfilment').selectOption('workshop');
    await submitOther(page);
});

test('public date-only requests skip Sundays and optional dates can be cleared', async ({page}, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    for (const slug of ['omlegging-balansering', 'oljeskift', 'dekk-felg-og-hjulpakker']) {
        await page.goto(prefix + '/tjenester/' + slug + '/foresporsel');
        const date = field(page, 'preferred_date');
        await expect(date).toHaveValue(await pickOpenDay(page));
        if (slug === 'dekk-felg-og-hjulpakker') {
            await page.locator('.et-date-choice').click();
            await page.locator('[data-clear-date]').click();
            await expect(date).toHaveValue('');
        }
        await expectNoGlobalOverflow(page);
    }
});

test('other service: oil manual fallback stays available without JavaScript', async ({ browser, baseURL }, testInfo) => {
    const context = await browser.newContext({baseURL, javaScriptEnabled: false});
    try {
        const page = await context.newPage();
        await page.goto(`${localePrefix(testInfo.project.name)}/tjenester/oljeskift/foresporsel`);
        await expect(page.locator('[data-oil-selects]')).toBeHidden();
        await expect(page.locator('[data-oil-fallback]')).toBeEnabled();
        const form = page.locator('[data-other-form]');
        const values = await form.evaluate(el => Object.fromEntries(new FormData(el as HTMLFormElement)));
        expect(values.oil_make).toBe('manual');
        expect(values).not.toHaveProperty('oil_vehicle');
        await expect(page.locator('[data-manual-total]').first()).toBeVisible();
    } finally {
        await context.close();
    }
});

test('other service: mobile diagnosis shows a single trip charge and a 1500 kr total', async ({page},testInfo) => {
    await page.goto(`${localePrefix(testInfo.project.name)}/tjenester/bildiagnose/foresporsel`);
    await field(page,'fulfilment').selectOption('workshop');
    await expect(page.locator('[data-other-place=workshop]')).toContainText('1 000 kr');
    await field(page,'fulfilment').selectOption('mobile');
    await expect(page.locator('[data-other-place=mobile]')).toContainText('1 500 kr');
    await expect(page.locator('[data-other-place=workshop]')).toBeHidden();
    await field(page,'address').fill('Syntheticvegen 1');
    await field(page,'detail').fill('QA diagnosis');
    await submitOther(page);
});

test('confirmed standalone wipers and lockout pricing are available in both languages', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    // Exercise the actual Russian long heading at phone width, not just desktop preview.
    if (prefix) await page.setViewportSize({ width: 320, height: 844 });
    await page.goto(`${prefix}/tjenester/lyspaerer-viskerblad/foresporsel`);
    await expect(page.locator('h1')).toContainText(prefix ? 'щёток стеклоочистителей' : 'viskerblad');
    await expect(page.locator('[name=detail]')).toBeVisible();
    await expectNoGlobalOverflow(page);

    await page.goto(`${prefix}/tjenester/utelasing-bil/foresporsel`);
    const place = field(page, 'fulfilment');
    await expect(place).toHaveValue('mobile');
    await expect(place.locator('option')).toHaveCount(1);
    const pricing = page.locator('[data-other-place=mobile]');
    await expect(pricing).toContainText('2 500 kr');
    await expect(pricing).toContainText(prefix ? 'Выезд уже включён в стоимость.' : 'Utrykning er inkludert i prisen.');
    await expect(pricing).not.toContainText(/\b500 kr.*3 000 kr/);
    await expectNoGlobalOverflow(page);
});

test('other service: battery requires a task, plate and preferred date', async ({page},testInfo) => {
    await page.goto(`${localePrefix(testInfo.project.name)}/tjenester/bilbatteri/foresporsel`);
    if (testInfo.project.name.includes('ru')) await expect(page.locator('meta[name=robots]')).toHaveAttribute('content',/noindex/);
    await expect(field(page,'detail')).toHaveAttribute('required','');
    await expect(field(page,'registration_number')).toHaveAttribute('required','');
    await expect(field(page,'preferred_date')).toHaveAttribute('required','');
    await field(page,'fulfilment').selectOption('workshop');
    await field(page,'detail').selectOption('test');
    const form = page.locator('[data-other-form]');
    await form.evaluate(element => {
        const node = element as HTMLFormElement;
        node.noValidate = true;
        node.requestSubmit();
    });
    await expect(form.locator('[role=alert]')).toBeVisible();
    await expect(field(page,'detail')).toHaveValue('test');
    await expect(form.locator('.et-date-choice')).toHaveAttribute('aria-invalid', 'true');
    await field(page,'registration_number').fill('QA12345');
    await field(page,'name').fill('Synthetic QA');
    await field(page,'phone').fill('90000000');
    await field(page,'consent').check();
    await form.locator('button[type=submit]').click();
    await expect(page.locator('.et-date-picker[open]')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.locator('.et-date-picker[open]')).toHaveCount(0);
    await submitOther(page);
});
