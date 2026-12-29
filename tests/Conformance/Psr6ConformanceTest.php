<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Conformance;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Integration\CacheItemPool;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheException;
use Psr\Cache\InvalidArgumentException;

/**
 * PSR-6 clauses for CacheItemPool.
 *
 * @see https://www.php-fig.org/psr/psr-6/
 */
#[Group('security')]
final class Psr6ConformanceTest extends TestCase
{
    private ArrayAdapter $adapter;
    private CacheItemPool $pool;

    protected function setUp(): void
    {
        $this->adapter = new ArrayAdapter();
        $this->pool = new CacheItemPool(new Cache($this->adapter));
    }

    #[Test]
    public function missThenSaveThenHit(): void
    {
        $item = $this->pool->getItem('k');
        self::assertFalse($item->isHit());
        self::assertNull($item->get());

        self::assertTrue($this->pool->save($item->set('v')));

        $again = $this->pool->getItem('k');
        self::assertTrue($again->isHit());
        self::assertSame('v', $again->get());
        self::assertTrue($this->pool->hasItem('k'));
    }

    #[Test]
    public function cachedNullIsAHit(): void
    {
        $this->pool->save($this->pool->getItem('n')->set(null));

        self::assertTrue($this->pool->getItem('n')->isHit());
    }

    #[Test]
    public function deferredItemsAreVisibleBeforeCommit(): void
    {
        $this->pool->saveDeferred($this->pool->getItem('d')->set('deferred'));

        self::assertTrue($this->pool->hasItem('d'));
        self::assertTrue($this->pool->getItem('d')->isHit());
        self::assertSame('deferred', $this->pool->getItem('d')->get());
        self::assertNull($this->adapter->read('d'), 'not persisted before commit');

        self::assertTrue($this->pool->commit());
        self::assertNotNull($this->adapter->read('d'));
    }

    #[Test]
    public function deferredItemsAreCommittedOnDestruction(): void
    {
        $pool = new CacheItemPool(new Cache($this->adapter));
        $pool->saveDeferred($pool->getItem('late')->set('v'));

        unset($pool);

        self::assertSame('v', (new CacheItemPool(new Cache($this->adapter)))->getItem('late')->get());
    }

    #[Test]
    public function expirationInThePastOrZeroDeletes(): void
    {
        $this->pool->save($this->pool->getItem('a')->set(1));
        $this->pool->save($this->pool->getItem('a')->set(1)->expiresAfter(0));
        self::assertFalse($this->pool->hasItem('a'));

        $this->pool->save($this->pool->getItem('b')->set(1)->expiresAt(new \DateTimeImmutable('-1 minute')));
        self::assertFalse($this->pool->hasItem('b'));
    }

    #[Test]
    public function expiresAfterIsHonoured(): void
    {
        $this->pool->save($this->pool->getItem('t')->set(1)->expiresAfter(1));

        self::assertTrue($this->pool->getItem('t')->isHit());
        usleep(2_100_000);
        self::assertFalse($this->pool->getItem('t')->isHit());
    }

    #[Test]
    public function batchAndClear(): void
    {
        $this->pool->save($this->pool->getItem('a')->set(1));

        $items = $this->pool->getItems(['a', 'b']);
        self::assertSame(['a', 'b'], array_keys(is_array($items) ? $items : iterator_to_array($items)));
        self::assertTrue($this->pool->deleteItems(['a', 'missing']));
        self::assertTrue($this->pool->deleteItem('missing'), 'deleting a missing item is not an error');

        $this->pool->saveDeferred($this->pool->getItem('d')->set(1));
        self::assertTrue($this->pool->clear());
        self::assertFalse($this->pool->hasItem('d'), 'clear() drops deferred items');
    }

    #[Test]
    #[Group('fail-closed')]
    public function illegalKeysRaiseThePsrInvalidArgumentException(): void
    {
        foreach (['', 'a:b', 'a{b', 'a@b'] as $key) {
            try {
                $this->pool->getItem($key);
                self::fail("key '{$key}' accepted");
            } catch (InvalidArgumentException $e) {
                self::assertInstanceOf(CacheException::class, $e);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->pool->getItems(['ok', 'bad:key']);
    }
}
