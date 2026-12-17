<?php

declare(strict_types=1);

namespace KaririCode\Cache\Integration\Exception;

use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\InvalidKeyException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Validation;

/**
 * PSR-16 view of an invalid key, thrown by the PSR-16 bridge.
 *
 * PSR-16 requires exceptions for illegal keys to implement its
 * InvalidArgumentException interface; the native InvalidKeyException cannot,
 * because psr-16 is optional. The bridge translates it at the boundary and
 * keeps it as the previous exception.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): PSR types stay inside Bridge/.
 * Spec V4: exception (§8.4), family Configuration like the key failure it
 * carries, and Validation, its family in 5.0, until 6.0.0 (ADR-016); code 8650.
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 *     throw Psr16InvalidArgumentException::fromInvalidKey($invalidKey);
 *
 * References: ADR-011; SPEC-001 §2.3, §11.
 *
 * @see https://www.php-fig.org/psr-16/
 *
 * @api
 */
final class Psr16InvalidArgumentException extends \InvalidArgumentException implements CacheException, Configuration, Validation, \Psr\SimpleCache\InvalidArgumentException
{
    public const int INVALID_KEY = 8650;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-016).
     */
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: $code, previous: $previous);
    }

    public static function fromInvalidKey(InvalidKeyException $previous): self
    {
        return new self(message: $previous->getMessage(), code: self::INVALID_KEY, previous: $previous);
    }
}
