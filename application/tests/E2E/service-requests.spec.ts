import { expect, test, type Locator, type Page } from '@playwright/test';
import { expectNoGlobalOverflow, localePrefix } from './helpers';

test.beforeEach(async ({ page }) => {
    await page.addLocatorHandler(page.getByTestId('cookie-banner'), async banner => {
        await banner.locator('[data-cookie-choice="deny"]').click();
    });
});

const field = (page: Page, name: string) => page.locator(`[name="${name}"]`);
const vehicleField = (page: Page, index: number, name: string) => field(page, `vehicles[${index}][${name}]`);

async function nextFrom(panel: Locator): Promise<void> {
    await panel.locator('[data-booking-next]').click();
}

async function openSeasonalVehicleStep(page: Page): Promise<Locator> {
    const form = page.getByTestId('seasonal-service-request');
    await expect(form).toBeVisible();
    await nextFrom(page.getByTestId('seasonal-step-location'));
    const vehicleStep = page.getByTestId('seasonal-step-vehicle-storage');
    await expect(vehicleStep).toBeVisible();

    return vehicleStep;
}

test('seasonal quote updates to the exact public price for one car', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await page.locator('[name=fulfilment][value=workshop]').check();
    const vehicleStep = await openSeasonalVehicleStep(page);
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'known').selectOption('yes');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await vehicleField(page, 0, 'rim_band').selectOption('r16-r18');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');

    const quote = page.locator('[data-seasonal-quote-text]');
    await expect(quote).toContainText(/600\s*kr/);
    await expect(page.locator('[data-seasonal-summary-price]')).toContainText(/600\s*kr/);
    await expectNoGlobalOverflow(page);
});

test('seasonal quote includes both cars and a renewed six-month hotel period', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await page.getByTestId('seasonal-step-location').locator('input[name="fulfilment"][value="mobile"]').check();
    await field(page, 'address').fill('Stakkevollvegen 33, Tromsø');
    const vehicleStep = await openSeasonalVehicleStep(page);

    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'known').selectOption('yes');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await vehicleField(page, 0, 'rim_band').selectOption('r16-r18');
    await vehicleField(page, 0, 'storage_plan').selectOption('new');
    await vehicleField(page, 0, 'stored').check();
    await field(page,'car_count').selectOption('2');
    const secondVehicle = vehicleStep.locator('[data-seasonal-vehicle]').nth(1);
    await expect(secondVehicle).toBeVisible();
    await vehicleField(page, 1, 'registration_number').fill('EV12346');
    await vehicleField(page,1,'known').selectOption('yes');
    await vehicleField(page, 1, 'rim_band').selectOption('r19');
    await vehicleField(page, 1, 'storage_plan').selectOption('none');

    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/2\s*200\s*kr/);
    await expect(page.locator('[data-seasonal-summary-price]')).toContainText(/2\s*200\s*kr/);

    await vehicleField(page, 0, 'known').selectOption('no');
    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/[–-]/);
    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/kr/);
    await expectNoGlobalOverflow(page);
});

test('seasonal form handles five cars and LAST without a new hotel period', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await field(page,'address').fill('Syntheticvegen 1');
    const vehicleStep = await openSeasonalVehicleStep(page);
    await field(page,'car_count').selectOption('5');

    await expect(vehicleStep.locator('[data-seasonal-vehicle]:visible')).toHaveCount(5);
    await expect(field(page, 'car_count')).toHaveValue('5');

    for (let index = 0; index < 5; index += 1) {
        await vehicleField(page,index,'registration_number').fill(`EV1234${index}`);
        await vehicleField(page,index,'known').selectOption('yes');
        await vehicleField(page, index, 'rim_band').selectOption('r16-r18');
        await vehicleField(page, index, 'storage_plan').selectOption(index === 0 ? 'last' : 'none');
    }

    await expect(page.locator('[data-seasonal-quote-text]')).toContainText(/3\s*000\s*kr/);
    await expect(page.locator('[name$="[storage_number]"]')).toHaveCount(0);
    await expectNoGlobalOverflow(page);
});

test('seasonal flow retains its entered data when the buyer moves between panels', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    await field(page,'address').fill('Syntheticvegen 1');
    const vehicleStep = await openSeasonalVehicleStep(page);
    await vehicleField(page,0,'registration_number').fill('EV12345');
    await vehicleField(page,0,'known').selectOption('yes');
    await vehicleField(page,0,'storage_plan').selectOption('none');
    await vehicleField(page,0,'rim_band').selectOption('r19');
    await nextFrom(vehicleStep);

    const time = page.getByTestId('seasonal-step-time');
    await field(page, 'preferred_date').fill('2030-10-15');
    const slotSelect = field(page, 'seasonal_time');
    await expect(slotSelect).toBeVisible();

    await slotSelect.selectOption({ index: 1 });
    const selectedSlot = await slotSelect.inputValue();
    await time.locator('[data-booking-back]').click();

    await expect(vehicleField(page, 0, 'registration_number')).toHaveValue('EV12345');
    await expect(vehicleField(page, 0, 'rim_band')).toHaveValue('r19');
    await nextFrom(vehicleStep);
    await expect(field(page, 'preferred_date')).toHaveValue('2030-10-15');
    await expect(field(page, 'seasonal_time')).toHaveValue(selectedSlot);
    await expectNoGlobalOverflow(page);
});

test('seasonal buyer can request an unconfirmed period with district and dekkhotell', async ({ page }, testInfo) => {
    const prefix = localePrefix(testInfo.project.name);
    await page.goto(`${prefix}/tjenester/mobilt-dekkskift/foresporsel`);

    const location = page.getByTestId('seasonal-step-location');
    await location.locator('input[name="fulfilment"][value="mobile"]').check();
    await field(page, 'address').fill('Syntheticvegen 59, Tromsø');
    await field(page, 'district').fill('Tromsdalen');
    await nextFrom(location);

    const vehicle = page.getByTestId('seasonal-step-vehicle-storage');
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'known').selectOption('yes');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await vehicleField(page, 0, 'storage_plan').selectOption('new');
    await vehicleField(page, 0, 'stored').check();
    await expect(vehicleField(page, 0, 'registration_number')).toHaveAttribute('required', '');
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page,0,'known').selectOption('no');
    await nextFrom(vehicle);

    const time = page.getByTestId('seasonal-step-time');
    await field(page, 'preferred_date').fill('2030-10-15');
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
    await vehicleField(page, 0, 'known').selectOption('yes');
    await vehicleField(page, 0, 'storage_plan').selectOption('none');
    await vehicleField(page, 0, 'registration_number').fill('EV12345');
    await vehicleField(page, 0, 'rim_band').selectOption('r19');
    await nextFrom(vehicleStep);
    await field(page, 'preferred_date').fill('2030-10-15');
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
    await field(page,'preferred_date').fill('2030-10-15');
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
    await submitOther(page);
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
    await submitOther(page);
});
