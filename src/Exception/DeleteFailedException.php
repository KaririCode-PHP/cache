<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A cache backend refused or failed a delete.
 *
 * The cause, such as the client exception of the backend, is kept as the
 * previous exception; the message never names the key or the store (E-047).
 *
 * Family Runtime; code 8602 (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8602.
 * Spec V4: exception, family Runtime (§8.4); one class per code (ADR-017).
 *
 * Preconditions: fromBackend() takes the exception of the backend, when
 * there is one.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\DeleteFailedException::fromBackend();
 * assert($error->getCode() === 8602);
 * ```
 *
 * References: ADR-013, ADR-016, ADR-017; SPEC-001 §11; Specification 4.8.1
 * §8.4.
 *
 * @see https://www.php.net/manual/en/class.runtimeexception.php
 *
 * @api
 */
final class DeleteFailedException extends \RuntimeException implements CacheException, Runtime
{
    public const int CODE = 8602;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function fromBackend(?\Throwable $previous = null): self
    {
        return new self(message: 'Cache delete failed.', previous: $previous);
    }
}
