<?php

declare(strict_types=1);

namespace KaririCode\Cache\Contract;

use KaririCode\Cache\Exception\CacheException;

/**
 * Learns of a stored entry that an adapter could not decode.
 *
 * Such an entry is deleted and read as an ordinary miss, so an application
 * that forgot a class in the list of PhpSerializer computes the value on every
 * call, and nothing else tells it why: $refusal->refusedClass of a
 * SerializationFailedException names the class. Give the listener to
 * RedisAdapter or to the FilesystemOptions of a FilesystemAdapter.
 *
 * ARFA 1.3 P5 (Continuous Observability). Spec V4: contract (observer port).
 *
 * Preconditions: the hook is cheap and never throws; it runs synchronously in
 * the read. The entry may come from someone else who writes to the backend, so
 * a class name is text to log, not to load.
 *
 * Thread-safety: implementation-defined.
 *
 * Side effects: whatever the listener emits (metrics, logs, traces).
 *
 * Example:
 * ```php
 * use KaririCode\Cache\Contract\RefusedEntryListener;
 * use KaririCode\Cache\Exception\CacheException;
 * use KaririCode\Cache\Exception\SerializationFailedException;
 *
 * $listener = new class implements RefusedEntryListener {
 *     public array $classes = [];
 *
 *     public function onRefused(string $key, CacheException $refusal): void
 *     {
 *         $this->classes[$key] = $refusal instanceof SerializationFailedException ? $refusal->refusedClass : null;
 *     }
 * };
 * $listener->onRefused('product:7', SerializationFailedException::classNotListed('App\Product'));
 *
 * assert($listener->classes === ['product:7' => 'App\Product']);
 * ```
 *
 * References: ADR-007; ADR-019.
 *
 * @see https://opentelemetry.io/docs/specs/semconv/
 *
 * @api
 */
interface RefusedEntryListener
{
    /**
     * @param string         $key     the key that was read, without the prefix of the adapter
     * @param CacheException $refusal why the entry was not decoded
     */
    public function onRefused(string $key, CacheException $refusal): void;
}
