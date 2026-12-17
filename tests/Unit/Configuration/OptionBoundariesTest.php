<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Configuration;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Configuration\FilesystemOptions;
use KaririCode\Cache\Configuration\RedisConnection;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Compression\ZlibCompressor;
use KaririCode\Cache\Core\Eviction\FifoPolicy;
use KaririCode\Cache\Core\Eviction\LfuPolicy;
use KaririCode\Cache\Core\Eviction\LruPolicy;
use KaririCode\Cache\Core\Eviction\SievePolicy;
use KaririCode\Cache\Core\Scope\ScopedCache;
use KaririCode\Cache\Core\Stampede\NullPrevention;
use KaririCode\Cache\Core\Stampede\XFetchPrevention;
use KaririCode\Cache\Exception\BackendException;
use KaririCode\Cache\Exception\ConfigurationException;
use KaririCode\Cache\ValueObject\CacheEntry;
use KaririCode\Cache\ValueObject\TaggedEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Documented defaults, and the exact edges of every option range: the last
 * accepted value and the first rejected one.
 */
final class OptionBoundariesTest extends TestCase
{
    #[Test]
    public function filesystemOptionDefaults(): void
    {
        $options = new FilesystemOptions();

        self::assertSame(
            [0o755, 0o644, 2, 1, 1000],
            [$options->directoryPermissions, $options->filePermissions, $options->shardingLevels, $options->gcProbability, $options->gcDivisor],
        );
    }

    #[Test]
    public function filesystemOptionEdgesAreAccepted(): void
    {
        $low = new FilesystemOptions(directoryPermissions: 0, filePermissions: 0, shardingLevels: 0, gcProbability: 0, gcDivisor: 1);
        $high = new FilesystemOptions(directoryPermissions: 0o7777, filePermissions: 0o7777, shardingLevels: 8);

        self::assertSame([0, 0, 0, 1], [$low->directoryPermissions, $low->filePermissions, $low->shardingLevels, $low->gcDivisor]);
        self::assertSame([0o7777, 0o7777, 8], [$high->directoryPermissions, $high->filePermissions, $high->shardingLevels]);
    }

    #[Test]
    public function redisConnectionDefaultsAndEdges(): void
    {
        $default = new RedisConnection();
        $low = new RedisConnection(port: 0, timeout: 0.0, readTimeout: 0.0);
        $high = new RedisConnection(port: 65535);

        self::assertSame(['127.0.0.1', 6379, 0, 2.0, 2.0], [$default->host, $default->port, $default->database, $default->timeout, $default->readTimeout]);
        self::assertSame([0, 0.0, 0.0, 65535], [$low->port, $low->timeout, $low->readTimeout, $high->port]);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function valuesPastTheEdge(): iterable
    {
        yield 'directoryPermissions -1' => [static fn(): mixed => new FilesystemOptions(directoryPermissions: -1)];
        yield 'directoryPermissions 0o10000' => [static fn(): mixed => new FilesystemOptions(directoryPermissions: 0o10000)];
        yield 'filePermissions -1' => [static fn(): mixed => new FilesystemOptions(filePermissions: -1)];
        yield 'filePermissions 0o10000' => [static fn(): mixed => new FilesystemOptions(filePermissions: 0o10000)];
        yield 'shardingLevels -1' => [static fn(): mixed => new FilesystemOptions(shardingLevels: -1)];
        yield 'shardingLevels 9' => [static fn(): mixed => new FilesystemOptions(shardingLevels: 9)];
        yield 'gcDivisor 0' => [static fn(): mixed => new FilesystemOptions(gcProbability: 0, gcDivisor: 0)];
        yield 'host empty' => [static fn(): mixed => new RedisConnection(host: '')];
        yield 'port -1' => [static fn(): mixed => new RedisConnection(port: -1)];
        yield 'port 65536' => [static fn(): mixed => new RedisConnection(port: 65536)];
        yield 'database -1' => [static fn(): mixed => new RedisConnection(database: -1)];
        yield 'timeout -0.001' => [static fn(): mixed => new RedisConnection(timeout: -0.001)];
        yield 'timeout INF' => [static fn(): mixed => new RedisConnection(timeout: INF)];
        yield 'readTimeout -0.001' => [static fn(): mixed => new RedisConnection(readTimeout: -0.001)];
        yield 'zlib threshold -1' => [static fn(): mixed => new ZlibCompressor(threshold: -1)];
        yield 'zlib level -2' => [static fn(): mixed => new ZlibCompressor(level: -2)];
        yield 'zlib level 10' => [static fn(): mixed => new ZlibCompressor(level: 10)];
        yield 'xfetch beta 0' => [static fn(): mixed => new XFetchPrevention(beta: 0.0)];
        yield 'xfetch beta NAN' => [static fn(): mixed => new XFetchPrevention(beta: NAN)];
        yield 'fifo capacity -1' => [static fn(): mixed => new FifoPolicy(capacity: -1)];
        yield 'lfu capacity -1' => [static fn(): mixed => new LfuPolicy(capacity: -1)];
        yield 'lru capacity -1' => [static fn(): mixed => new LruPolicy(capacity: -1)];
        yield 'sieve capacity -1' => [static fn(): mixed => new SievePolicy(capacity: -1)];
    }

    /**
     * @param \Closure(): mixed $build
     */
    #[DataProvider('valuesPastTheEdge')]
    #[Test]
    public function valuesPastTheEdgeAreRejected(\Closure $build): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(ConfigurationException::INVALID_OPTION);

        $build();
    }

