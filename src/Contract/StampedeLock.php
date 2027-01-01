<?php

declare(strict_types=1);

namespace KaririCode\Cache\Contract;

/**
 * A stampede strategy that holds a lock while one caller recomputes.
 *
 * The caches release the lock of a key once the new value is stored, so the
 * next refresh is not held back until the lock lapses. A refresh that fails or
 * never ends keeps the lock for as long as the strategy decides.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4: contract (strategy).
 *
 * Preconditions: shouldRecompute() took the lock of the key; releasing a lock
 * that is not held does nothing.
 *
 * Thread-safety: implementation-defined.
 *
 * Side effects: frees the lock of the key.
 *
 * Example:
 * ```php
 * $locking = new \KaririCode\Cache\Core\Stampede\LockingPrevention();
 * assert($locking instanceof \KaririCode\Cache\Contract\StampedeLock);
 * assert($locking->shouldRecompute("k", 10.0, 9.0, 0.1) && !$locking->shouldRecompute("k", 10.0, 9.0, 0.1));
 * $locking->releaseLock("k");
 * assert($locking->shouldRecompute("k", 10.0, 9.0, 0.1));
 * ```
 *
 * References: ADR-008.
 *
 * @see https://symfony.com/blog/new-in-symfony-4-2-cache-stampede-protection
 *
 * @api
 */
interface StampedeLock extends StampedePrevention
{
    public function releaseLock(string $key): void;
}
