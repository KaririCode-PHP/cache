<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A cache option that breaks one of its rules, found when the component is
 * built.
 *
 * Each named constructor is one rule and names the option, never the value
 * (E-047).
 *
 * Family Configuration; code 8640 (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8640.
 * Spec V4: exception, family Configuration (§8.4); one class per code (ADR-017).
 *
 * Preconditions: the named constructors take option names and bounds.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\InvalidOptionException::belowMinimum("capacity", 0);
 * assert($error->getCode() === 8640);
 * ```
 *
 * References: ADR-013, ADR-016, ADR-017; SPEC-001 §11; Specification 4.8.1
 * §8.4.
 *
 * @see https://www.php.net/manual/en/class.logicexception.php
 *
 * @api
 */
final class InvalidOptionException extends \LogicException implements CacheException, Configuration
{
    public const int CODE = 8640;

    /** The option whose rule is broken; empty when the rule names none. */
    public private(set) string $option = '';

    /** The lowest value the option accepts, when its rule states one. */
    public private(set) ?int $minimum = null;

    /** The highest value the option accepts, when its rule states one. */
    public private(set) ?int $maximum = null;

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function empty(string $option): self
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
        return new self(message: 'The container must resolve CacheRegistry to a CacheRegistry.');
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
        $invalid = new self(message: "Invalid cache option {$option}: {$rule}.");
        $invalid->option = $option;

        return $invalid;
    }
}
