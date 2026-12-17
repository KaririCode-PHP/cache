# ADR-016: Specification 4.8.1 — Failures, Names and the Request Path

## Status

Accepted — 2026-12-17

## Date

2026-12-17

## Context

Specification 4.7.0 states the shape of a failure class (§8.4, E-073, E-074)
and the family it takes (E-075, E-076); 4.8.0 forbids names that contradict
their declarations (§18, E-089), names tests by behaviour (§19.8) and asks a
component on the request path for instruction lanes (§13.4, E-078). 5.0.0 met
them in part:

- **Texts from the caller.** `ConfigurationException::invalidOption()` took
  the rule as `$constraint`, `BackendException::serializationFailed()` and
  `decompressionFailed()` put PHP's warning into the message, and
  `InvalidKeyException::reservedCharacters()` took the reserved set.
- **Data in the text.** A handler could read the option, its bounds, the
  missing extension or the backend only by parsing a message.
- **Families.** The application's code chooses its cache keys and names its
  stores, so an invalid key and an unknown store are misuses that only a
  change of that code fixes: `Configuration`. 5.0 answered them as client
  faults, `Validation` and `NotFound`, which an edge turns into a 4xx with
  their message.
- **Shape.** Every class inherits the public constructor of its SPL parent;
  `BackendException`, `ConfigurationException` and `InvalidKeyException`
  carry several codes.
- **Names.** `TagAwareCache::setTagged()` reads as a setter and returns a
  bool. The six `setMultiple(): bool` follow PSR-16, which the native API
  mirrors so that `Psr16Bridge` stays a thin adapter (ADR-011): an imposed
  name.
- **Speed.** An application reads and writes its caches while it serves
  requests, and no lane kept the speed of `get()` and `set()`. SPEC-001 §10
  stated a throughput per eviction policy without the PHP version, the mode,
  the statistic or the revision behind it (§17.4, E-037).

Within 5.x the promise of §32.3 covers the constructors, the named
constructors, the families a caller catches and the return type of
`setTagged()`.

## Decision

1. **One named constructor per rule.** `ConfigurationException` states each
   rule in a constructor of its own: `emptyOption()`, `belowMinimum()`,
   `outsideRange()`, `notPositive()`, `notFiniteOrNegative()`,
   `notAFileMode()`, `staleShorterThanFresh()`, `reservedScopeCharacter()`,
   `directoryNotWritable()` and `registryNotResolved()`; every throw site
   moves to them. `BackendException` gains `notSerializable()`,
   `notUnserializable()` and `notDecompressible()`, which keep PHP's warning
   in `$warning`, out of the message. `InvalidKeyException` gains
   `reservedNativeCharacter()` and `reservedPsrCharacter()`. The text-taking
   constructors are deprecated and removed in 6.0.0.
2. **Typed data.** `ConfigurationException::$option`, `$minimum`, `$maximum`
   and `$extension`; `BackendException::$warning`;
   `ConnectionException::$backend`; `InvalidKeyException::$reserved` and
   `$prefix`. Each is set by the named constructor and never parsed from a
   message.
3. **Families.** `InvalidKeyException`, `StoreNotFoundException` and the PSR
   key exceptions implement `Configuration` and keep their 5.0 family until
   6.0.0; `Category::of()` of kariricode/exception reads `Configuration`
   first. `ConnectionException` stays `Runtime`; 6.0.0 separates a backend
   that rejects the component's credentials, a `Configuration` fault (E-075).
4. **Shape until 6.0.0.** Each class declares its constructor, deprecated,
   and 6.0.0 makes it private and gives each code a class of its own.
   `tests/Conformance/ExceptionShapeTest.php` lists these deviations, the
   imposed `setMultiple()` and `setTagged()`, so a new one fails.
5. **setTagged().** Its bool return is deprecated: 6.0.0 makes it a command
   that returns `void` and throws `BackendException::writeFailed()` when the
   backend refuses the write.
6. **Lanes.** `devkit.php` declares `cache-get`, which reads 1,000 stored keys,
   and `cache-set`, which writes 1,000 keys with a TTL, on an `ArrayAdapter`
   under the default SIEVE policy with a clock that does not move, counted
   with OPcache with and without the JIT. Each reads what it builds (E-094)
   and turns the cycle collector off. The throughput figures leave SPEC-001.

## Measurement

Counted by `kcode perf:cachegrind --update-baseline` (Devkit 1.9.0) on PHP
8.4.28, one steady pass:

| Lane | Instructions |
|---|---|
| `cache-get/opcache` | 2,841,008 |
| `cache-get/jit` | 1,309,352 |
| `cache-set/opcache` | 16,433,744 |
| `cache-set/jit` | 13,674,109 |

Eight direct Cachegrind runs of the `cache-get` workload counted the same
instructions; one of three runs of the gate counted 3,080,028 for
`cache-get/opcache`, a difference that the same command run without Devkit
never showed.

## Alternatives Considered

- **Configuration only, in 5.1.0.** Rejected: a `catch (Validation)` or a
  `catch (NotFound)` written against 5.0 would stop catching inside 5.x.
- **A class per rule in 5.1.0.** Rejected: a final class cannot be a parent,
  so a `catch (ConfigurationException)` would miss the new classes.
- **Keep the throughput figures.** Rejected by §17.4: a speed rests on times
  with their samples and statistic, and the gate keeps the instructions.

## Consequences

### Positive

- Each failure states its rule, keeps its data typed and reads as the
  defect it is at every edge, without breaking a caller.
- A change that slows `get()` or `set()` by more than 1% fails the gate.

### Negative

- Until 6.0.0 four classes implement two families and the deprecated
  constructors stay; the conformance tests list them.
- CI does not install Valgrind: the gate runs where it is installed, and the
  quality record states where it ran.

## ARFA 1.3

- **P4 Protocol Agnosticism:** the family, not the text, decides the answer
  of every edge.
- **P5 Continuous Observability:** a handler reads typed data instead of
  parsing messages.

## References

- KaririCode Specification 4.8.1, §8.4, §13.4, §17.4, §18, §19.8, §32.3;
  errata E-037, E-047, E-073 to E-078, E-089, E-091, E-094.
- ADR-011 (the PSR bridge boundary) and ADR-013 (contract 2.11 alignment).
- PSR-16, `CacheInterface::setMultiple()`.
