<?php

declare(strict_types=1);

namespace KaririCode\Cache\Integration\Exception;

use KaririCode\Cache\Exception\CacheException;
use KaririCode\Contract\Exception\Runtime;

/**
 * PSR-6 view of a cache failure, thrown by the PSR-6 bridge.
 *
 * PSR-6 requires the exceptions of an implementing library to implement
 * its CacheException interface. The bridge translates native failures at
 * the boundary; the original stays as the previous exception and native
 * catch blocks on CacheException keep working.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): PSR types stay inside Bridge/.
 * Spec V4: exception, family Runtime (§8.4); code 8653.
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * // illustrative — install optional psr/cache in the application (composer require psr/cache).
 * $error = \KaririCode\Cache\Integration\Exception\CacheItemPoolException::fromCacheFailure(\KaririCode\Cache\Exception\ReadFailedException::fromBackend());
 * assert($error->getCode() === 8653 && $error->getPrevious() !== null);
 * ```
 *
 * References: ADR-011; SPEC-001 §2.3, §11.
 *
 * @see https://www.php-fig.org/psr-6/
 *
 * @api
 */
final class CacheItemPoolException extends \RuntimeException implements CacheException, Runtime, \Psr\Cache\CacheException
{
    public const int CODE = 8653;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function fromCacheFailure(CacheException $previous): self
    {
        return new self(message: $previous->getMessage(), previous: $previous);
    }
}
