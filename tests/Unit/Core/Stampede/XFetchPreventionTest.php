<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Stampede;

use KaririCode\Cache\Core\Stampede\{NullPrevention, XFetchPrevention};
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class XFetchPreventionTest extends TestCase
{
    #[Test]
    public function neverRecomputeWhenNoExpiry(): void
    {
        $xfetch = new XFetchPrevention();

        self::assertFalse($xfetch->shouldRecompute('k', 1000.0, 0.0, 1.0));
    }

    #[Test]
    public function alwaysRecomputeWhenExpired(): void
    {
        $xfetch = new XFetchPrevention();

        self::assertTrue($xfetch->shouldRecompute('k', 1000.0, 999.0, 1.0));
    }

    #[Test]
    public function neverRecomputeWithZeroDelta(): void
    {
        $xfetch = new XFetchPrevention();

        self::assertFalse($xfetch->shouldRecompute('k', 1000.0, 2000.0, 0.0));
    }

    #[Test]
    public function probabilityIncreasesNearExpiry(): void
    {
        $xfetch = new XFetchPrevention(beta: 1.0);
        $iterations = 10_000;

        // Far from expiry: very low probability
        $farRecomputes = 0;
        for ($i = 0; $i < $iterations; ++$i) {
            if ($xfetch->shouldRecompute('k', 1000.0, 2000.0, 0.1)) {
                ++$farRecomputes;
            }
        }

        // Near expiry: high probability
        $nearRecomputes = 0;
        for ($i = 0; $i < $iterations; ++$i) {
            if ($xfetch->shouldRecompute('k', 1999.5, 2000.0, 0.5)) {
                ++$nearRecomputes;
            }
        }

        self::assertGreaterThan($farRecomputes, $nearRecomputes);
    }

    #[Test]
    public function higherBetaFavorsEarlierRecomputation(): void
    {
        $conservative = new XFetchPrevention(beta: 0.5);
        $aggressive = new XFetchPrevention(beta: 3.0);
        $iterations = 10_000;

        $conservativeCount = 0;
        $aggressiveCount = 0;

        for ($i = 0; $i < $iterations; ++$i) {
            if ($conservative->shouldRecompute('k', 1990.0, 2000.0, 1.0)) {
                ++$conservativeCount;
            }
            if ($aggressive->shouldRecompute('k', 1990.0, 2000.0, 1.0)) {
                ++$aggressiveCount;
            }
        }

        self::assertGreaterThan($conservativeCount, $aggressiveCount);
    }

    #[Test]
    public function nameReturnsXfetch(): void
    {
        self::assertSame('xfetch', (new XFetchPrevention())->name());
    }

    #[Test]
    public function nullPreventionOnlyRecomputesOnExpiry(): void
    {
        $null = new NullPrevention();

        self::assertFalse($null->shouldRecompute('k', 1000.0, 2000.0, 1.0));
        self::assertTrue($null->shouldRecompute('k', 2001.0, 2000.0, 1.0));
        self::assertSame('none', $null->name());
    }
}
