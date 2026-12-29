<?php

declare(strict_types=1);

namespace KaririCode\Cache\Core\Compression;

use KaririCode\Cache\Contract\Compressor;

/**
 * Pass-through compressor, the default of the serializing adapters.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): Null Object behind the Compressor port.
 * Spec V4: stateless service.
 *
 * Preconditions: none.
 * Thread-safety: stateless; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 * ```php
 * $compressor = new \KaririCode\Cache\Core\Compression\NullCompressor();
 * $text = str_repeat("cache", 500);
 * assert($compressor->decompress($compressor->compress($text)) === $text);
 * ```
 *
 * References: ADR-005.
 *
 * @see https://en.wikipedia.org/wiki/Null_object_pattern
 *
 * @api
 */
final readonly class NullCompressor implements Compressor
{
    #[\Override]
    public function compress(string $data): string
    {
        return $data;
    }

    #[\Override]
    public function decompress(string $data): string
    {
        return $data;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }
}
