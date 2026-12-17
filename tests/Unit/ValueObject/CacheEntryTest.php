<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\ValueObject;

use KaririCode\Cache\ValueObject\CacheEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CacheEntryTest extends TestCase
{
    #[Test]
    public function constructionWithAllFields(): void
    {
        $entry = new CacheEntry(
            value: 'test',
            createdAt: 1000.0,
            expiresAt: 2000.0,
            delta: 0.5,
            tags: ['user', 'profile'],
        );

        self::assertSame('test', $entry->value);
        self::assertSame(1000.0, $entry->createdAt);
        self::assertSame(2000.0, $entry->expiresAt);
        self::assertSame(0.5, $entry->delta);
        self::assertSame(['user', 'profile'], $entry->tags);
    }

    #[Test]
    public function withTtlFactorySetsExpiry(): void
    {
        $before = microtime(true);
        $entry = CacheEntry::withTtl('value', 60, microtime(true));
        $after = microtime(true);

        self::assertSame('value', $entry->value);
        self::assertGreaterThanOrEqual($before, $entry->createdAt);
        self::assertLessThanOrEqual($after, $entry->createdAt);
        self::assertNotNull($entry->expiresAt);
        self::assertEqualsWithDelta($entry->createdAt + 60, $entry->expiresAt, 0.1);
    }

    #[Test]
    public function withTtlNullMeansNoExpiry(): void
    {
        $entry = CacheEntry::withTtl('value', null, microtime(true));

        self::assertNull($entry->expiresAt);
    }

    #[Test]
    public function isExpiredReturnsFalseForFreshEntry(): void
    {
        $entry = CacheEntry::withTtl('value', 3600, microtime(true));

        self::assertFalse($entry->isExpiredAt(microtime(true)));
    }

    #[Test]
    public function isExpiredReturnsTrueForPastExpiry(): void
    {
        $entry = new CacheEntry(
            value: 'value',
            createdAt: microtime(true) - 100,
            expiresAt: microtime(true) - 50,
        );

        self::assertTrue($entry->isExpiredAt(microtime(true)));
    }

    #[Test]
    public function isExpiredReturnsFalseWhenNoExpiry(): void
    {
        $entry = new CacheEntry(value: 'value', createdAt: microtime(true));

        self::assertFalse($entry->isExpiredAt(microtime(true)));
    }

    #[Test]
    public function ttlRemainingForFreshEntry(): void
    {
        $entry = CacheEntry::withTtl('value', 3600, microtime(true));

        self::assertNotNull($entry->secondsLeftAt(microtime(true)));
        self::assertGreaterThan(3599.0, $entry->secondsLeftAt(microtime(true)));
    }

    #[Test]
    public function ttlRemainingNullWhenNoExpiry(): void
    {
        $entry = CacheEntry::withTtl('value', null, microtime(true));

        self::assertNull($entry->secondsLeftAt(microtime(true)));
    }

    #[Test]
    public function ttlRemainingClampedToZeroWhenExpired(): void
    {
        $entry = new CacheEntry(
            value: 'value',
            createdAt: microtime(true) - 100,
            expiresAt: microtime(true) - 50,
        );

        self::assertSame(0.0, $entry->secondsLeftAt(microtime(true)));
    }

    #[Test]
    public function agePropertyHook(): void
    {
        $entry = new CacheEntry(
            value: 'value',
            createdAt: microtime(true) - 10.0,
        );

        self::assertGreaterThanOrEqual(10.0, $entry->ageAt(microtime(true)));
        self::assertLessThan(11.0, $entry->ageAt(microtime(true)));
    }

    #[Test]
    public function withTtlPreservesDeltaAndTags(): void
    {
        $entry = new CacheEntry(value: 'value', createdAt: microtime(true), expiresAt: microtime(true) + 60, delta: 0.25, tags: ['a', 'b']);

        self::assertSame(0.25, $entry->delta);
        self::assertSame(['a', 'b'], $entry->tags);
    }
}
