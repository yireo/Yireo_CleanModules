import {test as baseTest, expect, Page, Response} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';

export const LUMA_THEME = 'Magento/luma';

export const THIRD_PARTY_REPORT_HOST = 'uriports.com';

export const PASSWORD_RESET_URL = '/customer/account/createPassword/?token=yireo-clean-modules-dummy-token';

const SECURITY_HEADERS = [
    'content-security-policy',
    'content-security-policy-report-only',
    'report-to',
    'reporting-endpoints',
];

const token = () => process.env.TEST_TOKEN;

async function configure(page: Page, theme: string) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({theme, config: {}}),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors = data.result?.theme?.errors ?? [];
    if (themeErrors.length > 0) {
        throw new Error('Configure theme error: ' + themeErrors.join(', '));
    }
}

export async function configureLuma(page: Page) {
    await configure(page, LUMA_THEME);
}

export async function configureHyva(page: Page) {
    try {
        await configure(page, HYVA_THEME);
    } catch (error) {
        const message = error instanceof Error ? error.message : String(error);
        baseTest.skip(message.includes(`Theme "${HYVA_THEME}" not found`), `Hyvä theme "${HYVA_THEME}" is not installed`);
        throw error;
    }
}

export async function gotoPage(page: Page, url: string): Promise<Response> {
    const response = await page.goto(url);
    expect(response, 'Response of ' + url).not.toBeNull();
    expect(response!.status(), 'Status of ' + url).toBeLessThan(400);

    return response!;
}

export async function getSecurityHeaders(response: Response): Promise<Record<string, string>> {
    const headers = await response.allHeaders();
    const securityHeaders: Record<string, string> = {};
    for (const name of SECURITY_HEADERS) {
        if (headers[name] !== undefined) {
            securityHeaders[name] = headers[name];
        }
    }

    return securityHeaders;
}

export async function expectNoThirdPartyReporting(response: Response) {
    const securityHeaders = await getSecurityHeaders(response);
    for (const [name, value] of Object.entries(securityHeaders)) {
        expect(value, 'Header ' + name).not.toContain(THIRD_PARTY_REPORT_HOST);
    }
}

export const test = baseTest.extend<{ pageErrors: string[], thirdPartyRequests: string[] }>({
    pageErrors: async ({page}, use) => {
        const pageErrors: string[] = [];
        page.on('pageerror', error => pageErrors.push(error.message));
        await use(pageErrors);
    },
    thirdPartyRequests: async ({page}, use) => {
        const thirdPartyRequests: string[] = [];
        page.on('request', request => {
            if (new URL(request.url()).hostname.endsWith(THIRD_PARTY_REPORT_HOST)) {
                thirdPartyRequests.push(request.url());
            }
        });
        await use(thirdPartyRequests);
    },
});

export {expect} from '@playwright/test';
