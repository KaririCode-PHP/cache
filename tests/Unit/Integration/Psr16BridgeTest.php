<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Integration;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Integration\Psr16Bridge;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class Psr16BridgeTest extends TestCase
{
    private Psr16Bridge $bridge;
    private Cache $cache;

    protected function setUp(): void
    {
        $this->cache = new Cache(new ArrayAdapter(maxItems: 100));
        $this->bridge = new Psr16Bridge($this->cache);
    }

    #[Test]
    public function getAndSet(): void
    {
        $this->bridge->set('key', 'value');

        self::assertSame('value', $this->bridge->get('key'));
    }

    #[Test]
    public function getReturnsDefaultOnMiss(): void
    {
        self::assertSame('fallback', $this->bridge->get('missing', 'fallback'));
    }

    #[Test]
    public function deleteRemovesTheEntry(): void
    {
        $this->bridge->set('key', 'value');
        $this->bridge->delete('key');

        self::assertNull($this->bridge->get('key'));
    }

    #[Test]
    public function hasTellsAStoredKeyFromAMissingOne(): void
    {
        $this->bridge->set('key', 'value');

        self::assertTrue($this->bridge->has('key'));
        self::assertFalse($this->bridge->has('missing'));
    }

    #[Test]
    public function clearRemovesEveryEntry(): void
    {
        $this->bridge->set('a', 1);
        $this->bridge->set('b', 2);
        $this->bridge->clear();

        self::assertFalse($this->bridge->has('a'));
        self::assertFalse($this->bridge->has('b'));
    }

    #[Test]
    public function getMultiple(): void
    {
        $this->bridge->set('x', 10);
        $this->bridge->set('y', 20);

        $results = $this->bridge->getMultiple(['x', 'y', 'z'], 0);

        self::assertSame(10, $results['x']);
        self::assertSame(20, $results['y']);
        self::assertSame(0, $results['z']);
    }

    #[Test]
    public function setMultiple(): void
    {
        $this->bridge->setMultiple(['a' => 1, 'b' => 2]);

        self::assertSame(1, $this->bridge->get('a'));
        self::assertSame(2, $this->bridge->get('b'));
    }

    #[Test]
    public function deleteMultiple(): void
    {
        $this->bridge->set('a', 1);
        $this->bridge->set('b', 2);
        $this->bridge->deleteMultiple(['a', 'b']);

        self::assertNull($this->bridge->get('a'));
    }

    #[Test]
    public function setWithDateInterval(): void
    {
        $this->bridge->set('key', 'value', new \DateInterval('PT3600S'));

        self::assertSame('value', $this->bridge->get('key'));
    }

    #[Test]
    public function unwrapReturnsOriginalCache(): void
    {
        self::assertSame($this->cache, $this->bridge->unwrap());
    }
}
