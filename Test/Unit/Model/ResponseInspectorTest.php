<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegenerator\Test\Unit\Model;

use Magento\Framework\App\Response\Http as HttpResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Yireo\PageCacheCspNonceRegenerator\Model\ResponseInspector;

class ResponseInspectorTest extends TestCase
{
    public function testResponseWithoutContentTypeIsHtml(): void
    {
        $this->assertTrue((new ResponseInspector())->isHtml($this->createResponse()));
    }

    #[DataProvider('getContentTypes')]
    public function testIsHtml(string $contentType, bool $expected): void
    {
        $response = $this->createResponse();
        $response->setHeader('Content-Type', $contentType);

        $this->assertSame($expected, (new ResponseInspector())->isHtml($response));
    }

    public static function getContentTypes(): array
    {
        return [
            'html' => ['text/html', true],
            'html with charset' => ['text/html; charset=UTF-8', true],
            'uppercase html' => ['TEXT/HTML', true],
            'json' => ['application/json', false],
            'plain text' => ['text/plain', false],
        ];
    }

    public function testResponseWithoutCacheControlIsNotPubliclyCacheable(): void
    {
        $this->assertFalse((new ResponseInspector())->isPubliclyCacheable($this->createResponse()));
    }

    #[DataProvider('getCacheControlValues')]
    public function testIsPubliclyCacheable(string $cacheControl, bool $expected): void
    {
        $response = $this->createResponse();
        $response->setHeader('Cache-Control', $cacheControl);

        $this->assertSame($expected, (new ResponseInspector())->isPubliclyCacheable($response));
    }

    public static function getCacheControlValues(): array
    {
        return [
            'public with s-maxage' => ['public, max-age=86400, s-maxage=86400', true],
            'private' => ['private, max-age=86400', false],
            'public without s-maxage' => ['public, max-age=0', false],
            'no-store' => ['no-store, no-cache, must-revalidate, max-age=0', false],
        ];
    }

    public function testPullCachedNonceWithoutHeaderReturnsNull(): void
    {
        $this->assertNull((new ResponseInspector())->pullCachedNonce($this->createResponse()));
    }

    public function testPullCachedNonceReturnsNonceAndRemovesHeader(): void
    {
        $response = $this->createResponse();
        $response->setHeader(ResponseInspector::CACHED_NONCE_HEADER, ' bm9uY2U= ');

        $this->assertSame('bm9uY2U=', (new ResponseInspector())->pullCachedNonce($response));
        $this->assertFalse($response->getHeader(ResponseInspector::CACHED_NONCE_HEADER));
    }

    #[DataProvider('getInvalidNonces')]
    public function testPullCachedNonceRejectsInvalidNonce(string $nonce): void
    {
        $response = $this->createResponse();
        $response->setHeader(ResponseInspector::CACHED_NONCE_HEADER, $nonce);

        $this->assertNull((new ResponseInspector())->pullCachedNonce($response));
        $this->assertFalse($response->getHeader(ResponseInspector::CACHED_NONCE_HEADER));
    }

    public static function getInvalidNonces(): array
    {
        return [
            'attribute injection' => ['x" onload="evil()'],
            'too much padding' => ['abc==='],
            'empty' => [''],
        ];
    }

    public function testGetNonceAttributesReturnsRawAndEscapedForm(): void
    {
        $this->assertSame(
            ['nonce="ab+c/d="', 'nonce="ab&#x2B;c&#x2F;d&#x3D;"'],
            (new ResponseInspector())->getNonceAttributes('ab+c/d=')
        );
    }

    public function testContainsNonce(): void
    {
        $responseInspector = new ResponseInspector();

        $this->assertTrue($responseInspector->containsNonce('<script nonce="abc="></script>', 'abc='));
        $this->assertTrue($responseInspector->containsNonce('<script nonce="abc&#x3D;"></script>', 'abc='));
        $this->assertFalse($responseInspector->containsNonce('<script nonce="abc"></script>', 'abc='));
    }

    private function createResponse(): HttpResponse
    {
        return (new ReflectionClass(HttpResponse::class))->newInstanceWithoutConstructor();
    }
}
