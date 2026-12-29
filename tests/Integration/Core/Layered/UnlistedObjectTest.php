<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Integration\Core\Layered;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Contract\CacheAdapter;
use KaririCode\Cache\Core\Adapter\ApcuAdapter;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Adapter\FilesystemAdapter;
use KaririCode\Cache\Core\Layered\LayeredCache;
use KaririCode\Cache\Integration\CacheItemPool;
use KaririCode\Cache\Integration\SimpleCache;
use KaririCode\Cache\Tests\Fixture\WakeupRecorder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A stored object of a class outside the list is a miss for every cache over
 * the store: it is computed again, and no faster layer receives it.
 */
#[Group('security')]
#[Group('fail-closed')]
final class UnlistedObjectTest extends TestCase
{
    private string $directory;

    private FilesystemAdapter $files;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kc-unlisted-' . bin2hex(random_bytes(4));
        $this->files = new FilesystemAdapter($this->directory);
        (new Cache($this->files))->set('k', ['nested' => new WakeupRecorder()]);
        WakeupRecorder::$wakeups = 0;
    }

    protected function tearDown(): void
    {
        $this->files->flush();
        rmdir($this->directory);
    }

    #[Test]
    public function apcuInFrontOfFilesNeverRestoresIt(): void
    {
        if (!extension_loaded('apcu') || !apcu_enabled()) {
            self::markTestSkipped('APCu not enabled (run with -d apc.enable_cli=1)');
        }

        $apcu = new ApcuAdapter('unlisted:');
        $apcu->flush();
        $this->assertIsAMissBehind($apcu);
        self::assertFalse($apcu->exists('k'));
    }

    #[Test]
    public function memoryInFrontOfFilesNeverReceivesIt(): void
    {
        $this->assertIsAMissBehind(new ArrayAdapter());
    }

    #[Test]
    public function rememberComputesTheValueAgain(): void
    {
        self::assertSame(7, (new Cache($this->files))->remember('k', static fn(): int => 7, 60));
        self::assertSame(7, (new Cache($this->files))->get('k'));
    }

    #[Test]
    public function thePsrBridgesReportAMiss(): void
    {
        $cache = new Cache($this->files);

        self::assertFalse((new CacheItemPool($cache))->getItem('k')->isHit());
        $cache->set('k', new WakeupRecorder());
        self::assertSame('default', (new SimpleCache($cache))->get('k', 'default'));
    }

    private function assertIsAMissBehind(CacheAdapter $fast): void
    {
        $layered = (new LayeredCache())->addLayer($fast, 60)->addLayer($this->files);

        self::assertTrue($this->files->exists('k'));
        self::assertSame('default', $layered->get('k', 'default'));
        self::assertSame('default', $layered->get('k', 'default'));
        self::assertFalse($this->files->exists('k'), 'the entry is deleted');
        self::assertSame(0, WakeupRecorder::$wakeups);
    }
}
