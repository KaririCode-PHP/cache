# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `TagAwareCache::refreshTagged()` captures tag versions before a forced refresh reads its source.

- `RefusedEntryListener`, an optional listener of `RedisAdapter` and of
  `FilesystemAdapter` through its options (`refusals:`), learns of an entry that could not be decoded, and
  `SerializationFailedException::$refusedClass` names the class that `PhpSerializer`
  does not list. Before, a class missing from the list was only seen as a miss on
  every call.
- `StampedeLock`, the contract of a stampede strategy that holds a lock.
- The instruction lane `cache-decode` counts the decoding of an entry with 2,000
  objects. Its baseline is still to be taken on the reference build.

### Changed

- **Breaking:** a scoped key is stored as `{length}:{scope}::{key}`, so two scopes share
  no key whatever their names are. Before, the key `eu:plan` in scope `acme` was the
  key `plan` in scope `acme:eu`. Entries that 7.x stored under a scope are computed
  once more.

### Fixed

- Layered deletion and clearing remove backing entries before the faster copies.

- The lock of `LockingPrevention` is released once the new value is stored. Before, it
  lasted `lockDuration`, so an entry fresh for 2 seconds was refreshed once in 10.

## [7.0.0] — 2026-12-28

### Security

- **Breaking:** `new PhpSerializer()` restores objects of the classes you list
  and of no other. The list is empty by default, also in `PayloadCodec`,
  `RedisAdapter`, `FilesystemAdapter` and the store that `kcli add cache`
  writes. To cache objects, list every class, nested and built-in ones too
  (`stdClass`, `DateTimeImmutable`), and pass the codec to the adapter:
  `codec: new PayloadCodec(new PhpSerializer(allowedClasses: [Product::class]))`.
  Scalars, arrays, enums and the package's own envelopes need no entry
  (ADR-019).
- **Breaking:** `PhpSerializer(allowedClasses: true)` raises a `TypeError`; the
  parameter is `array`, no longer `array|true`.
- An entry with an object of a class that is not listed, at any depth, or of a
  class that no longer exists, is a miss and is deleted. It no longer comes back
  as `__PHP_Incomplete_Class`, which `LayeredCache` could copy to APCu, where the
  original class was restored. Existing entries whose classes are listed stay
  readable; clearing the stores is optional.
- `FilesystemAdapter` sets the mode of a file before it writes the value. With
  `filePermissions: 0o600`, other users could open the file for a moment.

### Fixed

- `FilesystemAdapter::flush()` and `gc()` no longer delete the entries of a
  store in a subdirectory, and `stats()` no longer counts them. A subdirectory
  with a name of two hexadecimal digits is the exception (README).
- `FilesystemAdapter::flush()` returns `false` when it could not delete a file,
  so `cache:clear` reports the failure instead of success.
- `FilesystemAdapter` skips a directory that it cannot open or that disappears.
  Before, `write()`, `flush()` and `stats()` could throw
  `UnexpectedValueException`.
- A write whose directory is removed by a `flush()` of another process is tried
  once more. Before, it failed at once with `WriteFailedException`.
- `PhpSerializer` and `IgbinarySerializer` restore an object whose class raises a
  deprecation, for example for a dynamic property. Before, the entry was deleted
  and read as a miss.
- A stored entry that lacks one of the package's own properties is a miss and is
  deleted. Before, `get()` and `remember()` threw an `Error` on every call.
- `IgbinarySerializer` reports an object that cannot be restored as
  `SerializationFailedException`, so the entry is a miss.
- `RedisAdapter::writeMultiple()` leaves the connection usable when a value
  cannot be serialized. Before, every later read of that adapter was a miss and
  every write failed.
- `FilesystemAdapter::gc()` deletes temporary files older than an hour, which a
  stopped process left behind.

### Changed

- `ArrayAdapter`, `ApcuAdapter` and `IgbinarySerializer` have no class list and
  work as before.
