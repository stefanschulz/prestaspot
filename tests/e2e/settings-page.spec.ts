import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test, expect, type Locator, type Page } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';

/**
 * The "Custom" trigger button sits alongside the real swatches - its own
 * label text is a *sibling* span, not inside the button, so filtering by
 * visible text doesn't exclude it. Its distinguishing DOM class does.
 */
function firstThemeSwatch(palette: Locator): Locator {
    return palette.locator('button:not(.components-color-palette__custom-color-button)').first();
}

/**
 * The theme-color-palette picker (see .doc/ARCHITECTURE.md's "Theme Color
 * Palette" section) needed three iterations this session to get right -
 * a color picker that silently reverts to the default on save, or renders
 * oversized, is exactly the kind of regression that's easy to miss by eye
 * and cheap to catch here.
 */
test.describe('Settings page - button color picker', () => {
    test.beforeEach(async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/wp-admin/admin.php?page=prestaspot-settings');

        // Tests share persistent wp_options state across runs - start every
        // test from the known default rather than whatever a previous run
        // (or manual testing on the same dev stack) left behind.
        const resetButton = page.locator('.prestaspot-field-reset[data-target="prestaspot_button_color"]');
        if (await resetButton.isVisible()) {
            await resetButton.click();
            await page.locator('input[type="submit"]').click();
            await page.waitForLoadState('networkidle');
        }
    });

    test('picking a theme swatch persists after save and reload', async ({ page }) => {
        const input = page.locator('#prestaspot_button_color');
        const palette = page.locator('.prestaspot-color-palette').first();

        // Wait for settings-color-picker.js to mount the ColorPalette in
        // place of the plain input (see the "no-JS fallback" note in
        // ARCHITECTURE.md) before interacting with it.
        await expect(input).toHaveClass(/prestaspot-color-input--enhanced/);

        const swatch = firstThemeSwatch(palette);
        await swatch.click();
        const pickedValue = await input.inputValue();
        expect(pickedValue).toMatch(/^#[0-9a-fA-F]{6}$/);

        await page.locator('input[type="submit"]').click();
        await page.waitForLoadState('networkidle');

        await expect(page.locator('#prestaspot_button_color')).toHaveValue(pickedValue);
    });

    test('the reset button restores the default and the picker follows', async ({ page }) => {
        const input = page.locator('#prestaspot_button_color');
        const resetButton = page.locator('.prestaspot-field-reset[data-target="prestaspot_button_color"]');

        const palette = page.locator('.prestaspot-color-palette').first();
        const swatch = firstThemeSwatch(palette);
        await swatch.click();
        await expect(resetButton).toBeVisible();

        await resetButton.click();
        await expect(input).toHaveValue('#2271b1');
        await expect(resetButton).toBeHidden();
    });
});

test.describe('Settings page - image size', () => {
    async function save(page: Page) {
        await page.locator('input[type="submit"]').click();
        await page.waitForLoadState('networkidle');
    }

    test.beforeEach(async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/wp-admin/admin.php?page=prestaspot-settings');
        await page.locator('#prestaspot_image_type').selectOption('medium_default');
        await page.locator('#prestaspot_image_type_custom').fill('');
        await save(page);
    });

    test('a chosen standard size persists after save and reload', async ({ page }) => {
        await page.locator('#prestaspot_image_type').selectOption('large_default');
        await save(page);

        await expect(page.locator('#prestaspot_image_type')).toHaveValue('large_default');
    });

    test('a custom image type name persists, an invalid one is dropped', async ({ page }) => {
        await page.locator('#prestaspot_image_type').selectOption('custom');
        await page.locator('#prestaspot_image_type_custom').fill('my_card_default');
        await save(page);
        await expect(page.locator('#prestaspot_image_type')).toHaveValue('custom');
        await expect(page.locator('#prestaspot_image_type_custom')).toHaveValue('my_card_default');

        // The browser's own pattern validation would block this submit, so
        // bypass it to exercise the server-side sanitizer.
        await page.evaluate(() => document.querySelector('form')!.setAttribute('novalidate', ''));
        await page.locator('#prestaspot_image_type_custom').fill('../evil');
        await save(page);
        await expect(page.locator('#prestaspot_image_type_custom')).toHaveValue('');
    });
});

test('Settings page - sort order persists after save and reload', async ({ page }) => {
    await loginAsAdmin(page);
    await page.goto('/wp-admin/admin.php?page=prestaspot-settings');
    await page.locator('#prestaspot_sort').selectOption('price_asc');
    await page.locator('input[type="submit"]').click();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#prestaspot_sort')).toHaveValue('price_asc');

    await page.locator('#prestaspot_sort').selectOption('');
    await page.locator('input[type="submit"]').click();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#prestaspot_sort')).toHaveValue('');
});

/** Simulates a WordPress where parts of wp.element are missing when the picker starts. */
async function withoutElementFunctions(page: Page, names: string[]) {
    // Read from disk: Node can't resolve the *.localhost host the browser uses.
    const script = readFileSync(resolve('prestaspot/assets/js/settings-color-picker.js'), 'utf8');
    await page.route(/settings-color-picker\.js/, async (route) => {
        const removed = names.map((name) => `${name}: undefined`).join(', ');
        const patch = `window.wp.element = Object.assign({}, window.wp.element, { ${removed} });\n`;
        await route.fulfill({ contentType: 'application/javascript', body: patch + script });
    });
}

test.describe('Settings page - starting the color picker', () => {
    const fields = ['#prestaspot_button_color', '#prestaspot_sale_badge_color'];

    test('both color fields stay usable if the picker cannot render', async ({ page }) => {
        await withoutElementFunctions(page, ['render', 'createRoot']);
        await loginAsAdmin(page);
        await page.goto('/wp-admin/admin.php?page=prestaspot-settings');

        const before: string[] = [];
        for (const field of fields) {
            await expect(page.locator(field)).toBeVisible();
            before.push(await page.locator(field).inputValue());
            await page.locator(field).fill('#123456');
        }
        await page.locator('input[type="submit"]').click();
        await page.waitForLoadState('networkidle');

        for (const [index, field] of fields.entries()) {
            await expect(page.locator(field)).toHaveValue('#123456');
            await page.locator(field).fill(before[index]);
        }
        await page.locator('input[type="submit"]').click();
        await page.waitForLoadState('networkidle');
    });

    test('a button inside the picker does not submit the settings', async ({ page }) => {
        await loginAsAdmin(page);
        await page.goto('/wp-admin/admin.php?page=prestaspot-settings');
        const toggle = page.locator('.prestaspot-color-palette button[class*="custom-color"]').first();
        // WordPress 6.4 renders this button without a type, which makes it a submit button.
        await toggle.evaluate((button) => button.removeAttribute('type'));
        let submitted = false;
        page.on('request', (request) => {
            submitted ||= 'POST' === request.method() && request.url().includes('options.php');
        });

        await toggle.click();

        await expect(page.locator('.react-colorful')).toBeVisible();
        expect(submitted).toBe(false);
    });

    for (const missing of ['render', 'createRoot']) {
        test(`the picker mounts on both fields without ${missing}`, async ({ page }) => {
            await withoutElementFunctions(page, [missing]);
            await loginAsAdmin(page);
            await page.goto('/wp-admin/admin.php?page=prestaspot-settings');

            await expect(page.locator('.prestaspot-color-palette button').first()).toBeVisible();
            for (const field of fields) {
                await expect(page.locator(field)).toHaveClass(/prestaspot-color-input--enhanced/);
            }
            await expect(page.locator('.prestaspot-color-palette')).toHaveCount(2);
        });
    }
});
