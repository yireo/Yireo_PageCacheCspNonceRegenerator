#!/bin/bash
# Install the fixture module Yireo_PageCacheCspNonceRegeneratorTestFixture, needed by the Playwright tests (never in production)
set -e
MODULE_DIR=$(cd "$(dirname "$(readlink -f "$0")")" && pwd)

composer config repositories.yireo-page-cache-csp-nonce-regenerator-test-fixture path "$MODULE_DIR/Test/Fixture/PageCacheCspNonceRegeneratorTestFixture"
composer show yireo/magento2-page-cache-csp-nonce-regenerator-test-fixture >/dev/null 2>&1 \
  || composer require -n -- yireo/magento2-page-cache-csp-nonce-regenerator-test-fixture:@dev
bin/magento module:enable Yireo_PageCacheCspNonceRegeneratorTestFixture
