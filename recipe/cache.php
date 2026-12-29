<?php

declare(strict_types=1);

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\FilesystemAdapter;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Integration\Console\CacheClearCommand;
use KaririCode\Cache\Provider\CacheServiceProvider;
use KaririCode\Contract\Environment\EnvironmentResolver;

// kariricode/cache, written by kcli add cache and removed by kcli remove cache.
// One store, "default", in files under var/cache/; register more stores, or
// another adapter (Redis, APCu), in the closure. Files and Redis restore no
// object until you list its class: see allowedClasses of PhpSerializer.
return static fn (EnvironmentResolver $environment): array => [
    'providers' => [
        new CacheServiceProvider(static fn (): CacheRegistry => new CacheRegistry()
            ->register('default', new Cache(new FilesystemAdapter(dirname(__DIR__, 2) . '/var/cache')))),
    ],
    'commands' => [
        CacheClearCommand::class,
    ],
];