    #[Test]
    public function zlibCompressesFromTheDefaultThresholdOn(): void
    {
        $zlib = new ZlibCompressor();

        self::assertSame("\x00", $zlib->compress(str_repeat('a', 1023))[0], 'below the threshold: stored raw');
        self::assertSame("\x01", $zlib->compress(str_repeat('a', 1024))[0], 'at the threshold: compressed');
        self::assertSame(str_repeat('a', 1024), $zlib->decompress($zlib->compress(str_repeat('a', 1024))));
    }

    #[Test]
    public function zlibEdgesAreAccepted(): void
    {
        $data = str_repeat('b', 64);

        foreach ([new ZlibCompressor(threshold: 0), new ZlibCompressor(level: -1), new ZlibCompressor(level: 0), new ZlibCompressor(level: 9)] as $zlib) {
            self::assertSame($data, $zlib->decompress($zlib->compress($data)));
        }

        self::assertSame("\x01", (new ZlibCompressor(threshold: 0, level: 9))->compress($data)[0]);
    }

    #[Test]
    public function policyDefaultsAndUnboundedCapacity(): void
    {
        foreach ([new FifoPolicy(), new LfuPolicy(), new LruPolicy(), new SievePolicy()] as $policy) {
            self::assertSame(10_000, $policy->capacity, $policy->name());
        }

        foreach ([new FifoPolicy(capacity: 0), new LfuPolicy(capacity: 0), new LruPolicy(capacity: 0), new SievePolicy(capacity: 0)] as $policy) {
            self::assertSame(0, $policy->capacity, $policy->name());
        }
    }

    #[Test]
    public function envelopesDefaultToZeroCostAndExpireStrictlyAfterTheDeadline(): void
    {
        $entry = new CacheEntry(value: 1, createdAt: 10.0, expiresAt: 20.0);

        self::assertSame(0.0, $entry->delta);
        self::assertSame(0.0, (new TaggedEntry(value: 1, tagVersions: []))->delta);
        self::assertFalse($entry->isExpiredAt(20.0), 'at the deadline the entry is still valid');
        self::assertTrue($entry->isExpiredAt(20.001));
    }

