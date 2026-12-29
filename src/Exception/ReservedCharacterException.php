<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A cache key with a character of a reserved set.
 *
 * The native API reserves {}()/\@; the PSR-6 and PSR-16 bridges add the
 * colon. The message names the set, never the key (E-047).
 *
 * Family Configuration, a misuse of the API (E-076); code 8631
 * (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8631.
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
 * $error = \KaririCode\Cache\Exception\ReservedCharacterException::ofNativeSet();
 * assert($error->getCode() === 8631);
 * ```
 *
 * References: ADR-013, ADR-017; PSR-6 and PSR-16 (key rules); Specification
 * 4.8.1 §8.4, E-047.
 *
 * @see https://www.php.net/manual/en/class.invalidargumentexception.php
 *
 * @api
 */
final class ReservedCharacterException extends \InvalidArgumentException implements CacheException, Configuration
{
    public const int CODE = 8631;

    /** The characters the native API reserves. */
    public const string NATIVE_RESERVED = '{}()/\\@';

    /** The characters PSR-6 and PSR-16 reserve. */
    public const string PSR_RESERVED = '{}()/\\@:';

    /** The reserved characters the key may not contain. */
    public private(set) string $reserved = '';

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function ofNativeSet(): self
    {
        $invalid = new self(message: 'Cache key contains a reserved character; reserved: ' . self::NATIVE_RESERVED);
        $invalid->reserved = self::NATIVE_RESERVED;

        return $invalid;
    }

    public static function ofPsrSet(): self
    {
        $invalid = new self(message: 'Cache key contains a reserved character; reserved: ' . self::PSR_RESERVED);
        $invalid->reserved = self::PSR_RESERVED;

        return $invalid;
    }
}
