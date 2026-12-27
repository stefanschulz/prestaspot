import { test, expect, Page } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';

/** A block inserted through the editor's inserter starts with the global defaults. */
async function saveGlobals(page: Page, count: string, showPrice: boolean, linkStyle: 'link' | 'button') {
    await page.goto('/wp-admin/admin.php?page=prestaspot-settings');
    await page.locator('#prestaspot_product_count').fill(count);
    await page.locator('#prestaspot_show_price').setChecked(showPrice);
    await page.locator(`input[name="prestaspot_link_style"][value="${linkStyle}"]`).check();
    await page.locator('input[type="submit"]').click();
    await page.waitForLoadState('networkidle');
}

test.describe('Global defaults in new blocks', () => {
    // Saving the settings twice plus a cold editor load exceed the default 30 s.
    test.describe.configure({ timeout: 60000 });

    test.beforeEach(async ({ page }) => {
        await loginAsAdmin(page);
        await saveGlobals(page, '2', false, 'button');
    });

    test.afterEach(async ({ page }) => {
        await saveGlobals(page, '8', true, 'link');
    });

    test('the inserted block takes them over', async ({ page }) => {
        await page.goto('/wp-admin/post-new.php?post_type=page');
        await page.waitForFunction(() => !!(window as any).wp?.data);
        // A fresh editor covers its toolbar with the welcome guide and the pattern chooser.
        await page.evaluate(() => {
            const preferences = (window as any).wp.data.dispatch('core/preferences');
            preferences.set('core/edit-post', 'welcomeGuide', false);
            preferences.set('core', 'enableChoosePatternModal', false);
        });

        await page.getByRole('button', { name: /block inserter/i }).first().click();
        await page.getByRole('searchbox', { name: /search/i }).fill('PrestaShop');
        await page.getByRole('option', { name: 'PrestaShop Product List' }).click();

        const attributes = await page.evaluate(() =>
            (window as any).wp.data.select('core/block-editor').getBlocks()
                .find((block: any) => block.name === 'prestaspot/product-list').attributes);
        expect(attributes).toMatchObject({
            productCount: 2,
            showPrice: false,
            linkStyle: 'button',
            sort: 'shop_default',
        });

        const canvas = page.frameLocator('iframe[name="editor-canvas"]');
        await expect(canvas.locator('.prestaspot-card')).toHaveCount(2, { timeout: 15000 });
        await expect(canvas.locator('.prestaspot-card-price')).toHaveCount(0);
    });
});
