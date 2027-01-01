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
 * added to the list, and enums need no entry. A payload that holds an object
 * of any other class, at any depth, is refused as a whole and before PHP
 * builds anything from it: a __PHP_Incomplete_Class in its place would pass
 * for a value, and a store without a class list, such as APCu, would turn it
 * back into the original class. A listed class that no longer exists is
 * refused too. Refused and malformed payloads raise
 * SerializationFailedException::notUnserializable(), without a PHP warning.
 * A deprecation that a listed class raises is not a failure.
 *
 * Security: the PHP manual warns against unserializing untrusted input
 * even with allowed_classes. Point the cache only at backends that the
 * application alone can write to. The default admits only package envelopes;
 * application classes are admitted explicitly, those nested in other objects
 * included.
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
 * try {
 *     $safe->unserialize($objects->serialize($value));
 *     $refused = false;
 * } catch (\KaririCode\Cache\Exception\SerializationFailedException) {
 *     $refused = true;
 * }
 * assert($refused);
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

    /**
     * Whatever reads like an object other than a package envelope, with its
     * class name: every such object of a payload, and any text that looks
     * like one.
     */
    private const string OBJECT = '/[OC]:\d+:"(?!KaririCode\\\\Cache\\\\ValueObject\\\\(?:CacheEntry|TaggedEntry)")([^"]*+)"/';

    /** The head of a string, an enum case or an object: type and length. */
    private const string HEAD = '/([sSECO]):(\d+):"/';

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
            if (0 === ($severity & (E_DEPRECATED | E_USER_DEPRECATED))) {
                $warning = $message;
            }

            return true;
        });

        try {
            $this->refuseUnlistedObjects($data);

            $value = \unserialize($data, ['allowed_classes' => $this->allowedClasses]);
        } catch (SerializationFailedException $e) {
            throw $e;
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

    // ── Internal ─────────────────────────────────────────────────────────

    /**
     * Refuses a payload with an object that PHP may not restore. Reading the text
     * finds the objects that a walk over the decoded value cannot reach
     * (inside SplObjectStorage, for example), and costs one pattern match
     * when there is no object but the envelope. One match is held at a time:
     * a cached text may read like millions of objects.
     *
     * @throws SerializationFailedException with the class, when it is not listed
     */
    private function refuseUnlistedObjects(string $data): void
    {
        $offset = 0;
        $readable = [];

        do {
            $found = preg_match(self::OBJECT, $data, $object, PREG_OFFSET_CAPTURE, $offset);

            if (0 === $found) {
                return;
            }

            if (false === $found) {
                throw SerializationFailedException::notUnserializable();
            }

            $class = strtolower($object[1][0]);
            $readable[$class] ??= $this->isReadable($object[1][0]);
            $offset = $object[0][1] + strlen($object[0][0]);
        } while ($readable[$class]);

        $this->refuseUnlistedObjectsOutsideStrings($data);
    }

    /**
     * The exact answer, for a payload in which something reads like an
     * object that is not readable: skips the strings, so a cached text that
     * holds serialized data does not count. Custom formats ("C") and escaped
     * strings ("S"), which PHP no longer writes for its own types, are refused.
     *
     * @throws SerializationFailedException with the class, when it is not listed
     */
    private function refuseUnlistedObjectsOutsideStrings(string $data): void
    {
        $offset = 0;

        do {
            $found = preg_match(self::HEAD, $data, $head, PREG_OFFSET_CAPTURE, $offset);

            if (0 === $found) {
                return;
            }

            $start = false === $found ? 0 : $head[0][1] + strlen($head[0][0]);
            $length = false === $found ? 0 : (int) $head[2][0];
            $type = false === $found ? '' : $head[1][0];
            $isComplete = $length <= strlen($data) - $start;

            if ('O' === $type && $isComplete && !$this->isReadable(substr($data, $start, $length))) {
                throw SerializationFailedException::classNotListed(substr($data, $start, $length));
            }

            $offset = $start + $length;
        } while ($isComplete && in_array($type, ['s', 'E', 'O'], true));

        throw SerializationFailedException::notUnserializable();
    }

    /**
     * Class names compare as unserialize() compares them, without case. Of the
     * object names, only a listed class reaches the autoloader; the name of an
     * enum always does.
     */
    private function isReadable(string $class): bool
    {
        return in_array(strtolower($class), array_map(strtolower(...), $this->allowedClasses), true) && class_exists($class);
    }
}
