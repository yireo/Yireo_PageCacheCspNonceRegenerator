import {test, HYVA_THEME} from './lib/page-cache-csp-nonce';
import {definePageCacheCspNonceTests} from './lib/page-cache-csp-nonce-tests';

test.describe('Page cache CSP nonce regenerator (Hyva)', function () {
    definePageCacheCspNonceTests(HYVA_THEME);
});
