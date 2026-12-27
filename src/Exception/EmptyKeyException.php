<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * An empty cache key.
 *
 * Keys routinely carry personal data, so no key failure repeats the key
 * (E-047).
 *
 * Family Configuration, a misuse of the API (E-076); code 8630
 * (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8630.
 * Spec V4: exception, family Configuration (§8.4); one class per code (ADR-017).
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\EmptyKeyException::rejected();
 * assert($error->getCode() === 8630);
 * ```
 *
 * References: ADR-013, ADR-017; PSR-6 and PSR-16 (key rules); Specification
 * 4.8.1 §8.4, E-047.
 *
 * @see https://www.php.net/manual/en/class.invalidargumentexception.php
 *
 * @api
 */
final class EmptyKeyException extends \InvalidArgumentException implements CacheException, Configuration
{
    public const int CODE = 8630;

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function rejected(): self
    {
        return new self(message: 'Cache key must not be empty.');
    }
}
