<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * The backend could not be reached: connection refused, authentication or
 * database selection rejected at connect time.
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
 *     throw ConnectionException::connectionFailed('redis', $redisException);
 *
 * References: ADR-013; SPEC-001 §7, §11.
 *
 * @see https://www.php.net/manual/en/class.runtimeexception.php
 *
 * @api
 */
final class ConnectionException extends \RuntimeException implements CacheException, Runtime
{
    public const int CONNECTION_FAILED = 8610;

    /**
     * @param string $backend Adapter name ("redis"), never a host or credential.
     */
    /** The backend that could not be reached, such as redis. */
    public private(set) string $backend = '';

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-016).
     */
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: $code, previous: $previous);
    }

    public static function connectionFailed(string $backend, ?\Throwable $previous = null): self
    {
        $failed = new self(message: "Could not connect to the {$backend} cache backend.", code: self::CONNECTION_FAILED, previous: $previous);
        $failed->backend = $backend;

        return $failed;
    }
}
