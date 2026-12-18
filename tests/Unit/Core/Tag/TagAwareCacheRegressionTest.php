<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Tag;

use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Tag\TagAwareCache;
use KaririCode\Cache\Exception\InvalidOptionException;
use KaririCode\Cache\Exception\ReservedPrefixException;
use KaririCode\Cache\ValueObject\TaggedEntry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Regressions for the 4.0.x tag implementation (ADR-012).
 */
final class TagAwareCacheRegressionTest extends TestCase
{
    #[Test]
    public function userArrayShapedLikeTheOldEnvelopeIsReturnedUntouched(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());
        $value = ['value' => 'x', 'tag_versions' => []];

        $cache->set('arr', $value);

        self::assertSame($value, $cache->get('arr'));
    }

    #[Test]
    public function losingTheTagVersionInvalidatesInsteadOfResurrecting(): void
    {
        $adapter = new ArrayAdapter();
        $cache = new TagAwareCache($adapter);
        $cache->setTagged('post:1', 'old', ['posts']);
        $cache->invalidateTags(['posts']);

        $adapter->remove('__tag_version:posts');   // evicted or flushed by the backend

        self::assertNull($cache->get('post:1'));
    }

    #[Test]
    public function invalidationDuringComputationWins(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());

        $cache->remember('report', static function () use ($cache): string {
            $cache->invalidateTags(['sales']);      // data changed while computing

            return 'stale-report';
        }, 60, ['sales']);

        self::assertNull($cache->get('report'), 'versions are captured before the factory runs');
    }

    #[Test]
    public function everyInvalidationWritesADistinctVersion(): void
    {
        $adapter = new ArrayAdapter();
        $cache = new TagAwareCache($adapter);
        $versions = [];

        for ($i = 0; $i < 20; ++$i) {
            $cache->invalidateTags(['t']);
            $versions[] = $adapter->read('__tag_version:t');
        }

        self::assertCount(20, array_unique($versions));
    }

    #[Test]
    public function cachedNullIsAHit(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());
        $cache->setTagged('n', null, ['t']);

        self::assertTrue($cache->has('n'));
        self::assertNull($cache->get('n', 'default'));

        $cache->invalidateTags(['t']);
        self::assertFalse($cache->has('n'));
        self::assertSame('default', $cache->get('n', 'default'));
    }

    #[Test]
    public function rememberStaleStoresOneEnvelopeWithoutSidecarKeys(): void
    {
        $adapter = new ArrayAdapter();
        $cache = new TagAwareCache($adapter);

        self::assertSame(1, $cache->rememberStale('s', static fn(): int => 1, 10, 60));
        self::assertInstanceOf(TaggedEntry::class, $adapter->read('s'));
        self::assertNull($adapter->read('s:__fresh'));
    }

    #[Test]
    public function invalidStaleWindowIsRejected(): void
    {
        $this->expectException(InvalidOptionException::class);

        (new TagAwareCache(new ArrayAdapter()))->rememberStale('s', static fn(): int => 1, 10, 5);
    }

    #[Test]
    public function reservedInternalPrefixIsRejected(): void
    {
        $this->expectException(ReservedPrefixException::class);
        $this->expectExceptionCode(ReservedPrefixException::CODE);

        (new TagAwareCache(new ArrayAdapter()))->set('__tag_version:x', 1);
    }

    #[Test]
    public function numericStringKeysInSetMultiple(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());

        self::assertTrue($cache->setMultiple(['1' => 'one']));
        self::assertSame('one', $cache->get('1'));
    }
}
