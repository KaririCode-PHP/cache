<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Compression;

use KaririCode\Cache\Core\Compression\NullCompressor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NullCompressorTest extends TestCase
{
    #[Test]
    public function passThrough(): void
    {
        $null = new NullCompressor();

        self::assertSame('data', $null->compress('data'));
        self::assertSame('data', $null->decompress('data'));
        self::assertTrue($null->isAvailable());
    }
}