    #[Test]
    public function atTheExactExpiryEveryStrategyRecomputes(): void
    {
        self::assertTrue((new XFetchPrevention())->shouldRecompute(key: 'k', currentTime: 100.0, expiryTime: 100.0, delta: 0.0));
        self::assertTrue((new NullPrevention())->shouldRecompute(key: 'k', currentTime: 100.0, expiryTime: 100.0, delta: 0.0));
        self::assertFalse((new XFetchPrevention())->shouldRecompute(key: 'k', currentTime: 99.0, expiryTime: 100.0, delta: 0.0), 'no measured cost, no early recompute');
    }

    #[Test]
    public function scopeErrorsNameTheViolatedConstraint(): void
    {
        foreach (['' => 'must not be empty', 'a{b' => 'must not contain'] as $scope => $constraint) {
            try {
                new ScopedCache(new Cache(new ArrayAdapter()), (string) $scope);
                self::fail("scope '{$scope}' must be rejected");
            } catch (ConfigurationException $e) {
                self::assertStringContainsString($constraint, $e->getMessage());
            }
        }
    }

    #[Test]
    public function decompressionDetailIsAppendedOnlyWhenGiven(): void
    {
        self::assertStringContainsString('bad header', BackendException::decompressionFailed('bad header')->getMessage());
        self::assertStringNotContainsString(': .', BackendException::decompressionFailed(null)->getMessage());
    }

    /**
     * @param \Closure(): mixed $build
     */
    #[DataProvider('rejectedOptions')]
    #[Test]
    public function aRejectedOptionNamesItselfAndItsBounds(\Closure $build, string $option, ?int $minimum, ?int $maximum): void
    {
        try {
            $build();
            self::fail("{$option} must be rejected");
        } catch (ConfigurationException $e) {
            self::assertSame([ConfigurationException::INVALID_OPTION, $option, $minimum, $maximum], [$e->getCode(), $e->option, $e->minimum, $e->maximum]);
        }
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string, ?int, ?int}>
     */
    public static function rejectedOptions(): iterable
    {
        yield 'maxItems' => [static fn(): mixed => new ArrayAdapter(maxItems: -1), 'maxItems', 0, null];
        yield 'SIEVE capacity' => [static fn(): mixed => new SievePolicy(capacity: -1), 'capacity', 0, null];
        yield 'LRU capacity' => [static fn(): mixed => new LruPolicy(capacity: -1), 'capacity', 0, null];
        yield 'LFU capacity' => [static fn(): mixed => new LfuPolicy(capacity: -1), 'capacity', 0, null];
        yield 'FIFO capacity' => [static fn(): mixed => new FifoPolicy(capacity: -1), 'capacity', 0, null];
        yield 'threshold' => [static fn(): mixed => new ZlibCompressor(threshold: -1), 'threshold', 0, null];
        yield 'level' => [static fn(): mixed => new ZlibCompressor(level: 10), 'level', -1, 9];
        yield 'shardingLevels' => [static fn(): mixed => new FilesystemOptions(shardingLevels: 9), 'shardingLevels', 0, 8];
        yield 'gcProbability' => [static fn(): mixed => new FilesystemOptions(gcProbability: -1), 'gcProbability', 0, null];
        yield 'gcDivisor' => [static fn(): mixed => new FilesystemOptions(gcDivisor: 0), 'gcDivisor', 1, null];
        yield 'port' => [static fn(): mixed => new RedisConnection(port: 65536), 'port', 0, 65535];
        yield 'database' => [static fn(): mixed => new RedisConnection(database: -1), 'database', 0, null];
        yield 'file mode' => [static fn(): mixed => new FilesystemOptions(filePermissions: 0o10000), 'filePermissions', null, null];
        yield 'timeout' => [static fn(): mixed => new RedisConnection(timeout: -1.0), 'timeout', null, null];
        yield 'host' => [static fn(): mixed => new RedisConnection(host: ''), 'host', null, null];
        yield 'beta' => [static fn(): mixed => new XFetchPrevention(beta: 0.0), 'beta', null, null];
    }
}