- Only 7.x receives security fixes (`SECURITY.md`).
- The tests that prove a refusal form the group `fail-closed`
  (`kcode test --group=fail-closed`).
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families, and says how to upgrade to the class list.

## [6.1.2] — 2026-12-22

### Security

- `var_dump()` and `print_r()` of a `RedisConnection` mask the password.
  Before, they showed it, although the property is private.

## [6.1.1] — 2026-12-19

### Changed

- SECURITY.md says how to report a vulnerability and which versions are
  supported. The code is that of 6.1.0.

## [6.1.0] — 2026-12-18

### Added

- `cache:clear`, a command of kariricode/console that clears every store or
  one, bound by `CacheServiceProvider` when the console is installed, and
  `extra.kariricode.recipe` for `kcli add cache` (ADR-018).

## [6.0.0] - 2026-12-17

One final class per failure, names of the domain, and what 5.1.0 planned for
this release (ADR-017). Codes and messages stay; a `catch` of
`CacheException` keeps working.

### Changed

- **Breaking:** each code has its own final class with a private
  constructor that fixes it in `CODE`. `BackendException` gives way to
  `ReadFailedException`, `WriteFailedException`, `DeleteFailedException`
  and `FlushFailedException` (`fromBackend()`), `SerializationFailedException`
  and `DecompressionFailedException`; `InvalidKeyException` to
  `EmptyKeyException::rejected()`, `ReservedCharacterException::ofNativeSet()`
  and `ofPsrSet()`, and `ReservedPrefixException::startsWith()`;
  `ConfigurationException` to `InvalidOptionException` (`emptyOption()` is
  `empty()`) and `ExtensionMissingException::notLoaded()`.
  `ConnectionException::connectionFailed()` is `toBackend()` and
  `StoreNotFoundException::storeNotRegistered()` is `notRegistered()`; the
  constants of each class are `CODE`.
- **Breaking:** `Integration\Psr6Bridge` is `CacheItemPool`, `Psr6CacheItem`
  is `CacheItem` and `Psr16Bridge` is `SimpleCache`; their exceptions are
  `CacheItemPoolException`, `CacheItemPoolInvalidArgumentException`,
  `SimpleCacheException` and `SimpleCacheInvalidArgumentException`.
- **Breaking:** the key failures, `StoreNotFoundException` and the PSR key
  exceptions implement `Configuration` only; 6.0.0 drops their 5.0 families
  (ADR-016).
- **Breaking:** `TagAwareCache::setTagged()` returns `void` and throws
  `WriteFailedException` when the backend refuses the write
  (`DeleteFailedException` for a TTL <= 0).
- `InvalidKeyException::validate()` moves to `Core\Key\KeyValidator::check()`
  (`@internal`).
- Seven test names that started with a capital letter take the camel case of
  §19.8.

### Added

- `CredentialsRejectedException` (8642, `Configuration`): `RedisConnection`
  raises it when the server rejects the password, apart from an unreachable
  server (`ConnectionException`).

### Removed

- **Breaking:** what 5.1.0 deprecated for 6.0.0: the public constructors,
  `serializationFailed()`, `decompressionFailed()`, `reservedCharacters()` and
  `invalidOption()`.

## [5.1.0] - 2026-12-17

The package declares KaririCode Specification 4.8.1. Its failures state one
rule per named constructor, keep their data typed and take the family of who
can fix them, and two instruction lanes keep the speed of `get()` and `set()`
([ADR-016](docs/adr/ADR-016-specification-4-8-1.md)).

### Added

- One named constructor per rule: `ConfigurationException::emptyOption()`,
  `belowMinimum()`, `outsideRange()`, `notPositive()`, `notFiniteOrNegative()`,
  `notAFileMode()`, `staleShorterThanFresh()`, `reservedScopeCharacter()`,
  `directoryNotWritable()` and `registryNotResolved()`;
  `BackendException::notSerializable()`, `notUnserializable()` and
  `notDecompressible()`; `InvalidKeyException::reservedNativeCharacter()` and
  `reservedPsrCharacter()`.
