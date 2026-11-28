import {
    test,
    expect,
    configureLuma,
    gotoPage,
    expectNoThirdPartyReporting,
    PASSWORD_RESET_URL,
} from '@yireo-clean-modules/clean-modules';

test.describe('Storefront CSP (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configureLuma(page);
    });

    test('renders the homepage without page errors', async function ({page, pageErrors}) {
        await gotoPage(page, '/');

        await expect(page.locator('body')).toBeVisible();
        expect(await page.evaluate(() => typeof (window as any).require)).toBe('function');
        expect(pageErrors).toEqual([]);
    });

    test('does not report CSP violations to a third party on the homepage', async function ({page}) {
        const response = await gotoPage(page, '/');

        await expectNoThirdPartyReporting(response);
    });

    test('does not leak the password reset page to a third party', async function ({page, thirdPartyRequests}) {
        const response = await gotoPage(page, PASSWORD_RESET_URL);
        await page.waitForLoadState('networkidle');

        await expectNoThirdPartyReporting(response);
        expect(thirdPartyRequests).toEqual([]);
    });
});
