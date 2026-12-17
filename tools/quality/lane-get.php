<?php

declare(strict_types=1);

/*
 * The workload of the lane cache-get, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application reads its caches for the
 * requests it serves, so Cache::get() is on the request path. Devkit passes
 * the number of passes in $argv[1] and counts the instructions of one steady
 * pass. A pass reads 1,000 stored keys from an ArrayAdapter under the default
 * SIEVE policy, with a clock that does not move; it reads every value (E-094),
 * and a run whose total differs from the expected one fails (ADR-016).
 */

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use Psr\Clock\ClockInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// cache, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_KEYS = 1_000;

final readonly class LaneClock implements ClockInterface
{
    private DateTimeImmutable $instant;

    public function __construct()
    {
        $this->instant = new DateTimeImmutable('@1797465600');
    }

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}

$passes = (int) ($argv[1] ?? 1);

$clock = new LaneClock();
$cache = new Cache(adapter: new ArrayAdapter(clock: $clock), clock: $clock);
$keys = [];
for ($index = 0; $index < LANE_KEYS; ++$index) {
    $keys[] = sprintf('user:%04d:profile', $index);
    $cache->set($keys[$index], $index);
}

$sum = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($keys as $key) {
        $value = $cache->get($key);
        $sum += is_int($value) ? $value : 0;
    }
}

// The values 0 to 999 add up to 499,500.
if ($sum !== $passes * 499_500) {
    fwrite(STDERR, sprintf("The lane read a total of %d in %d passes.\n", $sum, $passes));
    exit(1);
}
