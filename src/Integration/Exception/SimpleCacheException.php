<?php

declare(strict_types=1);

namespace KaririCode\Cache\Integration\Exception;

use KaririCode\Cache\Exception\CacheException;
use KaririCode\Contract\Exception\Runtime;

/**
 * PSR-16 view of a cache failure, thrown by the PSR-16 bridge.
 *
 * PSR-16 requires the exceptions of an implementing library to implement
 * its CacheException interface. The bridge translates native failures at
 * the boundary; the original stays as the previous exception and native
 * catch blocks on CacheException keep working.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): PSR types stay inside Bridge/.
 * Spec V4: exception, family Runtime (§8.4); code 8651.
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * // illustrative — install optional psr/simple-cache in the application (composer require psr/simple-cache).
 * $error = \KaririCode\Cache\Integration\Exception\SimpleCacheException::fromCacheFailure(\KaririCode\Cache\Exception\ReadFailedException::fromBackend());
 * assert($error->getCode() === 8651 && $error->getPrevious() !== null);
 * ```
 *
 * References: ADR-011; SPEC-001 §2.3, §11.
 *
 * @see https://www.php-fig.org/psr-16/
 *
 * @api
 */
final class SimpleCacheException extends \RuntimeException implements CacheException, Runtime, \Psr\SimpleCache\CacheException
{
    public const int CODE = 8651;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function fromCacheFailure(CacheException $previous): self
    {
        return new self(message: $previous->getMessage(), previous: $previous);
    }
}
