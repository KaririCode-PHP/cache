<?php

declare(strict_types=1);

namespace KaririCode\Cache\ValueObject;

use KaririCode\Cache\Exception\SerializationFailedException;

/**
 * Envelope persisted in the backend by TagAwareCache.
 *
 * Carries the value, the tag versions captured before the value was
 * computed, and the XFetch metadata (logical expiry and recompute cost).
 * A dedicated class replaces the 4.0 array envelope, which could not be
 * told apart from a user array shaped the same way.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): readonly envelope.
 * Spec V4: DPO (final readonly class, no behaviour).
 *
 * Preconditions: tagVersions were read before the value was computed.
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none. Restoring a stored entry that lacks a property fails.
 *
 * Example:
 * ```php
 * $entry = new \KaririCode\Cache\ValueObject\TaggedEntry([42], ["user:42" => "v1"]);
 * assert($entry->value === [42]);
 * assert($entry->tagVersions["user:42"] === "v1");
 * ```
 *
 * References: ADR-012.
 *
 * @see https://www.vldb.org/pvldb/vol8/p886-vattani.pdf
 *
 * @api
 */
final readonly class TaggedEntry
{
    /**
     * @param array<string, int> $tagVersions tag => version at write time
     */
    public function __construct(
        public mixed $value,
        public array $tagVersions = [],
        public ?float $expiresAt = null,
        public float $delta = 0.0,
    ) {}

    /**
     * Restores a stored entry; a property it lacks would only fail when a
     * cache reads it.
     *
     * @internal called by the serializers
     *
     * @param array{value?: mixed, tagVersions?: array<string, int>, expiresAt?: float|null, delta?: float} $data
     *
     * @throws SerializationFailedException when a property is missing
     */
    public function __unserialize(array $data): void
    {
        if (!array_key_exists('value', $data) || !array_key_exists('expiresAt', $data) || !isset($data['tagVersions'], $data['delta'])) {
            throw SerializationFailedException::notUnserializable();
        }

        $this->value = $data['value'];
        $this->tagVersions = $data['tagVersions'];
        $this->expiresAt = $data['expiresAt'];
        $this->delta = $data['delta'];
    }
}
