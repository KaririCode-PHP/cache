<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Serialization;

use KaririCode\Cache\Contract\Serializer;
use KaririCode\Cache\Core\Serialization\IgbinarySerializer;
use KaririCode\Cache\Core\Serialization\PhpSerializer;
use KaririCode\Cache\Exception\SerializationFailedException;
use KaririCode\Cache\ValueObject\CacheEntry;
use KaririCode\Cache\ValueObject\TaggedEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * An envelope that lacks one of its properties, or holds one of another type,
 * is refused when it is decoded, not when a cache reads the property.
 */
#[Group('security')]
final class DamagedEnvelopeTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, array<string, mixed>}>
     */
    public static function damagedEnvelopes(): iterable
    {
        $entry = ['value' => 1, 'createdAt' => 1.0, 'expiresAt' => null, 'delta' => 0.0, 'tags' => []];
        $tagged = ['value' => 1, 'tagVersions' => [], 'expiresAt' => null, 'delta' => 0.0];

        foreach ([CacheEntry::class => $entry, TaggedEntry::class => $tagged] as $class => $properties) {
            yield "{$class} without properties" => [$class, []];

            foreach (array_keys($properties) as $name) {
                yield "{$class} without {$name}" => [$class, array_diff_key($properties, [$name => true])];
            }

            yield "{$class} with a text as delta" => [$class, ['delta' => 'soon'] + $properties];
            yield "{$class} with a text as expiresAt" => [$class, ['expiresAt' => 'soon'] + $properties];
        }
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $properties
     */
    #[DataProvider('damagedEnvelopes')]
    #[Test]
    #[Group('fail-closed')]
    public function nativePayloadsOfADamagedEnvelopeAreRefused(string $class, array $properties): void
    {
        $this->expectException(SerializationFailedException::class);

        (new PhpSerializer())->unserialize($this->envelope($class, $properties));
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $properties
     */
    #[DataProvider('damagedEnvelopes')]
    #[Test]
    #[Group('fail-closed')]
    public function igbinaryPayloadsOfADamagedEnvelopeAreRefused(string $class, array $properties): void
    {
        $serializer = $this->igbinary();
        // Same length, so that the binary payload stays valid under the real name.
        $double = str_repeat('X', strlen($class));
        $incomplete = unserialize($this->envelope($double, $properties), ['allowed_classes' => false]);
        $payload = str_replace($double, $class, $serializer->serialize($incomplete));

        self::assertStringContainsString($class, $payload);
        $this->expectException(SerializationFailedException::class);

        $serializer->unserialize($payload);
    }

    #[Test]
    public function wholeEnvelopesComeBackEqual(): void
    {
        $entry = new CacheEntry(value: ['a' => null], createdAt: 1.5, expiresAt: 2.5, delta: 0.25, tags: ['t']);
        $tagged = new TaggedEntry(value: $entry, tagVersions: ['t' => 7], expiresAt: null, delta: 0.5);
        $serializers = extension_loaded('igbinary') ? [new PhpSerializer(), $this->igbinary()] : [new PhpSerializer()];

        foreach ($serializers as $serializer) {
            self::assertEquals($entry, $serializer->unserialize($serializer->serialize($entry)));
            self::assertEquals($tagged, $serializer->unserialize($serializer->serialize($tagged)));
        }
    }

    #[Test]
    public function anEntryWrittenBySixStaysReadable(): void
    {
        $payload = 'O:39:"KaririCode\Cache\ValueObject\CacheEntry":5:{s:5:"value";i:42;s:9:"createdAt";d:1;s:9:"expiresAt";N;s:5:"delta";d:0;s:4:"tags";a:1:{i:0;s:1:"t";}}';

        self::assertEquals(new CacheEntry(value: 42, createdAt: 1.0, tags: ['t']), (new PhpSerializer())->unserialize($payload));
    }

    /**
     * @param array<string, mixed> $properties
     */
    private function envelope(string $class, array $properties): string
    {
        return sprintf('O:%d:"%s":%s', strlen($class), $class, substr(serialize($properties), 2));
    }

    private function igbinary(): Serializer
    {
        if (!extension_loaded('igbinary')) {
            self::markTestSkipped('ext-igbinary not loaded');
        }

        return new IgbinarySerializer();
    }
}
