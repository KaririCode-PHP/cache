<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Serialization;

use KaririCode\Cache\Core\Serialization\IgbinarySerializer;
use KaririCode\Cache\Core\Serialization\PhpSerializer;
use KaririCode\Cache\Enum\EvictionStrategy;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\SerializationFailedException;
use KaririCode\Cache\Tests\Fixture\PrivateHolder;
use KaririCode\Cache\Tests\Fixture\WakeupRecorder;
use KaririCode\Cache\ValueObject\CacheEntry;
use KaririCode\Cache\ValueObject\TaggedEntry;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @return iterable<string, array{string, list<class-string>}>
     */
    public static function payloadsWithAnUnreadableObject(): iterable
    {
        $unlisted = new WakeupRecorder();
        $storage = new \SplObjectStorage();
        $storage[$unlisted] = 1;
        $cycle = new PrivateHolder(null);
        $cycle->hold([$cycle, 'text O:1:"x"', $unlisted]);
        $deep = $unlisted;
        for ($level = 0; $level < 2_000; ++$level) {
            $deep = [$deep];
        }

        yield 'the value itself' => [serialize($unlisted), []];
        yield 'a built-in class' => [serialize(new \ArrayObject()), []];
        yield 'inside the package envelope' => [serialize(new TaggedEntry($unlisted, ['t' => 1])), []];
        yield 'inside an array' => [serialize(['a' => ['b' => $unlisted]]), []];
        yield 'in a private property of a listed object' => [serialize(new PrivateHolder($unlisted)), [PrivateHolder::class]];
        yield 'in an array of a listed object' => [serialize(new PrivateHolder([1, $unlisted])), [PrivateHolder::class]];
        yield 'in a listed ArrayObject' => [serialize(new \ArrayObject([$unlisted])), [\ArrayObject::class]];
        yield 'in a listed SplObjectStorage' => [serialize($storage), [\SplObjectStorage::class]];
        yield 'behind a cycle and a text that looks like an object' => [serialize($cycle), [PrivateHolder::class]];
        yield 'two thousand arrays deep' => [serialize($deep), []];
        yield 'after a text that hides the next object' => [serialize(['O:1:"', $unlisted, 's:99:"']), []];
        yield 'after an enum' => [serialize([EvictionStrategy::Lru, $unlisted]), []];
        yield 'after an escaped string' => ['a:2:{i:0;S:3:"\\4f:a";i:1;O:8:"stdClass":0:{}}', []];
        yield 'behind an escaped string that shifts the reading' => ['a:2:{i:0;S:26:"\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41\\41s:26:"";i:1;O:8:"stdClass":0:{}}', []];
        yield 'in another case' => ['O:9:"eXcEpTiOn":0:{}', []];
        yield 'a listed class that does not exist' => ['O:12:"Shop\\Product":0:{}', ['Shop\\Product']];
    }

    /**
     * @param list<class-string> $allowedClasses
     */
    #[DataProvider('payloadsWithAnUnreadableObject')]
    #[Test]
    #[Group('fail-closed')]
    public function anObjectOutsideTheAllowlistMakesTheValueUnreadable(string $payload, array $allowedClasses): void
    {
        WakeupRecorder::$wakeups = 0;

        try {
            (new PhpSerializer($allowedClasses))->unserialize($payload);
            self::fail('an object that the list does not admit must refuse the whole value');
        } catch (SerializationFailedException $e) {
            self::assertSame(SerializationFailedException::CODE, $e->getCode());
            self::assertSame(0, WakeupRecorder::$wakeups);
        }
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function refusedClasses(): iterable
    {
        $unlisted = new WakeupRecorder();

        yield 'the value itself' => [serialize($unlisted), WakeupRecorder::class];
        yield 'behind listed objects and a text that looks like an object' => [serialize([new PrivateHolder(1), 'O:1:"x"', $unlisted]), WakeupRecorder::class];
        yield 'as the payload writes it' => ['O:9:"eXcEpTiOn":0:{}', 'eXcEpTiOn'];
        yield 'a custom format, which names no class that could be listed' => ['C:8:"stdClass":0:{}', null];
        yield 'no serialized data' => ['O:', null];
        yield 'an object that ends too soon' => ['O:99:"stdClass":0:{}', null];
    }

    #[DataProvider('refusedClasses')]
    #[Test]
    public function theRefusedClassIsNamedInAPropertyAndNotInTheMessage(string $payload, ?string $class): void
    {
        try {
            (new PhpSerializer([PrivateHolder::class]))->unserialize($payload);
            self::fail('the payload is not readable');
        } catch (SerializationFailedException $refusal) {
            self::assertSame($class, $refusal->refusedClass);
            self::assertStringNotContainsString($class ?? 'stdClass', $refusal->getMessage());
        }
    }

    /**
     * @return iterable<string, array{mixed, list<class-string>}>
     */
    public static function readableValues(): iterable
    {
        $text = serialize(new WakeupRecorder());

        yield 'array' => [['id' => 42], []];
        yield 'a text that holds a serialized object' => [$text, []];
        yield 'such a text inside the package envelope' => [new TaggedEntry(['session' => $text, 'n' => null, 'f' => 1.5e30]), []];
        yield 'such a text beside a listed object and an enum' => [[new \ArrayObject([$text]), EvictionStrategy::Lru, $text], [\ArrayObject::class]];
        yield 'enum' => [[EvictionStrategy::Sieve], []];
        yield 'many listed objects' => [[new \ArrayObject([1]), new PrivateHolder(new \ArrayObject([2]))], [\ArrayObject::class, PrivateHolder::class]];
    }

    /**
     * @param list<class-string> $allowedClasses
     */
    #[DataProvider('readableValues')]
    #[Test]
    public function valuesWithoutUnlistedObjectsComeBackEqual(mixed $value, array $allowedClasses): void
    {
        $serializer = new PhpSerializer($allowedClasses);

        self::assertEquals($value, $serializer->unserialize($serializer->serialize($value)));
    }

    /**
     * @return iterable<string, array{list<class-string>, string}>
     */
    public static function textsFullOfObjectNames(): iterable
    {
        yield 'an unlisted class' => [[], 'O:1:""'];
        yield 'a listed class' => [[\ArrayObject::class], 'O:11:"ArrayObject"'];
    }

    /**
     * @param list<class-string> $allowedClasses
     */
    #[DataProvider('textsFullOfObjectNames')]
    #[Test]
    public function aTextFullOfObjectNamesNeedsLittleMoreMemoryThanItsSize(array $allowedClasses, string $name): void
    {
        $serializer = new PhpSerializer($allowedClasses);
        $text = str_repeat($name, intdiv(2 * 1024 ** 2, strlen($name)));
        $payload = $serializer->serialize($text);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $restored = $serializer->unserialize($payload);

        self::assertLessThan(3 * strlen($payload), memory_get_peak_usage() - $before);
        self::assertSame($text, $restored);
    }

    #[Test]
    public function aDeprecationWhileAListedObjectIsRestoredIsNotAFailure(): void
    {
        $restored = (new PhpSerializer([WakeupRecorder::class]))->unserialize(self::objectWithADynamicProperty());

        self::assertInstanceOf(WakeupRecorder::class, $restored);
        self::assertSame(['extra' => 5], get_object_vars($restored));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWarningAfterADeprecationStillRefusesThePayload(): void
    {
        $this->expectException(CacheException::class);
        $this->expectExceptionCode(SerializationFailedException::CODE);

        (new PhpSerializer([WakeupRecorder::class]))->unserialize(self::objectWithADynamicProperty() . 'garbage');
    }

    #[Test]
    public function igbinaryRestoresAnObjectThatRaisesADeprecation(): void
    {
        if (!extension_loaded('igbinary')) {
            self::markTestSkipped('ext-igbinary not loaded');
        }

        $object = (new PhpSerializer([WakeupRecorder::class]))->unserialize(self::objectWithADynamicProperty());
        $serializer = new IgbinarySerializer();
        $restored = $serializer->unserialize($serializer->serialize($object));

        self::assertInstanceOf(WakeupRecorder::class, $restored);
        self::assertSame(['extra' => 5], get_object_vars($restored));
    }

    #[Test]
    public function theAllowlistIgnoresTheCaseOfAClassName(): void
    {
        /** @var list<class-string> $lowercase */
        $lowercase = ['arrayobject'];

        self::assertInstanceOf(\ArrayObject::class, (new PhpSerializer($lowercase))->unserialize(serialize(new \ArrayObject())));
    }

    #[Test]
    public function aListedObjectThatContainsItselfComesBack(): void
    {
        $holder = new PrivateHolder(null);
        $holder->hold($holder);
        $serializer = new PhpSerializer([PrivateHolder::class]);
        $restored = $serializer->unserialize($serializer->serialize($holder));

        self::assertInstanceOf(PrivateHolder::class, $restored);
        self::assertSame($restored, $restored->content());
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

    /**
     * PHP reports a dynamic property as deprecated and restores the object.
     */
    private static function objectWithADynamicProperty(): string
    {
        return sprintf('O:%d:"%s":1:{s:5:"extra";i:5;}', strlen(WakeupRecorder::class), WakeupRecorder::class);
    }
}