- Typed data: `ConfigurationException::$option`, `$minimum`, `$maximum` and
  `$extension`; `BackendException::$warning`; `ConnectionException::$backend`;
  `InvalidKeyException::$reserved` and `$prefix`.
- Instruction lanes `cache-get` and `cache-set`, counted with OPcache with and
  without the JIT, their baseline in `tools/quality/devkit-instructions.json`
  and `composer perf-cachegrind` (§13.4, E-078).
- `tests/Conformance/ExceptionShapeTest.php` (§8.4 and the names of §18, with
  what 6.0.0 completes listed) and `TestNamesTest.php` (§19.8); ADR-016;
  QD-V480.

### Changed

- `InvalidKeyException`, `StoreNotFoundException`,
  `Psr16InvalidArgumentException` and `Psr6InvalidArgumentException`
  implement `Configuration`: the application's code chooses its keys and
  names its stores, and only a change of that code fixes them (Specification
  4.8.1 §8.4, E-076). Each keeps its 5.0 family until 6.0.0;
  `Category::of()` reads `Configuration` first, so an edge answers them as
  faults of the server.
- Every throw site uses the named constructor of its rule. The messages of
  options say the same rules in fewer forms: a lower bound reads "must be at
  least N", a range "must be between N and M".
- A payload that cannot be unserialized or decompressed no longer puts PHP's
  warning into the message; it is `$warning`.
- The 365 tests carry `#[Test]` and are named by behaviour, without the
  `test` prefix (§19.8).
- `extra.kariricode.spec` is 4.8.1; the README carries the Spec badge and
  points at the quality record for measured values; CI installs the kcode
  1.9.0 PHAR pinned by its SHA-256.

### Deprecated

- `ConfigurationException::invalidOption()`,
  `BackendException::serializationFailed()` and `decompressionFailed()`, and
  `InvalidKeyException::reservedCharacters()`, each replaced by the named
  constructors above; the public constructor of every failure, private in
  6.0.0; the bool return of `TagAwareCache::setTagged()`, which returns `void`
  in 6.0.0 and throws when the backend refuses the write. **Upgrade note:**
  build failures through their named constructors, and catch `Configuration`
  where you caught `Validation` for a key or `NotFound` for a store.

### Removed

- The throughput per eviction policy in SPEC-001 §10, which named no PHP
  version, mode, statistic or revision (§17.4, E-037).

