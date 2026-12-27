<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A PHP extension a component needs that is not loaded, or not enabled.
 *
 * Family Configuration; code 8641 (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8641.
 * Spec V4: exception, family Configuration (§8.4); one class per code (ADR-017).
 *
 * Preconditions: notLoaded() takes the extension name.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\ExtensionMissingException::notLoaded("redis");
 * assert($error->getCode() === 8641);
 * ```
 *
 * References: ADR-013, ADR-016, ADR-017; SPEC-001 §11; Specification 4.8.1
 * §8.4.
 *
 * @see https://www.php.net/manual/en/class.logicexception.php
 *
 * @api
 */
final class ExtensionMissingException extends \LogicException implements CacheException, Configuration
{
    public const int CODE = 8641;

    /** The extension that is missing. */
    public private(set) string $extension = '';

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function notLoaded(string $extension): self
    {
        $missing = new self(message: "The PHP extension {$extension} is required but not loaded or not enabled.");
        $missing->extension = $extension;

        return $missing;
    }
}
