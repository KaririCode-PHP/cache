<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Adapter;

use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArrayAdapterTest extends TestCase
{
    private ArrayAdapter $adapter;

    protected function setUp(): void
    {
        $this->adapter = new ArrayAdapter(maxItems: 5);
    }

    #[Test]
    public function writeAndRead(): void
    {
        $this->adapter->write('key1', 'value1');

        self::assertSame('value1', $this->adapter->read('key1'));
    }

    #[Test]
    public function readMissReturnsNull(): void
    {
        self::assertNull($this->adapter->read('nonexistent'));
    }

    #[Test]
    public function writeWithTtlExpiresEntry(): void
    {
        $this->adapter->write('key1', 'value1', 1);

        self::assertSame('value1', $this->adapter->read('key1'));

        usleep(1_100_000); // 1.1 seconds

        self::assertNull($this->adapter->read('key1'));
    }

    #[Test]
    public function removeDeletesEntry(): void
    {
        $this->adapter->write('key1', 'value1');

        self::assertTrue($this->adapter->remove('key1'));
        self::assertNull($this->adapter->read('key1'));
    }

    #[Test]
    public function removeNonexistentIsIdempotent(): void
    {
        self::assertTrue($this->adapter->remove('nonexistent'), 'remove() is idempotent (PSR-16 delete semantics)');
    }

    #[Test]
    public function existsReturnsCorrectState(): void
    {
        $this->adapter->write('key1', 'value1');

        self::assertTrue($this->adapter->exists('key1'));
        self::assertFalse($this->adapter->exists('nonexistent'));
    }

    #[Test]
    public function existsReturnsFalseForExpiredEntry(): void
    {
        $this->adapter->write('key1', 'value1', 1);

        usleep(1_100_000);

        self::assertFalse($this->adapter->exists('key1'));
    }

    #[Test]
    public function flushClearsAllEntries(): void
    {
        $this->adapter->write('key1', 'value1');
        $this->adapter->write('key2', 'value2');
        $this->adapter->flush();

        self::assertNull($this->adapter->read('key1'));
        self::assertNull($this->adapter->read('key2'));
    }

    #[Test]
    public function fifoOverflowWhenAtCapacity(): void
    {
        // Fill to capacity (5)
        for ($i = 1; $i <= 5; ++$i) {
            $this->adapter->write("key{$i}", "value{$i}");
        }

        // Write 6th entry — triggers FIFO overflow (drops oldest = key1)
        $this->adapter->write('key6', 'value6');

        self::assertSame('value6', $this->adapter->read('key6'));
        self::assertNull($this->adapter->read('key1'));
    }

    #[Test]
    public function updateExistingKeyDoesNotTriggerOverflow(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->adapter->write("key{$i}", "value{$i}");
        }

        // Update existing key — should NOT trigger overflow
        $this->adapter->write('key3', 'updated');

        self::assertSame('updated', $this->adapter->read('key3'));
        // All other keys should still be present
        self::assertSame('value1', $this->adapter->read('key1'));
        self::assertSame('value5', $this->adapter->read('key5'));
    }

    #[Test]
    public function readMultipleReturnsMixedResults(): void
    {
        $this->adapter->write('a', 1);
        $this->adapter->write('b', 2);

        $results = $this->adapter->readMultiple(['a', 'b', 'c']);

        self::assertSame(1, $results['a']);
        self::assertSame(2, $results['b']);
        self::assertNull($results['c']);
    }

    #[Test]
    public function writeMultipleStoresAllEntries(): void
    {
        $this->adapter->writeMultiple(['x' => 10, 'y' => 20], 60);

        self::assertSame(10, $this->adapter->read('x'));
        self::assertSame(20, $this->adapter->read('y'));
    }

    #[Test]
    public function statsReflectOperations(): void
    {
        $this->adapter->write('a', 1);
        $this->adapter->read('a'); // hit
        $this->adapter->read('b'); // miss

        $stats = $this->adapter->stats();

        self::assertSame(1, $stats->hits);
        self::assertSame(1, $stats->misses);
        self::assertSame(1, $stats->writes);
        self::assertSame('array', $stats->adapterName);
    }

    #[Test]
    public function pruneRemovesExpiredEntries(): void
    {
        $this->adapter->write('fresh', 'value', 3600);
        $this->adapter->write('expired', 'value', 1);

        usleep(1_100_000);

        $pruned = $this->adapter->prune();

        self::assertSame(1, $pruned);
        self::assertNull($this->adapter->read('expired'));
        self::assertSame('value', $this->adapter->read('fresh'));
    }

    #[Test]
    public function nameReturnsArray(): void
    {
        self::assertSame('array', $this->adapter->name());
    }

    #[Test]
    public function isAvailableAlwaysTrue(): void
    {
        self::assertTrue($this->adapter->isAvailable());
    }
}
