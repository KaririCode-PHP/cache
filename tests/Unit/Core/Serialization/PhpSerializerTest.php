<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Serialization;

use KaririCode\Cache\Core\Serialization\PhpSerializer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PhpSerializerTest extends TestCase
{
    private PhpSerializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = new PhpSerializer();
    }

    #[Test]
    public function serializeAndUnserializeString(): void
    {
        $serialized = $this->serializer->serialize('hello');

        self::assertSame('hello', $this->serializer->unserialize($serialized));
    }

    #[Test]
    public function serializeAndUnserializeArray(): void
    {
        $data = ['nested' => ['a' => 1, 'b' => [2, 3]]];
        $serialized = $this->serializer->serialize($data);

        self::assertSame($data, $this->serializer->unserialize($serialized));
    }

    #[Test]
    public function serializeAndUnserializeInteger(): void
    {
        $serialized = $this->serializer->serialize(42);

        self::assertSame(42, $this->serializer->unserialize($serialized));
    }

    #[Test]
    public function serializeNull(): void
    {
        $serialized = $this->serializer->serialize(null);

        self::assertNull($this->serializer->unserialize($serialized));
    }

    #[Test]
    public function serializeObject(): void
    {
        $object = new \stdClass();
        $object->name = 'test';

        $serializer = new PhpSerializer(allowedClasses: [\stdClass::class]);
        $serialized = $serializer->serialize($object);
        $result = $serializer->unserialize($serialized);

        self::assertInstanceOf(\stdClass::class, $result);
        self::assertSame('test', $result->name);
    }

    #[Test]
    public function nameReturnsPhp(): void
    {
        self::assertSame('php', $this->serializer->name());
    }
}
