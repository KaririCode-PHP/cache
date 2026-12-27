# KaririCode Cache

[![CI](https://github.com/KaririCode-PHP/cache/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/cache/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/cache)](https://packagist.org/packages/kariricode/cache)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

Multi-tier cache with SIEVE eviction, early recomputation, stale-while-revalidate, tags and PSR-6 and PSR-16 bridges.

**Version scope:** this development branch prepares 7.0.0; 6.1.2 remains the published release until admission and signed publication. The candidate is not an admission verdict.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Adapters](#adapters)
- [TTL and delete semantics](#ttl-and-delete-semantics)
- [Fetch-or-compute with XFetch](#fetch-or-compute-with-xfetch)
- [Stale-while-revalidate](#stale-while-revalidate)
- [Tags](#tags)
- [Multi-tier layering](#multi-tier-layering)
- [Scoping](#scoping)
- [Eviction policies](#eviction-policies)
- [Serialization and compression](#serialization-and-compression)
- [Observation hooks](#observation-hooks)
- [Cache warming](#cache-warming)
- [Several stores](#several-stores)
- [Container integration](#container-integration)
- [Time and randomness](#time-and-randomness)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

Cache library for PHP 8.4+. One `CacheAdapter` port with five adapters
(memory, APCu, Redis, filesystem, null) and, on top of it:

- `Cache` — capacity policy (SIEVE by default), XFetch probabilistic early
  recomputation, stale-while-revalidate and observation hooks;
- `TagAwareCache` — invalidation by tags with random versions;
- `LayeredCache` — multi-tier read-through / write-through;
- `ScopedCache` — per-tenant key namespaces;
- `CacheItemPool` / `SimpleCache` — PSR-6 and PSR-16 interoperability.

At runtime it depends only on interface packages — `kariricode/contract`
(exception families, DI provider) and `psr/clock` — as Spec V4 §31 requires
of KaririCode components. Metadata that XFetch needs travels with
each entry in the backend, so the behaviour is the same in PHP-FPM, CLI and
long-running workers.

**ARFA 1.3:** Level 1 (structural) — P1 immutable envelopes and value
objects, P4 adapters behind one port, P5 observation hooks. P2 and P3 are
not claimed.

## Requirements

| Package | Required for |
|---|---|
| PHP >= 8.4 | everything |
| `kariricode/contract` ^2.11 | exception families, `CacheServiceProvider` |
| `psr/clock` ^1.0 | injectable clock (`SystemClock` by default) |
| ext-redis | `RedisAdapter` |
| ext-apcu (and `apc.enable_cli=1` on the CLI) | `ApcuAdapter` |
| ext-igbinary | `IgbinarySerializer` |
| ext-zlib | `ZlibCompressor` |
| `psr/simple-cache` ^3.0 | `SimpleCache` |
| `psr/cache` ^3.0 | `CacheItemPool` |

## Installation

```bash
composer require kariricode/cache
```

The runtime needs `kariricode/contract` ^2.11 and `psr/clock` ^1.0, both
interface packages; Composer installs them from Packagist.

## Usage

After installing the package, save the following as `example.php` in the Composer project root and run
`php example.php`. It requires no Redis server or optional extension.

```php
<?php

declare(strict_types=1);

use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;

require 'vendor/autoload.php';

$cache = new Cache(new ArrayAdapter());
$cache->set("user:42", ["name" => "Walmir"], ttl: 300);
$user = $cache->get("user:42");
$report = $cache->remember("report:daily", fn (): array => ["total" => 42], ttl: 600);
assert($user === ["name" => "Walmir"] && $report === ["total" => 42]);
echo json_encode($report, JSON_THROW_ON_ERROR), PHP_EOL;
```

Expected output: `{"total":42}`.

The first example uses the in-memory adapter with no infrastructure. For cross-process
sharing, choose Redis with an explicitly configured private connection.

## Adapters

| Adapter | Use | `flush()` removes |
|---|---|---|
| `ArrayAdapter(maxItems: 10_000, clock:)` | tests, CLI, fastest layer | its entries |
| `ApcuAdapter(prefix: 'app:')` | per-server shared memory | its prefix (whole APCu segment without prefix) |
| `RedisAdapter(connection: new RedisConnection(host:, port:, database:, password:, timeout:, readTimeout:), prefix:, codec:)` | shared across servers | its prefix via `SCAN` (`FLUSHDB` without prefix) |
| `FilesystemAdapter(directory: '/var/cache/app', options: new FilesystemOptions(...), codec:, clock:)` | persistent, single host | only files it created |
| `NullAdapter` | disable caching by configuration | — |

Backend failures raise `ReadFailedException`, `WriteFailedException`,
`DeleteFailedException` or `FlushFailedException` (8600–8603); a backend that
is unreachable or refuses the database index raises `ConnectionException`
(8610), and one that rejects the password raises
`CredentialsRejectedException` (8642), a configuration fault; a missing
extension raises `ExtensionMissingException` (8641) when the adapter is
built. An entry that cannot be decoded is deleted and treated as a miss.

## TTL and delete semantics

| TTL | Effect |
|---|---|
| `null` | no expiry |
| `> 0` | expires after that many seconds |
| `<= 0` | deletes the entry; the call returns `true` |

`delete()` is idempotent: it returns `true` for a missing key.

## Fetch-or-compute with XFetch

`remember()` stores the value with its logical expiry and the measured
recompute cost δ. Before expiry, each caller recomputes with probability
exp(−gap/(δ·β)) (Vattani et al., VLDB 2015), so hot keys are usually
refreshed before they expire, without locks.

```php
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter(), stampedePrevention: new \KaririCode\Cache\Core\Stampede\XFetchPrevention(beta: 1.0));
$value = $cache->remember("report", fn () => 42, ttl: 60);
assert($value === 42);
```

XFetch is not single-flight: after expiry every caller recomputes until one
of them stores the new value.

## Stale-while-revalidate

```php
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
$stats = $cache->rememberStale("dashboard", fn (): array => ["count" => 42], freshTtl: 60, staleTtl: 600);
assert($stats === ["count" => 42]);
```

Fresh for 60 s, kept for 600 s. The stampede strategy decides who
recomputes: XFetch (default) spreads early recomputations; with
`LockingPrevention` one caller per key recomputes after the fresh horizon
while the others get the stored value, inside one process (long-running
workers). Recomputation is synchronous; there is no refresh after the
response.

## Tags

```php
$tagged = new \KaririCode\Cache\Core\Tag\TagAwareCache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
$tagged->setTagged("user:42:profile", ["id" => 42], ["user:42"], ttl: 3600);
$orders = $tagged->remember("user:42:orders", fn (): array => [7], ttl: 600, tags: ["user:42", "orders"]);
$tagged->invalidateTags(["user:42"]);
assert($orders === [7]);
assert($tagged->get("user:42:profile") === null && $tagged->get("user:42:orders") === null);
```

Each read of an entry with *n* tags costs 1 + *n* backend reads. Keys must
not start with `__tag_version:`.

## Multi-tier layering

```php
$layered = (new \KaririCode\Cache\Core\Layered\LayeredCache())
    ->addLayer(new \KaririCode\Cache\Core\Adapter\ArrayAdapter(), ttl: 60)
    ->addLayer(new \KaririCode\Cache\Core\Adapter\ArrayAdapter(), ttl: 3600);
$layered->set("k", 42);
assert($layered->layerCount() === 2 && $layered->get("k") === 42);
```

Hits in a slower layer are copied to the faster ones for
min(layer TTL, time left on the entry); an explicit TTL is written unchanged
to every layer.

## Scoping

```php
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
$tenant = $cache->withScope("tenant:42");
$otherTenant = $cache->withScope("tenant:43");
$tenant->set("settings", ["theme" => "dark"]);
assert($tenant->get("settings") === ["theme" => "dark"]);
assert($otherTenant->get("settings") === null);
```

`clear()` on a scope clears the whole underlying cache. To drop one tenant,
give it its own adapter prefix.

## Eviction policies

```php
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter(maxItems: 0), new \KaririCode\Cache\Core\Eviction\LruPolicy(capacity: 2));
$cache->set("first", 1);
$cache->set("second", 2);
$cache->get("first");
$cache->set("third", 3);
assert($cache->get("second") === null && $cache->get("first") === 1);
```

SIEVE (default, capacity 10 000), LRU, LFU, FIFO or none. `capacity: 0`
means unbounded. The
policy lives in process memory: it bounds `ArrayAdapter` and long-running
workers; with Redis or APCu under PHP-FPM, size the backend instead
(Redis `maxmemory-policy`, APCu `apc.shm_size`).

Measured with `benchmark/eviction_benchmark.php` (100 000 requests,
10 000 keys): SIEVE had a 12–19% lower miss ratio than LRU on stationary Zipf
workloads and 14–18% lower with bursts of one-time keys, but up to 14%
*higher* when popularity was reshuffled and the cache held 500 entries or
more. Results by workload are in SPEC-001 §10; run the script on your own
access pattern before switching policies.

## Serialization and compression

```php
$codec = new \KaririCode\Cache\Core\Serialization\PayloadCodec(serializer: new \KaririCode\Cache\Core\Serialization\PhpSerializer(allowedClasses: [\stdClass::class]), compressor: new \KaririCode\Cache\Core\Compression\ZlibCompressor(threshold: 1024));
$object = (object) ["id" => 42];
$bytes = $codec->encode($object);
assert($codec->decode($bytes)->id === 42);
```

`PayloadCodec` serializes, then compresses; decoding runs the reverse. The
same codec serves `RedisAdapter` and `FilesystemAdapter`. With an
allowlist, objects of other classes come back as `__PHP_Incomplete_Class`;
the package's own envelopes are always allowed. Do not point the cache at a
backend that untrusted parties can write to.

## Observation hooks

```php
$listener = new class implements \KaririCode\Cache\Contract\CacheEventListener {
    public int $hits = 0;
    public function onHit(string $key): void { ++$this->hits; }
    public function onMiss(string $key): void {}
    public function onWrite(string $key, ?int $ttl): void {}
    public function onDelete(string $key): void {}
    public function onEviction(string $key, string $policyName): void {}
    public function onStampedeRecompute(string $key, float $gapSeconds): void {}
};
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter(), eventListener: $listener);
$cache->set("k", 42);
$cache->get("k");
assert($listener->hits === 1);
```

Hooks run synchronously and are fired by `Cache` (not yet by
`TagAwareCache` or `LayeredCache`).

## Cache warming

```php
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
$warmer = new class implements \KaririCode\Cache\Contract\CacheWarmer {
    public function warm(\KaririCode\Cache\Contract\Cache $cache): void { $cache->set("catalog", [42]); }
    public function isOptional(): bool { return false; }
    public function name(): string { return "catalog"; }
};
$runner = new \KaririCode\Cache\Core\Warming\CacheWarmerRunner($cache, [$warmer]);
$results = $runner->warmAll();
assert($results[0]->error === null && $cache->get("catalog") === [42]);
```

## Several stores

```php
$cache = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
$sessions = new \KaririCode\Cache\Cache(new \KaririCode\Cache\Core\Adapter\ArrayAdapter());
$caches = (new \KaririCode\Cache\Core\Registry\CacheRegistry(defaultStore: "default"))->register("default", $cache)->register("sessions", $sessions);
$caches->store("sessions")->set("abc", ["id" => 42], 1800);
assert($caches->store()->get("abc") === null && $sessions->get("abc") === ["id" => 42]);
```

An unknown store raises `StoreNotFoundException` 8620 (family `Configuration`);
call `has()` first when absence is expected.

## From the console

In an application created by `kcli new`, `kcli add cache` installs the
package and writes `config/packages/cache.php`: one store on files under
`var/cache`, and `cache:clear` in `bin/console`:

```bash
php bin/console cache:clear                   # every store
php bin/console cache:clear --store=default   # one store
```

Elsewhere, `CacheServiceProvider` binds `CacheClearCommand` when
kariricode/console is installed ([ADR-018](docs/adr/ADR-018-cache-clear-and-recipe.md)).

## Container integration

```php
// illustrative — install kariricode/dependency-injection ^5.0 and psr/simple-cache ^3.0.
use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Provider\CacheServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use Psr\SimpleCache\CacheInterface;

$provider = new CacheServiceProvider(static fn (): CacheRegistry => (new CacheRegistry())
    ->register('default', new Cache(new ArrayAdapter())));

$container = new Container();
$provider->register($container);   // any kariricode/contract BindableContainer
$provider->boot();

$cache = $container->get(CacheInterface::class);   // SimpleCache over the default store
$cache->set("k", 42);
assert($cache->get("k") === 42);
```

`register()` binds the registry and default native cache as singletons,
plus optional PSR bridges and console command when their packages are
installed. It builds nothing; the factory
runs on the first resolution.

| Id | Resolves to |
|---|---|
| `CacheRegistry::class` | the registry the factory returns |
| `KaririCode\Cache\Contract\Cache` | the default store |
| `Psr\SimpleCache\CacheInterface` | `SimpleCache` over the default store (when `psr/simple-cache` is installed) |
| `Psr\Cache\CacheItemPoolInterface` | `CacheItemPool` over the default store (when `psr/cache` is installed) |
| `CacheClearCommand::class` | clear command (when `kariricode/console` is installed) |

Other components should type against the PSR interfaces and receive the
cache this way, instead of duck-typing a cache object.

## Time and randomness

Every "now" comes from a PSR-20 clock (`SystemClock` by default): memory and
file expiry, XFetch decisions, envelope timestamps and PSR TTL conversion.
XFetch draws, tag versions and layer TTL jitter come from
`Random\Randomizer` (secure engine by default). Injecting both makes tests
deterministic and benchmark runs reproducible:

```php
use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Stampede\XFetchPrevention;
use Psr\Clock\ClockInterface;
use Random\Engine\Mt19937;
use Random\Randomizer;

$clock = new class implements ClockInterface {
    public function now(): \DateTimeImmutable { return new \DateTimeImmutable('@100'); }
};
$cache = new Cache(
    new ArrayAdapter(clock: $clock),
    stampedePrevention: new XFetchPrevention(randomizer: new Randomizer(new Mt19937(42))),
    clock: $clock,
);
$cache->set('k', 42, ttl: 60);
assert($cache->get('k') === 42);
```

Two documented exceptions: the recompute cost δ is a duration and is
measured with `hrtime()` (monotonic; wall time can jump), and the
filesystem GC sampling and temporary file names use PHP's random functions,
which change when work happens, never a result.

## Limits

- XFetch spreads recomputation before expiry; it is not single-flight after it, so several workers may recompute an expired key at once unless you add the locking strategy ([ADR-002](docs/adr/ADR-002-xfetch-stampede-prevention.md), [ADR-008](docs/adr/ADR-008-locking-stampede-prevention.md)).
- `clear()` is not scoped to a namespace: to drop one tenant, give it its own adapter ([ADR-006](docs/adr/ADR-006-namespace-scoping.md)).
- `ArrayAdapter` and `ApcuAdapter` store PHP values natively, so compression does not apply to them ([ADR-005](docs/adr/ADR-005-composable-compression.md)).

## Architecture

```
Cache ──────────── CacheAdapter ── ArrayAdapter | ApcuAdapter | RedisAdapter | FilesystemAdapter | NullAdapter
 │  EvictionPolicy     │ (Redis, Filesystem) PayloadCodec: Serializer → Compressor
 │  StampedePrevention (XFetch draws from Random\Randomizer)
 │  CacheEventListener
 │  ClockInterface (PSR-20; SystemClock by default)
TagAwareCache ──── CacheAdapter
LayeredCache ───── CacheAdapter × n (fastest first)
ScopedCache ────── any Cache
SimpleCache / CacheItemPool ── any Cache
CacheServiceProvider ── CacheRegistry → default store as Cache, PSR-16, PSR-6
```

```
remember($key, $factory, $ttl)
  └─ read envelope (value, logical expiry, recompute cost δ)
       ├─ present and the strategy says "keep" → return value (hit)
       └─ missing, or selected to recompute
            └─ run $factory, measure δ (hrtime) → store new envelope → return value
```

## Errors

| Code | Exception | Family | Meaning |
|---|---|---|---|
| 8600 | `ReadFailedException` | Runtime | backend read failed |
| 8601 | `WriteFailedException` | Runtime | backend write failed |
| 8602 | `DeleteFailedException` | Runtime | backend delete failed |
| 8603 | `FlushFailedException` | Runtime | backend flush failed |
| 8604 | `SerializationFailedException` | Runtime | payload cannot be (un)serialized |
| 8605 | `DecompressionFailedException` | Runtime | compressed payload is corrupt |
| 8610 | `ConnectionException` | Runtime | cannot connect to the backend, or it refuses the database |
| 8620 | `StoreNotFoundException` | Configuration | `CacheRegistry` store not registered |
| 8630 | `EmptyKeyException` | Configuration | empty key |
| 8631 | `ReservedCharacterException` | Configuration | reserved character in the key |
| 8632 | `ReservedPrefixException` | Configuration | key uses an internal prefix |
| 8640 | `InvalidOptionException` | Configuration | invalid option or argument |
| 8641 | `ExtensionMissingException` | Configuration | required extension missing or disabled |
| 8642 | `CredentialsRejectedException` | Configuration | the backend rejects the configured credentials |
| 8650, 8651 | `SimpleCacheInvalidArgumentException`, `SimpleCacheException` | Configuration, Runtime | invalid key, failure behind the PSR-16 bridge |
| 8652, 8653 | `CacheItemPoolInvalidArgumentException`, `CacheItemPoolException` | Configuration, Runtime | invalid key, failure behind the PSR-6 bridge |

Each code has its own final class with a private constructor; `CODE` holds
it (ADR-017).

Every exception implements the marker interface `CacheException` (catch it
for any cache failure) and the `kariricode/contract` family that says who can
fix it, which the edges map to responses (KaririCode Specification 4.8.1
§8.4). The application's code chooses its keys and names its stores, so an
invalid key and an unknown store are `Configuration` faults, and so is a
backend that rejects the configured credentials. Messages never echo keys, rejected values or store
names (Spec E-047): the option, its bounds, the reserved set, the prefix, the
backend and PHP's decoding warning are typed properties of each exception.
Package range 8600–8699; 8660–8699 reserved
([ADR-016](docs/adr/ADR-016-specification-4-8-1.md),
[ADR-017](docs/adr/ADR-017-one-class-per-failure-and-names-of-the-domain.md)).

The 4.0 codes (1001–1005, 2001, 3001–3002) collided with other KaririCode
packages and are retired. The 8400–8499 block used by 4.1.0 drafts moved to
8600–8699 because `kariricode/authenticator` registered 8400–8599 (ADR-013).

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). The previous released revision's quality record is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality). The 7.0.0 candidate evidence and remaining gates are recorded in [QD-V4103-COMPLIANCE](docs/quality/QD-V4103-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | 8600–8699 |

### PSR-6 / PSR-16 conformance

```php
// illustrative — install psr/cache and psr/simple-cache in your application.
use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Integration\SimpleCache;
use KaririCode\Cache\Integration\CacheItemPool;

$cache = new Cache(new ArrayAdapter());
$simpleCache = new SimpleCache($cache);
$pool = new CacheItemPool($cache);
$simpleCache->set("k", 42);
assert($pool->getItem("k")->get() === 42);
```

| Rule | Behaviour |
|---|---|
| Reserved key characters | `{}()/\@:` rejected with the PSR `InvalidArgumentException` |
| Other failures | PSR `CacheException` (original kept as previous) |
| TTL ≤ 0 (int or `DateInterval`) | deletes |
| Cached `null` | a hit |
| PSR-6 deferred items | visible before `commit()`, committed on destruction |

The native API also accepts `:` in keys (used by scoping). Covered by
`tests/Conformance/Psr6ConformanceTest.php` and `Psr16ConformanceTest.php`.

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 7.0.0 candidate documents 70 existing public types as `@api`, including the primary facade and both specialized cache contracts. Once 7.0.0 is admitted and published, releases within 7.x must preserve their public names, signatures, properties, constants and enum cases (KaririCode Specification §32.3). Message texts, performance and cache or serialized formats are not part of that promise. The breaking native serializer change is described in [ADR-019](docs/adr/ADR-019-strict-native-class-allowlist.md) and [the migration note](#native-serialization-class-policy). The internal key validator is not a public compatibility commitment.

### Native serialization class policy

The default native serializer admits only the cache envelopes. Scalar and
array values continue to round-trip unchanged. Applications that cache
objects must supply their class list with `new PhpSerializer(allowedClasses:
[Product::class])`. The former unrestricted `true` option is removed in
the next major version. Existing persisted objects outside the list do not
instantiate their original classes. Review and invalidate affected cache
entries during migration. Backends must be writable only by the application;
no PHP deserialization option makes untrusted serialized input safe.

## Development

The toolchain is installed by [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`) at the versions `devkit.php` pins, and runs with the configs at the
root of this repository (ADR-015):

```bash
# Use the admitted DevKit 1.14.0; verify the signed tag, digest and provenance
# as documented in its release, before installing the PHAR.
# https://github.com/KaririCode-PHP/devkit/releases/tag/v1.14.0

composer install   # runtime from composer.lock: kariricode/contract, psr/clock
kcode init         # toolchain into .kcode/
```

APCu runs in the CLI only with `apc.enable_cli=1` in `php.ini` (CI sets it
through setup-php). The manifest remains declared against Specification 4.8.1; the current
engineering target is Specification 4.10.3 (§29.1), not a new admission verdict:

```bash
composer check             # cs-check, phpstan, psalm, complexity, test, test-conformance, security
composer test              # Unit suite
composer test-integration  # Redis, APCu and filesystem
composer test-conformance  # PSR-6/PSR-16 and ARFA/Spec conformance
composer test-coverage     # line coverage (pcov or Xdebug)
composer infection         # mutation testing; fails below 80 % MSI or covered MSI
composer perf-cachegrind   # instruction lanes of get() and set() (needs Valgrind)
composer sbom              # CycloneDX 1.5 SBOM in sbom.cdx.json
```

An application reads and writes its caches while it serves requests, so
`composer perf-cachegrind` keeps the speed of `Cache::get()` and `Cache::set()`:
it counts the instructions of the lanes in [tools/quality](tools/quality), with
OPcache and with the JIT, and fails when one grows more than 1% over the
baseline committed in `tools/quality/devkit-instructions.json` (KaririCode
Specification 4.8.1 §13.4; [ADR-016](docs/adr/ADR-016-specification-4-8-1.md)).

`security` runs `composer validate --strict`, `composer audit` of the
runtime and of the toolchain, the secret
scan (with its self-test) and the `security` test group (fail-closed
behaviour: payload allowlist, undecodable entries, key rules, messages that
never echo input). Integration tests use Redis at
`KARIRICODE_CACHE_REDIS_HOST`/`_PORT` (default `127.0.0.1:6379`, database 15)
and are skipped when it is not reachable.

The values each gate measured for this release, on its CI run with Redis and
APCu, are in its quality record,
[QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

## Documentation

- [SPEC-001: KaririCode Cache](docs/spec/SPEC-001-cache-component.md)
- [Architecture decision records](docs/adr) (19)
- [QD-V4103-COMPLIANCE: 7.0.0 candidate](docs/quality/QD-V4103-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/cache](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/cache](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433 Compliance Report — KaririCode Cache 4.1.0](docs/quality/QD-V433-COMPLIANCE.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Pull requests must pass
`composer check`, `composer test-integration` and `composer infection`.
Security policy and threat model: [SECURITY.md](SECURITY.md).

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/cache/issues).

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for the unreleased 7.0.0 candidate and previous release history.

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
