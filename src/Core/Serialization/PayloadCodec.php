<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Serialization;

use KaririCode\Cache\Contract\Compressor;
use KaririCode\Cache\Contract\Serializer;
use KaririCode\Cache\Core\Compression\NullCompressor;
use KaririCode\Cache\Exception\DecompressionFailedException;
use KaririCode\Cache\Exception\SerializationFailedException;

/**
 * Encodes values for backends that store strings: Serializer, then
 * Compressor; decoding runs the reverse.
 *
 * Shared by RedisAdapter and FilesystemAdapter, which used to repeat the
 * same two calls and took the pair as two constructor parameters.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): format and compression are chosen by
 * configuration, not by the adapter.
 * Spec V4: stateless service (final readonly class).
 *
 * Preconditions: decode() receives a payload produced by encode() with the
 * same serializer and compressor, from a trusted application-controlled backend.
 * Thread-safety: as safe to share as the injected serializer and compressor.
 *
 * Side effects: those of the injected serializer and compressor, including
 * serialization hooks for application objects.
 *
 * Example:
 * ```php
 * $codec = new \KaririCode\Cache\Core\Serialization\PayloadCodec();
 * assert($codec->decode($codec->encode(["id" => 42])) === ["id" => 42]);
 * ```
 *
 * References: ADR-005; ADR-009; SPEC-001 §7.
 *
 * @see https://www.php.net/manual/en/function.unserialize.php
 *
 * @api
 */
final readonly class PayloadCodec
{
    public function __construct(
        private Serializer $serializer = new PhpSerializer(),
        private Compressor $compressor = new NullCompressor(),
    ) {}

    /**
     * @throws SerializationFailedException when the value cannot be serialized
     */
    public function encode(mixed $value): string
    {
        return $this->compressor->compress($this->serializer->serialize($value));
    }

    /**
     * @throws SerializationFailedException when the payload does not unserialize
     * @throws DecompressionFailedException when the payload does not decompress
     */
    public function decode(string $payload): mixed
    {
        return $this->serializer->unserialize($this->compressor->decompress($payload));
    }
}
