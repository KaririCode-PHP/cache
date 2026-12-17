<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Exception;

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Exception\BackendException;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\ConfigurationException;
use KaririCode\Cache\Exception\ConnectionException;
use KaririCode\Cache\Exception\InvalidKeyException;
use KaririCode\Cache\Exception\StoreNotFoundException;
use KaririCode\Cache\Integration\Exception\Psr16CacheException;
use KaririCode\Cache\Integration\Exception\Psr16InvalidArgumentException;
use KaririCode\Cache\Integration\Exception\Psr6CacheException;
use KaririCode\Cache\Integration\Exception\Psr6InvalidArgumentException;
use KaririCode\Cache\Integration\Psr16Bridge;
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

    private const array CONCRETE = [
        BackendException::class, ConnectionException::class, StoreNotFoundException::class, InvalidKeyException::class,
        ConfigurationException::class, Psr16InvalidArgumentException::class, Psr16CacheException::class,
        Psr6InvalidArgumentException::class, Psr6CacheException::class,
    ];

    /**
     * @return iterable<string, array{\Throwable, int, class-string}>
     */
    public static function factories(): iterable
    {
        yield 'read' => [BackendException::readFailed(), 8600, Runtime::class];
        yield 'write' => [BackendException::writeFailed(), 8601, Runtime::class];
        yield 'delete' => [BackendException::deleteFailed(), 8602, Runtime::class];
        yield 'flush' => [BackendException::flushFailed(), 8603, Runtime::class];
        yield 'serialization' => [BackendException::serializationFailed('offset 0'), 8604, Runtime::class];
        yield 'not serializable' => [BackendException::notSerializable(), 8604, Runtime::class];
        yield 'not unserializable' => [BackendException::notUnserializable('Error at offset 0 of 5 bytes'), 8604, Runtime::class];
        yield 'decompression' => [BackendException::decompressionFailed(), 8605, Runtime::class];
        yield 'not decompressible' => [BackendException::notDecompressible('data error'), 8605, Runtime::class];
        yield 'connection' => [ConnectionException::connectionFailed('redis'), 8610, Runtime::class];
        yield 'store' => [StoreNotFoundException::storeNotRegistered(), 8620, Configuration::class];
        yield 'empty key' => [InvalidKeyException::empty(), 8630, Configuration::class];
        yield 'reserved characters' => [InvalidKeyException::reservedCharacters('{}'), 8631, Configuration::class];
        yield 'reserved native character' => [InvalidKeyException::reservedNativeCharacter(), 8631, Configuration::class];
        yield 'reserved PSR character' => [InvalidKeyException::reservedPsrCharacter(), 8631, Configuration::class];
        yield 'reserved prefix' => [InvalidKeyException::reservedPrefix('__tag_version:'), 8632, Configuration::class];
        yield 'invalid option' => [ConfigurationException::invalidOption('maxItems', 'must be >= 0'), 8640, Configuration::class];
        yield 'empty option' => [ConfigurationException::emptyOption('host'), 8640, Configuration::class];
        yield 'below minimum' => [ConfigurationException::belowMinimum(option: 'capacity', minimum: 0), 8640, Configuration::class];
        yield 'outside range' => [ConfigurationException::outsideRange(option: 'port', minimum: 0, maximum: 65535), 8640, Configuration::class];
        yield 'not positive' => [ConfigurationException::notPositive('beta'), 8640, Configuration::class];
        yield 'not finite or negative' => [ConfigurationException::notFiniteOrNegative('timeout'), 8640, Configuration::class];
        yield 'not a file mode' => [ConfigurationException::notAFileMode('directoryMode'), 8640, Configuration::class];
        yield 'stale shorter than fresh' => [ConfigurationException::staleShorterThanFresh(), 8640, Configuration::class];
        yield 'reserved scope character' => [ConfigurationException::reservedScopeCharacter(), 8640, Configuration::class];
        yield 'directory not writable' => [ConfigurationException::directoryNotWritable(), 8640, Configuration::class];
        yield 'registry not resolved' => [ConfigurationException::registryNotResolved(), 8640, Configuration::class];
        yield 'extension missing' => [ConfigurationException::extensionMissing('redis'), 8641, Configuration::class];
        yield 'psr-16 key' => [Psr16InvalidArgumentException::fromInvalidKey(InvalidKeyException::empty()), 8650, Configuration::class];
        yield 'psr-16 failure' => [Psr16CacheException::fromCacheFailure(BackendException::flushFailed()), 8651, Runtime::class];
        yield 'psr-6 key' => [Psr6InvalidArgumentException::fromInvalidKey(InvalidKeyException::empty()), 8652, Configuration::class];
        yield 'psr-6 failure' => [Psr6CacheException::fromCacheFailure(BackendException::flushFailed()), 8653, Runtime::class];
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
        // Specification 4.8.1 §8.4: a misuse is Configuration; the 5.0 family stays beside it until 6.0.0 (ADR-016).
        $keptUntil600 = [
            StoreNotFoundException::class => NotFound::class,
            InvalidKeyException::class => Validation::class,
            Psr16InvalidArgumentException::class => Validation::class,
            Psr6InvalidArgumentException::class => Validation::class,
        ];

        foreach (self::CONCRETE as $class) {
            $families = array_values(array_filter(self::FAMILIES, static fn(string $family): bool => is_subclass_of($class, $family)));
            $expected = isset($keptUntil600[$class]) ? [Configuration::class, $keptUntil600[$class]] : null;

            if ($expected === null) {
                self::assertCount(1, $families, "{$class} must implement one family");
            } else {
                sort($expected);
                sort($families);
                self::assertSame($expected, $families, $class);
            }

            self::assertTrue(is_subclass_of($class, CacheException::class), $class);
            self::assertTrue((new \ReflectionClass($class))->isFinal(), $class);
        }
    }

    #[Test]
    public function eachFailureKeepsItsDataTyped(): void
    {
        $range = ConfigurationException::outsideRange(option: 'port', minimum: 0, maximum: 65535);
        $minimum = ConfigurationException::belowMinimum(option: 'capacity', minimum: 0);
        $extension = ConfigurationException::extensionMissing('apcu');
        $warning = BackendException::notUnserializable('Error at offset 0 of 5 bytes');
        $native = InvalidKeyException::reservedNativeCharacter();
        $psr = InvalidKeyException::reservedPsrCharacter();
        $prefix = InvalidKeyException::reservedPrefix('__tag_version:');

        self::assertSame(['port', 0, 65535, null], [$range->option, $range->minimum, $range->maximum, $range->extension]);
        self::assertSame(['capacity', 0, null], [$minimum->option, $minimum->minimum, $minimum->maximum]);
        self::assertSame(['', 'apcu'], [$extension->option, $extension->extension]);
        self::assertSame('staleTtl', ConfigurationException::staleShorterThanFresh()->option);
        self::assertSame('Error at offset 0 of 5 bytes', $warning->warning);
        self::assertStringNotContainsString('offset', $warning->getMessage());
        self::assertNull(BackendException::notDecompressible()->warning);
        self::assertSame(['{}()/\\@', null], [$native->reserved, $native->prefix]);
        self::assertSame('{}()/\\@:', $psr->reserved);
        self::assertSame([null, '__tag_version:'], [$prefix->reserved, $prefix->prefix]);
        self::assertSame('redis', ConnectionException::connectionFailed('redis')->backend);
    }

    #[Test]
    public function aDeprecatedConstructorKeepsTheDefaultsOfAnException(): void
    {
        $failures = [
            new BackendException(), new ConnectionException(), new StoreNotFoundException(), new InvalidKeyException(),
            new ConfigurationException(), new Psr16InvalidArgumentException(), new Psr16CacheException(),
            new Psr6InvalidArgumentException(), new Psr6CacheException(),
        ];

        self::assertSame(
            array_fill(0, 9, ['', 0, null]),
            array_map(static fn(\Throwable $failure): array => [$failure->getMessage(), $failure->getCode(), $failure->getPrevious()], $failures),
        );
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
        self::assertCount(17, $codes);
    }

    #[Group('security')]
    #[Test]
    public function messagesNeverEchoARejectedValue(): void
    {
        $sensitive = 'user:alice@example.com';
        $messages = [];

        foreach (['{' . $sensitive, '', $sensitive . '/x'] as $key) {
            try {
                InvalidKeyException::validate($key);
            } catch (InvalidKeyException $e) {
                $messages[] = $e->getMessage();
            }
        }

        try {
            (new Psr16Bridge(new Cache(new ArrayAdapter())))->get($sensitive);
        } catch (Psr16InvalidArgumentException $e) {
            $messages[] = $e->getMessage();
        }

        try {
            (new CacheRegistry())->store($sensitive);
        } catch (StoreNotFoundException $e) {
            $messages[] = $e->getMessage();
        }

        try {
            new ArrayAdapter(maxItems: -987654);
        } catch (ConfigurationException $e) {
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

        self::assertSame($cause, BackendException::readFailed($cause)->getPrevious());
        self::assertSame($cause, ConnectionException::connectionFailed('redis', $cause)->getPrevious());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => ['', InvalidKeyException::EMPTY_KEY];

        foreach (str_split('{}()/\@') as $char) {
            yield "reserved {$char}" => ["a{$char}b", InvalidKeyException::RESERVED_CHARACTERS];
        }
    }

    #[DataProvider('invalidKeys')]
    #[Test]
    public function nativeValidationRejects(string $key, int $code): void
    {
        $this->expectException(InvalidKeyException::class);
        $this->expectExceptionCode($code);

        InvalidKeyException::validate($key);
    }

    #[Test]
    public function nativeValidationAcceptsColonAndCommonKeys(): void
    {
        foreach (['user:42', 'a.b_c-d', 'tenant:1:users:7', str_repeat('k', 250)] as $key) {
            InvalidKeyException::validate($key);
        }

        $this->addToAssertionCount(4);
    }

    #[Test]
    public function psrStrictValidationRejectsColon(): void
    {
        $this->expectException(InvalidKeyException::class);
        $this->expectExceptionCode(InvalidKeyException::RESERVED_CHARACTERS);

        InvalidKeyException::validate('user:42', psrStrict: true);
    }

    #[Test]
    public function staleWindowValidation(): void
    {
        ConfigurationException::validateStaleWindow(freshTtl: 1, staleTtl: 1);

        foreach ([[0, 10], [10, 5]] as [$fresh, $stale]) {
            try {
                ConfigurationException::validateStaleWindow(freshTtl: $fresh, staleTtl: $stale);
                self::fail("window {$fresh}/{$stale} must be rejected");
            } catch (ConfigurationException $e) {
                self::assertSame(ConfigurationException::INVALID_OPTION, $e->getCode());
            }
        }
    }

    #[Test]
    public function aStaleWindowNamesTheBoundItBreaks(): void
    {
        $failures = [];

        foreach ([[0, 10], [10, 5]] as [$fresh, $stale]) {
            try {
                ConfigurationException::validateStaleWindow(freshTtl: $fresh, staleTtl: $stale);
            } catch (ConfigurationException $e) {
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
                InvalidKeyException::validate('a{b', psrStrict: $psrStrict);
            } catch (InvalidKeyException $e) {
                $reserved[] = $e->reserved;
            }
        }

        self::assertSame(['{}()/\\@', '{}()/\\@:'], $reserved);
    }
}
