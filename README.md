# KaririCode Cache

[![CI](https://github.com/KaririCode-PHP/cache/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/cache/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/cache)](https://packagist.org/packages/kariricode/cache)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Multi-tier cache with SIEVE eviction, early recomputation, stale-while-revalidate, tags and PSR-6 and PSR-16 bridges.

An application that recomputes the same query, API response or page fragment on
every request wastes time, and a careless cache adds problems of its own: many
workers rebuilding one expired key, or a stale entry nobody can find to delete.
This library stores the values and handles those cases. Use it to cache
database and API results, refresh a busy report shortly before it expires, drop
everything about one customer with a single tag, or put process memory in front
of Redis.

It works in any PHP 8.4 project, without a framework. Memory and files need no
service; APCu and Redis are optional.

## Contents

- [Overview](#overview)
- [Features](#features)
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
- [From the console](#from-the-console)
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

You choose where the values live (an adapter) and how they are used (a cache
over it). The same calls, `get()`, `set()`, `delete()` and `remember()`, work
on every adapter, so tests run in memory and production runs on Redis without a
change in the calling code. To keep objects in Redis or files, first list their
classes ([Serialization](#serialization-and-compression)). The data that early recomputation needs travels
with each entry, so the behaviour is the same in PHP-FPM, on the command line
and in long-running workers.

| You want to | Use | See |
|---|---|---|
| compute a report or query once and reuse it | `remember()` | [Fetch-or-compute](#fetch-or-compute-with-xfetch) |
| refresh a dashboard once while other calls in the same long-running worker get the stored value | `rememberStale()` with `LockingPrevention` | [Stale-while-revalidate](#stale-while-revalidate) |
| drop every entry about a user, product or order when it changes | `TagAwareCache` | [Tags](#tags) |
| save network round trips on hot keys | `LayeredCache`: memory or APCu before Redis | [Multi-tier layering](#multi-tier-layering) |
| keep the keys of several tenants apart | `withScope()` | [Scoping](#scoping) |
| bound the memory of a long-running worker | an eviction policy with a capacity | [Eviction policies](#eviction-policies) |
| give a library the PSR-6 or PSR-16 cache it asks for | `CacheItemPool`, `SimpleCache` | [PSR-6 / PSR-16](#psr-6--psr-16-conformance) |
| fill the cache during a deploy | `CacheWarmerRunner` | [Cache warming](#cache-warming) |

**Boundaries.** The application chooses the keys, the TTLs and the tags, runs
the Redis server and sizes the shared backends. The library does not cache HTTP
responses by itself and does not count requests: for quotas use
[`kariricode/rate-limiter`](https://github.com/KaririCode-PHP/rate-limiter), and
to run a repeated HTTP request once use
[`kariricode/idempotency`](https://github.com/KaririCode-PHP/idempotency).

## Features

**Storage**

| Adapter | Shared by | Needs |
|---|---|---|
| Memory | one PHP process | nothing |
| APCu | the PHP-FPM workers of one server, in every pool of the same master process | ext-apcu |
| Redis | every worker and server | ext-redis and a Redis server |
| Filesystem | the processes of one host; survives restarts | a writable directory |
| Null | nobody: turns caching off by configuration | nothing |

Another backend is one class that implements `CacheAdapter`. Details:
[Adapters](#adapters).

**Reading and refreshing**

- **Expiry and batches.** A TTL in seconds or none, a cached `null` that is not
  a miss, and get, set and delete of several keys in one call.
  [TTL and delete semantics](#ttl-and-delete-semantics)
- **Stampede prevention.** XFetch (the default) refreshes hot keys at random
  moments before they expire, without locks; a lock per key lets one caller
  refresh inside one process; or none. Another strategy implements
  `StampedePrevention`. [Fetch-or-compute](#fetch-or-compute-with-xfetch)
- **Stale values.** Separate fresh and stale times for one entry. Past the fresh
  time, the lock lets one caller refresh while the others in that process get the
  stored value; with XFetch every caller refreshes. The refresh is synchronous.
  [Stale-while-revalidate](#stale-while-revalidate)

**Organizing entries**

- **Tags.** Invalidate a group of entries without listing their keys.
  [Tags](#tags)
- **Layers.** Reads go from the fastest layer to the slowest and copy hits back;
  writes go to every layer. [Multi-tier layering](#multi-tier-layering)
- **Scopes.** Nested key prefixes over one backend. [Scoping](#scoping)
- **Named stores.** One registry for the default cache, the sessions and the
  rest. [Several stores](#several-stores)
- **Capacity.** SIEVE (the default), LRU, LFU, FIFO or no eviction, for caches
  held in process memory. [Eviction policies](#eviction-policies)

**Stored format**

- **Serializers.** Native PHP, which restores only objects of the classes you
  list, or igbinary (ext-igbinary), which has no such list, for Redis and files.
  [Serialization and compression](#serialization-and-compression)
- **Compression.** Optional, with zlib (ext-zlib), above a size you choose.

**Operating it**

- **Observation.** Hooks on hit, miss, write, delete, eviction and early
  recompute, and hit, miss and size counters from each adapter's `stats()`.
  [Observation hooks](#observation-hooks)
- **Warming.** Run warmers in order and get the duration and the error of each.
  [Cache warming](#cache-warming)
- **Console.** `cache:clear`, for all stores or one, with `kariricode/console`.
  [From the console](#from-the-console)
- **Repeatable tests.** Inject the clock (PSR-20) and the random source.
  [Time and randomness](#time-and-randomness)

**Integrations**

- **PSR-6 and PSR-16** bridges over any cache of the package, with
  `psr/cache` or `psr/simple-cache`.
  [PSR-6 / PSR-16](#psr-6--psr-16-conformance)
- **Containers** that implement `BindableContainer` of `kariricode/contract`,
  such as `kariricode/dependency-injection`, through one service provider.
  [Container integration](#container-integration)
- **KaririCode applications**: `kcli add cache` writes the configuration.
  [From the console](#from-the-console)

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
interface packages; Composer installs them from Packagist. An adapter,
serializer or bridge that needs more says so in [Requirements](#requirements).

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

`FilesystemAdapter::flush()` returns `false`, and `cache:clear` fails, when a
file could not be deleted, for example because it belongs to another user.
Several stores may use nested directories: clearing one keeps the others. Do not
give a nested directory a name of two hexadecimal digits, such as `ab`: it reads
like a directory of the outer store.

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
recomputes: XFetch (default) spreads early recomputations, and past the fresh
time every caller recomputes until one stores the new value; with
`LockingPrevention` one caller per key recomputes after the fresh horizon
while the others get the stored value, inside one process (long-running
workers). The lock is released when the new value is stored; a refresh that
fails or does not end holds it for `lockDuration`, 10 seconds by default. Recomputation is synchronous; there is no refresh after the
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

Use `setTagged()` for a value that is already authoritative. When the source can
change while you read it, call `$tagged->refreshTagged("orders", $load, ["orders"])`.
It samples tag versions before calling `$load`, even on a hit. If the source
invalidates a tag during that call, the caller gets the computed value but the
next reader sees a miss. For cache misses only, use `remember()` with tags.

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
to every layer. Deletion and clearing run from the slowest layer to the
fastest. Reads between these removals cannot refill a cleared layer from a
slower one. This order does not serialize reads already in flight.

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

The stored key is the length of the scope, the scope, and the key behind `::`, such as
`9:tenant:42::settings`, so two scopes share no key whatever their names are. Do
not accept keys from users in a cache without a tenant scope.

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
same codec serves `RedisAdapter` and `FilesystemAdapter`.

`PhpSerializer` restores objects of the classes in `allowedClasses` only; the
list is empty by default.

- List every class that a cached value contains: those nested in other objects,
  subclasses and built-in classes such as `stdClass` and `DateTimeImmutable`
  too. Write the names without a leading backslash.
- Scalars, arrays, enums and the package's own envelopes need no entry.
- A value that holds an object of another class, at any depth, can be written
  but not read: the read is a miss, the entry is deleted, and `remember()`
  computes the value on every call. To find the class you forgot, give
  `RedisAdapter`, or the `FilesystemOptions` of a `FilesystemAdapter`, a
  `RefusedEntryListener` in `refusals:`; it gets the key and the exception, whose `refusedClass` names the class.

`IgbinarySerializer` and APCu, which stores values with the serializer of
`apc.serializer`, have no class list: whatever object is stored is built, and
its `__wakeup()` or `__unserialize()` runs. Use igbinary only in a Redis
database or a directory that no other program can write to, and APCu only when
you trust all the code of the PHP-FPM master that shares it. Even with a class
list, do not point the cache at a backend that untrusted parties can write to.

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

Hooks run synchronously and are fired by `Cache`, not by `TagAwareCache` or
`LayeredCache`.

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

- XFetch spreads recomputation before expiry; it is not single-flight after it, so several workers may recompute an expired key at once. The locking strategy lets one caller per key recompute with `rememberStale()`, inside one process; no strategy locks across processes ([ADR-002](docs/adr/ADR-002-xfetch-stampede-prevention.md), [ADR-008](docs/adr/ADR-008-locking-stampede-prevention.md)).
- `clear()` is not scoped to a namespace: to drop one tenant, give it its own adapter ([ADR-006](docs/adr/ADR-006-namespace-scoping.md)).
- With XFetch, the default, `rememberStale()` never returns a value past its fresh time; only `LockingPrevention` does, inside one process. The refresh is synchronous: the caller chosen to recompute waits for it ([ADR-004](docs/adr/ADR-004-stale-while-revalidate.md)).
- `LayeredCache` does not tell other processes about a change: after a `set()` or `delete()`, the memory layer of another worker, or the APCu layer of another server, returns its old copy until that copy expires ([SPEC-001](docs/spec/SPEC-001-cache-component.md)).
- Observation hooks are fired by `Cache` only, not by `TagAwareCache` or `LayeredCache` ([ADR-007](docs/adr/ADR-007-observability-events.md)).
- `ArrayAdapter` and `ApcuAdapter` store PHP values natively, so compression does not apply to them ([ADR-005](docs/adr/ADR-005-composable-compression.md)).

## Architecture

```text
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

```text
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
fix it, which the edges map to responses (KaririCode Specification 4.11.0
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

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | 8600–8699 |

ARFA level 1 (structural) covers P1, immutable envelopes and value objects; P4,
adapters behind one port; and P5, observation hooks. P2 and P3 are not claimed.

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
| Object of a class that the store may not restore | a miss ([class list](#serialization-and-compression)) |
| PSR-6 deferred items | visible before `commit()`, committed on destruction |

The native API also accepts `:` in keys (used by scoping). Covered by
`tests/Conformance/Psr6ConformanceTest.php` and `Psr16ConformanceTest.php`.

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The package follows [Semantic Versioning](https://semver.org/). The public types
marked `@api` keep their names, signatures, properties, constants and enum
cases within a major version (KaririCode Specification §32.3); `@internal` types
may change at any time. Message texts, performance and the cache and serialized
formats are not part of that promise.

### Upgrading to 8.0.0 (unreleased)

A scoped key is stored with the length of its scope: `9:tenant:42::settings` in
place of `tenant:42:settings`
([ADR-006](docs/adr/ADR-006-namespace-scoping.md), amendment). Each entry that
7.x stored under a scope is computed once more, and the old one lapses with its
TTL. Code that reads or deletes the keys of a scope without `withScope()`, such
as a script with `SCAN`, needs the new form.

### Native serialization class policy

Up to 6.1.2, `new PhpSerializer()` restored objects of every class. Since 7.0.0
it restores only the classes you list
([ADR-019](docs/adr/ADR-019-strict-native-class-allowlist.md)). To upgrade:

1. See whether you are affected. The new default applies to `PayloadCodec`,
   `RedisAdapter`, `FilesystemAdapter` and the store that `kcli add cache`
   writes. Stores that hold only scalars, arrays and enums need no change, and
   neither do `ArrayAdapter`, `ApcuAdapter` and `IgbinarySerializer`.
2. List the classes of the objects you cache, nested and built-in ones too, and
   pass the codec to the adapter:
   `codec: new PayloadCodec(new PhpSerializer(allowedClasses: [Product::class, \DateTimeImmutable::class]))`.
   The cache raises no error for a class that is missing: its entries are never
   found. Check the list in a test: `$codec->decode($codec->encode($value))`
   throws `SerializationFailedException` while a class is missing.
3. Replace `allowedClasses: true`, which raises a `TypeError`, with that list.
4. Existing entries stay readable when their classes are listed. An entry with
   an object of another class is a miss and is deleted on its first read, so
   clearing the store is optional.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`), which installs the versions that `devkit.php` pins and runs them with
the configs at the root of this repository
([ADR-015](docs/adr/ADR-015-toolchain-through-kcode.md)). Install once the
`kcode` release that [ci.yml](.github/workflows/ci.yml) pins by version and
SHA-256, then:

```bash
composer install   # runtime from composer.lock: kariricode/contract, psr/clock
kcode init         # toolchain into .kcode/
```

APCu runs in the CLI only with `apc.enable_cli=1` in `php.ini` (CI sets it
through setup-php).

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
Specification 4.11.0 §13.4; [ADR-016](docs/adr/ADR-016-specification-4-8-1.md)).

`security` runs `composer validate --strict`, `composer audit` of the
runtime and of the toolchain, the secret
scan (with its self-test) and two test groups: `security` (payload allowlist,
undecodable entries, key rules, messages that never echo input) and
`fail-closed` (faults and hostile input that must end in a refusal). Integration tests use Redis at
`KARIRICODE_CACHE_REDIS_HOST`/`_PORT` (default `127.0.0.1:6379`, database 15)
and are skipped when it is not reachable.

The values each gate measured are in the [quality records](docs/quality).

## Documentation

- [SPEC-001: KaririCode Cache](docs/spec/SPEC-001-cache-component.md)
- [Architecture decision records](docs/adr) (19)
- [QD-V4110-COMPLIANCE: kariricode/cache 7.0.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V4103-COMPLIANCE: kariricode/cache](docs/quality/QD-V4103-COMPLIANCE.md)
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

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
