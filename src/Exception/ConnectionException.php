<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The backend connection failed or database selection was refused; a
 * rejected credential is reported separately by CredentialsRejectedException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8610.
 * Spec V4: exception, family Runtime (§8.4); semantic factory.
 *
 * Preconditions: none.
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\ConnectionException::toBackend("redis");
 * assert($error->getCode() === 8610);
 * ```
 *
 * References: ADR-013; SPEC-001 §7, §11.
 *
 * @see https://www.php.net/manual/en/class.runtimeexception.php
 *
 * @api
 */
final class ConnectionException extends \RuntimeException implements CacheException, Runtime
{
    public const int CODE = 8610;

    /**
     * @param string $backend Adapter name ("redis"), never a host or credential.
     */
    /** The backend that could not be reached, such as redis. */
    public private(set) string $backend = '';

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function toBackend(string $backend, ?\Throwable $previous = null): self
    {
        $failed = new self(message: "Could not connect to the {$backend} cache backend.", previous: $previous);
        $failed->backend = $backend;

        return $failed;
    }
}
