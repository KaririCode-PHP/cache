<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\NotFound;

/**
 * CacheRegistry::store() was asked for a store that is not registered.
 * Check with CacheRegistry::has() first when absence is expected.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8620.
 * Spec V4: exception (§8.4); the store name is not echoed (E-047).
 *
 * The application's code names the store, so only a change of its setup fixes
 * the failure: the class implements `Configuration` (Specification 4.8.1 §8.4,
 * E-076) and keeps `NotFound`, its family in 5.0, until 6.0.0;
 * `Category::of()` of kariricode/exception reads `Configuration` first
 * (ADR-016).
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *     $registry->has('sessions') ? $registry->store('sessions') : $registry->store();
 *
 * References: ADR-013; SPEC-001 §8, §11.
 *
 * @see https://www.php.net/manual/en/class.outofboundsexception.php
 *
 * @api
 */
final class StoreNotFoundException extends \OutOfBoundsException implements CacheException, Configuration, NotFound
{
    public const int STORE_NOT_REGISTERED = 8620;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-016).
     */
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: $code, previous: $previous);
    }

    public static function storeNotRegistered(): self
    {
        return new self(message: 'The requested cache store is not registered.', code: self::STORE_NOT_REGISTERED);
    }
}
