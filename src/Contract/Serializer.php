<?php

declare(strict_types=1);

namespace KaririCode\Cache\Contract;

/**
 * Converts PHP values to bytes for backends that store strings.
 *
 * unserialize() raises CacheException for payloads it cannot decode;
 * adapters turn that into a miss and delete the entry.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): format chosen by configuration.
 * Spec V4: contract; serialization lives in infrastructure, never on domain objects (Serialization Policy).
 *
 * Preconditions: unserialize() receives output of serialize() of the
 * same implementation from a trusted application-controlled backend.
 * Thread-safety: implementations are stateless; object hooks must not
 * interleave execution where a serializer uses the process error handler.
 *
 * Side effects: implementation-dependent; object serialization hooks
 * and temporary error handlers may run.
 *
 * Example:
 * ```php
 * $serializer = new \KaririCode\Cache\Core\Serialization\PhpSerializer();
 * assert($serializer instanceof \KaririCode\Cache\Contract\Serializer);
 * assert($serializer->unserialize($serializer->serialize([42])) === [42]);
 * ```
 *
 * References: ADR-009; SPEC-001 §2.2.
 *
 * @see https://www.php.net/manual/en/function.serialize.php
 *
 * @api
 */
interface Serializer
{
    /** @throws \KaririCode\Cache\Exception\CacheException */
    public function serialize(mixed $value): string;

    /** @throws \KaririCode\Cache\Exception\CacheException */
    public function unserialize(string $data): mixed;

    public function name(): string;
}
