# Security Policy — KaririCode Cache

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Risk-based remediation targets

The maintainer records a private tracking identifier, the affected versions,
the severity and exploitability, the owner, and the remediation deadline.
The Specification §24.6 handling process remains in force: acknowledge a
report within seven calendar days and triage within fourteen, with exposed
credentials and exploited vulnerabilities handled first.

| Confirmed risk | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; remediate within 7 calendar days |
| High | Remediate within 30 calendar days |
| Medium | Remediate within 90 calendar days |
| Low | Remediate within 180 calendar days |

These targets are not a service-level guarantee; an earlier deadline imposed
by the incident, a stricter policy, or law takes priority.
The owner may explicitly approve a time-limited exception with documented
scope, rationale, compensating mitigation and expiry. Review the exception
before expiry; it never converts failed or incomplete mandatory release
controls into a pass. Validate the fixed revision through all applicable
quality and security gates and coordinate disclosure under §24.6.

## Supported Versions

| Version | Supported |
|---|---|
| 7.x | yes |
| < 7.0 | no |

## Reporting a Vulnerability

Email [security@kariricode.org](mailto:security@kariricode.org) to report privately.

Report privately to the maintainers — through GitHub private vulnerability
reporting once it is enabled for the repository — and do not open a public
issue with details. Include the version, the backend involved and a minimal
reproduction.

## Scope

The library stores PHP values in memory, APCu, Redis or files and reads
them back. It has no network listener of its own; its attack surface is
what it reads from backends and the keys and values callers pass in.
Declared assurance level: OWASP ASVS 5.0 level 1 (`composer.json`,
`extra.kariricode.asvs`).

ASVS 5.0 areas that apply to a cache library:

| ASVS 5.0 | How it applies here |
|---|---|
| V1.5 Safe Deserialization | backend payloads are unserialized: class allowlist, undecodable entries become misses |
| V2 Validation and Business Logic | key rules (8630–8632), fail-fast options (8640) |
| V14 Data Protection | cached values may hold personal data: per-tenant prefixes, no keys or values in exception messages |
| V15.2 Security Architecture and Dependencies | runtime coupling to interface packages only; `composer audit`; SBOM |
| V15.3 Defensive Coding | strict types, PHPStan level max and Psalm level 1, no extension exception leaks |

Transport security (ASVS V12) is a deployment decision: the package does not
configure TLS for Redis.

### ASVS 5.0 requirement map

The target is level 1; level 2 rows are listed where the package already
helps. ASVS verifies applications, so each row names what the package does
and what stays with the application. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.2.4 parameterized NoSQL access | 1 | Redis keys and values are sent as command arguments, never interpolated into a command; `flush()` escapes glob characters in the prefix | — | `globCharactersInThePrefixAreEscaped`, `flushWithPrefixRemovesOnlyThatPrefixEvenAmongManyKeys` |
| V1.5.2 safe deserialization | 2 | `PhpSerializer(allowedClasses: [...])` restores only the listed classes, enums and the package's envelopes; a payload with any other object, at any depth, is refused before PHP builds anything from it; an entry that cannot be decoded is deleted and read as a miss | list the application's classes, nested ones too; the list is empty by default. Avoid igbinary, which has no class list, on shared backends | `anObjectOutsideTheAllowlistMakesTheValueUnreadable`, `UnlistedObjectTest`, `allowlistAlwaysAdmitsThePackageEnvelopes`, `undecodablePayloadIsAMissAndIsDeleted`, `corruptOrForeignEntriesAreMisses`, `DamagedEnvelopeTest` |
| V2.2.1 input validation | 1 | every keyed operation validates the key (8630–8632), tags follow the same rules, the PSR bridges apply the full PSR reserved set, and options fail fast (8640) | — | `everyKeyedOperationValidatesTheKey`, `tagsFollowTheKeyRules`, `illegalKeysRaiseThePsrInvalidArgumentException` |
| V5.3.2 file paths | 1 | `FilesystemAdapter` names files after a hash of the key, never the key itself; `flush()` deletes only files it named, in its own shard directories | keep the cache directory private to the application | `flushRemovesOnlyItsOwnFiles`, `aStoreInASubdirectoryKeepsItsEntries` |
| V8.4.1 cross-tenant controls | 2 | `withScope()` and adapter prefixes keep each tenant's keys apart on one backend; scope names are validated | give each tenant a scope of a fixed form such as `tenant:<id>`, with no `:` in the id; do not share an unauthenticated backend | `ScopedCacheTest::scopesIsolateKeysOverOneBackend`, `invalidScopesAreRejected` |
| V13.3.1 secrets management | 2 | the Redis password is private to `RedisConnection` and `#[\SensitiveParameter]` | read it from a secret store | `RedisConnection` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; both locks audited | keep the application's own inventory | `composer security`, `composer sbom` |
| V15.2.2 resource-demanding functionality | 2 | eviction policies enforce a capacity (10,000 entries by default) and `ArrayAdapter` a `maxItems` | set backend limits where processes share a backend | `capacityIsEnforcedThroughThePolicyAndReported`, `defaultCapacityIsTenThousand` |
| V16.5.1 generic error messages | 2 | messages never echo a key, a rejected value or a store name (E-047); `\RedisException` never leaks, it stays the previous exception | answer clients without exception messages | `ExceptionTest::messagesNeverEchoARejectedValue` |
| V16.5.3 fail securely | 2 | a refused database index or password fails the connection instead of falling back to database 0; an unreadable entry is a miss, never a partial value; a failing layer does not stop the others | — | `aMissingDatabaseFailsInsteadOfUsingDatabaseZero`, `aRejectedPasswordIsAConfigurationFault`, `layersAreAllWrittenRemovedAndFlushedEvenWhenOneFails` |