## [5.0.0] - 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/` and `Bridge` becomes
  `Integration`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Cache\Adapter\` | `KaririCode\Cache\Core\Adapter\` |
  | `KaririCode\Cache\Bridge\` | `KaririCode\Cache\Integration\` |
  | `KaririCode\Cache\Clock\` | `KaririCode\Cache\Core\Clock\` |
  | `KaririCode\Cache\Compression\` | `KaririCode\Cache\Core\Compression\` |
  | `KaririCode\Cache\Eviction\` | `KaririCode\Cache\Core\Eviction\` |
  | `KaririCode\Cache\Layered\` | `KaririCode\Cache\Core\Layered\` |
  | `KaririCode\Cache\Registry\` | `KaririCode\Cache\Core\Registry\` |
  | `KaririCode\Cache\Scope\` | `KaririCode\Cache\Core\Scope\` |
  | `KaririCode\Cache\Serialization\` | `KaririCode\Cache\Core\Serialization\` |
  | `KaririCode\Cache\Stampede\` | `KaririCode\Cache\Core\Stampede\` |
  | `KaririCode\Cache\Tag\` | `KaririCode\Cache\Core\Tag\` |
  | `KaririCode\Cache\Warming\` | `KaririCode\Cache\Core\Warming\` |

- The tests mirror the new folders and `tests/` keeps only the three
  suites of §31 with the prelude of the examples and the fixtures and
  support they share (`Fixtures` becomes `Fixture`).
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 1 call.
- The lock moves to kariricode/contract 2.16.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.1.1] - 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.
- The composer scripts run kcode's shared checks (complexity, secret scan
  with its self-test, SBOM) in place of the copies under `tools/`.
- `SECURITY.md` maps the package to OWASP ASVS 5.0.

## [4.1.0] - 2026-11-27

First published version. The code is the 4.1.0 reviewed on 2026-10-02,
never tagged then; the toolchain and the lock file below were added when
it was imported.

### Toolchain

- Toolchain through KaririCode Devkit with the root configs (ADR-015): no
  `require-dev`; `devkit.php` pins PHPUnit 12.5.37, PHPStan 2.3.7 with
  phpstan-strict-rules 2.1.2 and cognitive-complexity 1.2.0, Psalm 6.19.1,
  PHP-CS-Fixer 3.95.27 and Infection 0.35.5, plus psr/cache and
  psr/simple-cache for the bridge tests. The scripts call kcode and
  `composer security` also audits the toolchain; APCu needs
  `apc.enable_cli=1` in `php.ini`.
- kariricode/contract comes from Packagist: the path fixture is removed and
  `composer.lock` is committed with contract 2.12.0 and psr/clock 1.0.0
  (ADR-013, Amendment).
- CI installs kcode 1.2.1 by version and SHA-256; Redis stays pinned by
  digest.

### Reviewed on 2026-10-02

First release that installs with Composer and whose test suite runs on a
real PHP 8.4 toolchain with real Redis and APCu backends. 4.0.0 required a
package version that does not exist, so none of its code had been installed
through Composer or executed by its own tests. Strict SemVer would call for
5.0.0 because of the breaking changes; 4.1.0 is used because no 4.0.x release
was installable. The release also aligns the package with KaririCode
Specification V4.3.3 and `kariricode/contract` 2.11 (ADR-013, ADR-014).

### Breaking

- Error codes moved to the package range 8600–8699 (see the upgrade table);
  the 4.0 codes collided with AsyncPrimitives, EventLoop and Async, and the
  8400 block of the 4.1.0 drafts with Authenticator (ADR-013).
- Exceptions follow `kariricode/contract` 2.11 (ADR-013): `CacheException` is
  a marker interface — catch it as before, but it can no longer be
  instantiated or extended; backend and payload failures are
  `BackendException` (8600–8605); an unknown registry store is
  `StoreNotFoundException` (8620); `InvalidConfigurationException` is
  renamed `ConfigurationException` (8640) and also covers missing extensions
  (8641). Each exception implements exactly one contract family.
- Exception messages no longer contain keys, rejected values or store names
  (Specification E-047); the cause stays in the previous exception.
- `ConnectionException::unavailable()` replaced by `connectionFailed()`
  (8610); the missing-extension case is
  `ConfigurationException::extensionMissing()` (8641).
- `BackendException::serializationFailed(string $reason, ?\Throwable)` and
  `decompressionFailed(?string $detail)` replace the `CacheException`
  factories; `readFailed()`, `writeFailed()` and `deleteFailed()` take only
  the previous exception.
- Runtime requirements: `kariricode/contract ^2.11` and `psr/clock ^1.0`,
  both interface packages (Specification §31). Until contract 2.11.0 is on
  Packagist it installs from `tools/contract-2.11-fixture` (path repository)
  and `composer.lock` is not committed.
- Time and randomness are injected (ADR-014): `ArrayAdapter`,
  `FilesystemAdapter`, `Cache`, `TagAwareCache`, `LayeredCache`,
  `Psr16Bridge` and `Psr6Bridge` take a PSR-20 clock; `XFetchPrevention`,
  `TagAwareCache` and `LayeredCache` take a `Random\Randomizer`.
- `CacheEntry` and `AdapterStats` are `final readonly` classes; derived
  values are query methods — `isExpiredAt($now)`, `secondsLeftAt($now)`,
  `ageAt($now)`, `totalRequests()`, `hitRatio()` — instead of hooks.
  `CacheEntry::withTtl()` takes `$now`.
- Specification V4 §13/§18 alignment:
  - `Manager\CacheManager` → `Registry\CacheRegistry` (`register()`,
    `store(?name)`, `has()`, `names()`, `clearAll()`); it no longer
    implements `Cache` by delegation;
  - `Eviction\EvictionPolicyFactory` removed → `EvictionStrategy::createPolicy(capacity)`;
  - `Cache` has no `maxItems` argument: capacity is the policy's
    `capacity` (`new SievePolicy(capacity: 1_000)`), default 10 000;
  - `RedisAdapter(RedisConnection $connection, string $prefix, PayloadCodec $codec)`:
    host, port, database, password and timeouts moved to
    `Configuration\RedisConnection`;
  - `FilesystemAdapter(string $directory, FilesystemOptions $options, PayloadCodec $codec, ClockInterface $clock)`:
    modes, sharding and GC settings moved to `Configuration\FilesystemOptions`;
  - serializer and compressor travel together in `Serialization\PayloadCodec`.
- `CacheWarmerRunner::warmAll()` returns `list<WarmupResult>` instead of
  associative arrays.
- TTL semantics unified (ADR-010): `null` = no expiry, `<= 0` deletes the
  entry and returns `true`, on every adapter and cache.
- `remove()`/`delete()` are idempotent: `true` for a missing key.
- Capacity `0` means unbounded (`new SievePolicy(capacity: 0)`); a negative
  capacity throws (8640).
- Storage formats: `TagAwareCache` stores `TaggedEntry`, `LayeredCache`
  stores `CacheEntry`, `FilesystemAdapter` files carry an expiry/key header.
  Entries written by 4.0 read as misses.
- PSR bridges reject `:` in keys and throw exceptions implementing the PSR
  interfaces (8650–8653).
- `TagAwareCache` rejects keys starting with `__tag_version:` (8632).
- `ScopedCache` rejects empty scopes and reserved characters (8640).
- `composer.json` declares ARFA 1.3 **Level 1** (was 2) under
  `extra.kariricode.arfa`, plus `extra.kariricode.asvs`, `spec` (4.3.3) and
  `error-code-range`.

### Fixed

- The package could not be installed: `require` listed
  `kariricode/contract: ^3.0`, which does not exist on Packagist (latest
  2.8.6), and no class from it was used.
- `RedisAdapter::flush()` with a prefix deleted nothing when SCAN returned an
  empty page first (30 of 30 keys left in a database with 20 000 other
  keys); SCAN now runs with `SCAN_RETRY` and an escaped pattern.
- `FilesystemAdapter` could not read entries without TTL (`isset()` on a
  null expiry); `flush()` deleted the whole directory tree recursively;
  `gcDivisor: 0` crashed on the first write; GC unserialized every file.
- A serializer with a class allowlist made `Cache` return
  `__PHP_Incomplete_Class` for every entry.
- `ApcuAdapter` stored `ttl: 0` forever; `RedisAdapter` failed on it.
- `Cache(maxItems: 0)` evicted every entry.
- `LfuPolicy` stopped evicting after the least-frequent key was removed.
- `FifoPolicy` and `ArrayAdapter` evicted a deleted-and-reinserted key as if
  it were the oldest; `FifoPolicy` cost O(n) per eviction; `ArrayAdapter`'s
  order list grew without bound in long-running workers.
- `SievePolicy` evicted the tail instead of the entry at the hand when every
  entry was visited (differs from the paper when the hand is mid-queue).
- `TagAwareCache`: a user array shaped like the internal envelope was
  unwrapped; invalidated entries became valid again when a tag key was lost;
  concurrent invalidations could cancel each other; `rememberStale()` used a
  `:__fresh` sidecar key.
- `LayeredCache`: promotion extended a value's life to the faster layer's
  TTL; jitter could lengthen an explicit TTL; `rememberStale()` ignored
  `$freshTtl`; `setMultiple()` with numeric keys raised a `TypeError`.
- PSR-6: deferred items were invisible before `commit()` and not committed on
  destruction; a cached `null` was a miss. PSR-16: invalid keys raised an
  exception that did not implement the PSR interface.
- `RedisAdapter::isAvailable()` always returned `false`; `\RedisException`
  leaked from every operation.
- `CacheManager` threw `CacheException` with code 0; `ZlibCompressor` and
  `IgbinarySerializer` threw generic `\RuntimeException`.
- `rememberStale()` accepted `freshTtl > staleTtl` silently.
- Recompute cost δ is measured with the monotonic `hrtime()`.
- `RedisConnection::open()` ignored a refused `SELECT`: phpredis reports it
  with `false`, so a database index the server does not have left the
  connection on database 0, shared with other clients. A refused `SELECT` or
  `AUTH` now raises `ConnectionException` (8610).
- `ApcuAdapter::stats()` always reported `memoryBytes: 0`: APCu returns
  `mem_size` as a float (5.1.28), which the integer check discarded.
- PSR-6 `expiresAfter()` counted from `save()`, so a deferred item committed
  later outlived the period it was given; it now counts from the call, as
  PSR-6 defines (ADR-014).
- PHPStan crashed on `apcu_store($values, ttl: …)`.
- Documentation claims corrected: reads do not return `CacheEntry`; there
  are no atomic operations; stale-while-revalidate is not single-flight with
  XFetch; SIEVE's 63.2% is "up to", versus ARC; the LFU reference is Shah,
  Mitra and Matani (2010).

### Added

- `ConfigurationException` (8640, 8641) with fail-fast validation of every
  constructor option; `InvalidKeyException::validate($key, psrStrict)` and
  `reservedPrefix()` (8632).
- `Exception\BackendException`, `Exception\StoreNotFoundException`.
- `Bridge\Exception\Psr16InvalidArgumentException`, `Psr16CacheException`,
  `Psr6InvalidArgumentException`, `Psr6CacheException` (8650–8653).
- `Provider\CacheServiceProvider` (contract 2.11 DI): binds the registry,
  the default store and its PSR-16/PSR-6 views as lazy singletons.
- `Clock\SystemClock` (PSR-20) and `Serialization\PayloadCodec`.
- `#[\Override]` on every method that implements or overrides another.
- Quality gate of Specification V4.3.3 §29.1: Psalm (error level 1),
  Infection (MSI and covered MSI ≥ 80 %), `tools/complexity.php` (§13
  budgets, §30 named arguments), cognitive complexity ≤ 15 in PHPStan,
  `tools/secret-scan.php`, `tools/sbom.php` (CycloneDX 1.5) and
  `composer check`; a GitHub Actions workflow pinned by commit SHA.
