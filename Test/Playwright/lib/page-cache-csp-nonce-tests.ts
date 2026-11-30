import {
    test,
    expect,
    configure,
    disablePageCache,
    createUniqueUrl,
    openPage,
    openMissAndHit,
    getScriptSrc,
    expectNoInternalHeader,
    getNonceAttributes,
    countOccurrences,
    expectScriptExecuted,
    expectScriptNotExecuted,
    fixtureScripts,
} from './page-cache-csp-nonce';

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function definePageCacheCspNonceTests(theme: string) {
    test.afterAll(async function ({browser}) {
        await disablePageCache(browser, theme);
    });

    test('uses the rendered nonce on a cache miss without exposing the internal header', async function ({page}) {
        await configure(page, theme);
        const miss = await openPage(page, createUniqueUrl());

        expect(await getScriptSrc(miss.response)).toContain(`'nonce-${miss.trustedNonce}'`);
        await expectNoInternalHeader(miss.response);
        await expectScriptExecuted(page, fixtureScripts.trusted);
        await expectScriptExecuted(page, fixtureScripts.secure);
    });

    test('regenerates the nonce on a cache hit', async function ({page}) {
        await configure(page, theme);
        const {miss, hit} = await openMissAndHit(page);
        const scriptSrc = await getScriptSrc(hit.response);

        expect(hit.trustedNonce).not.toBe(miss.trustedNonce);
        expect(scriptSrc).toContain(`'nonce-${hit.trustedNonce}'`);
        expect(scriptSrc).not.toContain(miss.trustedNonce);
        expect(hit.html).not.toContain(miss.trustedNonce);
        expect(getNonceAttributes(hit.html)).not.toContain(miss.trustedNonce);
        await expectNoInternalHeader(hit.response);
        await expectScriptExecuted(page, fixtureScripts.trusted);
        await expectScriptExecuted(page, fixtureScripts.secure);
    });

    test('generates a fresh nonce for every cache hit', async function ({page}) {
        await configure(page, theme);
        const {url, miss, hit} = await openMissAndHit(page);
        const secondHit = await openPage(page, url);

        expect(secondHit.renderId).toBe(miss.renderId);
        expect(secondHit.trustedNonce).not.toBe(hit.trustedNonce);
        expect(secondHit.trustedNonce).not.toBe(miss.trustedNonce);
        expect(await getScriptSrc(secondHit.response)).toContain(`'nonce-${secondHit.trustedNonce}'`);
    });

    test('replaces every occurrence of the cached nonce', async function ({page}) {
        await configure(page, theme);
        const {miss, hit} = await openMissAndHit(page);

        expect(countOccurrences(hit.html, `nonce="${hit.trustedNonce}"`))
            .toBe(countOccurrences(miss.html, `nonce="${miss.trustedNonce}"`));
        expect(getNonceAttributes(hit.html).filter(nonce => nonce === hit.trustedNonce).length)
            .toBe(getNonceAttributes(miss.html).filter(nonce => nonce === miss.trustedNonce).length);

        const staleNonces = getNonceAttributes(hit.html)
            .filter(nonce => nonce !== 'injected' && nonce !== hit.trustedNonce);
        expect(staleNonces, 'Nonces on the cached page that were not regenerated').toEqual([]);
    });

    test('does not grant a valid nonce to injected markup', async function ({page}) {
        await configure(page, theme);
        const url = createUniqueUrl();

        for (const loadedPage of [await openPage(page, url), await openPage(page, url)]) {
            expect(loadedPage.html).toContain('<script nonce="injected">');
            expect(await getScriptSrc(loadedPage.response)).not.toContain(`'nonce-injected'`);
            await expectScriptNotExecuted(page, fixtureScripts.injected);
        }
    });

    test('regenerates the nonce in the report-only header', async function ({page}) {
        await configure(page, theme, {reportOnly: true});
        const {miss, hit} = await openMissAndHit(page);
        const scriptSrc = await getScriptSrc(hit.response, 'content-security-policy-report-only');

        expect(hit.trustedNonce).not.toBe(miss.trustedNonce);
        expect(scriptSrc).toContain(`'nonce-${hit.trustedNonce}'`);
        await expectNoInternalHeader(hit.response);
    });

    test('keeps inline scripts working on a cache hit when inline scripts are allowed', async function ({page}) {
        await configure(page, theme, {inlineAllowed: true});
        const url = createUniqueUrl();

        const miss = await openPage(page, url);
        expect(await getScriptSrc(miss.response)).toContain(`'unsafe-inline'`);
        await expectScriptExecuted(page, fixtureScripts.plain);

        const hit = await openPage(page, url);
        expect(hit.renderId, 'Second request is served from the full page cache').toBe(miss.renderId);
        const scriptSrc = await getScriptSrc(hit.response);
        expect(scriptSrc).toContain(`'unsafe-inline'`);
        expect(scriptSrc).not.toContain(`'nonce-`);
        await expectNoInternalHeader(hit.response);
        await expectScriptExecuted(page, fixtureScripts.plain);
        await expectScriptExecuted(page, fixtureScripts.trusted);
    });
}
