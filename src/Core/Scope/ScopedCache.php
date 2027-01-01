<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Scope;

use KaririCode\Cache\Contract\Cache;
use KaririCode\Cache\Core\Key\KeyValidator;
use KaririCode\Cache\Exception\InvalidOptionException;
use KaririCode\Cache\Exception\ReservedCharacterException;

/**
 * Namespace-scoped view of another cache: every key becomes
 * "{$length}:{$scope}::{$key}", with the length of the scope in bytes (tenant
 * isolation over one backend). The length and the second ":" keep two scopes
 * apart whatever their names and keys are: the key "eu:plan" of "acme" is not
 * the key "plan" of "acme:eu", nor of "eu" in "acme".
 *
 * Scopes nest ("9:tenant:42:5:users::7"). clear() delegates to the inner cache
 * and therefore clears every scope that shares it; deleting one scope needs
 * its own adapter prefix or tags (ADR-006).
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): decorates any Cache.
 * Spec V4: Value-like decorator (final readonly class).
 *
 * Preconditions: the scope is non-empty and has no reserved characters.
 * Thread-safety: stateless decorator; as safe as the inner cache.
 *
 * Side effects: delegates to the inner cache; clear() clears the inner cache.
 *
 * Example:
 * ```php
 * $cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
 * $first = $cache->withScope("tenant:1");
 * $other = $cache->withScope("tenant:2");
 * $first->set("k", 42);
 * assert($other->get("k") === null);
 * assert($first->get("k") === 42);
 * ```
 *
 * References: ADR-006.
 *
 * @see https://learn.microsoft.com/en-us/azure/architecture/guide/multitenant/approaches/storage-data#shared-multitenant-databases-and-file-stores
 *
 * @api
 */
final readonly class ScopedCache implements Cache
{
    private Cache $inner;

    /** The scopes, the outermost first, each as its length in bytes, ":", its name and ":" */
    private string $path;

    public function __construct(Cache $inner, string $scope)
    {
        if ('' === $scope) {
            throw InvalidOptionException::empty('scope');
        }

        try {
            KeyValidator::check($scope);
        } catch (ReservedCharacterException) {
            throw InvalidOptionException::reservedScopeCharacter();
        }

        // A scope in a scope is one path: read as a key of the outer scope, its parts could be another key
        $this->inner = $inner instanceof self ? $inner->inner : $inner;
        $this->path = ($inner instanceof self ? $inner->path : '') . strlen($scope) . ':' . $scope . ':';
    }

    #[\Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->inner->get($this->scoped($key), $default);
    }

    #[\Override]
    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        return $this->inner->set(key: $this->scoped($key), value: $value, ttl: $ttl);
    }

    #[\Override]
    public function delete(string $key): bool
    {
        return $this->inner->delete($this->scoped($key));
    }

    #[\Override]
    public function has(string $key): bool
    {
        return $this->inner->has($this->scoped($key));
    }

    #[\Override]
    public function clear(): bool
    {
        return $this->inner->clear();
    }

    #[\Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $results = [];

        foreach ($keys as $key) {
            $results[$key] = $this->inner->get($this->scoped($key), $default);
        }

        return $results;
    }

    #[\Override]
    public function setMultiple(iterable $values, ?int $ttl = null): bool
    {
        $scoped = [];

        foreach ($values as $key => $value) {
            $scoped[$this->scoped((string) $key)] = $value;
        }

        return $this->inner->setMultiple($scoped, $ttl);
    }

    #[\Override]
    public function deleteMultiple(iterable $keys): bool
    {
        $scoped = [];

        foreach ($keys as $key) {
            $scoped[] = $this->scoped($key);
        }

        return $this->inner->deleteMultiple($scoped);
    }

    #[\Override]
    public function remember(string $key, callable $factory, ?int $ttl = null, array $tags = []): mixed
    {
        return $this->inner->remember(key: $this->scoped($key), factory: $factory, ttl: $ttl, tags: $tags);
    }

    #[\Override]
    public function rememberStale(string $key, callable $factory, int $freshTtl, int $staleTtl): mixed
    {
        return $this->inner->rememberStale(key: $this->scoped($key), factory: $factory, freshTtl: $freshTtl, staleTtl: $staleTtl);
    }

    #[\Override]
    public function withScope(string $scope): Cache
    {
        return new self($this, $scope);
    }

    private function scoped(string $key): string
    {
        KeyValidator::check($key);

        return $this->path . ':' . $key;
    }
}
