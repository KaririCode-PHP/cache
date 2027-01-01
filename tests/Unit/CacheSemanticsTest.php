<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Contract\Cache as CacheContract;
use KaririCode\Cache\Contract\CacheAdapter;
use KaririCode\Cache\Contract\StampedePrevention;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Eviction\LruPolicy;
use KaririCode\Cache\Core\Eviction\SievePolicy;
use KaririCode\Cache\Core\Layered\LayeredCache;
use KaririCode\Cache\Core\Stampede\LockingPrevention;
use KaririCode\Cache\Core\Stampede\NullPrevention;
use KaririCode\Cache\Core\Stampede\XFetchPrevention;
use KaririCode\Cache\Core\Tag\TagAwareCache;
use KaririCode\Cache\Exception\InvalidOptionException;
use KaririCode\Cache\Tests\Fixture\FrozenClock;
use KaririCode\Cache\Tests\Fixture\RecordingEventListener;
use KaririCode\Cache\ValueObject\CacheEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * TTL, capacity, envelope and stampede semantics (ADR-009, ADR-010).
 */
final class CacheSemanticsTest extends TestCase
{
    #[Test]
    public function zeroOrNegativeTtlDeletesTheEntry(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $cache->set('k', 'v');

        self::assertTrue($cache->set('k', 'new', 0));
        self::assertFalse($cache->has('k'));

        $cache->set('k', 'v');
        self::assertTrue($cache->set('k', 'new', -10));
        self::assertNull($cache->get('k'));
    }

    #[Test]
    public function rememberWithNonPositiveTtlComputesWithoutStoring(): void
    {
        $cache = new Cache(new ArrayAdapter());

        self::assertSame(7, $cache->remember('k', static fn(): int => 7, 0));
        self::assertFalse($cache->has('k'));
    }

    #[Test]
    public function maxItemsZeroMeansUnbounded(): void
    {
        $cache = new Cache(new ArrayAdapter(maxItems: 0), new SievePolicy(capacity: 0));

        for ($i = 0; $i < 50; ++$i) {
            $cache->set("k{$i}", $i);
        }

        self::assertSame(0, $cache->get('k0'));
        self::assertSame(49, $cache->get('k49'));
    }

    #[Test]
    public function negativeCapacityIsRejected(): void
    {
        $this->expectException(InvalidOptionException::class);

        new SievePolicy(capacity: -1);
    }

    #[Test]
    public function capacityIsEnforcedThroughThePolicyAndReported(): void
    {
        $listener = new RecordingEventListener();
        $cache = new Cache(new ArrayAdapter(), evictionPolicy: new LruPolicy(capacity: 2), eventListener: $listener);

        $cache->set('a', 1);
        $cache->set('b', 2);
        $cache->get('a');
        $cache->set('c', 3);

        self::assertFalse($cache->has('b'));
        self::assertTrue($cache->has('a'));
        self::assertContains('evict:b', $listener->events);
    }

    #[Test]
    public function expiredEntriesStopOccupyingTrackedCapacity(): void
    {
        $adapter = new ArrayAdapter();
        $cache = new Cache($adapter, evictionPolicy: new LruPolicy(capacity: 2));
        $cache->set('a', 1);
        $cache->set('b', 2);
        $adapter->remove('a');          // expired or evicted by the backend

        self::assertNull($cache->get('a'));
        $cache->set('c', 3);            // must not evict b: a was dropped on the miss

        self::assertTrue($cache->has('b'));
        self::assertTrue($cache->has('c'));
    }

    #[Test]
    public function envelopeDistinguishesCachedNullFromMiss(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $cache->set('n', null);

        self::assertNull($cache->get('n', 'default'));
        self::assertSame('default', $cache->get('missing', 'default'));
    }

    #[Test]
    public function envelopeIsWhatTheBackendStores(): void
    {
        $adapter = new ArrayAdapter();
        (new Cache($adapter))->remember('k', static function (): string {
            usleep(2000);

            return 'v';
        }, 60);

        $stored = $adapter->read('k');
        self::assertInstanceOf(CacheEntry::class, $stored);
        self::assertGreaterThan(0.0, $stored->delta, 'recompute cost measured with hrtime');
        self::assertNotNull($stored->expiresAt);
    }

    #[Test]
    public function xFetchDecisionUsesMetadataWrittenByAnotherInstance(): void
    {
        // Two Cache instances over one backend stand for two PHP workers.
        $shared = new ArrayAdapter();
        $writer = new Cache($shared);
        $reader = new Cache($shared, stampedePrevention: new XFetchPrevention(beta: 1.0));

        $shared->write('k', new CacheEntry('stale', microtime(true) - 10, microtime(true) + 0.001, 30.0), 60);

        $recomputed = 0;
        for ($i = 0; $i < 20; ++$i) {
            $reader->remember('k', static function () use (&$recomputed): string {
                ++$recomputed;

                return 'fresh';
            }, 60);
        }

        // gap 1 ms, delta 30 s: P(recompute) ≈ 1 on the first call.
        self::assertGreaterThanOrEqual(1, $recomputed);
        self::assertSame('fresh', $writer->get('k'));
    }

