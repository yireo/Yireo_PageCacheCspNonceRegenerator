<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegeneratorTestFixture\Service;

use Loki\FunctionalTests\Service\ConfigureAction\ConfigureActionInterface;
use Magento\Framework\App\Cache\Manager as CacheManager;
use Magento\PageCache\Model\Cache\Type as PageCacheType;

class PageCacheConfigureAction implements ConfigureActionInterface
{
    public function __construct(
        private readonly CacheManager $cacheManager
    ) {
    }

    public function execute(array $requestData): array
    {
        if (!array_key_exists('page_cache', $requestData)) {
            return [];
        }

        $enabled = (bool)$requestData['page_cache'];
        $this->cacheManager->setEnabled([PageCacheType::TYPE_IDENTIFIER], $enabled);
        $this->cacheManager->clean([PageCacheType::TYPE_IDENTIFIER]);

        return ['page_cache' => ['enabled' => $enabled]];
    }
}
