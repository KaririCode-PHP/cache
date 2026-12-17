<?php

declare(strict_types=1);

/*
 * The workload of the lane cache-set, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application writes its caches while it
 * serves requests, so Cache::set() is on the request path. Devkit passes the
 * number of passes in $argv[1] and counts the instructions of one steady pass.
 * A pass writes 1,000 keys with a TTL of an hour to an ArrayAdapter under the
 * default SIEVE policy, with a clock that does not move; it reads the answer
 * of every write and the stored total (E-094), and a run that differs fails
 * (ADR-016).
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
}

$written = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($keys as $index => $key) {
        $written += $cache->set($key, $index, 3_600) ? 1 : 0;
    }
}

$sum = 0;
foreach ($keys as $key) {
    $value = $cache->get($key);
    $sum += is_int($value) ? $value : 0;
}

if ($written !== $passes * LANE_KEYS || $sum !== 499_500) {
    fwrite(STDERR, sprintf("The lane wrote %d entries and read a total of %d in %d passes.\n", $written, $sum, $passes));
    exit(1);
}
