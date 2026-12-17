<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Adapter;

use KaririCode\Cache\Core\Adapter\NullAdapter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NullAdapterTest extends TestCase
{
    private NullAdapter $adapter;

    protected function setUp(): void
    {
        $this->adapter = new NullAdapter();
    }

    #[Test]
    public function readAlwaysReturnsNull(): void
    {
        $this->adapter->write('key', 'value');

        self::assertNull($this->adapter->read('key'));
    }

    #[Test]
    public function writeAlwaysReturnsTrue(): void
    {
        self::assertTrue($this->adapter->write('key', 'value'));
    }

    #[Test]
    public function removeAlwaysReturnsTrue(): void
    {
        self::assertTrue($this->adapter->remove('key'));
    }

    #[Test]
    public function existsAlwaysReturnsFalse(): void
    {
        self::assertFalse($this->adapter->exists('key'));
    }

    #[Test]
    public function flushReturnsTrue(): void
    {
        self::assertTrue($this->adapter->flush());
    }

    #[Test]
    public function readMultipleReturnsNulls(): void
    {
        $results = $this->adapter->readMultiple(['a', 'b', 'c']);

        self::assertSame(['a' => null, 'b' => null, 'c' => null], $results);
    }

    #[Test]
    public function statsReturnsZeroCounters(): void
    {
        $stats = $this->adapter->stats();

        self::assertSame(0, $stats->hits);
        self::assertSame(0, $stats->misses);
        self::assertSame('null', $stats->adapterName);
    }

    #[Test]
    public function isAvailableReturnsTrue(): void
    {
        self::assertTrue($this->adapter->isAvailable());
    }

    #[Test]
    public function nameReturnsNull(): void
    {
        self::assertSame('null', $this->adapter->name());
    }
}
