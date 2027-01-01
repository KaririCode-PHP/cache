<?php

declare(strict_types=1);

/*
 * The workload of the lane cache-decode, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): PhpSerializer checks the class of every
 * object in an entry before PHP builds one (ADR-019), so an entry with many
 * objects pays for the check, which the lanes cache-get and cache-set do not
 * see. Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass decodes one entry with 2,000 listed
 * objects, a text that looks like an object between them; it reads every
 * object (E-094), and a run whose total differs from the expected one fails
 * (ADR-016).
 */

use KaririCode\Cache\Core\Serialization\PhpSerializer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// cache, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_OBJECTS = 2_000;

final readonly class LaneProduct
{
    public function __construct(public int $id, public string $name) {}
}

$passes = (int) ($argv[1] ?? 1);

$serializer = new PhpSerializer([LaneProduct::class]);
$products = [];
for ($index = 0; $index < LANE_OBJECTS; ++$index) {
    $products[] = new LaneProduct($index, 0 === $index % 100 ? 'O:11:"LaneProduct"' : 'product');
}
$payload = $serializer->serialize($products);

$sum = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    $decoded = $serializer->unserialize($payload);
    foreach (is_array($decoded) ? $decoded : [] as $product) {
        $sum += $product instanceof LaneProduct ? $product->id : 0;
    }
}

// The ids 0 to 1,999 add up to 1,999,000.
if ($sum !== $passes * 1_999_000) {
    fwrite(STDERR, sprintf("The lane read a total of %d in %d passes.\n", $sum, $passes));
    exit(1);
}
