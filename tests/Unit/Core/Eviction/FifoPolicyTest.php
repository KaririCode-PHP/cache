<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Eviction;

use KaririCode\Cache\Core\Eviction\FifoPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FifoPolicyTest extends TestCase
{
    private FifoPolicy $fifo;

    protected function setUp(): void
    {
        $this->fifo = new FifoPolicy();
    }

    #[Test]
    public function evictFromEmptyReturnsEmpty(): void
    {
        $result = $this->fifo->evict();

        self::assertFalse($result->success);
        self::assertNull($result->evictedKey);
    }

    #[Test]
    public function insertionTracksCount(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('b');

        self::assertSame(2, $this->fifo->count());
    }

    #[Test]
    public function evictsOldestFirst(): void
    {
        $this->fifo->recordInsertion('first');
        $this->fifo->recordInsertion('second');
        $this->fifo->recordInsertion('third');

        $result = $this->fifo->evict();

        self::assertTrue($result->success);
        self::assertSame('first', $result->evictedKey);
        self::assertSame(2, $this->fifo->count());
    }

    #[Test]
    public function accessDoesNotAffectOrder(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('b');

        // Access 'a' — FIFO ignores access patterns
        $this->fifo->recordAccess('a');

        $result = $this->fifo->evict();

        self::assertSame('a', $result->evictedKey);
    }

    #[Test]
    public function removalUpdatesCount(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('b');
        $this->fifo->recordRemoval('a');

        self::assertSame(1, $this->fifo->count());
    }

    #[Test]
    public function evictSkipsRemovedKeys(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('b');
        $this->fifo->recordInsertion('c');
        $this->fifo->recordRemoval('a');

        $result = $this->fifo->evict();

        self::assertSame('b', $result->evictedKey);
    }

    #[Test]
    public function duplicateInsertionIsIdempotent(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('a');

        self::assertSame(1, $this->fifo->count());
    }

    #[Test]
    public function clearResetsState(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('b');
        $this->fifo->clear();

        self::assertSame(0, $this->fifo->count());
        self::assertFalse($this->fifo->evict()->success);
    }

    #[Test]
    public function fullEvictionCycle(): void
    {
        $this->fifo->recordInsertion('a');
        $this->fifo->recordInsertion('b');
        $this->fifo->recordInsertion('c');

        $evicted = [];

        for ($i = 0; $i < 3; ++$i) {
            $result = $this->fifo->evict();
            $evicted[] = $result->evictedKey;
        }

        self::assertSame(['a', 'b', 'c'], $evicted);
        self::assertSame(0, $this->fifo->count());
    }

    #[Test]
    public function nameReturnsFifo(): void
    {
        self::assertSame('fifo', $this->fifo->name());
    }
}
