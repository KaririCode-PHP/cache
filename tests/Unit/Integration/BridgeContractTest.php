<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Integration;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Integration\CacheItem;
use KaririCode\Cache\Integration\CacheItemPool;
use KaririCode\Cache\Integration\SimpleCache;
use KaririCode\Cache\Tests\Fixture\FlakyAdapter;
use KaririCode\Cache\Tests\Fixture\FrozenClock;
use KaririCode\Cache\Tests\Fixture\TtlRecordingAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The PSR bridges apply the PSR key rules on every operation (":" is
 * reserved by PSR but allowed by the native API), convert TTLs exactly and
 * keep PSR-6's deferred-item contract.
 */
final class BridgeContractTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(SimpleCache): mixed}>
     */
    public static function psr16Operations(): iterable
    {
        yield 'get' => [static fn(SimpleCache $b): mixed => $b->get('a:b')];
        yield 'set' => [static fn(SimpleCache $b): mixed => $b->set('a:b', 1)];
        yield 'delete' => [static fn(SimpleCache $b): mixed => $b->delete('a:b')];
        yield 'has' => [static fn(SimpleCache $b): mixed => $b->has('a:b')];
        yield 'getMultiple' => [static fn(SimpleCache $b): mixed => [...$b->getMultiple(['ok', 'a:b'])]];
        yield 'setMultiple' => [static fn(SimpleCache $b): mixed => $b->setMultiple(['ok' => 1, 'a:b' => 2])];
        yield 'deleteMultiple' => [static fn(SimpleCache $b): mixed => $b->deleteMultiple(['ok', 'a:b'])];
    }

    /**
     * @param \Closure(SimpleCache): mixed $operation
     */
    #[DataProvider('psr16Operations')]
    #[Group('security')]
    #[Test]
    #[Group('fail-closed')]
    public function psr16AppliesThePsrKeyRulesOnEveryOperation(\Closure $operation): void
    {
        $this->expectException(\Psr\SimpleCache\InvalidArgumentException::class);

        $operation(new SimpleCache(new Cache(new ArrayAdapter())));
    }

    #[Test]
    public function psr16ConvertsADateIntervalToSeconds(): void
    {
        $adapter = new TtlRecordingAdapter();
        $bridge = new SimpleCache(new Cache($adapter), clock: new FrozenClock());

        $bridge->set('k', 1, new \DateInterval('PT90S'));

        self::assertSame([90], $adapter->ttlsFor('k'));
    }

    /**
     * @return iterable<string, array{\Closure(CacheItemPool): mixed}>
     */
    public static function psr6Operations(): iterable
    {
        yield 'getItem' => [static fn(CacheItemPool $p): mixed => $p->getItem('a:b')];
        yield 'getItems' => [static fn(CacheItemPool $p): mixed => [...$p->getItems(['ok', 'a:b'])]];
        yield 'hasItem' => [static fn(CacheItemPool $p): mixed => $p->hasItem('a:b')];
        yield 'deleteItem' => [static fn(CacheItemPool $p): mixed => $p->deleteItem('a:b')];
        yield 'deleteItems' => [static fn(CacheItemPool $p): mixed => $p->deleteItems(['ok', 'a:b'])];
        yield 'save' => [static fn(CacheItemPool $p): mixed => $p->save(new CacheItem('a:b', 1))];
    }

    /**
     * @param \Closure(CacheItemPool): mixed $operation
     */
    #[DataProvider('psr6Operations')]
    #[Group('security')]
    #[Test]
    #[Group('fail-closed')]
    public function psr6AppliesThePsrKeyRulesOnEveryOperation(\Closure $operation): void
    {
        $this->expectException(\Psr\Cache\InvalidArgumentException::class);

        $operation(new CacheItemPool(new Cache(new ArrayAdapter())));
    }

    #[Test]
    public function psr6CachedNullIsAHitAndAbsenceIsAMiss(): void
    {
        $pool = new CacheItemPool(new Cache(new ArrayAdapter()));
        $pool->save($pool->getItem('n')->set(null));
        $pool->save($pool->getItem('v')->set('value'));

        self::assertTrue($pool->getItem('n')->isHit());
        self::assertNull($pool->getItem('n')->get());
        self::assertTrue($pool->getItem('v')->isHit());
        self::assertFalse($pool->getItem('missing')->isHit());
        self::assertFalse((new CacheItem('fresh'))->isHit());
    }

    #[Test]
    public function deferredItemsAreHitsUntilTheyExpire(): void
    {
        $clock = new FrozenClock();
        $pool = new CacheItemPool(new Cache(new ArrayAdapter(clock: $clock), clock: $clock), clock: $clock);

        self::assertTrue($pool->saveDeferred($pool->getItem('d')->set(1)->expiresAfter(10)));
        self::assertTrue($pool->getItem('d')->isHit());
        $clock->advance(11);
        self::assertFalse($pool->getItem('d')->isHit());
    }

    #[Test]
    public function commitReportsAPartialFailureAndKeepsTheRest(): void
    {
        foreach ([['fail-a', 'ok-a'], ['ok-b', 'fail-b']] as [$first, $second]) {
            $cache = new Cache(new FlakyAdapter());
            $pool = new CacheItemPool($cache);
            $pool->saveDeferred($pool->getItem($first)->set(1));
            $pool->saveDeferred($pool->getItem($second)->set(2));

            self::assertFalse($pool->commit());
            self::assertTrue($cache->has(str_starts_with($first, 'ok') ? $first : $second));
        }
    }

    #[Test]
    public function deferredItemsAreCommittedWhenThePoolIsDestroyed(): void
    {
        $cache = new Cache(new ArrayAdapter());
        $pool = new CacheItemPool($cache);
        $pool->saveDeferred($pool->getItem('x')->set(1));

        unset($pool);

        self::assertTrue($cache->has('x'));
    }
}
