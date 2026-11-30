<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegenerator\Model;

use Magento\Framework\App\Response\Http as HttpResponse;

class ResponseInspector
{
    public const CACHED_NONCE_HEADER = 'X-Yireo-Csp-Cached-Nonce';

    public function isHtml(HttpResponse $response): bool
    {
        $contentType = $response->getHeader('Content-Type');
        if (!$contentType) {
            return true;
        }

        return str_starts_with(strtolower((string)$contentType->getFieldValue()), 'text/html');
    }

    public function isPubliclyCacheable(HttpResponse $response): bool
    {
        $cacheControl = $response->getHeader('Cache-Control');
        if (!$cacheControl) {
            return false;
        }

        return (bool)preg_match('/public.*s-maxage=\d+/', (string)$cacheControl->getFieldValue());
    }

    /**
     * @param string $nonce
     * @return string[] Nonce attribute as printed raw (Hyva) and via Escaper::escapeHtmlAttr() (SecureHtmlRenderer)
     */
    public function getNonceAttributes(string $nonce): array
    {
        $escapedNonce = strtr($nonce, ['+' => '&#x2B;', '/' => '&#x2F;', '=' => '&#x3D;']);

        return ['nonce="' . $nonce . '"', 'nonce="' . $escapedNonce . '"'];
    }

    public function containsNonce(string $body, string $nonce): bool
    {
        foreach ($this->getNonceAttributes($nonce) as $nonceAttribute) {
            if (str_contains($body, $nonceAttribute)) {
                return true;
            }
        }

        return false;
    }

    public function pullCachedNonce(HttpResponse $response): ?string
    {
        $header = $response->getHeader(self::CACHED_NONCE_HEADER);
        if (!$header) {
            return null;
        }

        $response->clearHeader(self::CACHED_NONCE_HEADER);
        $nonce = trim((string)$header->getFieldValue(), " \f\n\r\t\v\x00");
        if (!preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $nonce)) {
            return null;
        }

        return $nonce;
    }
}
