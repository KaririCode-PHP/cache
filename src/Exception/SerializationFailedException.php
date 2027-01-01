<?php

declare(strict_types=1);

namespace KaririCode\Cache\Exception;

use KaririCode\Contract\Exception\Runtime;

/**
 * A value the serializer cannot encode, or a stored payload it cannot
 * decode.
 *
 * Adapters catch a payload that does not decode, delete the entry and
 * report a miss. The warning PHP raised is typed data, never part of the
 * message.
 *
 * Family Runtime; code 8604 (`CODE`), in the block of CacheException.
 *
 * ARFA 1.3 P5 (Continuous Observability): code 8604.
 * Spec V4: exception, family Runtime (§8.4); one class per code (ADR-017).
 *
 * Preconditions: notUnserializable() takes the warning PHP raised, when it
 * raised one.
 *
 * Thread-safety: immutable once thrown.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $error = \KaririCode\Cache\Exception\SerializationFailedException::notSerializable();
 * assert($error->getCode() === 8604);
 * ```
 *
 * References: ADR-013, ADR-016, ADR-017; SPEC-001 §11; Specification 4.8.1
 * §8.4.
 *
 * @see https://www.php.net/manual/en/class.runtimeexception.php
 *
 * @api
 */
final class SerializationFailedException extends \RuntimeException implements CacheException, Runtime
{
    public const int CODE = 8604;

    /** The warning PHP raised while decoding a payload; never part of the message. */
    public private(set) ?string $warning = null;

    /** The class in a payload that the serializer does not list, or that does not exist; never part of the message. */
    public private(set) ?string $refusedClass = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(message: $message, code: self::CODE, previous: $previous);
    }

    public static function notSerializable(?\Throwable $previous = null): self
    {
        return new self(message: 'A value could not be serialized for the cache.', previous: $previous);
    }

    public static function classNotListed(string $class): self
    {
        $refused = new self('A cached payload holds an object of a class that the serializer does not list, or that does not exist.');
        $refused->refusedClass = $class;

        return $refused;
    }

    public static function notUnserializable(?string $warning = null, ?\Throwable $previous = null): self
    {
        $failed = new self(message: 'A cached payload could not be unserialized.', previous: $previous);
        $failed->warning = $warning;

        return $failed;
    }
}
