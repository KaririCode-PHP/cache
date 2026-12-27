<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Warming;

use KaririCode\Cache\Contract\Cache;
use KaririCode\Cache\Contract\CacheWarmer;
use KaririCode\Cache\ValueObject\WarmupResult;

/**
 * Runs registered cache warmers in order and reports each outcome.
 *
 * A failing warmer does not stop the others: its throwable is recorded in
 * the WarmupResult, and the caller decides whether a failed warm-up should
 * abort a deploy.
 *
 * ARFA 1.3 P5 (Continuous Observability): timing and error per warmer.
 * Spec V4: Entity (mutable warmer list).
 *
 * Preconditions: warmers are idempotent.
 * Thread-safety: mutable warmer list: configure at boot.
 *
 * Side effects: runs every warmer against the cache; failures are recorded, not thrown.
 *
 * Example:
 * ```php
 * $cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
 * $warmer = new class implements \KaririCode\Cache\Contract\CacheWarmer {
 *     public function warm(\KaririCode\Cache\Contract\Cache $cache): void { $cache->set("catalog", [42]); }
 *     public function isOptional(): bool { return false; }
 *     public function name(): string { return "catalog"; }
 * };
 * $runner = new \KaririCode\Cache\Core\Warming\CacheWarmerRunner($cache, [$warmer]);
 * assert($runner->warmAll()[0]->name === "catalog");
 * assert($cache->get("catalog") === [42]);
 * ```
 *
 * References: SPEC-001 §8.
 *
 * @see https://symfony.com/doc/current/reference/dic_tags.html#kernel-cache-warmer
 *
 * @api
 */
final class CacheWarmerRunner
{
    /** @var list<CacheWarmer> */
    private array $warmers;

    /**
     * @param list<CacheWarmer> $warmers
     */
    public function __construct(
        private readonly Cache $cache,
        array $warmers = [],
    ) {
        $this->warmers = $warmers;
    }

    public function add(CacheWarmer $warmer): void
    {
        $this->warmers[] = $warmer;
    }

    /**
     * @return list<WarmupResult>
     */
    public function warmAll(bool $skipOptional = false): array
    {
        $results = [];

        foreach ($this->warmers as $warmer) {
            if ($skipOptional && $warmer->isOptional()) {
                $results[] = new WarmupResult(name: $warmer->name(), elapsedMs: 0.0, skipped: true);

                continue;
            }

            $start = hrtime(true);
            $error = null;

            try {
                $warmer->warm($this->cache);
            } catch (\Throwable $e) {
                $error = $e;
            }

            $results[] = new WarmupResult(name: $warmer->name(), elapsedMs: (float) (hrtime(true) - $start) / 1e6, skipped: false, error: $error);
        }

        return $results;
    }
}
