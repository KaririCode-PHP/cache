# ADR-017: One Class per Failure, Names of the Domain, and What 5.1.0 Deprecated Goes

## Status

Accepted — 2026-12-17; amends ADR-013 (the codes stay, the classes change) and ADR-016 (its plans for 6.0.0 are carried out)

## Date

2026-12-17

## Context

Specification 4.8.1 asks for one final class per failure, whose private
constructor fixes its code (§8.4, E-073, E-074; `kariricode/exception`
ADR-006). 5.1.0 brought every named constructor to one rule and typed data
and planned the rest for 6.0.0 (ADR-016):

- `BackendException` carried six codes, `InvalidKeyException` three and
  `ConfigurationException` two; every class inherited a public constructor,
  declared `@deprecated 5.1.0 Private in 6.0.0`.
- Four named constructors that took a text were deprecated.
- The key failures, `StoreNotFoundException` and the PSR key exceptions kept
  their 5.0 family (`Validation`, `NotFound`) beside `Configuration`.
- `ConnectionException` covered a backend that rejects the component's
  credentials, a fault only a change of the setup fixes (E-075).
- `TagAwareCache::setTagged()` read as a setter and answered a boolean
  (§18, E-089).

A class is a noun phrase of the domain (§16.0). Seven classes of the PSR
bridges named the standard they implement: `Psr6Bridge`, `Psr6CacheItem`,
`Psr16Bridge` and their four exceptions.

No application uses the package yet, so the release carries every change
at once instead of a deprecation cycle.

## Decision

1. **One class per code.** Each code has its own final class, with a
   private constructor that fixes it in `CODE` and one named constructor
   per rule:

   | Code | Class | Named constructors |
   |---|---|---|
   | 8600 | `ReadFailedException` | `fromBackend` |
   | 8601 | `WriteFailedException` | `fromBackend` |
   | 8602 | `DeleteFailedException` | `fromBackend` |
   | 8603 | `FlushFailedException` | `fromBackend` |
   | 8604 | `SerializationFailedException` | `notSerializable`, `notUnserializable` |
   | 8605 | `DecompressionFailedException` | `notDecompressible` |
   | 8610 | `ConnectionException` | `toBackend` |
   | 8620 | `StoreNotFoundException` | `notRegistered` |
   | 8630 | `EmptyKeyException` | `rejected` |
   | 8631 | `ReservedCharacterException` | `ofNativeSet`, `ofPsrSet` |
   | 8632 | `ReservedPrefixException` | `startsWith` |
   | 8640 | `InvalidOptionException` | the ten option rules of 5.1.0 (`emptyOption()` is `empty()`) |
   | 8641 | `ExtensionMissingException` | `notLoaded` |
   | 8642 | `CredentialsRejectedException` | `byBackend` |
   | 8650–8653 | the PSR exceptions | `fromInvalidKey`, `fromCacheFailure` |

   Each class keeps the message and the typed data of the constructors it
   took over; data that every constructor of a class sets is no longer
   nullable.
2. **Keys.** `Core\Key\KeyValidator::check()` (`@internal`) replaces
   `InvalidKeyException::validate()`: it throws `EmptyKeyException` or
   `ReservedCharacterException` where it finds the fault, and the PSR
   bridges wrap either one.
3. **Families.** The key failures, `StoreNotFoundException` and the PSR key
   exceptions implement `Configuration` only.
4. **Credentials.** `RedisConnection::open()` raises
   `CredentialsRejectedException` (8642, `Configuration`) when the server
   answers AUTH with an error reply or phpredis returns false; a connection
   lost during AUTH, an unreachable server and a refused database stay
   `ConnectionException` (`Runtime`).
5. **`setTagged()` returns `void`** and throws `WriteFailedException` when the
   backend refuses the write, or `DeleteFailedException` when it refuses the
   delete of a TTL <= 0.
6. **Names.** `Integration\Psr6Bridge` is `CacheItemPool`, `Psr6CacheItem`
   is `CacheItem`, `Psr16Bridge` is `SimpleCache`; their exceptions are
   `CacheItemPoolException`, `CacheItemPoolInvalidArgumentException`,
   `SimpleCacheException` and `SimpleCacheInvalidArgumentException`.
7. **What 5.1.0 deprecated goes:** the public constructors,
   `serializationFailed()`, `decompressionFailed()`, `reservedCharacters()`
   and `invalidOption()`.

## Alternatives Considered

1. **Split in a later major release** — rejected: ADR-016 planned it for
   6.0.0, and a second major release would break the same callers twice.
2. **Keep `InvalidKeyException` as a parent of the three key failures** —
   rejected: a failure is a final class on the base of its family (§8.4),
   and the PSR bridges name the three classes they wrap.
3. **Classify a failed AUTH by reading the whole Redis message** —
   rejected: only the error code at the start of a reply (RESP) is
   protocol; the text after it is the server's.

## Consequences

### Positive

- A handler tells each failure by its class, and the code follows from it.
- A wrong password reaches the edge as a configuration fault, not as an
  outage.

### Negative

- A 5.x caller changes the class names, the factory names of decision 1, a
  `catch` of one of the removed classes, and the use of the boolean of
  `setTagged()`; a `catch` of `CacheException` or of a family keeps working,
  and the codes keep their values.

## ARFA 1.3

- **P4 Protocol Agnosticism:** the PSR types stay in `Integration/`; the
  native API and the bridges share one key rule.
- **P5 Continuous Observability:** one class and one code per failure keep
  the answer of every edge a function of the type, not of the text.

## References

- KaririCode Specification §8.4, §16.0, §18, §32.3; E-073 to E-076, E-089
- `kariricode/exception` ADR-006
- ADR-013, ADR-016
- Redis serialization protocol (RESP), simple errors
