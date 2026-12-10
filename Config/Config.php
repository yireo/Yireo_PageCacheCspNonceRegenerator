<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegenerator\Config;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\PageCache\Model\Cache\Type;
use Magento\PageCache\Model\Config as PageCacheConfig;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public function __construct(
        private readonly StateInterface $cacheState,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    public function isPageCacheEnabled(): bool
    {
        if (false === $this->cacheState->isEnabled(Type::TYPE_IDENTIFIER)) {
            return false;
        }

        $cachingApplication = (int)$this->scopeConfig->getValue(
            PageCacheConfig::XML_PAGECACHE_TYPE,
            ScopeInterface::SCOPE_STORE
        );
        if (PageCacheConfig::BUILT_IN !== $cachingApplication) {
            return false;
        }

        return true;
    }
}
