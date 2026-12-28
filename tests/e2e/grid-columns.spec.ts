import { test, expect, Page } from '@playwright/test';
import { loginAsAdmin } from './helpers/login';
import { deleteWpPage } from './helpers/page-fixture';

/** The configured column count, narrowed on small screens but never widened. */
test.describe('Grid columns', () => {
    let postId: number;

    test.beforeEach(async ({ page }) => {
        await loginAsAdmin(page);
        postId = await page.evaluate(async () => {
            const wp = (window as any).wp;
            const post = await wp.apiFetch({
                path: '/wp/v2/pages',
                method: 'POST',
                data: {
                    title: 'E2E Grid Columns',
                    status: 'publish',
                    content: '[prestaspot columns="1" product_count="3"]\n\n[prestaspot columns="4" product_count="4"]',
                },
            });
            return post.id;
        });
    });

    test.afterEach(async ({ page }) => {
        if (postId) await deleteWpPage(page, postId);
    });

    test('one column stays one, four become two and then one', async ({ page }) => {
        await page.goto(`/?page_id=${postId}`);

        for (const [width, one, four] of [[1280, 1, 4], [782, 1, 2], [600, 1, 2], [400, 1, 1]]) {
            await page.setViewportSize({ width, height: 800 });
            expect([width, ...await columnCounts(page)]).toEqual([width, one, four]);
        }
    });

    function columnCounts(page: Page): Promise<number[]> {
        return page.locator('.prestaspot-grid').evaluateAll(grids =>
            grids.map(grid => getComputedStyle(grid).gridTemplateColumns.split(' ').length));
    }
});
