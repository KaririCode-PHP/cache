<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Exception;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Key\KeyValidator;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\ConnectionException;
use KaririCode\Cache\Exception\CredentialsRejectedException;
use KaririCode\Cache\Exception\DecompressionFailedException;
use KaririCode\Cache\Exception\DeleteFailedException;
use KaririCode\Cache\Exception\EmptyKeyException;
use KaririCode\Cache\Exception\ExtensionMissingException;
use KaririCode\Cache\Exception\FlushFailedException;
use KaririCode\Cache\Exception\InvalidOptionException;
use KaririCode\Cache\Exception\ReadFailedException;
use KaririCode\Cache\Exception\ReservedCharacterException;
use KaririCode\Cache\Exception\ReservedPrefixException;
use KaririCode\Cache\Exception\SerializationFailedException;
use KaririCode\Cache\Exception\StoreNotFoundException;
use KaririCode\Cache\Exception\WriteFailedException;
use KaririCode\Cache\Integration\Exception\CacheItemPoolException;
use KaririCode\Cache\Integration\Exception\CacheItemPoolInvalidArgumentException;
use KaririCode\Cache\Integration\Exception\SimpleCacheException;
use KaririCode\Cache\Integration\Exception\SimpleCacheInvalidArgumentException;
use KaririCode\Cache\Integration\SimpleCache;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    private const int RANGE_MIN = 8600;
    private const int RANGE_MAX = 8699;

    private const array FAMILIES = [Validation::class, NotFound::class, Configuration::class, Protocol::class, ContainerFailure::class, Runtime::class];

    /** One final class per code (ADR-017). */
    private const array CONCRETE = [
        ReadFailedException::class, WriteFailedException::class, DeleteFailedException::class, FlushFailedException::class,
        SerializationFailedException::class, DecompressionFailedException::class, ConnectionException::class,
        StoreNotFoundException::class, EmptyKeyException::class, ReservedCharacterException::class, ReservedPrefixException::class,
        InvalidOptionException::class, ExtensionMissingException::class, CredentialsRejectedException::class,
        SimpleCacheInvalidArgumentException::class, SimpleCacheException::class,
        CacheItemPoolInvalidArgumentException::class, CacheItemPoolException::class,
    ];

    /**
     * @return iterable<string, array{\Throwable, int, class-string}>
     */
    public static function factories(): iterable
    {
        yield 'read' => [ReadFailedException::fromBackend(), 8600, Runtime::class];
        yield 'write' => [WriteFailedException::fromBackend(), 8601, Runtime::class];
        yield 'delete' => [DeleteFailedException::fromBackend(), 8602, Runtime::class];
        yield 'flush' => [FlushFailedException::fromBackend(), 8603, Runtime::class];
        yield 'not serializable' => [SerializationFailedException::notSerializable(), 8604, Runtime::class];
        yield 'not unserializable' => [SerializationFailedException::notUnserializable('Error at offset 0 of 5 bytes'), 8604, Runtime::class];
        yield 'not decompressible' => [DecompressionFailedException::notDecompressible('data error'), 8605, Runtime::class];
        yield 'connection' => [ConnectionException::toBackend('redis'), 8610, Runtime::class];
        yield 'store' => [StoreNotFoundException::notRegistered(), 8620, Configuration::class];
        yield 'empty key' => [EmptyKeyException::rejected(), 8630, Configuration::class];
        yield 'reserved native character' => [ReservedCharacterException::ofNativeSet(), 8631, Configuration::class];
        yield 'reserved PSR character' => [ReservedCharacterException::ofPsrSet(), 8631, Configuration::class];
        yield 'reserved prefix' => [ReservedPrefixException::startsWith('__tag_version:'), 8632, Configuration::class];
        yield 'empty option' => [InvalidOptionException::empty('host'), 8640, Configuration::class];
        yield 'below minimum' => [InvalidOptionException::belowMinimum(option: 'capacity', minimum: 0), 8640, Configuration::class];
        yield 'outside range' => [InvalidOptionException::outsideRange(option: 'port', minimum: 0, maximum: 65535), 8640, Configuration::class];
        yield 'not positive' => [InvalidOptionException::notPositive('beta'), 8640, Configuration::class];
        yield 'not finite or negative' => [InvalidOptionException::notFiniteOrNegative('timeout'), 8640, Configuration::class];
        yield 'not a file mode' => [InvalidOptionException::notAFileMode('directoryMode'), 8640, Configuration::class];
        yield 'stale shorter than fresh' => [InvalidOptionException::staleShorterThanFresh(), 8640, Configuration::class];
        yield 'reserved scope character' => [InvalidOptionException::reservedScopeCharacter(), 8640, Configuration::class];
        yield 'directory not writable' => [InvalidOptionException::directoryNotWritable(), 8640, Configuration::class];
        yield 'registry not resolved' => [InvalidOptionException::registryNotResolved(), 8640, Configuration::class];
        yield 'extension missing' => [ExtensionMissingException::notLoaded('redis'), 8641, Configuration::class];
        yield 'credentials rejected' => [CredentialsRejectedException::byBackend('redis'), 8642, Configuration::class];
        yield 'psr-16 key' => [SimpleCacheInvalidArgumentException::fromInvalidKey(EmptyKeyException::rejected()), 8650, Configuration::class];
        yield 'psr-16 failure' => [SimpleCacheException::fromCacheFailure(FlushFailedException::fromBackend()), 8651, Runtime::class];
        yield 'psr-6 key' => [CacheItemPoolInvalidArgumentException::fromInvalidKey(EmptyKeyException::rejected()), 8652, Configuration::class];
        yield 'psr-6 failure' => [CacheItemPoolException::fromCacheFailure(FlushFailedException::fromBackend()), 8653, Runtime::class];
    }

    /**
     * @param class-string $family
     */
    #[DataProvider('factories')]
    #[Test]
    public function factoryCodeFamilyAndMarker(\Throwable $exception, int $code, string $family): void
    {
        self::assertSame($code, $exception->getCode());
        self::assertGreaterThanOrEqual(self::RANGE_MIN, $code);
        self::assertLessThanOrEqual(self::RANGE_MAX, $code);
        self::assertInstanceOf($family, $exception);
        self::assertInstanceOf(CacheException::class, $exception);
        self::assertInstanceOf(ExceptionInterface::class, $exception);
    }

    #[Test]
    public function eachExceptionTakesTheFamilyOfWhoCanFixIt(): void
    {
        // Specification 4.8.1 §8.4: a misuse is Configuration; 6.0.0 drops the 5.0 families (ADR-016, ADR-017).
        foreach (self::CONCRETE as $class) {
            $families = array_values(array_filter(self::FAMILIES, static fn(string $family): bool => is_subclass_of($class, $family)));

            self::assertCount(1, $families, "{$class} must implement one family");
            self::assertTrue(is_subclass_of($class, CacheException::class), $class);
            self::assertTrue((new \ReflectionClass($class))->isFinal(), $class);
        }
    }

    #[Test]
    public function eachFailureKeepsItsDataTyped(): void
    {
        $range = InvalidOptionException::outsideRange(option: 'port', minimum: 0, maximum: 65535);
        $minimum = InvalidOptionException::belowMinimum(option: 'capacity', minimum: 0);
        $extension = ExtensionMissingException::notLoaded('apcu');
        $warning = SerializationFailedException::notUnserializable('Error at offset 0 of 5 bytes');
        $native = ReservedCharacterException::ofNativeSet();
        $psr = ReservedCharacterException::ofPsrSet();
        $prefix = ReservedPrefixException::startsWith('__tag_version:');

        self::assertSame(['port', 0, 65535], [$range->option, $range->minimum, $range->maximum]);
        self::assertSame(['capacity', 0, null], [$minimum->option, $minimum->minimum, $minimum->maximum]);
        self::assertSame('apcu', $extension->extension);
        self::assertSame('staleTtl', InvalidOptionException::staleShorterThanFresh()->option);
        self::assertSame('Error at offset 0 of 5 bytes', $warning->warning);
        self::assertStringNotContainsString('offset', $warning->getMessage());
        self::assertNull(DecompressionFailedException::notDecompressible()->warning);
        self::assertSame('{}()/\\@', $native->reserved);
        self::assertSame('{}()/\\@:', $psr->reserved);
        self::assertSame('__tag_version:', $prefix->prefix);
        self::assertSame('redis', ConnectionException::toBackend('redis')->backend);
        self::assertSame('redis', CredentialsRejectedException::byBackend('redis')->backend);
    }

    #[Test]
    public function noExceptionCanBeBuiltWithNew(): void
    {
        foreach (self::CONCRETE as $class) {
            self::assertTrue((new \ReflectionMethod($class, '__construct'))->isPrivate(), $class);
        }
    }

    #[Test]
    public function everyDeclaredCodeIsUniqueAndInRange(): void
    {
        $codes = [];

        foreach (self::CONCRETE as $class) {
            foreach ((new \ReflectionClass($class))->getReflectionConstants() as $constant) {
                $value = $constant->getValue();

                if ($constant->isPublic() && is_int($value)) {
                    self::assertGreaterThanOrEqual(self::RANGE_MIN, $value, "{$class}::{$constant->getName()}");
                    self::assertLessThanOrEqual(self::RANGE_MAX, $value, "{$class}::{$constant->getName()}");
                    $codes[] = $value;
                }
            }
        }

        self::assertCount(count($codes), array_unique($codes), 'codes must be unique');
        self::assertCount(18, $codes);
        self::assertCount(count(self::CONCRETE), $codes, 'one code per class');
    }

    #[Group('security')]
    #[Test]
    public function messagesNeverEchoARejectedValue(): void
    {
        $sensitive = 'user:alice@example.com';
        $messages = [];

        foreach (['{' . $sensitive, '', $sensitive . '/x'] as $key) {
            try {
                KeyValidator::check($key);
            } catch (EmptyKeyException|ReservedCharacterException $e) {
                $messages[] = $e->getMessage();
            }
        }

        try {
            (new SimpleCache(new Cache(new ArrayAdapter())))->get($sensitive);
        } catch (SimpleCacheInvalidArgumentException $e) {
            $messages[] = $e->getMessage();
        }

        try {
            (new CacheRegistry())->store($sensitive);
        } catch (StoreNotFoundException $e) {
            $messages[] = $e->getMessage();
        }

        try {
            new ArrayAdapter(maxItems: -987654);
        } catch (InvalidOptionException $e) {
            $messages[] = $e->getMessage();
        }

        self::assertCount(6, $messages);

        foreach ($messages as $message) {
            self::assertStringNotContainsString('alice', $message);
            self::assertStringNotContainsString('987654', $message);
        }
    }

    #[Test]
    public function previousExceptionIsKept(): void
    {
        $cause = new \RuntimeException('socket closed');

        self::assertSame($cause, ReadFailedException::fromBackend($cause)->getPrevious());
        self::assertSame($cause, ConnectionException::toBackend('redis', $cause)->getPrevious());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => ['', EmptyKeyException::CODE];

        foreach (str_split('{}()/\@') as $char) {
            yield "reserved {$char}" => ["a{$char}b", ReservedCharacterException::CODE];
        }
    }

    #[DataProvider('invalidKeys')]
    #[Test]
    public function nativeValidationRejects(string $key, int $code): void
    {
        $this->expectException(CacheException::class);
        $this->expectExceptionCode($code);

        KeyValidator::check($key);
    }

    #[Test]
    public function nativeValidationAcceptsColonAndCommonKeys(): void
    {
        foreach (['user:42', 'a.b_c-d', 'tenant:1:users:7', str_repeat('k', 250)] as $key) {
            KeyValidator::check($key);
        }

        $this->addToAssertionCount(4);
    }

    #[Test]
    public function psrStrictValidationRejectsColon(): void
    {
        $this->expectException(ReservedCharacterException::class);

        KeyValidator::check('user:42', psrStrict: true);
    }

    #[Test]
    public function staleWindowValidation(): void
    {
        InvalidOptionException::validateStaleWindow(freshTtl: 1, staleTtl: 1);

        foreach ([[0, 10], [10, 5]] as [$fresh, $stale]) {
            try {
                InvalidOptionException::validateStaleWindow(freshTtl: $fresh, staleTtl: $stale);
                self::fail("window {$fresh}/{$stale} must be rejected");
            } catch (InvalidOptionException $e) {
                self::assertSame(InvalidOptionException::CODE, $e->getCode());
            }
        }
    }

    #[Test]
    public function aStaleWindowNamesTheBoundItBreaks(): void
    {
        $failures = [];

        foreach ([[0, 10], [10, 5]] as [$fresh, $stale]) {
            try {
                InvalidOptionException::validateStaleWindow(freshTtl: $fresh, staleTtl: $stale);
            } catch (InvalidOptionException $e) {
                $failures[] = [$e->option, $e->minimum];
            }
        }

        self::assertSame([['freshTtl', 1], ['staleTtl', null]], $failures);
    }

    #[Test]
    public function eachRuleOfKeysNamesItsReservedSet(): void
    {
        $reserved = [];

        foreach ([false, true] as $psrStrict) {
            try {
                KeyValidator::check('a{b', psrStrict: $psrStrict);
            } catch (ReservedCharacterException $e) {
                $reserved[] = $e->reserved;
            }
        }

        self::assertSame(['{}()/\\@', '{}()/\\@:'], $reserved);
    }
}
