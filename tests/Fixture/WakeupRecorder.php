<?php

declare(strict_types=1);

namespace KaririCode\Cache\Tests\Fixture;

/**
 * Test double: counts how often PHP built an instance from serialized data.
 */
final class WakeupRecorder
{
    public static int $wakeups = 0;

    public function __wakeup(): void
    {
        ++self::$wakeups;
    }
}
