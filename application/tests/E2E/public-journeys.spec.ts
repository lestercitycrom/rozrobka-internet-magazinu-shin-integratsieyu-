import {expect,test,type Page} from '@playwright/test';
import {addCatalogProduct,localePrefix,pickOpenDay} from './helpers';

// Writes go only to the local disposable fixture; no hosted form, payment or notification.
test.beforeEach(async({baseURL})=>{
    test.skip(!baseURL || new URL(baseURL).hostname!=='127.0.0.1', 'Disposable loopback fixture only.');
});
async function owner(page:Page){
    await page.goto('/admin/login');
    await page.locator('input[type=email]').fill(process.env.E2E_ADMIN_EMAIL??'e2e-admin@example.test');
    await page.locator('input[type=password]').fill(process.env.E2E_ADMIN_PASSWORD??'e2e-only-password');
    await page.locator('button[type=submit]').click();
    await expect(page).toHaveURL(/\/admin\/?$/);
}
test('EasyBPS cards and booking show the same SUV from-price and XL on-request quote in both languages', async ({ page }) => {
    for (const { prefix, from, quote } of [
        { prefix: '', from: 'fra', quote: 'Pris på forespørsel' },
        { prefix: '/ru', from: 'от', quote: 'Цена по запросу' },
    ]) {
        await page.goto(prefix + '/easybps');
        await page.locator('[data-open="interior"]').click();
        const interior = page.locator('[data-panel="interior"]');
        await interior.locator('[data-car="suv"]').click();
        await expect(interior.locator('[data-price="plus"]')).toHaveText(/^5\s190 kr$/);
        await interior.locator('[data-car="xl"]').click();
        await expect(interior.locator('[data-price="plus"]')).toHaveText(/^6\s690 kr$/);

        await page.locator('[data-open="polishing"]').click();
        const polishing = page.locator('[data-panel="polishing"]');
        await polishing.locator('[data-car="suv"]').click();
        const three = new RegExp('^' + from + ' 9\\s200 kr$');
        await expect(polishing.locator('[data-price="three"]')).toHaveText(three);
        await polishing.locator('[data-book="three"]').click();
        const form = page.locator('dialog[data-booking] form');
        await expect(form.locator('[name="category"]')).toHaveValue('suv');
        await expect(form.locator('[data-total]')).toHaveText(three);
        await form.locator('[name="category"]').selectOption('xl');
        await expect(form.locator('[name="package"] option[value="three"]')).toContainText(quote);
        await expect(form.locator('[data-total]')).toHaveText(quote);
        await form.locator('[name="coating"][value="wax"]').check();
        await expect(form.locator('[data-total]')).toHaveText(quote);
        await page.keyboard.press('Escape');
        await expect(polishing.locator('[data-price="three"]')).toHaveText(quote);
    }
});

test('EasyBPS quote, invalid phone, receipt and persisted request match across buyer and owner',async({page,browser,baseURL},info)=>{
    const prefix=localePrefix(info.project.name);
    await page.goto(prefix+'/easybps?book=polishing');
    const dlg=page.locator('dialog[data-booking]');
    await expect(dlg).toBeVisible();
    const f=dlg.locator('form');
    await f.locator('[name=package]').selectOption('one');
    await f.locator('[name=coating][value=wax]').check();
    await expect(f.locator('[data-total]')).toContainText(/5\s?000/);
    await f.locator('[name=category]').selectOption('suv');
    await expect(f.locator('[data-total]')).toHaveText(/^6\s000 kr$/);
    await f.locator('[name=category]').selectOption('car');
    await f.locator('[name=name]').fill('QA Browser Service');
    await f.locator('[name=phone]').fill('111');
    await f.locator('[name=registration]').fill('QA12345');
    await expect(f.locator('[name=date]')).toHaveValue(await pickOpenDay(page));
    await f.locator('[name=address]').fill('QA gate 12');
    await f.locator('[name=consent]').check();
    await f.locator('[type=submit]').click();
    await expect(f.locator('[name=phone]')).toHaveAttribute('aria-invalid','true');
    await f.locator('[name=phone]').fill('91234567');
    await f.locator('[type=submit]').click();
    const success=dlg.locator('[data-success]');await expect(success).toContainText(/BPS-[A-Z0-9]{12}/);
    const ref=(await success.innerText()).match(/BPS-[A-Z0-9]{12}/)![0];
    const back=await browser.newContext({baseURL});try{
        const op=await back.newPage();await owner(op);
        await op.goto('/admin/service-requests?q='+ref);
        const found=op.locator('a[data-request-open]').filter({hasText:ref}).first();
        const target=await found.getAttribute('href');expect(target).toBeTruthy();
        await op.goto(target!);await expect(op.locator('main')).toContainText(ref);
        await expect(op.locator('main')).toContainText('QA Browser Service');
        await op.reload();await expect(op.locator('main')).toContainText('QA12345');
    }finally{await back.close()}
});
test('catalogue to offline order receipt and saved owner order use the same reference',async({page,browser,baseURL},info)=>{
    const prefix=localePrefix(info.project.name);
    await addCatalogProduct(page,prefix+'/dekk?width=205&aspect=55','000205550016');
    await page.goto(prefix+'/kasse');
    const f=page.getByTestId('checkout-form');
    await f.locator('[name=name]').fill('QA Browser Buyer');
    await f.locator('[name=email]').fill('qa-browser@example.test');
    await f.locator('[name=phone]').fill('91234567');
    for(const name of ['fitment_confirmation','early_service_start','consent','terms']){
        const opt=f.locator('[name='+name+']');if(await opt.isVisible())await opt.check();
    }
    await page.getByTestId('checkout-submit').click();
    const receipt=page.getByTestId('order-receipt');await expect(receipt).toBeVisible();
    const ref=decodeURIComponent(new URL(page.url()).pathname.split('/').at(-1)!);
    await expect(receipt).toContainText(ref);await page.reload();await expect(receipt).toContainText(ref);
    const back=await browser.newContext({baseURL});try{
        const op=await back.newPage();await owner(op);await op.goto('/admin/orders?q='+encodeURIComponent(ref));
        const target=op.getByRole('link',{name:ref,exact:true}).first();await target.click();
        await expect(op.locator('main')).toContainText(ref);
        // This view deliberately shows the frozen line and price, not customer contact details.
        await expect(op.locator('main')).toContainText('Demo 205/55 R16');
        await expect(op.locator('main')).toContainText(/1\s499,00 NOK/);
        await op.reload();await expect(op.locator('main')).toContainText(ref);
    }finally{await back.close()}
});
