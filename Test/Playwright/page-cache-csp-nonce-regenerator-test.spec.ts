import {test, LUMA_THEME} from './lib/page-cache-csp-nonce';
import {definePageCacheCspNonceTests} from './lib/page-cache-csp-nonce-tests';

test.describe('Page cache CSP nonce regenerator (Luma)', function () {
    definePageCacheCspNonceTests(LUMA_THEME);
});
