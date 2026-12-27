<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Serialization;

use KaririCode\Cache\Core\Serialization\IgbinarySerializer;
use KaririCode\Cache\Core\Serialization\PhpSerializer;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\SerializationFailedException;
use KaririCode\Cache\ValueObject\CacheEntry;
use KaririCode\Cache\ValueObject\TaggedEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('security')]
final class SerializerSafetyTest extends TestCase
{
    #[Test]
    public function allowlistAlwaysAdmitsThePackageEnvelopes(): void
    {
        $serializer = new PhpSerializer(allowedClasses: []);

        $entry = $serializer->unserialize(serialize(CacheEntry::withTtl(42, 60, microtime(true))));
        $tagged = $serializer->unserialize(serialize(new TaggedEntry('v', ['t' => 1])));

        self::assertInstanceOf(CacheEntry::class, $entry);
        self::assertSame(42, $entry->value);
        self::assertInstanceOf(TaggedEntry::class, $tagged);
    }

    #[Test]
    #[Group('fail-closed')]
    public function classesOutsideTheAllowlistStayIncomplete(): void
    {
        $serializer = new PhpSerializer(allowedClasses: []);

        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $serializer->unserialize(serialize(new \ArrayObject())));
    }

    #[Test]
    #[Group('fail-closed')]
    public function defaultOnlyAdmitsPackageEnvelopesAndNoApplicationClasses(): void
    {
        $serializer = new PhpSerializer();
        $payload = serialize(new TaggedEntry(new \ArrayObject(['protected' => 'fixture']), ['t' => 1]));
        $decoded = $serializer->unserialize($payload);

        self::assertInstanceOf(TaggedEntry::class, $decoded);
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $decoded->value);
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $serializer->unserialize(serialize(new \ArrayObject())));
        self::assertSame(['id' => 42], $serializer->unserialize(serialize(['id' => 42])));
    }

    #[Test]
    #[Group('fail-closed')]
    public function allowEveryClassIsNoLongerAnOption(): void
    {
        $constructor = new \ReflectionMethod(PhpSerializer::class, '__construct');
        self::assertSame('array', (string) $constructor->getParameters()[0]->getType());
        self::assertSame([], $constructor->getParameters()[0]->getDefaultValue());
        $this->expectException(\TypeError::class);
        $constructor->getDeclaringClass()->newInstanceArgs([true]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function malformedPayloadRaisesInsteadOfWarning(): void
    {
        $this->expectException(CacheException::class);
        $this->expectExceptionCode(SerializationFailedException::CODE);

        (new PhpSerializer())->unserialize('this is not serialized');
    }

    #[Test]
    #[Group('fail-closed')]
    public function unserializableValueRaisesSerializationFailed(): void
    {
        $this->expectException(CacheException::class);
        $this->expectExceptionCode(SerializationFailedException::CODE);

        (new PhpSerializer())->serialize(static fn(): int => 1);
    }

    #[Test]
    public function serializedFalseIsNotMistakenForFailure(): void
    {
        self::assertFalse((new PhpSerializer())->unserialize(serialize(false)));
    }

    #[Test]
    #[Group('fail-closed')]
    public function igbinaryRoundTripAndMalformedPayload(): void
    {
        if (!extension_loaded('igbinary')) {
            self::markTestSkipped('ext-igbinary not loaded');
        }

        $serializer = new IgbinarySerializer();
        self::assertSame(['a' => [1, 2]], $serializer->unserialize($serializer->serialize(['a' => [1, 2]])));

        $this->expectException(CacheException::class);
        $serializer->unserialize('garbage');
    }
}
