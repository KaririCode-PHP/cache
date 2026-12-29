<?php

declare(strict_types=1);

namespace KaririCode\Cache\Integration\Exception;

use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\EmptyKeyException;
use KaririCode\Cache\Exception\ReservedCharacterException;
use KaririCode\Cache\Exception\ReservedPrefixException;
use KaririCode\Contract\Exception\Configuration;

/**
 * PSR-16 view of an invalid key, thrown by the PSR-16 bridge.
 *
 * PSR-16 requires exceptions for illegal keys to implement its
 * InvalidArgumentException interface; the native key failures
 * (EmptyKeyException, ReservedCharacterException, ReservedPrefixException)
 * cannot, because psr-16 is optional. The bridge translates them at the
 * boundary and keeps them as the previous exception.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): PSR types stay inside Bridge/.
 * Spec V4: exception (§8.4), family Configuration like the key failure it
 * carries; 6.0.0 dropped Validation, its family in 5.0 (ADR-016, ADR-017);
 * code 8650.
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * // illustrative — install optional psr/simple-cache in the application (composer require psr/simple-cache).
 * $error = \KaririCode\Cache\Integration\Exception\SimpleCacheInvalidArgumentException::fromInvalidKey(\KaririCode\Cache\Exception\EmptyKeyException::rejected());
 * assert($error->getCode() === 8650 && $error->getPrevious() !== null);
 * ```
 *
 * References: ADR-011; SPEC-001 §2.3, §11.
 *
 * @see https://www.php-fig.org/psr-16/
 *
 * @api
 */
final class SimpleCacheInvalidArgumentException extends \InvalidArgumentException implements CacheException, Configuration, \Psr\SimpleCache\InvalidArgumentException
{
    public const int CODE = 8650;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function fromInvalidKey(EmptyKeyException|ReservedCharacterException|ReservedPrefixException $previous): self
    {
        return new self(message: $previous->getMessage(), previous: $previous);
    }
}
