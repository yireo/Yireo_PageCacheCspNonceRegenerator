<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegeneratorTestFixture\ViewModel;

use Magento\Csp\Helper\CspNonceProvider;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Nonce implements ArgumentInterface
{
    public function __construct(
        private readonly CspNonceProvider $cspNonceProvider
    ) {
    }

    public function getNonce(): string
    {
        return $this->cspNonceProvider->generateNonce();
    }

    public function getRenderId(): string
    {
        return bin2hex(random_bytes(16));
    }
}
