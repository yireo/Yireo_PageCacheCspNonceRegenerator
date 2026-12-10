<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegenerator\Test\Unit\Config;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\PageCache\Model\Config as PageCacheConfig;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\PageCacheCspNonceRegenerator\Config\Config;

class ConfigTest extends TestCase
{
    #[DataProvider('getConfigurations')]
    public function testIsPageCacheEnabled(bool $cacheEnabled, mixed $cachingApplication, bool $expected): void
    {
        $cacheState = $this->createStub(StateInterface::class);
        $cacheState->method('isEnabled')->willReturn($cacheEnabled);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [PageCacheConfig::XML_PAGECACHE_TYPE, ScopeInterface::SCOPE_STORE, null, $cachingApplication],
        ]);

        $this->assertSame($expected, (new Config($cacheState, $scopeConfig))->isPageCacheEnabled());
    }

    public static function getConfigurations(): array
    {
        return [
            'cache type disabled' => [false, (string)PageCacheConfig::BUILT_IN, false],
            'built-in' => [true, (string)PageCacheConfig::BUILT_IN, true],
            'varnish' => [true, (string)PageCacheConfig::VARNISH, false],
            'missing value' => [true, null, false],
        ];
    }
}
