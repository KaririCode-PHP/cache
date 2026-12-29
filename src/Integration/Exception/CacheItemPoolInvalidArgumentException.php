<?php

declare(strict_types=1);

namespace KaririCode\Cache\Integration\Exception;

use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\EmptyKeyException;
use KaririCode\Cache\Exception\ReservedCharacterException;
use KaririCode\Cache\Exception\ReservedPrefixException;
use KaririCode\Contract\Exception\Configuration;

/**
 * PSR-6 view of an invalid key, thrown by the PSR-6 bridge.
 *
 * PSR-6 requires exceptions for illegal keys to implement its
 * InvalidArgumentException interface; the native key failures
 * (EmptyKeyException, ReservedCharacterException, ReservedPrefixException)
 * cannot, because psr-6 is optional. The bridge translates them at the
 * boundary and keeps them as the previous exception.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): PSR types stay inside Bridge/.
 * Spec V4: exception (§8.4), family Configuration like the key failure it
 * carries; 6.0.0 dropped Validation, its family in 5.0 (ADR-016, ADR-017);
 * code 8652.
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * // illustrative — install optional psr/cache in the application (composer require psr/cache).
 * $error = \KaririCode\Cache\Integration\Exception\CacheItemPoolInvalidArgumentException::fromInvalidKey(\KaririCode\Cache\Exception\EmptyKeyException::rejected());
 * assert($error->getCode() === 8652 && $error->getPrevious() !== null);
 * ```
 *
 * References: ADR-011; SPEC-001 §2.3, §11.
 *
 * @see https://www.php-fig.org/psr-6/
 *
 * @api
 */
final class CacheItemPoolInvalidArgumentException extends \InvalidArgumentException implements CacheException, Configuration, \Psr\Cache\InvalidArgumentException
{
    public const int CODE = 8652;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function fromInvalidKey(EmptyKeyException|ReservedCharacterException|ReservedPrefixException $previous): self
    {
        return new self(message: $previous->getMessage(), previous: $previous);
    }
}
