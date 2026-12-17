<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Eviction;

use KaririCode\Cache\Core\Eviction\NullEvictionPolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NullEvictionPolicyTest extends TestCase
{
    private NullEvictionPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new NullEvictionPolicy();
    }

    #[Test]
    public function evictAlwaysReturnsEmpty(): void
    {
        $this->policy->recordInsertion('a');

        $result = $this->policy->evict();

        self::assertFalse($result->success);
        self::assertNull($result->evictedKey);
    }

    #[Test]
    public function countTracksKeys(): void
    {
        $this->policy->recordInsertion('a');
        $this->policy->recordInsertion('b');

        self::assertSame(2, $this->policy->count());
    }

    #[Test]
    public function duplicateInsertionDoesNotInflateCount(): void
    {
        $this->policy->recordInsertion('a');
        $this->policy->recordInsertion('a');

        self::assertSame(1, $this->policy->count());
    }

    #[Test]
    public function removalDecrementsCount(): void
    {
        $this->policy->recordInsertion('a');
        $this->policy->recordRemoval('a');

        self::assertSame(0, $this->policy->count());
    }

    #[Test]
    public function removeNonexistentDoesNotGoNegative(): void
    {
        $this->policy->recordRemoval('nonexistent');

        self::assertSame(0, $this->policy->count());
    }

    #[Test]
    public function clearResetsState(): void
    {
        $this->policy->recordInsertion('a');
        $this->policy->clear();

        self::assertSame(0, $this->policy->count());
    }

    #[Test]
    public function nameReturnsNone(): void
    {
        self::assertSame('none', $this->policy->name());
    }
}
