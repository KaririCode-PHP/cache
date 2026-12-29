<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Integration\Core\Adapter;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ApcuAdapter;
use KaririCode\Cache\ValueObject\CacheEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Needs APCu enabled for the CLI (composer test passes -d apc.enable_cli=1).
 */
final class ApcuAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        if (!extension_loaded('apcu') || !apcu_enabled()) {
            self::markTestSkipped('APCu not enabled (run with -d apc.enable_cli=1)');
        }

        apcu_clear_cache();
    }

    #[Test]
    public function readWriteRemove(): void
    {
        $adapter = new ApcuAdapter('t1:');

        self::assertTrue($adapter->write('k', ['v' => 1]));
        self::assertSame(['v' => 1], $adapter->read('k'));
        self::assertTrue($adapter->remove('k'));
        self::assertTrue($adapter->remove('k'), 'idempotent');
        self::assertNull($adapter->read('k'));
    }

    #[Test]
    public function zeroTtlDeletesInsteadOfStoringForever(): void
    {
        $adapter = new ApcuAdapter('t2:');
        $adapter->write('k', 'v');

        self::assertTrue($adapter->write('k', 'v', 0));
        self::assertFalse($adapter->exists('k'));
    }

    #[Test]
    public function flushWithPrefixKeepsOtherPrefixes(): void
    {
        $mine = new ApcuAdapter('mine:');
        $other = new ApcuAdapter('other:');
        $mine->write('a', 1);
        $other->write('a', 2);

        $mine->flush();

        self::assertNull($mine->read('a'));
        self::assertSame(2, $other->read('a'));
    }

    #[Test]
    #[Group('security')]
    #[Group('fail-closed')]
    public function anEnvelopeWithoutItsPropertiesIsAMissAndIsDeleted(): void
    {
        $adapter = new ApcuAdapter('t4:');
        $payload = sprintf('O:%d:"%s":0:{}', strlen(CacheEntry::class), CacheEntry::class);
        $damaged = unserialize($payload, ['allowed_classes' => false]);
        apcu_store('t4:one', $damaged);
        apcu_store('t4:two', $damaged);
        $adapter->write('whole', 1);

        self::assertSame('default', (new Cache($adapter))->get('one', 'default'));
        self::assertFalse($adapter->exists('one'));
        self::assertSame(['two' => null, 'whole' => 1], $adapter->readMultiple(['two', 'whole']));
        self::assertFalse($adapter->exists('two'));
        self::assertSame(1, $adapter->stats()->hits);
        self::assertSame(2, $adapter->stats()->misses);
    }

    #[Test]
    public function batchAndStats(): void
    {
        $adapter = new ApcuAdapter('t3:');

        self::assertTrue($adapter->writeMultiple(['a' => 1, 'b' => 2]));
        self::assertSame(['a' => 1, 'b' => 2, 'c' => null], $adapter->readMultiple(['a', 'b', 'c']));
        self::assertSame(2, $adapter->stats()->hits);
        self::assertSame(1, $adapter->stats()->misses);
    }
}
