<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Serialization;

use KaririCode\Cache\Core\Serialization\PhpSerializer;
use KaririCode\Cache\Exception\SerializationFailedException;
use KaririCode\Cache\ValueObject\CacheEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The allowlist admits the listed classes plus the package's envelopes,
 * malformed payloads fail with the parser's diagnostic, and the global
 * error handler is left as it was.
 */
final class PhpSerializerHardeningTest extends TestCase
{
    #[Test]
    public function allowedClassesAndEnvelopesComeBackAsThemselves(): void
    {
        $serializer = new PhpSerializer(allowedClasses: [\ArrayObject::class]);

        self::assertInstanceOf(\ArrayObject::class, $serializer->unserialize($serializer->serialize(new \ArrayObject([1]))));
        self::assertInstanceOf(CacheEntry::class, $serializer->unserialize($serializer->serialize(new CacheEntry(value: 1, createdAt: 0.0))));
    }

    #[Group('security')]
    #[Test]
    #[Group('fail-closed')]
    public function trailingBytesAreRejectedWithTheParserDiagnostic(): void
    {
        try {
            (new PhpSerializer())->unserialize('i:1;garbage');
            self::fail('trailing bytes must be rejected');
        } catch (SerializationFailedException $e) {
            self::assertSame(SerializationFailedException::CODE, $e->getCode());
            self::assertStringContainsString('offset', $e->warning ?? '');
            self::assertStringNotContainsString('offset', $e->getMessage());
        }
    }

    #[Test]
    public function serializedFalseIsAValueNotAFailure(): void
    {
        self::assertFalse((new PhpSerializer())->unserialize('b:0;'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theErrorHandlerIsRestoredAfterAFailure(): void
    {
        $marker = static fn(): bool => true;
        set_error_handler($marker);

        try {
            (new PhpSerializer())->unserialize('not serialized');
        } catch (SerializationFailedException) {
        }

        $current = set_error_handler(null);
        restore_error_handler();
        restore_error_handler();

        self::assertSame($marker, $current);
    }
}
