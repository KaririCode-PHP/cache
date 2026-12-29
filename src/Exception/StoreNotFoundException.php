<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * CacheRegistry::store() was asked for a store that is not registered.
 * Check with CacheRegistry::has() first when absence is expected.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8620.
 * Spec V4: exception (§8.4); the store name is not echoed (E-047).
 *
 * The application's code names the store, so only a change of its setup fixes
 * the failure: the class implements `Configuration` (Specification 4.8.1 §8.4,
 * E-076); 6.0.0 dropped `NotFound`, its family in 5.0 (ADR-016, ADR-017).
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\StoreNotFoundException::notRegistered();
 * assert($error->getCode() === 8620);
 * ```
 *
 * References: ADR-013; SPEC-001 §8, §11.
 *
 * @see https://www.php.net/manual/en/class.outofboundsexception.php
 *
 * @api
 */
final class StoreNotFoundException extends \OutOfBoundsException implements CacheException, Configuration
{
    public const int CODE = 8620;

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function notRegistered(): self
    {
        return new self(message: 'The requested cache store is not registered.');
    }
}
