import {expect,test,type Page} from '@playwright/test';
test.skip(process.env.E2E_FAKE_PAYMENTS!=='1','Dedicated isolated fake gateway only');
async function loadOrder(page:Page,ref:string){
    await page.goto('/admin/login');
    await page.locator('[name=email]').fill(process.env.E2E_ADMIN_EMAIL??'e2e-admin@example.test');
    await page.locator('[name=password]').fill(process.env.E2E_ADMIN_PASSWORD??'e2e-only-password');
    await page.locator('button[type=submit]').click();
    await page.goto('/admin/orders?q='+ref);
    await page.getByRole('link',{name:ref,exact:true}).first().click();
    await expect(page.getByTestId('admin-order-payment')).toContainText('fake');
}
test('only the explicit void releases a hold; local cancellation is blocked first',async({page,baseURL})=>{
    expect(new URL(baseURL!).hostname).toBe('127.0.0.1');
    await loadOrder(page,'ET-QA-VOID');
    const local=page.locator('form[action$="/transition"]');
    await local.locator('[name=status]').selectOption('cancelled');
    await local.locator('[name=note]').fill('QA local cancellation with hold');
    await local.locator('button[type=submit]').click();
    await expect(page.locator('a[href="#order-void"]')).toBeVisible();
    const release=page.locator('form[action$="/void"]');
    await expect(release).toBeVisible();await release.locator('[name=note]').fill('QA explicit release');
    await release.locator('button[type=submit]').click();await expect(release).toHaveCount(0);
    await expect(page.getByTestId('admin-order-payment')).toContainText('QA explicit release');
    await local.locator('[name=status]').selectOption('cancelled');
    await local.locator('[name=note]').fill('QA cancelled after release');
    await local.locator('button[type=submit]').click();
    await page.reload();await expect(page.locator('main')).toContainText('QA cancelled after release');
});
test('owner reconciles a fake authorization, captures and refunds only selected lines',async({page,baseURL})=>{
    expect(new URL(baseURL!).hostname).toBe('127.0.0.1');
    await loadOrder(page,'ET-QA-CAPTURE');
    const panel=page.getByTestId('admin-order-payment'),recon=panel.locator('form[action$="/reconcile"]');
    await recon.locator('button[type=submit]').click();await expect(panel).toContainText('fixture-ET-QA-CAPTURE');
    const capture=page.getByTestId('admin-capture-payment');
    await expect(capture).toBeVisible();
    await capture.locator('input[type=number]').first().fill('2');
    await capture.locator('[name=note]').fill('QA goods ready');
    await capture.locator('button[type=submit]').click();await expect(capture).toHaveCount(0);
    const refund=page.getByTestId('admin-refund-payment');
    for(const note of ['QA one line unit','QA final line unit']){
        await expect(refund).toBeVisible();
        await refund.locator('input[type=number]').first().fill('1');
        await refund.locator('[name=note]').fill(note);
        await refund.locator('button[type=submit]').click();
        await expect(panel).toContainText(note);
    }
    await page.reload();await expect(refund).toHaveCount(0);
    for(const note of ['QA goods ready','QA one line unit','QA final line unit'])await expect(panel).toContainText(note);
});