- `ValueObject\TaggedEntry`, `ValueObject\WarmupResult`.
- Injectable `StampedePrevention` in `TagAwareCache` and `LayeredCache`.
- `phpunit.xml.dist` (Unit, Integration, Conformance), `phpstan.neon`
  (level max + strict rules), `.php-cs-fixer.dist.php` (`@PER-CS3x0`),
  `LICENSE`, `CONTRIBUTING.md`, `.gitattributes`, `.gitignore`.
- `Configuration\RedisConnection`, `Configuration\FilesystemOptions`,
  `Registry\CacheRegistry`, `EvictionPolicy::$capacity`,
  `EvictionStrategy::createPolicy()`.
- Tests: 177 → 503, including Redis and APCu integration tests, PSR-6/PSR-16
  and ARFA conformance suites, `CodeBudgetConformanceTest` (Specification §13,
  §18, §29.2, §30), randomized policy invariants, deterministic clock and
  seeded-randomness tests, a `security` group (109 tests) and a regression
  test for every fix above. Line coverage measured for the first time: 95.5%; mutation score 88.4%.
- `SECURITY.md`: threat model, ASVS 5.0 level 1 scope, fail-closed
  behaviour and supply-chain controls.
- ADR-009 to ADR-014; ADR-001 to ADR-008 and SPEC-001 rewritten.
- `benchmark/eviction_benchmark.php` runs the real policy classes (results in
  SPEC-001 §10).

