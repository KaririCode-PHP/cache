<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * An impossible configuration, found at construction or call time: an
 * option outside its range, a stale window shorter than the fresh window,
 * an empty scope, or a required PHP extension that is not loaded.
 *
 * Each named constructor states one rule; the option, its bounds and the
 * missing extension are typed properties, and messages never repeat the
 * rejected value (Specification 4.8.1 §8.4, E-047).
 *
 * ARFA 1.3 P5 (Continuous Observability): codes 8640-8641.
 * Spec V4: exception, family Configuration (§8.4); fail fast.
 *
 * Preconditions: none.
 * Thread-safety: stateless; the validate*() guards are pure.
 *
 * Side effects: none.
 *
 * Example:
 *     ConfigurationException::validateStaleWindow(freshTtl: 60, staleTtl: 600);
 *
 * References: ADR-010; SPEC-001 §11.
 *
 * @see https://martinfowler.com/ieeeSoftware/failFast.pdf
 *
 * @api
 */
final class ConfigurationException extends \LogicException implements CacheException, Configuration
{
    public const int INVALID_OPTION = 8640;
    public const int EXTENSION_MISSING = 8641;

    /** The option that breaks its rule; empty for a failure of no option. */
    public private(set) string $option = '';

    /** The least value the option accepts, when its rule is a bound. */
    public private(set) ?int $minimum = null;

    /** The greatest value the option accepts, when its rule is a range. */
    public private(set) ?int $maximum = null;

    /** The PHP extension that is missing (8641). */
    public private(set) ?string $extension = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-016).
     */
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: $code, previous: $previous);
    }

    public static function emptyOption(string $option): self
    {
        return self::forOption(option: $option, rule: 'must not be empty');
    }

    public static function belowMinimum(string $option, int $minimum): self
    {
        $invalid = self::forOption(option: $option, rule: "must be at least {$minimum}");
        $invalid->minimum = $minimum;

        return $invalid;
    }

    public static function outsideRange(string $option, int $minimum, int $maximum): self
    {
        $invalid = self::forOption(option: $option, rule: "must be between {$minimum} and {$maximum}");
        $invalid->minimum = $minimum;
        $invalid->maximum = $maximum;

        return $invalid;
    }

    public static function notPositive(string $option): self
    {
        return self::forOption(option: $option, rule: 'must be a finite number above 0');
    }

    public static function notFiniteOrNegative(string $option): self
    {
        return self::forOption(option: $option, rule: 'must be a finite number of at least 0');
    }

    public static function notAFileMode(string $option): self
    {
        return self::forOption(option: $option, rule: 'must be an octal mode between 0 and 07777');
    }

    public static function staleShorterThanFresh(): self
    {
        return self::forOption(option: 'staleTtl', rule: 'must not be shorter than freshTtl');
    }

    public static function reservedScopeCharacter(): self
    {
        return self::forOption(option: 'scope', rule: 'must not contain {}()/\\@');
    }

    public static function directoryNotWritable(): self
    {
        return self::forOption(option: 'directory', rule: 'must be a writable directory');
    }

    public static function registryNotResolved(): self
    {
        return new self(message: 'The container must resolve CacheRegistry to a CacheRegistry.', code: self::INVALID_OPTION);
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the rule, which states it (Specification 4.8.1 §8.4; ADR-016).
     */
    public static function invalidOption(string $option, string $constraint): self
    {
        $invalid = new self(message: "Invalid cache option {$option}: {$constraint}.", code: self::INVALID_OPTION);
        $invalid->option = $option;

        return $invalid;
    }

    public static function extensionMissing(string $extension): self
    {
        $missing = new self(message: "The PHP extension {$extension} is required but not loaded or not enabled.", code: self::EXTENSION_MISSING);
        $missing->extension = $extension;

        return $missing;
    }

    public static function validateStaleWindow(int $freshTtl, int $staleTtl): void
    {
        if ($freshTtl < 1) {
            throw self::belowMinimum(option: 'freshTtl', minimum: 1);
        }

        if ($staleTtl < $freshTtl) {
            throw self::staleShorterThanFresh();
        }
    }

    /** The failure of an option whose rule this class states. */
    private static function forOption(string $option, string $rule): self
    {
        $invalid = new self(message: "Invalid cache option {$option}: {$rule}.", code: self::INVALID_OPTION);
        $invalid->option = $option;

        return $invalid;
    }
}