    #[Test]
    public function rememberStaleServesStoredValueWhileLockedByAnotherCaller(): void
    {
        $shared = new ArrayAdapter();
        $locking = new LockingPrevention(lockDuration: 30.0);
        $cache = new Cache($shared, stampedePrevention: $locking);

        $shared->write('k', new CacheEntry('stale', microtime(true) - 10, microtime(true) - 1, 0.1), 60);
        $locking->tryLock('k', microtime(true));    // another caller is recomputing

        self::assertSame('stale', $cache->rememberStale('k', static fn(): string => 'fresh', 1, 60));
    }

    /** @return iterable<string, array{\Closure(CacheAdapter, StampedePrevention, ClockInterface): CacheContract}> */
    public static function cachesWithAStampedeStrategy(): iterable
    {
        yield 'Cache' => [static fn(CacheAdapter $adapter, StampedePrevention $strategy, ClockInterface $clock): CacheContract => new Cache($adapter, stampedePrevention: $strategy, clock: $clock)];
        yield 'LayeredCache' => [static fn(CacheAdapter $adapter, StampedePrevention $strategy, ClockInterface $clock): CacheContract => (new LayeredCache($strategy, $clock))->addLayer($adapter)];
        yield 'TagAwareCache' => [static fn(CacheAdapter $adapter, StampedePrevention $strategy, ClockInterface $clock): CacheContract => new TagAwareCache($adapter, stampedePrevention: $strategy, clock: $clock)];
    }

    /** @param \Closure(CacheAdapter, StampedePrevention, ClockInterface): CacheContract $create */
    #[Test]
    #[DataProvider('cachesWithAStampedeStrategy')]
    public function theLockOfAKeyIsReleasedOnceTheNewValueIsStored(\Closure $create): void
    {
        $clock = new FrozenClock();
        $cache = $create(new ArrayAdapter(clock: $clock), new LockingPrevention(lockDuration: 30.0), $clock);
        $count = 0;
        $refresh = static function () use (&$count): int {
            return ++$count;
        };

        $seen = [];

        for ($second = 0; $second < 9; $second += 3) {
            $seen[] = $cache->rememberStale('k', $refresh, 2, 600);
            $clock->advance(3);
        }

        self::assertSame([1, 2, 3], $seen, 'fresh for 2 s: each call after 3 s refreshes, within the 30 s of the lock');
    }

    #[Test]
    public function aRefreshThatFailsKeepsTheLock(): void
    {
        $clock = new FrozenClock();
        $cache = new Cache(new ArrayAdapter(clock: $clock), stampedePrevention: new LockingPrevention(lockDuration: 30.0), clock: $clock);
        $cache->rememberStale('k', static fn(): string => 'stored', 2, 600);
        $clock->advance(3);

        try {
            $cache->rememberStale('k', static fn(): never => throw new \RuntimeException('the source is down'), 2, 600);
            self::fail('the failure reaches the caller');
        } catch (\RuntimeException $failure) {
            self::assertSame('the source is down', $failure->getMessage());
        }

        self::assertSame('stored', $cache->rememberStale('k', static fn(): string => 'new', 2, 600), 'held for lockDuration');
        $clock->advance(30);
        self::assertSame('new', $cache->rememberStale('k', static fn(): string => 'new', 2, 600));
    }

    #[Test]
    public function rememberStaleRejectsAnInvalidWindow(): void
    {
        $cache = new Cache(new ArrayAdapter());

        $this->expectException(InvalidOptionException::class);
        $cache->rememberStale('k', static fn(): int => 1, freshTtl: 60, staleTtl: 10);
    }

    #[Test]
    public function eventsForEveryOutcome(): void
    {
        $listener = new RecordingEventListener();
        $cache = new Cache(new ArrayAdapter(), stampedePrevention: new NullPrevention(), eventListener: $listener);

        $cache->get('k');
        $cache->set('k', 1);
        $cache->get('k');
        $cache->delete('k');

        self::assertSame(['miss:k', 'write:k', 'hit:k', 'delete:k'], $listener->events);
    }

    #[Test]
    public function deleteIsIdempotent(): void
    {
        $cache = new Cache(new ArrayAdapter());

        self::assertTrue($cache->delete('never-set'));
        self::assertTrue($cache->deleteMultiple(['x', 'y']));
    }

    #[Test]
    public function setMultipleCastsNumericStringKeys(): void
    {
        $cache = new Cache(new ArrayAdapter());

        self::assertTrue($cache->setMultiple(['1' => 'one', '2' => 'two']));
        self::assertSame('two', $cache->get('2'));
    }
}
