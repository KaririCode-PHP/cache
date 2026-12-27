<?php

declare(strict_types=1);

namespace KaririCode\Cache\Provider;

use KaririCode\Cache\Contract\Cache;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Exception\InvalidOptionException;
use KaririCode\Cache\Integration\CacheItemPool;
use KaririCode\Cache\Integration\Console\CacheClearCommand;
use KaririCode\Cache\Integration\SimpleCache;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;

/**
 * Registers the package in a kariricode/contract container: the
 * CacheRegistry (built lazily by the given factory), its default store as
 * Cache, and — when the PSR packages are installed — the same store as
 * PSR-16 CacheInterface and PSR-6 CacheItemPoolInterface. Components type
 * against the PSR interfaces (Spec V4 §31) and receive this cache.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): consumers see PSR or contract types only.
 * Spec V4: stateless service (final readonly class); contract 2.11 DI family.
 *
 * Preconditions: the factory returns the registry with a default store.
 * Thread-safety: stateless; bindings are singletons owned by the container.
 *
 * Side effects: register() binds the native registry and cache, plus
 * available PSR bridges and the optional console command. The container
 * builds the registry on first resolution. boot() does nothing.
 *
 * Example:
 * ```php
 * // illustrative — install kariricode/dependency-injection ^5.0 in the application.
 * $cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
 * $provider = new \KaririCode\Cache\Provider\CacheServiceProvider(static fn (): \KaririCode\Cache\Core\Registry\CacheRegistry => (new \KaririCode\Cache\Core\Registry\CacheRegistry())->register("default", $cache));
 * $container = new \KaririCode\DependencyInjection\Core\Container();
 * $provider->register($container);
 * assert($container->get(\KaririCode\Cache\Contract\Cache::class) === $cache);
 * ```
 *
 * References: ADR-013; SPEC-001 §8.
 *
 * @see https://www.php-fig.org/psr/psr-16/
 *
 * @api
 */
final readonly class CacheServiceProvider implements ServiceProvider
{
    /**
     * @param \Closure(): CacheRegistry $registry Runs once, on first resolution.
     */
    public function __construct(
        private \Closure $registry,
    ) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: CacheRegistry::class, concrete: $this->registry, singleton: true);
        $container->bind(abstract: Cache::class, concrete: static fn(): Cache => self::registryFrom($container)->store(), singleton: true);

        if (interface_exists(\Psr\SimpleCache\CacheInterface::class)) {
            $container->bind(
                abstract: \Psr\SimpleCache\CacheInterface::class,
                concrete: static fn(): SimpleCache => new SimpleCache(self::registryFrom($container)->store()),
                singleton: true,
            );
        }

        if (interface_exists(\Psr\Cache\CacheItemPoolInterface::class)) {
            $container->bind(
                abstract: \Psr\Cache\CacheItemPoolInterface::class,
                concrete: static fn(): CacheItemPool => new CacheItemPool(self::registryFrom($container)->store()),
                singleton: true,
            );
        }

        if (interface_exists(\KaririCode\Console\Contract\Command::class)) {
            $container->bind(
                abstract: CacheClearCommand::class,
                concrete: static fn(): CacheClearCommand => new CacheClearCommand(self::registryFrom($container)),
                singleton: true,
            );
        }
    }

    #[\Override]
    public function boot(): void {}

    private static function registryFrom(BindableContainer $container): CacheRegistry
    {
        $registry = $container->get(CacheRegistry::class);

        if (!$registry instanceof CacheRegistry) {
            throw InvalidOptionException::registryNotResolved();
        }

        return $registry;
    }
}
