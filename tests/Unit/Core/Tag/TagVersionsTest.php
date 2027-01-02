<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Tag;

use KaririCode\Cache\Contract\StampedePrevention;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Tag\TagAwareCache;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Tag versions are shared by every entry of a tag, come from the injected
 * engine, and only entries with a logical expiry are recomputed early.
 */
final class TagVersionsTest extends TestCase
{
    #[Test]
    public function anInvalidationDuringAForcedRefreshWins(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());
        $cache->setTagged('k', 'old', ['t']);
        $value = $cache->refreshTagged('k', static function () use ($cache): string {
            $cache->invalidateTags(['t']);

            return 'stale';
        }, ['t']);
        self::assertSame('stale', $value);
        self::assertFalse($cache->has('k'));

        self::assertSame('fresh', $cache->refreshTagged('k', static fn(): string => 'fresh', ['t'], 60));
        self::assertSame('fresh', $cache->get('k'));
        self::assertSame(42, $cache->refreshTagged('k', static fn(): int => 42, ['t'], 0));
        self::assertFalse($cache->has('k'));
    }

    #[Test]
    public function entriesSharingATagStayValidUntilItIsInvalidated(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());
        $cache->setTagged('a', 1, ['t']);
        $cache->setTagged('b', 2, ['t']);

        self::assertSame([1, 2], [$cache->get('a'), $cache->get('b')]);

        $cache->invalidateTags(['t']);

        self::assertSame([null, null], [$cache->get('a'), $cache->get('b')]);
    }

    #[Test]
    public function tagVersionsComeFromTheInjectedEngine(): void
    {
        $adapter = new ArrayAdapter();

        (new TagAwareCache($adapter, randomizer: new Randomizer(new Mt19937(11))))->setTagged('k', 1, ['t']);

        self::assertSame((new Randomizer(new Mt19937(11)))->getInt(1, PHP_INT_MAX), $adapter->read('__tag_version:t'));
    }

    #[Test]
    public function onlyEntriesWithALogicalExpiryAreRecomputedEarly(): void
    {
        $always = new class implements StampedePrevention {
            public function shouldRecompute(string $key, float $currentTime, float $expiryTime, float $delta): bool
            {
                return true;
            }

            public function name(): string
            {
                return 'always';
            }
        };
        $cache = new TagAwareCache(new ArrayAdapter(), stampedePrevention: $always);
        $calls = 0;
        $factory = static function () use (&$calls): int {
            return ++$calls;
        };

        $cache->remember('ttl', $factory, 60, ['t']);
        $cache->remember('ttl', $factory, 60, ['t']);
        self::assertSame(2, $calls, 'an entry with a logical expiry is offered for recomputation');

        $calls = 0;
        $cache->remember('forever', $factory, null, ['t']);
        $cache->remember('forever', $factory, null, ['t']);
        self::assertSame(1, $calls, 'an entry without expiry is never recomputed early');
    }

    #[Test]
    public function rememberStaleServesAFreshEntryWithoutRecomputing(): void
    {
        $cache = new TagAwareCache(new ArrayAdapter());
        $calls = 0;
        $factory = static function () use (&$calls): int {
            return ++$calls;
        };

        $cache->rememberStale('k', $factory, 60, 600);

        self::assertSame(1, $cache->rememberStale('k', $factory, 60, 600));
        self::assertSame(1, $calls);
    }
}
