<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Integration\Console;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Configuration\FilesystemOptions;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Adapter\FilesystemAdapter;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Integration\Console\CacheClearCommand;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CacheClearCommand::class)]
final class CacheClearCommandTest extends TestCase
{
    #[Test]
    public function clearsOneStoreOrEvery(): void
    {
        $registry = new CacheRegistry()
            ->register('default', new Cache(new ArrayAdapter()))
            ->register('sessions', new Cache(new ArrayAdapter()));
        $registry->store()->set('a', 1);
        $registry->store('sessions')->set('b', 2);
        $console = ConsoleServiceProvider::buildApplication()->add(new CacheClearCommand($registry));

        self::assertSame(ExitCode::Success, $console->run('cache:clear', new ArrayInput([], ['store' => 'sessions']), new BufferedOutput())->exitCode);
        self::assertTrue($registry->store()->has('a'));
        self::assertFalse($registry->store('sessions')->has('b'));

        self::assertSame(ExitCode::Success, $console->run('cache:clear', new ArrayInput([]), new BufferedOutput())->exitCode);
        self::assertFalse($registry->store()->has('a'));

        self::assertSame(ExitCode::Failure, $console->run('cache:clear', new ArrayInput([], ['store' => 'missing']), new BufferedOutput())->exitCode);
    }

    #[Test]
    #[Group('fail-closed')]
    public function reportsFilesItCouldNotDelete(): void
    {
        if (0 === posix_geteuid()) {
            self::markTestSkipped('root may delete every file');
        }

        $directory = sys_get_temp_dir() . '/kc-clear-' . bin2hex(random_bytes(4));
        $cache = new Cache(new FilesystemAdapter($directory, new FilesystemOptions(shardingLevels: 0)));
        $cache->set('a', 1);
        chmod($directory, 0o555);
        $console = ConsoleServiceProvider::buildApplication()->add(new CacheClearCommand(new CacheRegistry()->register('default', $cache)));
        $output = new BufferedOutput();

        try {
            self::assertSame(ExitCode::Failure, $console->run('cache:clear', new ArrayInput([]), $output)->exitCode);
            self::assertStringContainsString('A store could not clear its entries', $output->fetch());
            self::assertSame(1, $cache->get('a'));
        } finally {
            chmod($directory, 0o755);
            $cache->clear();
            rmdir($directory);
        }
    }
}
