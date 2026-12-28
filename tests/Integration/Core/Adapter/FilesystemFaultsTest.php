<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Integration\Core\Adapter;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Configuration\FilesystemOptions;
use KaririCode\Cache\Core\Adapter\FilesystemAdapter;
use KaririCode\Cache\Exception\WriteFailedException;
use KaririCode\Cache\Tests\Fixture\FaultyDisk;
use KaririCode\Cache\Tests\Fixture\FrozenClock;
use KaririCode\Cache\ValueObject\CacheEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The adapter in a directory that others change or protect: stores below it,
 * directories it may not open, files it may not delete, directories removed
 * under a writer, and a disk that takes only part of a file.
 */
#[Group('security')]
final class FilesystemFaultsTest extends TestCase
{
    private string $directory;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kc-fs-faults-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        $this->clock = new FrozenClock();
        FaultyDisk::mount();
    }

    protected function tearDown(): void
    {
        FaultyDisk::unmount();

        if (is_dir($this->directory)) {
            $this->delete($this->directory);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEnvelopeWithoutItsPropertiesIsAMissAndIsDeleted(): void
    {
        $adapter = $this->adapter();
        $adapter->write('k', 'v');
        $file = "{$this->shardOf('k')}/{$this->filesIn($this->shardOf('k'))[0]}";
        file_put_contents($file, sprintf("0\nk\nO:%d:\"%s\":0:{}", strlen(CacheEntry::class), CacheEntry::class));
        $cache = new Cache($adapter);

        self::assertSame('default', $cache->get('k', 'default'));
        self::assertFileDoesNotExist($file);
        self::assertSame(5, $cache->remember('k', static fn(): int => 5));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nestedStores(): iterable
    {
        yield 'a name' => ['sessions'];
        yield 'a name that reads like a shard' => ['ab'];
    }

    #[DataProvider('nestedStores')]
    #[Test]
    #[Group('fail-closed')]
    public function aStoreInASubdirectoryKeepsItsEntries(string $name): void
    {
        $outer = $this->adapter();
        $inner = $this->adapter($name);
        $outer->write('k', 'outer', 10);
        $inner->write('k', 'inner', 10);

        self::assertSame(1, $outer->stats()->itemCount);
        self::assertTrue($outer->flush());
        self::assertNull($outer->read('k'));
        self::assertSame('inner', $inner->read('k'));

        $this->clock->advance(11);
        self::assertSame(0, $outer->gc());
        self::assertSame(1, $inner->gc());
    }

    #[Test]
    #[Group('fail-closed')]
    public function flushReportsAnEntryItCannotDelete(): void
    {
        $adapter = $this->adapter();
        $adapter->write('kept', 'v');
        $adapter->write('deleted', 'v');
        $shard = $this->shardOf('kept');
        $this->protect($shard, 0o555);

        self::assertFalse($adapter->flush());
        self::assertSame('v', $adapter->read('kept'));
        self::assertNull($adapter->read('deleted'));

        chmod($shard, 0o755);
        self::assertTrue($adapter->flush());
        self::assertNull($adapter->read('kept'));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function closedModes(): iterable
    {
        yield 'neither listed nor entered' => [0];
        yield 'listed but not entered' => [0o444];
        yield 'entered but not listed' => [0o111];
    }

    #[DataProvider('closedModes')]
    #[Test]
    #[Group('fail-closed')]
    public function flushReportsAShardItCannotOpen(int $mode): void
    {
        $adapter = $this->adapter();
        $adapter->write('k', 'v');
        $shard = dirname($this->shardOf('k'));
        $this->protect($shard, $mode);

        self::assertFalse($adapter->flush());
        self::assertSame(0, $adapter->gc());
        self::assertSame(0, $adapter->stats()->itemCount);

        chmod($shard, 0o755);
        self::assertSame('v', $adapter->read('k'));
    }

    #[Test]
    public function aForeignDirectoryItCannotOpenIsSkipped(): void
    {
        mkdir("{$this->directory}/private");
        $this->protect("{$this->directory}/private", 0);
        $adapter = $this->adapter(options: new FilesystemOptions(gcProbability: 1, gcDivisor: 1));

        self::assertTrue($adapter->write('k', 'v'));
        self::assertSame(1, $adapter->stats()->itemCount);
        self::assertSame(0, $adapter->gc());
        self::assertTrue($adapter->flush());
        self::assertDirectoryExists("{$this->directory}/private");
    }

    #[Test]
    public function aStoreWhoseDirectoryWasRemovedIsEmptyAndWritesAgain(): void
    {
        $adapter = $this->adapter();
        rmdir($this->directory);

        self::assertTrue($adapter->flush());
        self::assertSame(0, $adapter->gc());
        self::assertSame(0, $adapter->stats()->itemCount);
        self::assertTrue($adapter->write('k', 'v'));
        self::assertSame('v', $adapter->read('k'));
    }

    #[Test]
    public function aWriteSurvivesTheRemovalOfItsShard(): void
    {
        $adapter = $this->faulty();
        FaultyDisk::$directoriesToLose = 1;

        self::assertTrue($adapter->write('k', 'v'));
        self::assertSame('v', $adapter->read('k'));
        self::assertSame(1, $adapter->stats()->writes);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWriteThatKeepsFailingRaisesWriteFailed(): void
    {
        $adapter = $this->faulty();
        FaultyDisk::$directoriesToLose = 2;

        $this->expectException(WriteFailedException::class);
        $adapter->write('k', 'v');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFileWrittenInPartIsRemovedAndTheOldEntryStays(): void
    {
        $adapter = $this->faulty();
        $adapter->write('k', 'old');
        FaultyDisk::$full = true;

        try {
            $adapter->write('k', 'new');
            self::fail('a partial write must not pass for an entry');
        } catch (WriteFailedException) {
            self::assertSame('old', $adapter->read('k'));
            self::assertCount(1, $this->filesIn($this->shardOf('k')));
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function theContentIsWrittenOnlyAfterTheModeIsSet(): void
    {
        $adapter = $this->faulty(new FilesystemOptions(filePermissions: 0o600, gcProbability: 0));
        $adapter->write('k', str_repeat('secret ', 10_000));

        self::assertSame([0o600], array_values(array_unique(FaultyDisk::$modesAtWrite)));
    }

    #[Test]
    public function gcRemovesTemporaryFilesOlderThanAnHour(): void
    {
        $adapter = $this->adapter();
        $adapter->write('k', 'v');
        $shard = $this->shardOf('k');
        $now = $this->clock->now()->getTimestamp();
        $entry = "{$shard}/{$this->filesIn($shard)[0]}";
        touch("{$entry}.0123456789ab.tmp", $now - 3_601);
        touch("{$entry}.ba9876543210.tmp", $now - 3_600);

        self::assertSame(1, $adapter->gc());
        self::assertFileDoesNotExist("{$entry}.0123456789ab.tmp");
        self::assertFileExists("{$entry}.ba9876543210.tmp", 'another process may still write it');
        self::assertSame('v', $adapter->read('k'));
        self::assertSame(1, $adapter->stats()->itemCount);
    }

    private function adapter(string $name = '', FilesystemOptions $options = new FilesystemOptions(gcProbability: 0)): FilesystemAdapter
    {
        return new FilesystemAdapter(rtrim("{$this->directory}/{$name}", '/'), $options, clock: $this->clock);
    }

    private function faulty(FilesystemOptions $options = new FilesystemOptions(gcProbability: 0)): FilesystemAdapter
    {
        return new FilesystemAdapter(FaultyDisk::SCHEME . $this->directory, $options, clock: $this->clock);
    }

    private function shardOf(string $key): string
    {
        $hash = hash('xxh3', $key);

        return "{$this->directory}/" . substr($hash, 0, 2) . '/' . substr($hash, 2, 2);
    }

    private function protect(string $directory, int $mode): void
    {
        if (0 === posix_geteuid()) {
            self::markTestSkipped('root may open and change every directory');
        }

        chmod($directory, $mode);
    }

    /**
     * @return list<string>
     */
    private function filesIn(string $directory): array
    {
        return array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
    }

    private function delete(string $directory): void
    {
        chmod($directory, 0o755);

        foreach ($this->filesIn($directory) as $name) {
            is_dir("{$directory}/{$name}") ? $this->delete("{$directory}/{$name}") : unlink("{$directory}/{$name}");
        }

        rmdir($directory);
    }
}
