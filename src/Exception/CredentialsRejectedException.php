<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Configuration;

/**
 * A cache backend that rejects the credentials the component was given.
 *
 * Only a change of the setup fixes it, so it is a Configuration fault
 * (E-075), apart from ConnectionException, a backend that cannot be
 * reached. The message never repeats a credential.
 *
 * Family Configuration; code 8642 (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8642.
 * Spec V4: exception, family Configuration (§8.4); one class per code (ADR-017).
 *
 * Preconditions: byBackend() takes the backend name and, when the client
 * raised one, its exception.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\CredentialsRejectedException::byBackend("redis");
 * assert($error->getCode() === 8642);
 * ```
 *
 * References: ADR-016, ADR-017; Specification 4.8.1 §8.4, E-047, E-075.
 *
 * @see https://www.php.net/manual/en/class.runtimeexception.php
 *
 * @api
 */
final class CredentialsRejectedException extends \RuntimeException implements CacheException, Configuration
{
    public const int CODE = 8642;

    /** The backend that rejected the credentials, such as redis. */
    public private(set) string $backend = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function byBackend(string $backend, ?\Throwable $previous = null): self
    {
        $rejected = new self(message: "The {$backend} cache backend rejected the configured credentials.", previous: $previous);
        $rejected->backend = $backend;

        return $rejected;
    }
}
