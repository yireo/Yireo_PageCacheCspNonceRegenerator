import {test, expect, Page, Response, Browser} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const CACHED_NONCE_HEADER = 'x-yireo-csp-cached-nonce';

export const fixtureScripts = {
    trusted: 'cspNonceTrusted',
    secure: 'cspNonceSecure',
    injected: 'cspNonceInjected',
    plain: 'cspNoncePlain',
};

export type CspOptions = {
    reportOnly?: boolean,
    inlineAllowed?: boolean,
};

export type LoadedPage = {
    response: Response,
    html: string,
    renderId: string,
    trustedNonce: string,
};

const token = () => process.env.TEST_TOKEN;

async function postConfiguration(request: Page['request'], data: object) {
    const response = await request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {config: JSON.stringify(data)},
    });

    const body = await response.text();
    let result: any;
    try {
        result = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (result.error) {
        throw new Error('Configure error: ' + result.error);
    }

    return result;
}

/**
 * Enable the built-in full page cache and configure the theme and the storefront CSP
 *
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string, options: CspOptions = {}) {
    const result = await postConfiguration(page.request, {
        theme,
        page_cache: true,
        config: {
            'system/full_page_cache/caching_application': 1,
            'csp/mode/storefront/report_only': options.reportOnly ? 1 : 0,
            'csp/policies/storefront/scripts/inline': options.inlineAllowed ? 1 : 0,
        },
    });

    const themeErrors: string[] = result.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
    expect(result.result?.page_cache?.enabled, 'Full page cache enabled (is Yireo_PageCacheCspNonceRegeneratorTestFixture enabled?)').toBe(true);
}

export async function disablePageCache(browser: Browser, theme: string) {
    const context = await browser.newContext({baseURL: process.env.TEST_URL, ignoreHTTPSErrors: true});
    try {
        await postConfiguration(context.request, {theme, page_cache: false});
    } finally {
        await context.close();
    }
}

/**
 * A unique URL, so that the first request is always a cache miss
 */
export function createUniqueUrl(): string {
    return '/?page_cache_csp_nonce=' + Date.now() + '-' + Math.random().toString(36).slice(2);
}

export async function openPage(page: Page, url: string): Promise<LoadedPage> {
    const response = await page.goto(url);
    expect(response, 'Page response').not.toBeNull();
    expect(response!.status()).toBe(200);
    await page.waitForLoadState('load');

    const html = await response!.text();
    const renderId = html.match(/id="page-cache-csp-nonce-fixture" data-render-id="([a-f0-9]+)"/)?.[1] ?? '';
    expect(renderId, 'Render ID of fixture (is Yireo_PageCacheCspNonceRegeneratorTestFixture enabled?)').not.toBe('');

    const trustedNonce = html.match(/<script nonce="([^"]+)">document\.body\.dataset\.cspNonceTrusted = /)?.[1] ?? '';
    expect(trustedNonce, 'Nonce of trusted fixture script').not.toBe('');

    return {response: response!, html, renderId, trustedNonce};
}

export async function openMissAndHit(page: Page): Promise<{url: string, miss: LoadedPage, hit: LoadedPage}> {
    const url = createUniqueUrl();
    const miss = await openPage(page, url);
    const hit = await openPage(page, url);
    expect(hit.renderId, 'Second request is served from the full page cache').toBe(miss.renderId);

    return {url, miss, hit};
}

export async function getScriptSrc(response: Response, headerName = 'content-security-policy'): Promise<string> {
    const headers = await response.headersArray();
    const policies = headers
        .filter(header => header.name.toLowerCase() === headerName)
        .map(header => header.value);
    expect(policies.length, `${headerName} header`).toBeGreaterThan(0);

    const scriptSrc = policies.join(';')
        .split(';')
        .map(directive => directive.trim())
        .filter(directive => directive.startsWith('script-src '));
    expect(scriptSrc.length, 'script-src directive').toBeGreaterThan(0);

    return scriptSrc.join(' ');
}

export async function expectNoInternalHeader(response: Response) {
    const headers = await response.headersArray();
    expect(
        headers.filter(header => header.name.toLowerCase() === CACHED_NONCE_HEADER),
        'Internal header is not sent to the browser'
    ).toEqual([]);
}

/**
 * All nonce attributes, with the HTML entities of Escaper::escapeHtmlAttr() (used by SecureHtmlRenderer) decoded
 */
export function getNonceAttributes(html: string): string[] {
    return Array.from(html.matchAll(/\snonce="([^"]*)"/g), match => match[1]
        .replaceAll('&#x2B;', '+')
        .replaceAll('&#x2F;', '/')
        .replaceAll('&#x3D;', '='));
}

export function countOccurrences(html: string, needle: string): number {
    return html.split(needle).length - 1;
}

export async function expectScriptExecuted(page: Page, datasetKey: string) {
    await expect.poll(
        () => page.evaluate(key => document.body.dataset[key], datasetKey),
        `Inline script ${datasetKey} was executed`
    ).toBe('executed');
}

export async function expectScriptNotExecuted(page: Page, datasetKey: string) {
    expect(
        await page.evaluate(key => document.body.dataset[key], datasetKey),
        `Inline script ${datasetKey} was blocked by CSP`
    ).toBeUndefined();
}

export {test, expect};