### Removed

- `Enum\AdapterType` (unused).
- `RedisAdapter::increment()/decrement()` and `ApcuAdapter::increment()/
  decrement()`: they bypassed the serializer; use
  `RedisAdapter::connection()` or APCu functions directly.
- `benchmark/validate_algorithms.py` (it validated a Python copy of the
  algorithms, not the PHP classes).
- `kariricode/contract ^3.0` (a version that does not exist; `^2.11` is now
  required, see Breaking) and `kariricode/devkit` (require-dev).
- `Exception\InvalidConfigurationException` (renamed `ConfigurationException`).

### Upgrading from 4.0.x

| 4.0.x | 4.1.0 |
|---|---|
| codes 1001–1005 | 8600–8604 (`BackendException::*_FAILED` constants) |
| code 2001 | 8610 `ConnectionException::connectionFailed()` / 8641 `ConfigurationException::extensionMissing()` |
| codes 3001 / 3002 | 8630 / 8631 |
| codes 84xx of the 4.1.0 drafts | 86xx in the same order, except 8406 → 8620 and 8421 → 8641 |
| `catch (CacheException $e)` | unchanged (now an interface) |
| `new CacheException(...)`, `extends CacheException` | throw a concrete exception; extend nothing |
| `InvalidConfigurationException` | `ConfigurationException` |
| `new RedisAdapter($c, 'app:', serializer: $s, compressor: $z)` | `new RedisAdapter($c, 'app:', new PayloadCodec($s, $z))` |
| `$entry->isExpired`, `$entry->ttlRemaining`, `$stats->hitRatio` | `$entry->isExpiredAt($now)`, `$entry->secondsLeftAt($now)`, `$stats->hitRatio()` |
| `EvictionPolicyFactory::create($s)` | `$s->createPolicy(capacity: 10_000)` |
| `new Cache($adapter, maxItems: 500, evictionPolicy: new LruPolicy())` | `new Cache($adapter, new LruPolicy(capacity: 500))` |
| `new RedisAdapter(host: 'h', password: 'p', prefix: 'app:')` | `new RedisAdapter(new RedisConnection(host: 'h', password: 'p'), 'app:')` |
| `new FilesystemAdapter($dir, gcDivisor: 500)` | `new FilesystemAdapter($dir, new FilesystemOptions(gcDivisor: 500))` |
| `$manager = new CacheManager(); $manager->addStore('a', $c); $manager->get('k')` | `$registry = (new CacheRegistry())->register('a', $c); $registry->store()->get('k')` |
| `$report[0]['elapsed_ms']` | `$results[0]->elapsedMs` (`WarmupResult`) |
| `if (!$adapter->remove($k))` to detect absence | `$adapter->exists($k)` |
| `$redisAdapter->increment($k)` | `$redisAdapter->connection()->incrBy($k, 1)` (raw key, no prefix) |
| keys with `:` through the PSR bridges | keys without `:`, or the native API |
| existing TagAwareCache / LayeredCache / Filesystem data | read as misses; warm or flush after deploying |

## [4.0.0] - 2026-03-01

ARFA 1.3 upgrade: SIEVE eviction, XFetch, stale-while-revalidate, tags,
layering, scoping, compression, events, warming and PSR bridges. Distributed
as source archives only; not installable with Composer (see 4.1.0).
