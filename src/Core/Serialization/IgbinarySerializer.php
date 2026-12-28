<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Serialization;

use KaririCode\Cache\Contract\Serializer;
use KaririCode\Cache\Exception\ExtensionMissingException;
use KaririCode\Cache\Exception\SerializationFailedException;

/**
 * igbinary serializer: compact binary encoding of PHP values.
 *
 * Payloads are usually smaller than native serialize() output. igbinary
 * has no class allowlist, so use it only with backends that the
 * application alone can write to. A payload that PHP cannot restore raises
 * SerializationFailedException; a deprecation that a class raises is not a
 * failure.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): interchangeable Serializer.
 * Spec V4: stateless service; fails fast when ext-igbinary is missing.
 *
 * Preconditions: ext-igbinary; only backends the application alone writes to.
 * Thread-safety: no mutable serializer state; avoid interleaving calls
 * whose application-owned serialization hooks suspend execution.
 *
 * Side effects: igbinary may invoke application object serialization
 * hooks; unserialize() installs an error handler for its own duration.
 *
 * Example:
 * ```php
 * // illustrative — requires the optional igbinary PHP extension.
 * $serializer = new \KaririCode\Cache\Core\Serialization\IgbinarySerializer();
 * assert($serializer->unserialize($serializer->serialize([42])) === [42]);
 * ```
 *
 * References: ADR-009; SPEC-001 §2.2.
 *
 * @see https://github.com/igbinary/igbinary
 *
 * @api
 */
final readonly class IgbinarySerializer implements Serializer
{
    public function __construct()
    {
        if (!extension_loaded('igbinary')) {
            throw ExtensionMissingException::notLoaded('igbinary');
        }
    }

    #[\Override]
    public function serialize(mixed $value): string
    {
        $data = igbinary_serialize($value);

        if (!is_string($data)) {
            throw SerializationFailedException::notSerializable();
        }

        return $data;
    }

    #[\Override]
    public function unserialize(string $data): mixed
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            if (0 === ($severity & (E_DEPRECATED | E_USER_DEPRECATED))) {
                $warning = $message;
            }

            return true;
        });

        try {
            $value = igbinary_unserialize($data);
        } catch (\Throwable $e) {
            throw $e instanceof SerializationFailedException ? $e : SerializationFailedException::notUnserializable(previous: $e);
        } finally {
            restore_error_handler();
        }

        if (null !== $warning) {
            throw SerializationFailedException::notUnserializable($warning);
        }

        return $value;
    }

    #[\Override]
    public function name(): string
    {
        return 'igbinary';
    }
}
