<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Eviction;

use KaririCode\Cache\Core\Eviction\LruPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LruPolicyTest extends TestCase
{
    private LruPolicy $lru;

    protected function setUp(): void
    {
        $this->lru = new LruPolicy();
    }

    #[Test]
    public function evictFromEmptyReturnsEmpty(): void
    {
        self::assertFalse($this->lru->evict()->success);
    }

    #[Test]
    public function evictsLeastRecentlyUsed(): void
    {
        $this->lru->recordInsertion('a');
        $this->lru->recordInsertion('b');
        $this->lru->recordInsertion('c');

        // 'a' is oldest (tail), evict it
        $result = $this->lru->evict();

        self::assertSame('a', $result->evictedKey);
    }

    #[Test]
    public function accessMovesToHead(): void
    {
        $this->lru->recordInsertion('a');
        $this->lru->recordInsertion('b');
        $this->lru->recordInsertion('c');

        // Access 'a' → moves to head, 'b' becomes tail
        $this->lru->recordAccess('a');

        $result = $this->lru->evict();

        self::assertSame('b', $result->evictedKey);
    }

    #[Test]
    public function reinsertionMovesToHead(): void
    {
        $this->lru->recordInsertion('a');
        $this->lru->recordInsertion('b');

        $this->lru->recordInsertion('a');

        $result = $this->lru->evict();

        self::assertSame('b', $result->evictedKey);
    }

    #[Test]
    public function removalUpdatesCount(): void
    {
        $this->lru->recordInsertion('a');
        $this->lru->recordInsertion('b');
        $this->lru->recordRemoval('a');

        self::assertSame(1, $this->lru->count());
    }

    #[Test]
    public function clearResetsState(): void
    {
        $this->lru->recordInsertion('a');
        $this->lru->clear();

        self::assertSame(0, $this->lru->count());
        self::assertFalse($this->lru->evict()->success);
    }

    #[Test]
    public function fullEvictionCycle(): void
    {
        $this->lru->recordInsertion('a');
        $this->lru->recordInsertion('b');
        $this->lru->recordInsertion('c');

        $evicted = [];

        for ($i = 0; $i < 3; ++$i) {
            $result = $this->lru->evict();
            $evicted[] = $result->evictedKey;
        }

        self::assertSame(['a', 'b', 'c'], $evicted);
    }

    #[Test]
    public function accessNonexistentKeyIsNoop(): void
    {
        $this->lru->recordAccess('nonexistent');

        self::assertSame(0, $this->lru->count());
    }

    #[Test]
    public function removeNonexistentKeyIsNoop(): void
    {
        $this->lru->recordRemoval('nonexistent');

        self::assertSame(0, $this->lru->count());
    }

    #[Test]
    public function nameReturnsLru(): void
    {
        self::assertSame('lru', $this->lru->name());
    }
}