## Assets and Trust Boundaries

| Asset | Where | Trusted? |
|---|---|---|
| Cached values (may contain personal data) | backend | only if the backend is private to the application |
| Serialized payloads | Redis, files, APCu | as trusted as whoever can write to that backend |
| Redis credentials | `RedisConnection` | secret |
| Cache keys | callers | untrusted when derived from user input |

## Threats and Mitigations

| Threat | Mitigation | Residual risk |
|---|---|---|
| Object injection through `unserialize()` of a tampered backend entry (A08) | `PhpSerializer(allowedClasses: [...])` allowlist, which no setting turns off; a payload with an object of another class, or a corrupt one, raises 8604 and becomes a miss, so no other layer or bridge receives it | a class list does not make hostile bytes trustworthy: a listed class still runs its own `__wakeup()` or `__unserialize()`. `IgbinarySerializer`, the serializer APCu uses (`apc.serializer`) and a serializer set on `RedisAdapter::connection()` have no class list: whoever can write there chooses the class that PHP builds, so no other program may write to that store |
| Cache poisoning by another tenant or application sharing the backend | per-tenant prefixes (`withScope()`, adapter prefixes); `flush()` limited to the adapter's own prefix or files | a shared backend without authentication cannot be defended by the library. Scope and key are joined with `:`, which both may contain: the key `eu:plan` in scope `acme` is the key `plan` in scope `acme:eu`. No tenant's scope may be another's plus `:` and more text |
| Key injection into backend commands or paths | keys validated (8630–8632); filesystem paths use a hash of the key; Redis keys are sent as arguments, never interpolated | — |
| Destructive clear of foreign data | `FilesystemAdapter::flush()` deletes only files it named, and a store in a subdirectory keeps its entries, unless that directory has a name of two hexadecimal digits; Redis `flush()` scans its prefix | Redis `flush()` without a prefix is `FLUSHDB` (documented) |
| Credential exposure | password private in `RedisConnection`, `#[\SensitiveParameter]`, masked in `var_dump()` and `print_r()` | `var_export()` and `serialize()` still show it |
| Denial of service by unbounded growth | policy capacity, `ArrayAdapter(maxItems)`, backend limits (ADR-010) | under PHP-FPM with a shared backend only backend limits apply |
| Personal data in logs through exception messages | messages never echo keys, rejected values or store names (E-047); `ExceptionTest::messagesNeverEchoARejectedValue` | values a listener logs are the listener's responsibility |
| Failure hiding (A10) | backend errors raise `ReadFailedException`, `WriteFailedException`, `DeleteFailedException`, `FlushFailedException` (8600–8603) or `ConnectionException` (8610); unreadable entries are misses, never partial values | a listener that throws aborts the cache call (ADR-007) |

## Fail-Closed Behaviour

Run `kcode test --group=fail-closed` to execute the tests that inject a fault
or hostile input and expect a refusal: invalid keys, tags and scopes, objects
outside the class list, malformed payloads, damaged envelopes, corrupt files,
files that cannot be written or deleted, refused Redis connections and an
unresponsive Redis. `composer security` runs them too. Integration cases
require Redis and the matching PHP extensions, and are skipped without them: a
skipped test proves nothing about its control.

The `security` test group (`composer security` runs it) pins the
properties above:

- a payload with an object outside the class list of `PhpSerializer` is refused
  as a whole; the package's own envelopes are always admitted;
- an entry that cannot be decoded is deleted and read as a miss — never a
  partial value;
- keys break no backend command or path; the PSR bridges apply the full PSR
  reserved set;
- backend failures surface as `ReadFailedException`, `WriteFailedException`,
  `DeleteFailedException`, `FlushFailedException` or `ConnectionException` with
  the cause kept as the previous exception; `\RedisException` never leaks;
- a Redis database index or password the server refuses fails the
  connection; it never falls back to database 0;
- `FilesystemAdapter::flush()` deletes only files it named, and returns `false`
  when one of them is still there;
- a cache file has its configured mode before the value is written to it;
- exception messages never echo a key, a rejected value or a store name.

## Supply Chain (Specification 4.11.0 §32)

| Control | State |
|---|---|
| CI actions pinned by commit SHA, Redis image by digest | done (`.github/workflows/ci.yml`) |
| `persist-credentials: false` on checkout | done |
| Dependency advisories | `composer audit` of the runtime and of the toolchain, in `composer security` |
| Secret scanning | `kcode secret:scan`, with its self-test |
| SBOM | `composer sbom` → CycloneDX 1.5 `sbom.cdx.json` (CI artifact) |
| Lock file | committed: the runtime (kariricode/contract, psr/clock) and `kariricode/console` with its dependencies, for the tests of `cache:clear`; the toolchain is pinned in `devkit.php` and audited from `.kcode/composer.lock` (ADR-015) |
| Signed releases and tags | every release tag is signed (`git tag -v`) |

## References

- OWASP ASVS — https://owasp.org/www-project-application-security-verification-standard/
- OWASP Cheat Sheet Series, ASVS 5.0 index — https://cheatsheetseries.owasp.org/IndexASVS.html
- OWASP Top 10:2025 A03 Software Supply Chain Failures — https://owasp.org/Top10/2025/
