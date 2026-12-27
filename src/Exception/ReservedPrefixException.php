<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A cache key that starts with a prefix the package keeps for itself, such
 * as the tag versions of TagAwareCache.
 *
 * Family Configuration, a misuse of the API (E-076); code 8632
 * (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8632.
 * Spec V4: exception, family Configuration (§8.4); one class per code (ADR-017).
 *
 * Preconditions: startsWith() takes the internal prefix, never the key.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\ReservedPrefixException::startsWith("__tag__");
 * assert($error->getCode() === 8632);
 * ```
 *
 * References: ADR-013, ADR-017; PSR-6 and PSR-16 (key rules); Specification
 * 4.8.1 §8.4, E-047.
 *
 * @see https://www.php.net/manual/en/class.invalidargumentexception.php
 *
 * @api
 */
final class ReservedPrefixException extends \InvalidArgumentException implements CacheException, Configuration
{
    public const int CODE = 8632;

    /** The internal prefix the key may not start with. */
    public private(set) string $prefix = '';

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function startsWith(string $prefix): self
    {
        $invalid = new self(message: "Cache key starts with the reserved internal prefix {$prefix}.");
        $invalid->prefix = $prefix;

        return $invalid;
    }
}
