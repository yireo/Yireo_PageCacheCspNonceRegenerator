<?php declare(strict_types=1);

namespace Yireo\PageCacheCspNonceRegenerator\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use stdClass;
use Yireo\PageCacheCspNonceRegenerator\Model\CacheHitRegistry;

class CacheHitRegistryTest extends TestCase
{
    public function testMarkedResponseIsHit(): void
    {
        $registry = new CacheHitRegistry();
        $response = new stdClass();

        $registry->markAsHit($response);

        $this->assertTrue($registry->isHit($response));
    }

    public function testUnmarkedResponseIsNoHit(): void
    {
        $this->assertFalse((new CacheHitRegistry())->isHit(new stdClass()));
    }

    public function testResponsesAreTrackedIndependently(): void
    {
        $registry = new CacheHitRegistry();
        $hit = new stdClass();
        $miss = new stdClass();

        $registry->markAsHit($hit);

        $this->assertTrue($registry->isHit($hit));
        $this->assertFalse($registry->isHit($miss));
    }

    public function testResponseIsReleasedWhenItIsGone(): void
    {
        $registry = new CacheHitRegistry();
        $response = new stdClass();
        $registry->markAsHit($response);
        $responses = (new ReflectionProperty(CacheHitRegistry::class, 'responses'))->getValue($registry);
        $this->assertCount(1, $responses);

        unset($response);

        $this->assertCount(0, $responses);
    }
}
