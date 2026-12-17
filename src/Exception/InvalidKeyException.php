<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Validation;

/**
 * A cache key violates the key rules.
 *
 * Native rule: non-empty and none of {}()/\@. The colon is allowed natively
 * because it is the separator of withScope() and of Redis key conventions.
 * Strict mode applies the full PSR-6/PSR-16 reserved set {}()/\@: and is
 * used by the bridges. Messages state the rule, never the key (E-047); the
 * reserved set and the reserved prefix are typed properties.
 *
 * The application's code chooses its keys, so a key that breaks the rules is
 * a misuse that only a change of that code fixes: the class implements
 * `Configuration` (Specification 4.8.1 §8.4, E-076) and keeps `Validation`, its
 * family in 5.0, until 6.0.0; `Category::of()` of kariricode/exception reads
 * `Configuration` first (ADR-016). The PSR bridges still convert it to the
 * PSR exceptions their interfaces declare (ADR-011).
 *
 * ARFA 1.3 P5 (Continuous Observability): codes 8630-8632.
 * Spec V4: exception, family Validation (§8.4); semantic factories.
 *
 * Preconditions: none.
 * Thread-safety: stateless; validate() is a pure guard.
 *
 * Side effects: none.
 *
 * Example:
 *     InvalidKeyException::validate($key, psrStrict: true);
 *
 * References: ADR-011; SPEC-001 §6, §11.
 *
 * @see https://www.php-fig.org/psr/psr-16/#12-definitions
 *
 * @api
 */
final class InvalidKeyException extends \InvalidArgumentException implements CacheException, Configuration, Validation
{
    public const int EMPTY_KEY = 8630;
    public const int RESERVED_CHARACTERS = 8631;
    public const int RESERVED_PREFIX = 8632;

    private const string NATIVE_RESERVED = '{}()/\@';
    private const string PSR_RESERVED = '{}()/\@:';

    /** The reserved characters the key may not contain (8631). */
    public private(set) ?string $reserved = null;

    /** The internal prefix the key may not start with (8632). */
    public private(set) ?string $prefix = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-016).
     */
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: $code, previous: $previous);
    }

    public static function empty(): self
    {
        return new self(message: 'Cache key must not be empty.', code: self::EMPTY_KEY);
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use reservedNativeCharacter() or reservedPsrCharacter(), which state their set (Specification 4.8.1 §8.4; ADR-016).
     */
    public static function reservedCharacters(string $reserved): self
    {
        return self::reserving($reserved);
    }

    public static function reservedNativeCharacter(): self
    {
        return self::reserving(self::NATIVE_RESERVED);
    }

    public static function reservedPsrCharacter(): self
    {
        return self::reserving(self::PSR_RESERVED);
    }

    public static function reservedPrefix(string $prefix): self
    {
        $invalid = new self(message: "Cache key starts with the reserved internal prefix {$prefix}.", code: self::RESERVED_PREFIX);
        $invalid->prefix = $prefix;

        return $invalid;
    }

    /**
     * Throw when $key is not a legal key.
     *
     * @param bool $psrStrict Also reject ':' (PSR-6/PSR-16 reserved set).
     */
    public static function validate(string $key, bool $psrStrict = false): void
    {
        if ('' === $key) {
            throw self::empty();
        }

        if (strpbrk($key, $psrStrict ? self::PSR_RESERVED : self::NATIVE_RESERVED) !== false) {
            throw $psrStrict ? self::reservedPsrCharacter() : self::reservedNativeCharacter();
        }
    }

    /** The failure of a key with a character of the reserved set. */
    private static function reserving(string $reserved): self
    {
        $invalid = new self(message: "Cache key contains a reserved character; reserved: {$reserved}", code: self::RESERVED_CHARACTERS);
        $invalid->reserved = $reserved;

        return $invalid;
    }
}
