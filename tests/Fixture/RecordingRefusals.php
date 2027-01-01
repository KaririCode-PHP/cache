<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Fixture;

use KaririCode\Cache\Contract\RefusedEntryListener;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\SerializationFailedException;

/**
 * Test double: the key of every refused entry, with the class it was refused for.
 */
final class RecordingRefusals implements RefusedEntryListener
{
    /** @var list<array{string, ?string}> */
    public array $refused = [];

    public function onRefused(string $key, CacheException $refusal): void
    {
        $this->refused[] = [$key, $refusal instanceof SerializationFailedException ? $refusal->refusedClass : null];
    }
}
