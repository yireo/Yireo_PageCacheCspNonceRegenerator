<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegenerator\Test\Integration;

use Magento\Csp\Helper\CspNonceProvider;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event\ConfigInterface as EventConfig;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Interception\PluginList\PluginList;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\PageCache\Model\Cache\Type as PageCacheType;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\PageCacheCspNonceRegenerator\Model\ResponseInspector;

/**
 * @magentoAppArea frontend
 * @magentoAppIsolation enabled
 */
class PageCacheNonceRegenerationEdgeCasesTest extends TestCase
{
    private const PUBLIC_CACHE_CONTROL = 'public, max-age=86400, s-maxage=86400';

    protected function setUp(): void
    {
        $this->getObjectManager()->get(PageCacheType::class)->clean();
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testCacheMissIsLeftUntouched(): void
    {
        $nonce = $this->generateNonce();
        $response = $this->renderAndCache('<script nonce="' . $nonce . '">a()</script>');

        $this->sendResponse($response);

        $this->assertStringContainsString('nonce="' . $nonce . '"', (string)$response->getBody());
        $this->assertFalse($response->getHeader(ResponseInspector::CACHED_NONCE_HEADER));
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testVarnishCacheHitIsLeftUntouched(): void
    {
        $nonce = $this->generateNonce();
        $this->renderAndCache('<script nonce="' . $nonce . '">a()</script>');

        $cachedResponse = $this->loadFromCache();
        $this->assertInstanceOf(HttpResponse::class, $cachedResponse);
        $this->sendResponse($cachedResponse);

        $this->assertStringContainsString('nonce="' . $nonce . '"', (string)$cachedResponse->getBody());
        $this->assertFalse($cachedResponse->getHeader(ResponseInspector::CACHED_NONCE_HEADER));
    }

    /**
     * @magentoCache full_page disabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     */
    public function testDisabledPageCacheDoesNotLoadCachedPage(): void
    {
        $this->renderAndCache('<script nonce="' . $this->generateNonce() . '">a()</script>');

        $this->assertFalse($this->loadFromCache());
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 1
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testReportOnlyHeaderReceivesRegeneratedNonce(): void
    {
        $policy = $this->getPolicyOfCacheHit('Content-Security-Policy-Report-Only');

        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-[A-Za-z0-9+\/]+={0,2}'/", $policy);
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testEnforcedHeaderReceivesRegeneratedNonce(): void
    {
        $policy = $this->getPolicyOfCacheHit('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-[A-Za-z0-9+\/]+={0,2}'/", $policy);
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 1
     */
    public function testUnsafeInlinePolicyDoesNotReceiveNonceOnCacheHit(): void
    {
        $nonce = $this->generateNonce();
        $this->renderAndCache('<script nonce="' . $nonce . '">a()</script>');
        $this->resetNonce();

        $cachedResponse = $this->loadFromCache();
        $this->assertInstanceOf(HttpResponse::class, $cachedResponse);
        $this->sendResponse($cachedResponse);

        $this->assertStringContainsString('nonce="' . $nonce . '"', (string)$cachedResponse->getBody());
        $this->assertFalse($cachedResponse->getHeader(ResponseInspector::CACHED_NONCE_HEADER));
        $header = $cachedResponse->getHeader('Content-Security-Policy');
        $this->assertNotFalse($header);
        $policy = (string)$header->getFieldValue();
        $this->assertStringContainsString("'unsafe-inline'", $policy);
        $this->assertStringNotContainsString("'nonce-", $policy);
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     * @magentoConfigFixture current_store csp/mode/storefront/report_only 0
     * @magentoConfigFixture current_store csp/policies/storefront/scripts/inline 0
     */
    public function testSecureHtmlRendererNonceIsRegeneratedOnCacheHit(): void
    {
        $nonce = $this->generateNonce();
        $html = $this->getObjectManager()->get(SecureHtmlRenderer::class)->renderTag('script', [], 'a()', false);
        $this->assertStringContainsString('&#x3D;"', $html);
        $this->renderAndCache($html);
        $this->resetNonce();

        $cachedResponse = $this->loadFromCache();
        $this->assertInstanceOf(HttpResponse::class, $cachedResponse);
        $this->sendResponse($cachedResponse);

        $body = (string)$cachedResponse->getBody();
        $this->assertStringNotContainsString(rtrim($nonce, '='), $body);
        $this->assertSame(1, preg_match('/<script nonce="([A-Za-z0-9]+)&#x3D;">a\(\)<\/script>/', $body, $matches));
        $policy = (string)$cachedResponse->getHeader('Content-Security-Policy')->getFieldValue();
        $this->assertStringContainsString("'nonce-" . $matches[1] . "='", $policy);
    }

    /**
     * @magentoCache full_page enabled
     * @magentoConfigFixture default/system/full_page_cache/caching_application 1
     * @dataProvider getResponsesWithoutStoredNonce
     */
    public function testNonceIsNotStored(string $cacheControl, string $contentType, bool $injectedOnly): void
    {
        $nonce = $injectedOnly ? 'injected' : $this->generateNonce();
        $response = $this->renderAndCache('<script nonce="' . $nonce . '">a()</script>', $cacheControl, $contentType);

        $this->assertFalse($response->getHeader(ResponseInspector::CACHED_NONCE_HEADER));
    }

    public static function getResponsesWithoutStoredNonce(): array
    {
        return [
            'private response' => ['private, max-age=0', 'text/html', false],
            'json response' => [self::PUBLIC_CACHE_CONTROL, 'application/json', false],
            'injected nonce only' => [self::PUBLIC_CACHE_CONTROL, 'text/html', true],
        ];
    }

    public function testObserverRunsAfterCspRenderer(): void
    {
        $observers = array_keys($this->getObjectManager()->get(EventConfig::class)
            ->getObservers('controller_front_send_response_before'));

        $this->assertContains('csp_render', $observers);
        $this->assertContains('refresh_csp_nonces', $observers);
        $this->assertGreaterThan(
            array_search('csp_render', $observers, true),
            array_search('refresh_csp_nonces', $observers, true)
        );
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testPluginAndObserverAreNotRegisteredInAdminhtml(): void
    {
        $objectManager = $this->getObjectManager();
        $pluginInfo = $objectManager->get(PluginList::class)->get(Kernel::class, []) ?? [];
        $observers = $objectManager->get(EventConfig::class)->getObservers('controller_front_send_response_before');

        $this->assertArrayNotHasKey('Yireo_PageCacheCspNonceRegenerator::trackCachedNonce', $pluginInfo);
        $this->assertArrayNotHasKey('refresh_csp_nonces', $observers);
    }

    private function getPolicyOfCacheHit(string $headerName): string
    {
        $nonce = $this->generateNonce();
        $this->renderAndCache('<script nonce="' . $nonce . '">a()</script>');
        $this->resetNonce();

        $cachedResponse = $this->loadFromCache();
        $this->assertInstanceOf(HttpResponse::class, $cachedResponse);
        $this->sendResponse($cachedResponse);

        $this->assertStringNotContainsString($nonce, (string)$cachedResponse->getBody());
        $header = $cachedResponse->getHeader($headerName);
        $this->assertNotFalse($header, $headerName . ' header');

        return (string)$header->getFieldValue();
    }

    private function generateNonce(): string
    {
        return $this->getObjectManager()->get(CspNonceProvider::class)->generateNonce();
    }

    private function resetNonce(): void
    {
        $this->getObjectManager()->removeSharedInstance(CspNonceProvider::class);
        $this->getObjectManager()->removeSharedInstance(DynamicCollector::class);
    }

    private function renderAndCache(
        string $body,
        string $cacheControl = self::PUBLIC_CACHE_CONTROL,
        string $contentType = 'text/html'
    ): HttpResponse {
        $response = $this->getObjectManager()->create(HttpResponse::class);
        $response->setBody($body);
        $response->setHeader('Content-Type', $contentType);
        $response->setHeader('Cache-Control', $cacheControl);

        $this->getObjectManager()->get(Kernel::class)->process($response);

        return $response;
    }

    private function loadFromCache(): HttpResponse|false
    {
        return $this->getObjectManager()->get(Kernel::class)->load();
    }

    private function sendResponse(HttpResponse $response): void
    {
        $this->getObjectManager()->get(EventManager::class)->dispatch(
            'controller_front_send_response_before',
            ['response' => $response]
        );
    }

    private function getObjectManager(): ObjectManager
    {
        return Bootstrap::getObjectManager();
    }
}
