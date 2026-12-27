<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Serialization;

use KaririCode\Cache\Contract\Serializer;
use KaririCode\Cache\Exception\SerializationFailedException;
use KaririCode\Cache\ValueObject\CacheEntry;
use KaririCode\Cache\ValueObject\TaggedEntry;

/**
 * Native serialize()/unserialize() with an explicit restrictive class allowlist.
 *
 * The envelopes this package persists (CacheEntry, TaggedEntry) are always
 * added to a restrictive allowlist; without that, a hardened allowlist
 * turned every cached entry into __PHP_Incomplete_Class (fixed in 4.1.0).
 * Malformed payloads raise SerializationFailedException::notUnserializable() instead
 * of emitting a PHP warning and returning false.
 *
 * Security: the PHP manual warns against unserializing untrusted input
 * even with allowed_classes. Point the cache only at backends that the
 * application alone can write to. The default admits only package envelopes;
 * application classes are admitted explicitly.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): adapters depend on the Serializer
 * contract, not on a format.
 * Spec V4: stateless service (final readonly class).
 *
 * Preconditions: payloads come from backends the application alone writes to.
 * Thread-safety: no mutable serializer state; avoid interleaving calls
 * whose application-owned serialization hooks suspend execution.
 *
 * Side effects: PHP may invoke application object serialization hooks;
 * unserialize() installs an error handler for its own duration.
 *
 * Example:
 * ```php
 * use KaririCode\Cache\Core\Serialization\PhpSerializer;
 *
 * $safe = new PhpSerializer();
 * assert($safe->unserialize($safe->serialize(['id' => 42])) === ['id' => 42]);
 * $objects = new PhpSerializer(allowedClasses: [\stdClass::class]);
 * $value = (object) ['id' => 42];
 * assert($objects->unserialize($objects->serialize($value)) == $value);
 * ```
 *
 * References: ADR-009; ADR-019; SPEC-001 §2.2.
 *
 * @see https://www.php.net/manual/en/function.unserialize.php
 *
 * @api
 */
final readonly class PhpSerializer implements Serializer
{
    private const array ENVELOPE_CLASSES = [CacheEntry::class, TaggedEntry::class];

    /** @var list<class-string> */
    private array $allowedClasses;

    /**
     * @param list<class-string> $allowedClasses only these application classes
     *                           (package envelopes are always added).
     */
    public function __construct(array $allowedClasses = [])
    {
        $this->allowedClasses = array_values(array_unique([...$allowedClasses, ...self::ENVELOPE_CLASSES]));
    }

    #[\Override]
    public function serialize(mixed $value): string
    {
        try {
            return \serialize($value);
        } catch (\Throwable $e) {
            throw SerializationFailedException::notSerializable($e);
        }
    }

    #[\Override]
    public function unserialize(string $data): mixed
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $value = \unserialize($data, ['allowed_classes' => $this->allowedClasses]);
        } catch (\Throwable $e) {
            throw SerializationFailedException::notUnserializable(previous: $e);
        } finally {
            restore_error_handler();
        }

        if (null !== $warning || (false === $value && 'b:0;' !== $data)) {
            throw SerializationFailedException::notUnserializable($warning);
        }

        return $value;
    }

    #[\Override]
    public function name(): string
    {
        return 'php';
    }
}
