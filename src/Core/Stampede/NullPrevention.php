<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Stampede;

use KaririCode\Cache\Contract\StampedePrevention;

/**
 * Stampede strategy that never recomputes early: entries are recomputed
 * on a miss or when their logical expiry has passed.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): Null Object behind the StampedePrevention port.
 * Spec V4: stateless service.
 *
 * Preconditions: none.
 * Thread-safety: stateless; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $policy = new \KaririCode\Cache\Core\Stampede\NullPrevention();
 * assert(!$policy->shouldRecompute("k", 1.0, 10.0, 0.1));
 * ```
 *
 * References: ADR-002.
 *
 * @see https://en.wikipedia.org/wiki/Null_object_pattern
 *
 * @api
 */
final readonly class NullPrevention implements StampedePrevention
{
    #[\Override]
    public function shouldRecompute(string $key, float $currentTime, float $expiryTime, float $delta): bool
    {
        return $currentTime >= $expiryTime;
    }

    #[\Override]
    public function name(): string
    {
        return 'none';
    }
}
