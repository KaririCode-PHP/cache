<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Unit\Core\Stampede;

use KaririCode\Cache\Core\Stampede\LockingPrevention;
use KaririCode\Cache\Core\Stampede\XFetchPrevention;
use KaririCode\Cache\Exception\InvalidOptionException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LockingPreventionTest extends TestCase
{
    #[Test]
    public function freshEntriesAreNeverRecomputed(): void
    {
        $locking = new LockingPrevention();

        self::assertFalse($locking->shouldRecompute('k', 100.0, 200.0, 1.0));
    }

    #[Test]
    public function oneCallerPerKeyAfterExpiry(): void
    {
        $locking = new LockingPrevention(lockDuration: 10.0);

        self::assertTrue($locking->shouldRecompute('k', 300.0, 200.0, 1.0));
        self::assertFalse($locking->shouldRecompute('k', 301.0, 200.0, 1.0));
        self::assertTrue($locking->shouldRecompute('other', 301.0, 200.0, 1.0), 'locks are per key');
        self::assertTrue($locking->shouldRecompute('k', 311.0, 200.0, 1.0), 'lock expired');
    }

    #[Test]
    public function releaseLock(): void
    {
        $locking = new LockingPrevention();
        self::assertTrue($locking->tryLock('k', 1.0));
        self::assertFalse($locking->tryLock('k', 2.0));

        $locking->releaseLock('k');

        self::assertTrue($locking->tryLock('k', 3.0));
    }

    #[Test]
    public function invalidLockDurationIsRejected(): void
    {
        $this->expectException(InvalidOptionException::class);

        new LockingPrevention(0.0);
    }

    #[Test]
    public function invalidXFetchBetaIsRejected(): void
    {
        $this->expectException(InvalidOptionException::class);

        new XFetchPrevention(beta: -1.0);
    }
}
