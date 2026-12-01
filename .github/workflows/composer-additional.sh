# The Playwright tests need the fixture module Yireo_PageCacheCspNonceRegeneratorTestFixture, which renders inline scripts with and without a nonce
case "${GITHUB_JOB:-$CI_JOB_NAME}" in playwright*)
  composer config repositories.local-source path /tmp/magento/package-source
  composer config repositories.local-source-fixture path /tmp/magento/package-source/Test/Fixture/PageCacheCspNonceRegeneratorTestFixture
  composer require -n -- yireo/magento2-page-cache-csp-nonce-regenerator:@dev yireo/magento2-page-cache-csp-nonce-regenerator-test-fixture:@dev
  ;;
phpstan*)
  composer config repositories.loki-functional-tests vcs https://gitlab.loki-extensions.com/loki-extensions/Loki_FunctionalTests.git
  ;;
esac
