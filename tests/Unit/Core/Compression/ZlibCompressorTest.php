<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Compression;

use KaririCode\Cache\Core\Compression\ZlibCompressor;
use KaririCode\Cache\Exception\CacheException;
use KaririCode\Cache\Exception\DecompressionFailedException;
use KaririCode\Cache\Exception\InvalidOptionException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ZlibCompressorTest extends TestCase
{
    #[Test]
    public function smallPayloadsAreStoredRaw(): void
    {
        $zlib = new ZlibCompressor(threshold: 100);

        self::assertSame("\x00tiny", $zlib->compress('tiny'));
        self::assertSame('tiny', $zlib->decompress("\x00tiny"));
    }

    #[Test]
    public function largePayloadRoundTripsAndShrinks(): void
    {
        $zlib = new ZlibCompressor(threshold: 10, level: 6);
        $data = str_repeat('cache ', 1000);
        $compressed = $zlib->compress($data);

        self::assertSame("\x01", $compressed[0]);
        self::assertLessThan(strlen($data), strlen($compressed));
        self::assertSame($data, $zlib->decompress($compressed));
    }

    #[Test]
    public function incompressiblePayloadStaysRaw(): void
    {
        $zlib = new ZlibCompressor(threshold: 1);
        $random = random_bytes(64);

        self::assertSame("\x00" . $random, $zlib->compress($random));
    }

    #[Test]
    public function unprefixedLegacyPayloadIsReturnedUnchanged(): void
    {
        self::assertSame('s:1:"a";', (new ZlibCompressor())->decompress('s:1:"a";'));
        self::assertSame('', (new ZlibCompressor())->decompress(''));
    }

    #[Test]
    #[Group('fail-closed')]
    public function corruptCompressedPayloadRaisesSemanticError(): void
    {
        $this->expectException(CacheException::class);
        $this->expectExceptionCode(DecompressionFailedException::CODE);

        (new ZlibCompressor())->decompress("\x01garbage");
    }

    #[Test]
    public function invalidOptionsAreRejected(): void
    {
        foreach ([['threshold' => -1], ['level' => 10], ['level' => -2]] as $options) {
            try {
                new ZlibCompressor(...$options);
                self::fail('accepted ' . json_encode($options));
            } catch (InvalidOptionException $e) {
                self::assertSame(InvalidOptionException::CODE, $e->getCode());
            }
        }
    }
}
