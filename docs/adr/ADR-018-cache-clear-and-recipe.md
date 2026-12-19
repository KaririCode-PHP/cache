# ADR-018: cache:clear for kariricode/console and a recipe for kcli add

**Status:** Accepted
**Date:** 2026-12-18
**Authors:** Walmir Silva

## Context

An application clears its cache after a deployment or a change of data
outside it. `CacheRegistry::clearAll()` and `Cache::clear()` do it, but
the application had no command for it. A KaririCode application built by
`kcli new` has a console, and `kcli add` applies the recipe that a package
declares in its composer.json.

## Decision

- `CacheClearCommand`, `cache:clear`, clears every store or the one
  `--store` names, and exits 1 when a store reports a failure or is not
  registered.
- `CacheServiceProvider` binds it when kariricode/console is installed,
  as it binds the PSR-16 and PSR-6 bridges when their interfaces exist.
  kariricode/console is in `require-dev` and `suggest`, so the cache keeps
  its runtime dependencies.
- `extra.kariricode.recipe` writes `config/packages/cache.php`: one store,
  "default", on `FilesystemAdapter` under `var/cache`, and the command.

## Consequences

- `kcli add cache` gives the application a cache and `cache:clear` with no
  step by hand.
- The recipe uses files under `var/cache`; an application that runs on
  several servers changes the adapter to Redis in that file.

## Alternatives Considered

- **kariricode/console in `require`.** Every user of the cache would
  install the console for one optional command.
- **The command in kcli.** kcli does not have the stores of the
  application; its console does.
