<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A compressed cache payload that does not decompress.
 *
 * Adapters catch it, delete the entry and report a miss. The warning PHP
 * raised is typed data, never part of the message.
 *
 * Family Runtime; code 8605 (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8605.
 * Spec V4: exception, family Runtime (§8.4); one class per code (ADR-017).
 *
 * Preconditions: notDecompressible() takes the warning PHP raised, when it
 * raised one.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\DecompressionFailedException::notDecompressible();
 * assert($error->getCode() === 8605);
 * ```
 *
 * References: ADR-013, ADR-016, ADR-017; SPEC-001 §11; Specification 4.8.1
 * §8.4.
 *
 * @see https://www.php.net/manual/en/class.runtimeexception.php
 *
 * @api
 */
final class DecompressionFailedException extends \RuntimeException implements CacheException, Runtime
{
    public const int CODE = 8605;

    /** The warning PHP raised while decompressing; never part of the message. */
    public private(set) ?string $warning = null;

    private function __construct(string $message)
    {
        parent::__construct(message: $message, code: self::CODE);
    }

    public static function notDecompressible(?string $warning = null): self
    {
        $failed = new self(message: 'A compressed cache payload could not be decompressed.');
        $failed->warning = $warning;

        return $failed;
    }
}
